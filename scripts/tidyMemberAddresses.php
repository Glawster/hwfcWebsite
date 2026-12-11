<?php

declare(strict_types=1);

/*
 * Tidy the address and postcode of every member record already in the member database.
 *
 *   php scripts/tidyMemberAddresses.php             dry run: list the changes; change nothing
 *   php scripts/tidyMemberAddresses.php --confirm   back up the database, then make them (-y for short)
 *
 * Run once on each site with that site's HWFC_MEMBER_DB, e.g.
 *   HWFC_MEMBER_DB="$DB" php scripts/tidyMemberAddresses.php
 *
 * UK postcodes are put in standard form (BT275EU becomes BT27 5EU). Addresses typed on
 * several lines have their lines joined with commas, spacing is tidied and a postcode
 * repeated at the end of the address is removed. A one-line address such as
 * "7, The Close Lisburn" cannot be split reliably, so its wording is left as it is.
 * Postcodes that are not UK postcodes are listed and left alone. Each changed record gets
 * a History entry naming the fields changed (not the values). Running it again changes
 * nothing once everything is tidy.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../members/lib/memberDb.php';

## addresses

/** Returns [uuid => ['label', 'address' => [from, to]?, 'postcode' => [from, to]?]] for records that would change. */
function addressChangesFind(PDO $db): array
{
    $changes = [];
    $rows = $db->query('SELECT application_uuid, membership_id, first_name, last_name, address, postcode
        FROM membership_applications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $address = (string) $row['address'];
        $postcode = (string) $row['postcode'];
        $change = [];
        $tidyPostcode = $postcode === '' ? '' : hwfcMemberPostcodeTidy($postcode);
        if ($tidyPostcode !== $postcode) {
            $change['postcode'] = [$postcode, $tidyPostcode];
        }
        $tidyAddress = hwfcMemberAddressTidy($address, $tidyPostcode);
        if ($tidyAddress !== '' && $tidyAddress !== $address) {
            $change['address'] = [$address, $tidyAddress];
        }
        if ($postcode !== '' && hwfcMemberPostcodeFormat($postcode) === null) {
            $change['notUk'] = true;
        }
        if ($change) {
            $change['label'] = ($row['membership_id'] ?: 'application ' . strtoupper(substr((string) $row['application_uuid'], 0, 10)))
                . ' ' . trim($row['first_name'] . ' ' . $row['last_name']);
            $changes[$row['application_uuid']] = $change;
        }
    }
    return $changes;
}

function addressFail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$args = array_slice($argv, 1);
if (count($args) > 1 || ($args && !in_array($args[0], ['--confirm', '-y'], true))) {
    addressFail("Usage: php scripts/tidyMemberAddresses.php [-y|--confirm]\nWithout --confirm it only lists the changes.");
}
$dryRun = !$args;

try {
    $path = hwfcMemberDatabasePath();
    if (!is_file($path)) {
        addressFail("No member database at {$path}. Check HWFC_MEMBER_DB.");
    }
    $db = hwfcMemberDb();
} catch (Throwable $e) {
    addressFail('The member database could not be opened. Check HWFC_MEMBER_DB.');
}

echo "Member database: {$path}\n";
$changes = addressChangesFind($db);
$toUpdate = array_filter($changes, static fn (array $c): bool => isset($c['address']) || isset($c['postcode']));
foreach ($changes as $change) {
    echo $change['label'] . ":\n";
    foreach (['postcode' => 'Postcode', 'address' => 'Home address'] as $key => $label) {
        if (isset($change[$key])) {
            echo "  {$label}: " . str_replace(["\r\n", "\n", "\r"], ' / ', $change[$key][0]) . "  ->  {$change[$key][1]}\n";
        }
    }
    if (isset($change['notUk'])) {
        echo "  Postcode is not a UK postcode; left as typed. Check it on the member record.\n";
    }
}
if (!$toUpdate) {
    echo "Nothing to tidy.\n";
    exit(0);
}
if ($dryRun) {
    echo 'Dry run: ' . count($toUpdate) . " record(s) would change. Run again with --confirm (-y) to back up the database and make the changes.\n";
    exit(0);
}

$backup = dirname($path) . '/membersBackupBeforeAddressTidy-' . gmdate('Ymd-His') . '.sqlite';
try {
    $db->exec('VACUUM INTO ' . $db->quote($backup));
    @chmod($backup, 0o600);
} catch (Throwable $e) {
    addressFail('The backup could not be written (' . $e->getMessage() . '). Nothing was changed.');
}
echo "Backup written: {$backup}\n";

$actor = 'command line (' . (get_current_user() ?: 'unknown') . ')';
$db->beginTransaction();
try {
    $update = $db->prepare('UPDATE membership_applications SET address = :address, postcode = :postcode, updated_at = :updatedAt
        WHERE application_uuid = :uuid');
    $current = $db->prepare('SELECT address, postcode FROM membership_applications WHERE application_uuid = :uuid');
    foreach ($toUpdate as $uuid => $change) {
        $current->execute([':uuid' => $uuid]);
        $row = $current->fetch(PDO::FETCH_ASSOC);
        $update->execute([
            ':address' => $change['address'][1] ?? $row['address'],
            ':postcode' => $change['postcode'][1] ?? $row['postcode'],
            ':updatedAt' => gmdate('c'),
            ':uuid' => $uuid,
        ]);
        // Field names only: the audit trail does not copy personal data.
        hwfcAudit($db, $uuid, 'member_address_tidied', [
            'changedFields' => array_values(array_filter([
                isset($change['address']) ? 'Home address' : null,
                isset($change['postcode']) ? 'Postcode' : null,
            ])),
            'actor' => $actor,
        ]);
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    addressFail('Tidying failed and was undone (' . $e->getMessage() . '). The database is unchanged.');
}

echo 'Done. ' . count($toUpdate) . " record(s) tidied. Delete the backup once you have checked the members.\n";
exit(0);
