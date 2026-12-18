<?php

declare(strict_types=1);

require_once __DIR__ . '/memberDb.php';
require_once __DIR__ . '/memberMail.php';

const HWFC_CONDUCT_VERSION = '1';

function hwfcConductSchema(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS conduct_declarations (
        token_hash TEXT PRIMARY KEY, first_name TEXT NOT NULL, last_name TEXT NOT NULL,
        email TEXT NOT NULL, membership_id TEXT NOT NULL, policy_version TEXT NOT NULL,
        requested_at INTEGER NOT NULL, expires_at INTEGER NOT NULL, ip_hash TEXT NOT NULL,
        state TEXT NOT NULL DEFAULT 'sent', verified_at TEXT, member_uuid TEXT
    )");
}

function hwfcConductSend(string $email, string $token): void
{
    $config = kitLoadConfig();
    $from = (string) $config['fromEmail'];
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Invalid sender configuration.');
    }
    $base = rtrim((string) (getenv('HWFC_SITE_URL') ?: 'https://hillsboroughwalkingfootball.com'), '/');
    $url = $base . '/members/conduct.php?token=' . rawurlencode($token);
    $subject = 'HWFC Code of Conduct — confirm your email';
    $body = "Confirm your email and Code of Conduct declaration using this link within 30 minutes:\n\n" . $url . "\n\nIf you did not request this, ignore this email.";
    if (hwfcMembershipMailMode() === 'log') {
        $path = hwfcMembershipMailLogPath();
        if (file_put_contents($path, "To: {$email}\nSubject: {$subject}\n{$body}\n\n", FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Unable to write mail log.');
        }
        @chmod($path, 0o600);
        return;
    }
    if (!mail($email, $subject, $body, "From: Hillsborough Walking Football Club <{$from}>\r\nContent-Type: text/plain; charset=UTF-8")) {
        throw new RuntimeException('Unable to send verification email.');
    }
}

/** Correct uniformly cased names without discarding intentional mixed casing. */
function hwfcConductName(string $value): string
{
    $name = trim($value);
    if (function_exists('mb_convert_case')) {
        $lower = mb_strtolower($name, 'UTF-8');
        $upper = mb_strtoupper($name, 'UTF-8');
        if ($name !== $lower && $name !== $upper) {
            return $name;
        }
        return mb_convert_case($lower, MB_CASE_TITLE, 'UTF-8');
    }

    // Without mbstring, do not corrupt non-ASCII names.
    if (preg_match('/[^\x00-\x7F]/', $name)) {
        return $name;
    }
    if ($name !== strtolower($name) && $name !== strtoupper($name)) {
        return $name;
    }
    return ucwords(strtolower($name), " -'\t\r\n");
}

function hwfcConductRequest(PDO $db, array $input, string $ip): void
{
    hwfcConductSchema($db);
    $now = time();
    $email = strtolower(trim($input['email']));
    $ipHash = hash('sha256', $ip);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $limit = $db->prepare('SELECT COUNT(*) FROM conduct_declarations WHERE requested_at > :since AND (email = :email OR ip_hash = :ip)');
        $limit->execute([':since' => $now - 3600, ':email' => $email, ':ip' => $ipHash]);
        if ((int) $limit->fetchColumn() >= 5) {
            $db->exec('COMMIT');
            return;
        }
        $token = bin2hex(random_bytes(32));
        $stmt = $db->prepare('INSERT INTO conduct_declarations (token_hash, first_name, last_name, email, membership_id, policy_version, requested_at, expires_at, ip_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([hash('sha256', $token), hwfcConductName($input['firstName']), hwfcConductName($input['lastName']), $email, strtoupper(trim($input['membershipId'] ?? '')), HWFC_CONDUCT_VERSION, $now, $now + 1800, $ipHash]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    hwfcConductSend($email, $token);
}

function hwfcConductRecord(PDO $db, string $uuid, string $version, string $at, string $method, string $actor): void
{
    $stmt = $db->prepare('UPDATE membership_applications SET code_of_conduct_version = ?, code_of_conduct_accepted_at = ?, updated_at = ? WHERE application_uuid = ?');
    $stmt->execute([$version, $at, $at, $uuid]);
    hwfcAudit($db, $uuid, 'code_of_conduct_accepted', ['version' => $version, 'acceptedAt' => $at, 'method' => $method, 'actor' => $actor]);
}

/** Read declaration evidence without exposing contact or other private information. */
function hwfcConductEvidence(PDO $db, string $uuid): ?array
{
    $stmt = $db->prepare('SELECT status, code_of_conduct_version, code_of_conduct_accepted_at FROM membership_applications WHERE application_uuid = ?');
    $stmt->execute([$uuid]);
    $record = $stmt->fetch();
    return $record ?: null;
}

/** Called inside an immediate transaction, after caller authentication and consent checks. */
function hwfcConductRecordCurrent(PDO $db, string $uuid, string $method, string $actor, ?string $paperSignedDate = null): bool
{
    $record = hwfcConductEvidence($db, $uuid);
    if ($record === null || $record['status'] === 'Rejected') {
        throw new DomainException('Record is not eligible for declaration.');
    }
    // A repeated submission must not replace current acceptance evidence.
    if ($record['code_of_conduct_version'] === HWFC_CONDUCT_VERSION && !empty($record['code_of_conduct_accepted_at'])) {
        return false;
    }
    $now = gmdate('c');
    $stmt = $db->prepare('UPDATE membership_applications SET code_of_conduct_version = ?, code_of_conduct_accepted_at = ?, updated_at = ? WHERE application_uuid = ?');
    $stmt->execute([HWFC_CONDUCT_VERSION, $now, $now, $uuid]);
    $details = [
        'version' => HWFC_CONDUCT_VERSION,
        'acceptedAt' => $now,
        'method' => $method,
        'actor' => $actor,
        'fromVersion' => $record['code_of_conduct_version'],
        'fromAcceptedAt' => $record['code_of_conduct_accepted_at'],
    ];
    if ($paperSignedDate !== null) {
        // A paper declaration gives a date, not necessarily an exact signing time.
        $details['paperSignedDate'] = $paperSignedDate;
    }
    hwfcAudit($db, $uuid, 'code_of_conduct_accepted', $details);
    return true;
}

function hwfcConductConfirm(PDO $db, string $token): bool
{
    hwfcConductSchema($db);
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return false;
    }
    $hash = hash('sha256', $token);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $db->prepare("SELECT * FROM conduct_declarations WHERE token_hash = ? AND state = 'sent' AND expires_at >= ?");
        $stmt->execute([$hash, time()]);
        $d = $stmt->fetch();
        if (!$d || $d['policy_version'] !== HWFC_CONDUCT_VERSION) {
            $db->exec('COMMIT');
            return false;
        }
        $now = gmdate('c');
        $query = $db->prepare("SELECT application_uuid, first_name, last_name, email, membership_id, status FROM membership_applications
            WHERE (:email <> '' AND lower(trim(email)) = :email) OR (lower(trim(first_name)) = lower(:first) AND lower(trim(last_name)) = lower(:last))
            OR (:mid <> '' AND upper(membership_id) = :mid)");
        $query->execute([':email' => $d['email'], ':first' => $d['first_name'], ':last' => $d['last_name'], ':mid' => $d['membership_id']]);
        $matches = $query->fetchAll();
        $uuid = null;
        $state = 'review';
        if (count($matches) === 1) {
            $m = $matches[0];
            if (strcasecmp(trim($m['email']), $d['email']) === 0 && strcasecmp(trim($m['first_name']), $d['first_name']) === 0
                && strcasecmp(trim($m['last_name']), $d['last_name']) === 0
                && ($d['membership_id'] === '' || $d['membership_id'] === $m['membership_id']) && $m['status'] !== 'Rejected') {
                $uuid = $m['application_uuid'];
                $state = 'recorded';
            }
        } elseif (!$matches && $d['membership_id'] === '') {
            $uuid = bin2hex(random_bytes(16));
            $insert = $db->prepare("INSERT INTO membership_applications (application_uuid, first_name, last_name, email, date_of_birth, address, postcode, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone, privacy_version, submitted_at, updated_at, status, admin_notes)
                VALUES (?, ?, ?, ?, '', '', '', '', '', '', '', '', ?, ?, ?, 'Pending', ?)");
            $insert->execute([$uuid, hwfcConductName($d['first_name']), hwfcConductName($d['last_name']), $d['email'], hwfcPrivacyVersion(), $now, $now, 'Created from verified Code of Conduct declaration. Membership details, health information and photography preferences have not been supplied.']);
            hwfcAudit($db, $uuid, 'conduct_pending_member_created', ['source' => 'verified declaration']);
            $state = 'recorded';
        }
        if ($uuid !== null) {
            hwfcConductRecord($db, $uuid, $d['policy_version'], $now, 'verified email', 'member');
        }
        $update = $db->prepare('UPDATE conduct_declarations SET state = ?, verified_at = ?, member_uuid = ? WHERE token_hash = ?');
        $update->execute([$state, $now, $uuid, $hash]);
        $db->exec('COMMIT');
        return true;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}
