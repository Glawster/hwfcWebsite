<?php

declare(strict_types=1);

/**
 * Data-protection requests for one membership record: export, correct or delete.
 *
 * The record is found by name (first or preferred name and surname), by email address or by
 * its reference. The command acts only when exactly one record matches; otherwise it lists the
 * matches and stops, so a shared email address or a repeated name never changes two people.
 * Correct and delete are dry runs until --confirm is given.
 */

require_once dirname(__DIR__) . '/lib/memberDb.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** Fields the correct command may change: personal details only, never status, dates or identifiers. */
const MEMBER_DATA_CORRECTABLE_FIELDS = [
    'first_name', 'last_name', 'preferred_name', 'date_of_birth', 'address', 'postcode',
    'email', 'phone', 'preferred_contact', 'emergency_name', 'emergency_relationship',
    'emergency_phone', 'second_emergency_name', 'second_emergency_relationship',
    'second_emergency_phone', 'health_details', 'photo_consent', 'form_answers',
];

function usage(): never
{
    fwrite(STDERR, "Usage:\n");
    fwrite(STDERR, "  php members/bin/memberData.php export --name='First Surname'\n");
    fwrite(STDERR, "  php members/bin/memberData.php correct --name='First Surname' --field=phone --value='07700 900000' [--confirm]\n");
    fwrite(STDERR, "  php members/bin/memberData.php delete --name='First Surname' [--confirm]\n");
    fwrite(STDERR, "Instead of --name, give --email=user@example.com or --uuid=<record reference>.\n");
    fwrite(STDERR, "Correct and delete only report what they would do until --confirm is given.\n");
    fwrite(STDERR, 'Correctable fields: ' . implode(', ', MEMBER_DATA_CORRECTABLE_FIELDS) . "\n");
    exit(2);
}

/**
 * Read --option=value, --option value and --flag arguments in any order. PHP's getopt() stops
 * at the command word, so it cannot be used here.
 */
function memberDataOptions(array $args, array $valued, array $flags): array
{
    $options = [];
    for ($i = 0; $i < count($args); $i++) {
        if (!preg_match('/^--([a-z]+)(?:=(.*))?$/s', $args[$i], $m)) {
            usage();
        }
        $name = $m[1];
        if (in_array($name, $flags, true) && !isset($m[2])) {
            $options[$name] = true;
        } elseif (in_array($name, $valued, true)) {
            $value = $m[2] ?? ($args[++$i] ?? null);
            if ($value === null) {
                usage();
            }
            $options[$name] = $value;
        } else {
            usage();
        }
    }
    return $options;
}

/** Lower case with runs of spaces made single, so "  Robin   SMITH " matches "Robin Smith". */
function memberDataNameKey(string $name): string
{
    return strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
}

function memberDataLabel(array $record): string
{
    return hwfcMemberPhoneMatchLabel([
        'firstName' => (string) $record['first_name'],
        'lastName' => (string) $record['last_name'],
        'membershipId' => $record['membership_id'],
        'applicationUuid' => $record['application_uuid'],
        'status' => $record['status'],
    ]);
}

/** Records matching the one search given: by name, by email address or by reference. */
function memberDataFind(PDO $db, array $options): array
{
    if (isset($options['uuid'])) {
        $stmt = $db->prepare('SELECT * FROM membership_applications WHERE application_uuid = :uuid');
        $stmt->execute([':uuid' => trim($options['uuid'])]);
        return $stmt->fetchAll();
    }
    if (isset($options['email'])) {
        $stmt = $db->prepare("SELECT * FROM membership_applications WHERE email <> '' AND lower(trim(email)) = :email ORDER BY submitted_at DESC");
        $stmt->execute([':email' => strtolower(trim($options['email']))]);
        return $stmt->fetchAll();
    }
    $wanted = memberDataNameKey($options['name']);
    $matches = [];
    foreach ($db->query('SELECT * FROM membership_applications ORDER BY submitted_at DESC') as $record) {
        foreach ([$record['first_name'], $record['preferred_name']] as $first) {
            if (trim((string) $first) !== '' && memberDataNameKey($first . ' ' . $record['last_name']) === $wanted) {
                $matches[] = $record;
                break;
            }
        }
    }
    return $matches;
}

$command = $argv[1] ?? '';
if (!in_array($command, ['export', 'correct', 'delete'], true)) {
    usage();
}
$options = memberDataOptions(array_slice($argv, 2), ['name', 'email', 'uuid', 'field', 'value'], ['confirm']);
$searches = array_intersect_key($options, array_flip(['name', 'email', 'uuid']));
if (count($searches) !== 1 || trim((string) reset($searches)) === '') {
    fwrite(STDERR, "Give exactly one of --name, --email or --uuid.\n");
    usage();
}

$db = hwfcMemberDb();
$records = memberDataFind($db, $options);
if (!$records) {
    fwrite(STDERR, "No membership record matches.\n");
    exit(1);
}
if (count($records) > 1) {
    fwrite(STDERR, count($records) . " records match, so nothing has been done. Re-run with the --uuid of the one you mean:\n");
    foreach ($records as $match) {
        fwrite(STDERR, '  ' . memberDataLabel($match) . ' --uuid=' . $match['application_uuid'] . "\n");
    }
    exit(1);
}
$record = $records[0];
$uuid = $record['application_uuid'];
$label = memberDataLabel($record);
$confirmed = isset($options['confirm']);

if ($command === 'export') {
    $audit = $db->prepare('SELECT event_type, event_at, details FROM membership_audit WHERE application_uuid = :uuid ORDER BY event_at, id');
    $audit->execute([':uuid' => $uuid]);
    $record['audit'] = $audit->fetchAll();
    echo json_encode(['exported_at' => gmdate('c'), 'records' => [$record]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}

if ($command === 'correct') {
    $field = (string) ($options['field'] ?? '');
    if (!isset($options['value']) || $field === '') {
        usage();
    }
    if (!in_array($field, MEMBER_DATA_CORRECTABLE_FIELDS, true)) {
        fwrite(STDERR, "Field is not permitted for correction through this tool.\n");
        exit(2);
    }
    if (!$confirmed) {
        echo "Dry run: would correct {$field} for {$label}. Re-run with --confirm to save it.\n";
        exit(0);
    }
    $db->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $db->prepare("UPDATE membership_applications SET {$field} = :value, updated_at = :updated WHERE application_uuid = :uuid");
        $stmt->execute([':value' => $options['value'], ':updated' => gmdate('c'), ':uuid' => $uuid]);
        hwfcAudit($db, $uuid, 'data_corrected', ['field' => $field]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    echo "Corrected {$field} for {$label}.\n";
    exit(0);
}

// delete
if (!$confirmed) {
    echo "Dry run: would delete the personal data of {$label}. Export it and check the retention need, then re-run with --confirm.\n";
    exit(0);
}
$db->exec('BEGIN IMMEDIATE');
try {
    $stmt = $db->prepare('DELETE FROM membership_applications WHERE application_uuid = :uuid');
    $stmt->execute([':uuid' => $uuid]);
    hwfcAudit($db, $uuid, 'personal_data_deleted', ['reason' => 'GDPR/process deletion via CLI']);
    $db->exec('COMMIT');
} catch (Throwable $e) {
    $db->exec('ROLLBACK');
    throw $e;
}
echo "Deleted the personal data of {$label}. Non-personal History events remain.\n";
