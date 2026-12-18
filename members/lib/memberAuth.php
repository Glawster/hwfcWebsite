<?php

declare(strict_types=1);

require_once __DIR__ . '/memberDb.php';
require_once __DIR__ . '/memberMail.php';

const HWFC_MEMBER_TOKEN_SECONDS = 1800;
const HWFC_MEMBER_IDLE_SECONDS = 1800;
const HWFC_MEMBER_ABSOLUTE_SECONDS = 28800;
// Hourly request limits. The per-address limit is counted per source IP, so requests from
// elsewhere cannot use up a member's own allowance; the wider per-address cap only bounds how
// much mail a distributed sender can cause.
const HWFC_MEMBER_REQUESTS_PER_EMAIL_AND_IP = 5;
const HWFC_MEMBER_REQUESTS_PER_EMAIL = 30;
const HWFC_MEMBER_REQUESTS_PER_IP = 20;
// A new link revokes only links beyond this many, so a stranger's request cannot cancel the
// link a member has just received.
const HWFC_MEMBER_LIVE_TOKENS = 3;

function memberAuthTestMode(): bool
{
    return getenv('HWFC_MEMBER_AUTH_TEST') === '1'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function memberAuthEnabled(): bool
{
    return getenv('HWFC_MEMBER_AUTH_ENABLED') === '1';
}

function memberAuthHeaders(): void
{
    header('Cache-Control: no-store, private');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
}

function memberAuthSessionStart(): void
{
    memberAuthHeaders();
    if (!memberAuthEnabled()) {
        http_response_code(503);
        exit('My Membership is not available yet.');
    }
    if (!memberAuthTestMode() && (empty($_SERVER['HTTPS']) || strtolower((string) $_SERVER['HTTPS']) === 'off')) {
        http_response_code(403);
        exit('Secure HTTPS access is required.');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('hwfc_member');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/my-membership/', 'secure' => !memberAuthTestMode(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    $now = time();
    if (isset($_SESSION['memberUuid']) && ($now - (int) ($_SESSION['lastSeen'] ?? 0) >= HWFC_MEMBER_IDLE_SECONDS
            || $now - (int) ($_SESSION['signedInAt'] ?? 0) >= HWFC_MEMBER_ABSOLUTE_SECONDS)) {
        memberAuthSessionClear();
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function memberAuthSessionClear(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function memberAuthCsrfCheck(array $input): void
{
    if (!is_string($input['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $input['csrf'])) {
        http_response_code(403);
        exit('Invalid form session.');
    }
}

function memberAuthSchema(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS member_auth_tokens (
        token_hash TEXT PRIMARY KEY, member_uuid TEXT NOT NULL REFERENCES membership_applications(application_uuid) ON DELETE CASCADE,
        email_hash TEXT NOT NULL, issued_at INTEGER NOT NULL, expires_at INTEGER NOT NULL
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS member_auth_requests (
        id INTEGER PRIMARY KEY, email_hash TEXT NOT NULL, ip_hash TEXT NOT NULL, requested_at INTEGER NOT NULL
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS member_auth_requests_at ON member_auth_requests(requested_at)');
    $db->exec('CREATE INDEX IF NOT EXISTS member_auth_tokens_member ON member_auth_tokens(member_uuid)');
}

function memberAuthEmailNormalize(string $email): string
{
    return strtolower(trim($email));
}

/** Check uniqueness across every status, not only eligible accounts. A blank email identifies no one. */
function memberAuthIdentity(PDO $db, string $email): ?array
{
    if (trim($email) === '') {
        return null;
    }
    $query = $db->prepare('SELECT application_uuid, membership_id, email, status FROM membership_applications WHERE lower(trim(email)) = ? LIMIT 2');
    $query->execute([$email]);
    $rows = $query->fetchAll();
    if (count($rows) !== 1) {
        return null;
    }
    $identity = $rows[0];
    $hasId = trim((string) ($identity['membership_id'] ?? '')) !== '';
    // Applicants may complete their own record before approval, but a Pending
    // record with an unexpected permanent ID needs administrator resolution.
    if (($identity['status'] === 'Pending' && !$hasId)
        || (in_array($identity['status'], ['Active', 'Lapsed'], true) && $hasId)) {
        return $identity;
    }
    return null;
}

function memberAuthOrigin(): string
{
    $origin = rtrim((string) (getenv('HWFC_SITE_URL') ?: 'https://hillsboroughwalkingfootball.com'), '/');
    if (!preg_match('#^https://[a-zA-Z0-9.-]+(?::[0-9]+)?$#D', $origin)) {
        throw new RuntimeException('Invalid secure site origin.');
    }
    return $origin;
}

function memberAuthSend(string $email, string $token): void
{
    $url = memberAuthOrigin() . '/my-membership/confirm.php#' . $token;
    $subject = 'HWFC My Membership sign-in';
    $body = "Open this link within 30 minutes and select Confirm sign-in:\n\n{$url}\n\nIf you did not request it, ignore this email.";
    // Test capture is deliberately separate from ordinary application mail logs.
    if (hwfcMembershipMailMode() === 'log') {
        $path = (string) getenv('HWFC_MEMBER_AUTH_TEST_MAIL');
        $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $dir = realpath(dirname($path));
        if (!memberAuthTestMode() || !$path || !$root || !$dir || $dir === $root || str_starts_with($dir, $root . DIRECTORY_SEPARATOR) || is_link($path)) {
            throw new RuntimeException('Secret mail capture is not available.');
        }
        $old = umask(0o077);
        try {
            if (file_put_contents($path, "To: {$email}\nSubject: {$subject}\n{$body}\n\n", FILE_APPEND | LOCK_EX) === false) {
                throw new RuntimeException('Test mail capture failed.');
            }
            chmod($path, 0o600);
        } finally {
            umask($old);
        }
        return;
    }
    $from = (string) kitLoadConfig()['fromEmail'];
    // Never use the global BCC helper for credentials.
    if (!mail($email, $subject, $body, "From: Hillsborough Walking Football Club <{$from}>\r\nContent-Type: text/plain; charset=UTF-8")) {
        throw new RuntimeException('Sign-in email could not be sent.');
    }
}

function memberAuthRequest(PDO $db, string $email, string $ip): void
{
    memberAuthSchema($db);
    $email = memberAuthEmailNormalize($email);
    $emailHash = hash('sha256', $email);
    $ipHash = hash('sha256', $ip);
    $now = time();
    $token = null;
    $recipient = null;
    // Serialise issuance, rate counters and revocation across simultaneous requests.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $db->prepare('DELETE FROM member_auth_requests WHERE requested_at <= ?')->execute([$now - 3600]);
        $db->prepare('DELETE FROM member_auth_tokens WHERE expires_at <= ?')->execute([$now]);
        $limit = $db->prepare('SELECT SUM(CASE WHEN email_hash = ? AND ip_hash = ? THEN 1 ELSE 0 END), SUM(CASE WHEN email_hash = ? THEN 1 ELSE 0 END), SUM(CASE WHEN ip_hash = ? THEN 1 ELSE 0 END) FROM member_auth_requests');
        $limit->execute([$emailHash, $ipHash, $emailHash, $ipHash]);
        $counts = $limit->fetch(PDO::FETCH_NUM);
        if ((int) $counts[0] < HWFC_MEMBER_REQUESTS_PER_EMAIL_AND_IP && (int) $counts[1] < HWFC_MEMBER_REQUESTS_PER_EMAIL
            && (int) $counts[2] < HWFC_MEMBER_REQUESTS_PER_IP) {
            $db->prepare('INSERT INTO member_auth_requests(email_hash, ip_hash, requested_at) VALUES (?, ?, ?)')->execute([$emailHash, $ipHash, $now]);
            $identity = strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) ? memberAuthIdentity($db, $email) : null;
            if ($identity !== null) {
                $token = bin2hex(random_bytes(32));
                $recipient = trim($identity['email']);
                $db->prepare('DELETE FROM member_auth_tokens WHERE member_uuid = ? AND token_hash NOT IN (SELECT token_hash FROM member_auth_tokens WHERE member_uuid = ? ORDER BY issued_at DESC, rowid DESC LIMIT ' . (HWFC_MEMBER_LIVE_TOKENS - 1) . ')')
                    ->execute([$identity['application_uuid'], $identity['application_uuid']]);
                $db->prepare('INSERT INTO member_auth_tokens(token_hash, member_uuid, email_hash, issued_at, expires_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([hash('sha256', $token), $identity['application_uuid'], $emailHash, $now, $now + HWFC_MEMBER_TOKEN_SECONDS]);
            }
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    if ($token !== null) {
        try {
            memberAuthSend($recipient, $token);
        } catch (Throwable $e) {
            $db->prepare('DELETE FROM member_auth_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
            throw $e;
        }
    }
}

function memberAuthConsume(PDO $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return null;
    }
    memberAuthSchema($db);
    $hash = hash('sha256', $token);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $q = $db->prepare('SELECT t.member_uuid, t.email_hash, m.email FROM member_auth_tokens t JOIN membership_applications m ON m.application_uuid = t.member_uuid WHERE t.token_hash = ? AND t.expires_at > ?');
        $q->execute([$hash, time()]);
        $row = $q->fetch();
        $identity = $row ? memberAuthIdentity($db, memberAuthEmailNormalize($row['email'])) : null;
        if (!$row || !$identity || $identity['application_uuid'] !== $row['member_uuid']
            || !hash_equals($row['email_hash'], hash('sha256', memberAuthEmailNormalize($identity['email'])))) {
            $identity = null;
        }
        // Even an invalidated token cannot become valid again after identity changes.
        $db->prepare('DELETE FROM member_auth_tokens WHERE token_hash = ?')->execute([$hash]);
        $db->exec('COMMIT');
        return $identity;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function memberAuthSignIn(array $identity): void
{
    memberAuthSessionClear();
    $_SESSION = [
        'memberUuid' => $identity['application_uuid'],
        'emailHash' => hash('sha256', memberAuthEmailNormalize($identity['email'])),
        'membershipId' => $identity['membership_id'],
        'signedInAt' => time(),
        'lastSeen' => time(),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

/** Future private pages must derive ownership exclusively from this gate. */
function memberAuthCurrent(PDO $db): ?array
{
    if (!isset($_SESSION['memberUuid'])) {
        return null;
    }
    $q = $db->prepare('SELECT email FROM membership_applications WHERE application_uuid = ?');
    $q->execute([$_SESSION['memberUuid']]);
    $email = $q->fetchColumn();
    $identity = is_string($email) ? memberAuthIdentity($db, memberAuthEmailNormalize($email)) : null;
    if (!$identity || $identity['application_uuid'] !== $_SESSION['memberUuid']
        || $identity['membership_id'] !== $_SESSION['membershipId']
        || !hash_equals($_SESSION['emailHash'], hash('sha256', memberAuthEmailNormalize($identity['email'])))) {
        memberAuthSessionClear();
        return null;
    }
    $_SESSION['lastSeen'] = time();
    return $identity;
}

function memberAuthRequire(PDO $db): array
{
    $identity = memberAuthCurrent($db);
    if ($identity === null) {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(403);
            exit('Member sign-in required.');
        }
        header('Location: /my-membership/', true, 303);
        exit;
    }
    return $identity;
}

function memberAuthEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
