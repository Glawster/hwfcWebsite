<?php

declare(strict_types=1);

/*
 * Seed six synthetic members into a staging, test or development member database.
 *
 *   HWFC_MEMBER_DB=... php scripts/seedTestData.php [-y|--confirm]           replace the test members
 *   HWFC_MEMBER_DB=... php scripts/seedTestData.php --reset [-y|--confirm]   remove them only
 *
 * Without --confirm it is a dry run: it says what it would do and changes nothing. The
 * database path must contain staging, test or dev (or set HWFC_ALLOW_TEST_DATA=1).
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script may only be run from the command line.\n");
    exit(1);
}

require_once __DIR__ . '/../members/lib/memberDb.php';

$dbPath = (string) (getenv('HWFC_MEMBER_DB') ?: '');
$allowExplicitly = getenv('HWFC_ALLOW_TEST_DATA') === '1';
$isClearlyNonProduction = $dbPath !== '' && preg_match('/(?:staging|test|dev)/i', $dbPath) === 1;

if (!$isClearlyNonProduction && !$allowExplicitly) {
    fwrite(STDERR, "Refusing to seed this database. HWFC_MEMBER_DB must contain staging, test or dev.\n");
    fwrite(STDERR, "For an intentional local database, set HWFC_ALLOW_TEST_DATA=1.\n");
    exit(1);
}

$options = array_slice($argv, 1);
$confirm = (bool) array_intersect(['--confirm', '-y'], $options);
$resetOnly = in_array('--reset', $options, true);
if (array_diff($options, ['--confirm', '-y', '--reset'])) {
    fwrite(STDERR, "Usage: php scripts/seedTestData.php [--reset] [-y|--confirm]\nWithout --confirm nothing is changed.\n");
    exit(1);
}
$testUuids = [
    '10000000000000000000000000000001',
    '10000000000000000000000000000002',
    '10000000000000000000000000000003',
    '10000000000000000000000000000004',
    '10000000000000000000000000000005',
    '10000000000000000000000000000006',
];

$db = hwfcMemberDb();
if (!$confirm) {
    $existing = (int) $db->query('SELECT COUNT(*) FROM membership_applications WHERE application_uuid IN (' . implode(',', array_map([$db, 'quote'], $testUuids)) . ')')->fetchColumn();
    echo "Dry run for {$dbPath}: would remove {$existing} existing test member(s)" . ($resetOnly ? '' : ' and seed 6 test members') . ".\n";
    echo "Nothing was changed. Run again with --confirm (-y) to do it.\n";
    exit(0);
}
$db->beginTransaction();

try {
    $placeholders = implode(',', array_fill(0, count($testUuids), '?'));

    $deleteAudit = $db->prepare("DELETE FROM membership_audit WHERE application_uuid IN ($placeholders)");
    $deleteAudit->execute($testUuids);

    $deleteMembers = $db->prepare("DELETE FROM membership_applications WHERE application_uuid IN ($placeholders)");
    $deleteMembers->execute($testUuids);

    if ($resetOnly) {
        $db->commit();
        echo "HWFC test data removed from {$dbPath}.\n";
        exit(0);
    }

    $members = [
        [
            'uuid' => $testUuids[0],
            'membershipId' => null,
            'firstName' => 'Peter',
            'lastName' => 'Pending',
            'preferredName' => 'Pete',
            'email' => 'peter.pending@example.invalid',
            'status' => 'Pending',
            'startDate' => null,
            'expiryDate' => null,
        ],
        [
            'uuid' => $testUuids[1],
            'membershipId' => 'HWFC-000901',
            'firstName' => 'Alice',
            'lastName' => 'Active',
            'preferredName' => null,
            'email' => 'alice.active@example.invalid',
            'status' => 'Active',
            'startDate' => '2026-10-01',
            'expiryDate' => '2027-09-30',
        ],
        [
            'uuid' => $testUuids[2],
            'membershipId' => 'HWFC-000902',
            'firstName' => 'Michael',
            'lastName' => 'Member',
            'preferredName' => 'Mike',
            'email' => 'michael.member@example.invalid',
            'status' => 'Active',
            'startDate' => '2026-08-15',
            'expiryDate' => '2027-08-14',
        ],
        [
            'uuid' => $testUuids[3],
            'membershipId' => 'HWFC-000903',
            'firstName' => 'Olivia',
            'lastName' => 'Expired',
            'preferredName' => null,
            'email' => 'olivia.expired@example.invalid',
            'status' => 'Active',
            'startDate' => '2025-11-01',
            'expiryDate' => '2026-10-31',
        ],
        [
            'uuid' => $testUuids[4],
            'membershipId' => null,
            'firstName' => 'Rachel',
            'lastName' => 'Rejected',
            'preferredName' => null,
            'email' => 'rachel.rejected@example.invalid',
            'status' => 'Rejected',
            'startDate' => null,
            'expiryDate' => null,
        ],
        [
            'uuid' => $testUuids[5],
            'membershipId' => 'HWFC-000904',
            'firstName' => 'Larry',
            'lastName' => 'Lapsed',
            'preferredName' => null,
            'email' => 'larry.lapsed@example.invalid',
            'status' => 'Lapsed',
            'startDate' => '2025-09-01',
            'expiryDate' => '2026-08-31',
        ],
    ];

    $insertMember = $db->prepare(<<<'SQL'
        INSERT INTO membership_applications (
            application_uuid, membership_id, first_name, last_name, preferred_name,
            date_of_birth, address, postcode, email, phone, preferred_contact,
            emergency_name, emergency_relationship, emergency_phone,
            second_emergency_name, second_emergency_relationship, second_emergency_phone,
            health_relevant, health_details, photo_consent, privacy_version, admin_notes,
            member_since_date, membership_start_date, membership_expiry_date,
            submitted_at, updated_at, status
        ) VALUES (
            :uuid, :membershipId, :firstName, :lastName, :preferredName,
            '1960-01-01', '1 Test Street\nLisburn', 'BT28 1AA', :email, '07000 000000', 'email',
            'Test Emergency Contact', 'Friend', '07000 000001',
            NULL, NULL, NULL,
            0, NULL, 1, '2026-10-27', 'TEST DATA - safe to delete',
            :startDate, :startDate, :expiryDate,
            :submittedAt, :updatedAt, :status
        )
        SQL);

    foreach ($members as $index => $member) {
        $submittedAt = sprintf('2026-10-%02dT12:00:00Z', 10 + $index);
        $insertMember->execute([
            ':uuid' => $member['uuid'],
            ':membershipId' => $member['membershipId'],
            ':firstName' => $member['firstName'],
            ':lastName' => $member['lastName'],
            ':preferredName' => $member['preferredName'],
            ':email' => $member['email'],
            ':startDate' => $member['startDate'],
            ':expiryDate' => $member['expiryDate'],
            ':submittedAt' => $submittedAt,
            ':updatedAt' => $submittedAt,
            ':status' => $member['status'],
        ]);
        hwfcAudit($db, $member['uuid'], 'test_data_seeded', ['actor' => 'seedTestData']);
    }

    $db->commit();
    echo "HWFC test data seeded into {$dbPath}.\n";
    echo "Members: 6 (Pending, two Active, Active with a passed expiry date (lapses when an admin page opens), Rejected, Lapsed).\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}
