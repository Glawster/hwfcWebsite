<?php

declare(strict_types=1);

require_once __DIR__ . '/memberAuth.php';
require_once __DIR__ . '/memberSelfService.php';

const HWFC_IDENTITY_FIELDS = ['first_name', 'last_name', 'date_of_birth', 'email'];

function memberIdentitySchema(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS member_identity_requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        member_uuid TEXT NOT NULL REFERENCES membership_applications(application_uuid) ON DELETE CASCADE,
        original TEXT NOT NULL, proposed TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'Pending', created_at TEXT NOT NULL,
        decided_at TEXT, decided_by TEXT
    )");
    $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS member_identity_pending ON member_identity_requests(member_uuid) WHERE status = 'Pending'");
}

function memberIdentityRecord(PDO $db, string $uuid): ?array
{
    $q = $db->prepare('SELECT first_name, last_name, date_of_birth, email FROM membership_applications WHERE application_uuid = ?');
    $q->execute([$uuid]);
    return $q->fetch() ?: null;
}

function memberIdentityVersion(array $record): string
{
    return hash('sha256', json_encode($record, JSON_THROW_ON_ERROR));
}

function memberIdentityRequest(PDO $db, string $uuid, array $input): void
{
    $proposed = [];
    foreach (HWFC_IDENTITY_FIELDS as $field) {
        $value = memberSelfServiceText($input[$field] ?? null);
        if ($value === null || $value === '' || strlen($value) > ($field === 'email' ? 254 : 100)) {
            throw new DomainException('Enter valid values for all membership details fields.');
        }
        $proposed[$field] = $value;
    }
    $proposed['email'] = memberAuthEmailNormalize($proposed['email']);
    $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $proposed['date_of_birth']);
    if (!$dob || $dob->format('Y-m-d') !== $proposed['date_of_birth'] || $proposed['date_of_birth'] < '1900-01-01'
        || $proposed['date_of_birth'] > (new DateTimeImmutable('today', new DateTimeZone('Europe/London')))->format('Y-m-d')
        || !filter_var($proposed['email'], FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Enter a valid date of birth and email address.');
    }
    $db->exec('BEGIN IMMEDIATE');
    try {
        $identity = memberAuthCurrent($db);
        $record = memberIdentityRecord($db, $uuid);
        if (!$identity || $identity['application_uuid'] !== $uuid || !$record
            || !is_string($input['version'] ?? null) || !hash_equals(memberIdentityVersion($record), $input['version'])) {
            throw new DomainException('Your membership details changed. Reload the page and try again.');
        }
        if (memberAuthEmailNormalize($record['email']) === $proposed['email']) {
            $proposed['email'] = $record['email'];
        }
        if ($record === $proposed) {
            throw new DomainException('No membership details changes were requested.');
        }
        $q = $db->prepare("SELECT COUNT(*) FROM member_identity_requests WHERE member_uuid = ? AND (status = 'Pending' OR created_at >= ?)");
        $q->execute([$uuid, gmdate('c', time() - 3600)]);
        if ((int) $q->fetchColumn() > 0) {
            throw new DomainException('A request is already pending or was recently submitted. Please contact the membership secretary if necessary.');
        }
        $db->prepare('INSERT INTO member_identity_requests(member_uuid, original, proposed, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$uuid, json_encode($record, JSON_THROW_ON_ERROR), json_encode($proposed, JSON_THROW_ON_ERROR), gmdate('c')]);
        hwfcAudit($db, $uuid, 'identity_change_requested', ['actor' => 'member (My Membership)', 'requestId' => (int) $db->lastInsertId()]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function memberIdentityDecide(PDO $db, int $id, string $decision, bool $verified, string $actor): void
{
    if (!in_array($decision, ['Approved', 'Rejected'], true)) {
        throw new DomainException('Invalid decision.');
    }
    memberAuthSchema($db);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $q = $db->prepare("SELECT * FROM member_identity_requests WHERE id = ? AND status = 'Pending'");
        $q->execute([$id]);
        $request = $q->fetch();
        if (!$request) {
            throw new DomainException('This request is no longer pending.');
        }
        $uuid = $request['member_uuid'];
        $old = json_decode($request['original'], true, 512, JSON_THROW_ON_ERROR);
        $new = json_decode($request['proposed'], true, 512, JSON_THROW_ON_ERROR);
        if ($decision === 'Approved') {
            $record = memberIdentityRecord($db, $uuid);
            $identity = $record ? memberAuthIdentity($db, memberAuthEmailNormalize($record['email'])) : null;
            if (!$identity || $identity['application_uuid'] !== $uuid || $record !== $old) {
                throw new DomainException('The member record has changed or is no longer eligible. Reject this request and ask the member to submit again.');
            }
            if ($old['email'] !== $new['email']) {
                if (!$verified) {
                    throw new DomainException('Verify control of the new email address independently before approving.');
                }
                $q = $db->prepare('SELECT COUNT(*) FROM membership_applications WHERE lower(trim(email)) = ? AND application_uuid <> ?');
                $q->execute([memberAuthEmailNormalize($new['email']), $uuid]);
                if ((int) $q->fetchColumn() !== 0) {
                    throw new DomainException('The proposed email is already registered. Resolve the duplicate before approving.');
                }
            }
            $db->prepare('UPDATE membership_applications SET first_name = ?, last_name = ?, date_of_birth = ?, email = ?, updated_at = ? WHERE application_uuid = ?')
                ->execute([$new['first_name'], $new['last_name'], $new['date_of_birth'], $new['email'], gmdate('c'), $uuid]);
            if ($old['email'] !== $new['email']) {
                $db->prepare('DELETE FROM member_auth_tokens WHERE member_uuid = ?')->execute([$uuid]);
            }
        }
        $db->prepare('UPDATE member_identity_requests SET status = ?, decided_at = ?, decided_by = ? WHERE id = ?')
            ->execute([$decision, gmdate('c'), $actor, $id]);
        hwfcAudit($db, $uuid, 'identity_change_' . strtolower($decision), [
            'actor' => $actor, 'requestId' => $id,
            'changedFields' => implode(', ', array_keys(array_diff_assoc($new, $old))),
            'newEmailVerifiedByAdministrator' => $decision === 'Approved' && $old['email'] !== $new['email'] && $verified,
        ]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}
