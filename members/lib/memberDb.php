<?php

declare(strict_types=1);

require_once __DIR__ . '/memberConfig.php';

function hwfcMemberDb(): PDO
{
    $path = hwfcMemberDatabasePath();
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0o700, true) && !is_dir($dir)) {
        throw new RuntimeException('Unable to create membership data directory.');
    }

    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec('PRAGMA journal_mode = WAL');

    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS membership_applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_uuid TEXT NOT NULL UNIQUE,
            membership_id TEXT UNIQUE,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL,
            preferred_name TEXT,
            date_of_birth TEXT NOT NULL,
            address TEXT NOT NULL,
            postcode TEXT NOT NULL,
            email TEXT NOT NULL,
            phone TEXT NOT NULL,
            preferred_contact TEXT NOT NULL,
            emergency_name TEXT NOT NULL,
            emergency_relationship TEXT NOT NULL,
            emergency_phone TEXT NOT NULL,
            second_emergency_name TEXT,
            second_emergency_relationship TEXT,
            second_emergency_phone TEXT,
            health_relevant INTEGER NOT NULL DEFAULT 0,
            health_details TEXT,
            photo_consent INTEGER NOT NULL DEFAULT 0,
            privacy_version TEXT NOT NULL,
            code_of_conduct_version TEXT,
            code_of_conduct_accepted_at TEXT,
            admin_notes TEXT,
            member_since_date TEXT,
            membership_start_date TEXT,
            membership_expiry_date TEXT,
            submitted_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'Pending'
        )
        SQL);

    $columns = $db->query('PRAGMA table_info(membership_applications)')->fetchAll();
    $columnNames = array_column($columns, 'name');
    foreach (['code_of_conduct_version', 'code_of_conduct_accepted_at'] as $column) {
        if (!in_array($column, $columnNames, true)) {
            $db->exec("ALTER TABLE membership_applications ADD COLUMN {$column} TEXT");
        }
    }
    if (!in_array('second_emergency_relationship', $columnNames, true)) {
        $db->exec('ALTER TABLE membership_applications ADD COLUMN second_emergency_relationship TEXT');
    }
    if (!in_array('membership_id', $columnNames, true)) {
        $db->exec('ALTER TABLE membership_applications ADD COLUMN membership_id TEXT');
        $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS membership_applications_membership_id_uq ON membership_applications (membership_id) WHERE membership_id IS NOT NULL');
    }
    if (!in_array('admin_notes', $columnNames, true)) {
        $db->exec('ALTER TABLE membership_applications ADD COLUMN admin_notes TEXT');
    }
    if (!in_array('membership_start_date', $columnNames, true)) {
        $db->exec('ALTER TABLE membership_applications ADD COLUMN membership_start_date TEXT');
    }
    if (!in_array('membership_expiry_date', $columnNames, true)) {
        $db->exec('ALTER TABLE membership_applications ADD COLUMN membership_expiry_date TEXT');
    }
    if (!in_array('member_since_date', $columnNames, true)) {
        // Member Since (first joined) was previously shown from the start date; keep that as the starting value.
        $db->exec('ALTER TABLE membership_applications ADD COLUMN member_since_date TEXT');
        $db->exec('UPDATE membership_applications SET member_since_date = membership_start_date WHERE membership_start_date IS NOT NULL');
    }
    if (!in_array('form_answers', $columnNames, true)) {
        $db->exec('ALTER TABLE membership_applications ADD COLUMN form_answers TEXT');
        hwfcMoveFormAnswersFromNotes($db);
    }

    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS membership_id_sequence (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            last_value INTEGER NOT NULL DEFAULT 0
        )
        SQL);
    $db->exec('INSERT OR IGNORE INTO membership_id_sequence (id, last_value) VALUES (1, 0)');

    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS membership_audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            application_uuid TEXT NOT NULL,
            event_type TEXT NOT NULL,
            event_at TEXT NOT NULL,
            details TEXT
        )
        SQL);

    // REQ-003 administrator accounts, created with scripts/createAdmin.php (ADR-003).
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            password_changed_at TEXT NOT NULL,
            last_login_at TEXT
        )
        SQL);
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS admin_login_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_at TEXT NOT NULL,
            username TEXT NOT NULL,
            ip TEXT NOT NULL,
            event_type TEXT NOT NULL,
            actor TEXT
        )
        SQL);
    if (!in_array('actor', array_column($db->query('PRAGMA table_info(admin_login_log)')->fetchAll(), 'name'), true)) {
        $db->exec('ALTER TABLE admin_login_log ADD COLUMN actor TEXT');
    }
    $adminColumns = array_column($db->query('PRAGMA table_info(admins)')->fetchAll(), 'name');
    foreach (['email' => 'TEXT', 'must_change_password' => 'INTEGER NOT NULL DEFAULT 0', 'temporary_expires_at' => 'TEXT'] as $column => $type) {
        if (!in_array($column, $adminColumns, true)) {
            $db->exec("ALTER TABLE admins ADD COLUMN {$column} {$type}");
        }
    }
    $db->exec('CREATE INDEX IF NOT EXISTS admin_login_log_recent_idx ON admin_login_log (event_at)');

    @chmod($path, 0o600);
    return $db;
}

function hwfcNextMembershipId(PDO $db): string
{
    $used = $db->query("SELECT membership_id FROM membership_applications WHERE membership_id IS NOT NULL AND membership_id LIKE 'HWFC-%' ORDER BY membership_id")->fetchAll(PDO::FETCH_COLUMN);

    $next = 1;
    foreach ($used as $membershipId) {
        if (!preg_match('/^HWFC-(\d{6})$/', (string) $membershipId, $matches)) {
            continue;
        }

        $value = (int) $matches[1];
        if ($value === $next) {
            $next++;
            continue;
        }

        if ($value > $next) {
            break;
        }
    }

    return sprintf('HWFC-%06d', $next);
}

/** Map legacy audit keys to the current user-facing terminology without rewriting History. */
function memberAuditDisplayKey(string $event): string
{
    return match ($event) {
        'identity_change_requested' => 'membership_details_change_requested',
        'identity_change_approved' => 'membership_details_change_approved',
        'identity_change_rejected' => 'membership_details_change_rejected',
        default => $event,
    };
}

function hwfcAudit(PDO $db, string $uuid, string $event, array $details = []): void
{
    $stmt = $db->prepare('INSERT INTO membership_audit (application_uuid, event_type, event_at, details) VALUES (:uuid, :event, :at, :details)');
    $stmt->execute([
        ':uuid' => $uuid,
        ':event' => $event,
        ':at' => gmdate('c'),
        ':details' => $details ? json_encode($details, JSON_UNESCAPED_SLASHES) : null,
    ]);
}

/**
 * Member responses form answers kept as labelled lines in form_answers, one per line, so the
 * record reads as a single block while import/export can still address each answer.
 */
const HWFC_MEMBER_FORM_ANSWER_LABELS = [
    'membershipType' => 'Membership type',
    'clubNews' => 'Club news and updates',
    'whatsApp' => 'Club WhatsApp group',
    'photoConsent' => 'Photographs or videos',
    'helping' => 'Helping with club activities',
    'accuracyConfirmed' => 'Information accurate',
    'changesConfirmed' => 'Will report changes',
    'riskConfirmed' => 'Physical activity understood',
    'privacyAcknowledged' => 'Privacy notice acknowledged',
];

/**
 * REQ-010: Active members whose membership expiry date has passed (UK date) become Lapsed.
 * Members without an expiry date never lapse automatically. Returns how many changed.
 */
function hwfcMembershipLapsesApply(PDO $db): int
{
    $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
    $due = $db->prepare("SELECT application_uuid, membership_id, membership_expiry_date FROM membership_applications
        WHERE status = 'Active' AND membership_id IS NOT NULL AND membership_expiry_date IS NOT NULL AND membership_expiry_date <> '' AND membership_expiry_date < :today");
    $due->execute([':today' => $today]);
    $members = $due->fetchAll();
    if (!$members) {
        return 0;
    }
    $db->beginTransaction();
    try {
        $update = $db->prepare("UPDATE membership_applications SET status = 'Lapsed', updated_at = :now WHERE application_uuid = :uuid AND status = 'Active'");
        $changed = 0;
        foreach ($members as $member) {
            $update->execute([':now' => gmdate('c'), ':uuid' => $member['application_uuid']]);
            if ($update->rowCount() === 1) {
                $changed++;
                hwfcAudit($db, (string) $member['application_uuid'], 'membership_lapsed', [
                    'membershipId' => $member['membership_id'],
                    'fromStatus' => 'Active',
                    'toStatus' => 'Lapsed',
                    'expiryDate' => $member['membership_expiry_date'],
                    'actor' => 'automatic (expiry date passed)',
                ]);
            }
        }
        $db->commit();
        return $changed;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function hwfcFormAnswersParse(?string $text): array
{
    $answers = [];
    $keys = array_flip(HWFC_MEMBER_FORM_ANSWER_LABELS);
    foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
        $parts = explode(': ', $line, 2);
        if (count($parts) === 2 && isset($keys[$parts[0]])) {
            $answers[$keys[$parts[0]]] = trim($parts[1]);
        }
    }
    return $answers;
}

function hwfcFormAnswersBuild(array $answers): ?string
{
    $lines = [];
    foreach (HWFC_MEMBER_FORM_ANSWER_LABELS as $key => $label) {
        $value = trim(preg_replace('/\s*\R\s*/u', ' ', (string) ($answers[$key] ?? '')) ?? '');
        if ($value !== '') {
            $lines[] = $label . ': ' . $value;
        }
    }
    return $lines ? implode("\n", $lines) : null;
}

/** One-off migration: earlier imports stored the form answers as lines in admin_notes. */
function hwfcMoveFormAnswersFromNotes(PDO $db): void
{
    $noteLabels = [
        'Membership type' => 'membershipType',
        'Club news and updates' => 'clubNews',
        'Club WhatsApp group' => 'whatsApp',
        'Photographs or videos answer' => 'photoConsent',
        'Helping with club activities' => 'helping',
    ];
    $rows = $db->query('SELECT application_uuid, admin_notes FROM membership_applications WHERE admin_notes IS NOT NULL')->fetchAll();
    $update = $db->prepare('UPDATE membership_applications SET admin_notes = :notes, form_answers = :answers WHERE application_uuid = :uuid');

    $db->beginTransaction();
    try {
        foreach ($rows as $row) {
            $answers = [];
            $kept = [];
            foreach (preg_split('/\R/u', (string) $row['admin_notes']) ?: [] as $line) {
                $parts = explode(': ', $line, 2);
                if (count($parts) === 2 && isset($noteLabels[$parts[0]])) {
                    $answers[$noteLabels[$parts[0]]] = $parts[1];
                } else {
                    $kept[] = $line;
                }
            }
            if (!$answers) {
                continue;
            }
            $notes = trim(implode("\n", $kept));
            $update->execute([
                ':notes' => $notes !== '' ? $notes : null,
                ':answers' => hwfcFormAnswersBuild($answers),
                ':uuid' => $row['application_uuid'],
            ]);
            hwfcAudit($db, $row['application_uuid'], 'form_answers_moved_from_notes', ['fields' => array_keys($answers), 'actor' => 'system']);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** REQ-010: membership expiry is always one year after the start date, less a day. */
function hwfcMemberExpiryCalculate(string $startDate): string
{
    return (new DateTimeImmutable($startDate))->modify('+1 year -1 day')->format('Y-m-d');
}

/**
 * Joins address parts (line 1, line 2, town, county) into one comma-separated address,
 * tidying each part and leaving out blank ones.
 */
function hwfcMemberAddressJoin(array $parts, string $postcode = ''): string
{
    return hwfcMemberAddressTidy(implode("\n", array_map('strval', $parts)), $postcode);
}

/**
 * Tidies a free-text address: lines are joined with commas, spacing is single, commas are
 * followed by one space, and a postcode repeated at the end is removed. Words are not
 * otherwise changed, so a one-line address keeps its wording.
 */
function hwfcMemberAddressTidy(string $address, string $postcode = ''): string
{
    $parts = [];
    foreach (preg_split('/\R|,/u', $address) ?: [] as $part) {
        $part = trim(preg_replace('/\s+/u', ' ', $part) ?? $part);
        if ($part !== '') {
            $parts[] = $part;
        }
    }
    $postcodeKey = strtoupper(preg_replace('/\s+/u', '', $postcode) ?? '');
    if ($parts && $postcodeKey !== '' && strtoupper(preg_replace('/\s+/u', '', end($parts)) ?? '') === $postcodeKey) {
        array_pop($parts);
    }
    return implode(', ', $parts);
}

/** Returns a UK postcode in the standard form, e.g. "BT27 5EU", or null when it is not a UK postcode. */
function hwfcMemberPostcodeFormat(string $postcode): ?string
{
    $compact = strtoupper(preg_replace('/\s+/u', '', $postcode) ?? '');
    if ($compact === 'GIR0AA') {
        return 'GIR 0AA';
    }
    if (preg_match('/^([A-Z]{1,2}[0-9][A-Z0-9]?)([0-9][A-Z]{2})$/', $compact, $match) !== 1) {
        return null;
    }
    return $match[1] . ' ' . $match[2];
}

/** The postcode to store: UK postcodes in standard form, anything else in capitals with single spaces. */
function hwfcMemberPostcodeTidy(string $postcode): string
{
    return hwfcMemberPostcodeFormat($postcode)
        ?? strtoupper(trim(preg_replace('/\s+/u', ' ', $postcode) ?? $postcode));
}

/** Personal details a returning member's new application replaces on their existing record. */
const HWFC_MEMBER_REJOIN_FIELDS = [
    'first_name' => 'First name', 'last_name' => 'Last name', 'preferred_name' => 'Preferred name',
    'date_of_birth' => 'Date of birth', 'address' => 'Home address', 'postcode' => 'Postcode',
    'email' => 'Email address', 'phone' => 'Telephone', 'preferred_contact' => 'Preferred contact',
    'emergency_name' => 'Emergency contact', 'emergency_relationship' => 'Emergency contact relationship',
    'emergency_phone' => 'Emergency contact telephone', 'second_emergency_name' => 'Second emergency contact',
    'second_emergency_relationship' => 'Second emergency contact relationship',
    'second_emergency_phone' => 'Second emergency contact telephone', 'health_relevant' => 'Health information',
    'health_details' => 'Health information', 'photo_consent' => 'Photography consent',
    'privacy_version' => 'Privacy notice version',
    'code_of_conduct_version' => 'Code of Conduct version',
    'code_of_conduct_accepted_at' => 'Code of Conduct accepted at',
];

/**
 * Accepted members (Active or Lapsed) who look like the person on a Pending application:
 * same first and last name and date of birth, or the same email address. Blank values never
 * match: records created from a declaration or a contact list often have no email address or
 * date of birth, and the import's placeholder date of birth (01/01/1970) is treated as blank.
 */
function hwfcMemberReturningMatchesFind(PDO $db, string $applicationUuid): array
{
    $stmt = $db->prepare(<<<'SQL'
        SELECT m.application_uuid AS applicationUuid, m.membership_id AS membershipId, m.first_name AS firstName,
               m.last_name AS lastName, m.status, m.member_since_date AS memberSinceDate,
               m.membership_expiry_date AS membershipExpiryDate,
               (trim(a.email) <> '' AND lower(trim(m.email)) = lower(trim(a.email))) AS emailMatch,
               (lower(trim(m.first_name)) = lower(trim(a.first_name)) AND lower(trim(m.last_name)) = lower(trim(a.last_name))
                    AND m.date_of_birth = a.date_of_birth AND a.date_of_birth NOT IN ('', '1970-01-01')) AS nameMatch
        FROM membership_applications a
        JOIN membership_applications m ON m.application_uuid <> a.application_uuid
        WHERE a.application_uuid = :uuid AND a.status = 'Pending'
          AND m.status IN ('Active', 'Lapsed') AND m.membership_id IS NOT NULL
          AND ((trim(a.email) <> '' AND lower(trim(m.email)) = lower(trim(a.email)))
               OR (lower(trim(m.first_name)) = lower(trim(a.first_name)) AND lower(trim(m.last_name)) = lower(trim(a.last_name))
                   AND m.date_of_birth = a.date_of_birth AND a.date_of_birth NOT IN ('', '1970-01-01')))
        ORDER BY m.membership_id
        SQL);
    $stmt->execute([':uuid' => $applicationUuid]);
    return $stmt->fetchAll();
}

/**
 * REQ-015: a telephone number reduced to the form used to compare numbers. Spaces and the usual
 * separators are ignored, and an international +44 (or 0044) prefix is the same as a leading 0,
 * so "+44 7700 900001", "07700 900001" and "07700-900-001" all compare equal. Blank stays blank.
 */
function hwfcMemberPhoneKey(?string $phone): string
{
    $key = preg_replace('/[\s\-().\/]+/u', '', (string) $phone) ?? '';
    if (str_starts_with($key, '0044')) {
        $key = '+44' . substr($key, 4);
    }
    if (str_starts_with($key, '+44')) {
        $rest = substr($key, 3);
        $key = '0' . (str_starts_with($rest, '0') ? substr($rest, 1) : $rest);
    }
    return $key;
}

/**
 * Other records holding the same telephone number (compared with hwfcMemberPhoneKey()), for
 * the administrator's shared-telephone warning. A blank number never matches.
 */
function hwfcMemberPhoneMatches(PDO $db, ?string $phone, ?string $excludeUuid = null): array
{
    $key = hwfcMemberPhoneKey($phone);
    if ($key === '') {
        return [];
    }
    $rows = $db->query(<<<'SQL'
        SELECT application_uuid AS applicationUuid, membership_id AS membershipId, first_name AS firstName,
               last_name AS lastName, status, phone
        FROM membership_applications
        WHERE trim(phone) <> ''
        ORDER BY id
        SQL)->fetchAll();
    return array_values(array_filter(
        $rows,
        static fn (array $row): bool => $row['applicationUuid'] !== $excludeUuid && hwfcMemberPhoneKey((string) $row['phone']) === $key
    ));
}

/** How a matching record is named in a shared-telephone warning: name, Membership ID or reference, and status. */
function hwfcMemberPhoneMatchLabel(array $match): string
{
    $name = trim($match['firstName'] . ' ' . $match['lastName']);
    $id = $match['membershipId'] ?: 'reference ' . strtoupper(substr((string) $match['applicationUuid'], 0, 10));
    return ($name !== '' ? $name : 'Unnamed record') . ' (' . $id . ', ' . $match['status'] . ')';
}

/**
 * Whether the administrator confirmed saving a number that other records hold. The form's
 * confirmation carries the number it was given for, so it does not carry over to a different number.
 */
function hwfcMemberSharedPhoneConfirmed(array $input, ?string $phone): bool
{
    $confirmed = $input['confirmSharedPhone'] ?? '';
    return is_string($confirmed) && $confirmed !== '' && hash_equals(hwfcMemberPhoneKey($phone), $confirmed);
}

/** An email address in the form used to compare addresses: trimmed, lower case. Blank stays blank. */
function hwfcMemberEmailKey(?string $email): string
{
    return strtolower(trim((string) $email));
}

/** Other records holding the same email address, for the administrator's shared-email warning. A blank address never matches. */
function hwfcMemberEmailMatches(PDO $db, ?string $email, ?string $excludeUuid = null): array
{
    $key = hwfcMemberEmailKey($email);
    if ($key === '') {
        return [];
    }
    $stmt = $db->prepare(<<<'SQL'
        SELECT application_uuid AS applicationUuid, membership_id AS membershipId, first_name AS firstName,
               last_name AS lastName, status
        FROM membership_applications
        WHERE trim(email) <> '' AND lower(trim(email)) = :email AND application_uuid <> :exclude
        ORDER BY id
        SQL);
    $stmt->execute([':email' => $key, ':exclude' => (string) $excludeUuid]);
    return $stmt->fetchAll();
}

/** Whether the administrator confirmed saving an email address that other records hold; only for the address it was shown for. */
function hwfcMemberSharedEmailConfirmed(array $input, ?string $email): bool
{
    $confirmed = $input['confirmSharedEmail'] ?? '';
    return is_string($confirmed) && $confirmed !== '' && hash_equals(hwfcMemberEmailKey($email), $confirmed);
}

/**
 * REQ-015: an administrator's save that gives a record a telephone number or email address
 * another record already holds is held back until confirmed. $new holds the values being saved
 * ('phone' and 'email', either may be absent), $old the record's current values; a value only
 * counts as new when its compared form changes. Returns null when the save may go ahead, or
 * ['result' => 'sharedContact', 'errors' => [], 'changed' => [], 'phone' => ?[...], 'email' => ?[...]]
 * where each present entry is ['matches' => [...], 'key' => compared form] for the confirmation.
 */
function hwfcMemberSharedContactCheck(PDO $db, array $input, array $new, array $old, ?string $excludeUuid): ?array
{
    $found = ['phone' => null, 'email' => null];
    $checks = [
        'phone' => ['hwfcMemberPhoneKey', 'hwfcMemberPhoneMatches', 'hwfcMemberSharedPhoneConfirmed'],
        'email' => ['hwfcMemberEmailKey', 'hwfcMemberEmailMatches', 'hwfcMemberSharedEmailConfirmed'],
    ];
    foreach ($checks as $field => [$keyOf, $matchesOf, $confirmed]) {
        if (!array_key_exists($field, $new)) {
            continue;
        }
        $value = (string) $new[$field];
        if ($keyOf($value) === '' || $keyOf($value) === $keyOf((string) ($old[$field] ?? '')) || $confirmed($input, $value)) {
            continue;
        }
        $matches = $matchesOf($db, $value, $excludeUuid);
        if ($matches) {
            $found[$field] = ['matches' => $matches, 'key' => $keyOf($value)];
        }
    }
    return $found['phone'] === null && $found['email'] === null ? null
        : ['result' => 'sharedContact', 'errors' => [], 'changed' => []] + $found;
}

/**
 * REQ-015: what admin pages and the member export show for a value the record does not hold.
 * Records built from contact lists and declarations often have no email address, date of birth
 * or privacy notice version.
 */
const HWFC_NOT_SUPPLIED = 'Not supplied';

/** The value itself, or "Not supplied" when it is blank. */
function hwfcNotSupplied(?string $value): string
{
    return trim((string) $value) === '' ? HWFC_NOT_SUPPLIED : (string) $value;
}
