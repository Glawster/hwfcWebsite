<?php

declare(strict_types=1);

/*
 * REQ-010: delete membership payment and session income data from the member database.
 *
 *   php scripts/removeFinancialData.php             dry run: show what would be removed; change nothing
 *   php scripts/removeFinancialData.php --confirm   back up the database, then remove it (-y for short)
 *
 * Run once on each site (staging, then production) with that site's HWFC_MEMBER_DB, e.g.
 *   HWFC_MEMBER_DB="$DB" php scripts/removeFinancialData.php
 *
 * Removes: the membership_payments and session_takings tables; the payment plan, payment
 * status, last payment, paid-through and next-payment-due columns of member records;
 * "membership payment recorded" history entries; and payment fields inside other history
 * entries. Membership start and expiry dates, statuses (including Lapsed) and kit orders are
 * untouched. A complete backup is written beside the database first; it still contains the
 * removed data, so keep or delete it according to the club's retention decision.
 * Running it again when there is nothing left to remove changes nothing.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../members/lib/memberDb.php';

const FINANCIAL_TABLES = ['membership_payments', 'session_takings'];
const FINANCIAL_COLUMNS = ['payment_frequency', 'payment_status', 'last_payment_date', 'paid_through_date', 'next_payment_due_date'];
const FINANCIAL_AUDIT_KEYS = ['paymentFrequency', 'paymentStatus', 'lastPaymentDate', 'paidThroughDate', 'nextPaymentDueDate', 'amountPence', 'paymentType'];
const FINANCIAL_FIELD_LABELS = ['Payment plan', 'Payment status', 'Last payment date', 'Paid through date', 'Next payment due date'];

function financialFail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

/** Remove payment fields from one history entry's details; returns the new JSON, or null if unchanged. */
function financialDetailsScrub(?string $json): ?string
{
    $details = json_decode((string) $json, true);
    if (!is_array($details)) {
        return null;
    }
    $clean = array_diff_key($details, array_flip(FINANCIAL_AUDIT_KEYS));
    if (isset($clean['changedFields']) && is_array($clean['changedFields'])) {
        $clean['changedFields'] = array_values(array_diff($clean['changedFields'], FINANCIAL_FIELD_LABELS));
    }
    return $clean === $details ? null : json_encode($clean, JSON_UNESCAPED_SLASHES);
}

/** What is still present: table row counts, payment columns and history entries to delete or clean. */
function financialInventoryBuild(PDO $db): array
{
    $tables = [];
    foreach (FINANCIAL_TABLES as $table) {
        $exists = $db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = " . $db->quote($table))->fetchColumn();
        if ($exists) {
            $tables[$table] = (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        }
    }
    $present = array_column($db->query('PRAGMA table_info(membership_applications)')->fetchAll(), 'name');
    $columns = array_values(array_intersect(FINANCIAL_COLUMNS, $present));
    $membersWithValues = 0;
    if ($columns) {
        $conditions = [];
        foreach ($columns as $column) {
            $conditions[] = match ($column) {
                'payment_frequency' => "COALESCE(payment_frequency, 'Not Set') <> 'Not Set'",
                'payment_status' => "COALESCE(payment_status, 'Not Recorded') <> 'Not Recorded'",
                default => "COALESCE({$column}, '') <> ''",
            };
        }
        $membersWithValues = (int) $db->query('SELECT COUNT(*) FROM membership_applications WHERE ' . implode(' OR ', $conditions))->fetchColumn();
    }
    // Where columns cannot be dropped, emptied columns are already dealt with.
    $canDrop = version_compare((string) $db->query('SELECT sqlite_version()')->fetchColumn(), '3.35.0', '>=');
    if (!$canDrop && $membersWithValues === 0) {
        $columns = [];
    }
    $paymentEvents = (int) $db->query("SELECT COUNT(*) FROM membership_audit WHERE event_type = 'membership_payment_recorded'")->fetchColumn();
    $toClean = [];
    foreach ($db->query("SELECT id, details FROM membership_audit WHERE event_type <> 'membership_payment_recorded' AND details IS NOT NULL") as $row) {
        $clean = financialDetailsScrub($row['details']);
        if ($clean !== null) {
            $toClean[(int) $row['id']] = $clean;
        }
    }
    return ['tables' => $tables, 'columns' => $columns, 'membersWithValues' => $membersWithValues, 'paymentEvents' => $paymentEvents, 'toClean' => $toClean];
}

function financialInventoryDescribe(array $inv): array
{
    $lines = [];
    foreach ($inv['tables'] as $table => $rows) {
        $lines[] = sprintf('table %s (%d %s)', $table, $rows, $rows === 1 ? 'row' : 'rows');
    }
    if ($inv['columns']) {
        $lines[] = sprintf('member record columns %s (%d members with values)', implode(', ', $inv['columns']), $inv['membersWithValues']);
    }
    if ($inv['paymentEvents']) {
        $lines[] = sprintf('%d "membership payment recorded" history entries', $inv['paymentEvents']);
    }
    if ($inv['toClean']) {
        $lines[] = sprintf('payment fields in %d other history entries', count($inv['toClean']));
    }
    return $lines;
}

$args = array_slice($argv, 1);
if (count($args) > 1 || ($args && !in_array($args[0], ['--confirm', '-y'], true))) {
    financialFail("Usage: php scripts/removeFinancialData.php [-y|--confirm]\nWithout --confirm it only lists what would be removed.");
}
$dryRun = !$args;

try {
    $path = hwfcMemberDatabasePath();
    if (!is_file($path)) {
        financialFail("No member database at {$path}. Check HWFC_MEMBER_DB.");
    }
    $db = hwfcMemberDb();
} catch (Throwable $e) {
    financialFail('The member database could not be opened. Check HWFC_MEMBER_DB.');
}

echo "Member database: {$path}\n";
$inventory = financialInventoryBuild($db);
$found = financialInventoryDescribe($inventory);
if (!$found) {
    echo "Nothing to remove: no financial data is left in this database.\n";
    exit(0);
}
echo ($dryRun ? 'Would remove:' : 'Removing:') . "\n";
foreach ($found as $line) {
    echo "  - {$line}\n";
}
if ($dryRun) {
    echo "Dry run: nothing was changed. Run again with --confirm (-y) to back up the database and remove it.\n";
    exit(0);
}

// 1. Complete backup beside the database; stop if it cannot be made and checked.
$backup = dirname($path) . '/membersBackupBeforeFinancialRemoval-' . gmdate('Ymd-His') . '.sqlite';
try {
    if (file_exists($backup)) {
        throw new RuntimeException('backup file already exists');
    }
    $old = umask(0o077);
    try {
        $db->exec('VACUUM INTO ' . $db->quote($backup));
    } finally {
        umask($old);
    }
    @chmod($backup, 0o600);
    $check = new PDO('sqlite:' . $backup, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($check->query('PRAGMA quick_check')->fetchColumn() !== 'ok'
        || (int) $check->query('SELECT COUNT(*) FROM membership_applications')->fetchColumn() !== (int) $db->query('SELECT COUNT(*) FROM membership_applications')->fetchColumn()) {
        throw new RuntimeException('backup check failed');
    }
    $check = null;
} catch (Throwable $e) {
    financialFail('The backup could not be made (' . $e->getMessage() . '). Nothing was removed.');
}
echo "Backup written: {$backup}\n";

// 2. Remove everything in one transaction.
$sqliteVersion = (string) $db->query('SELECT sqlite_version()')->fetchColumn();
$canDropColumns = version_compare($sqliteVersion, '3.35.0', '>=');
$actor = 'command line (' . (get_current_user() ?: 'unknown') . ')';
try {
    $db->beginTransaction();
    foreach (array_keys($inventory['tables']) as $table) {
        $db->exec("DROP TABLE {$table}");
    }
    foreach ($inventory['columns'] as $column) {
        if ($canDropColumns) {
            $db->exec("ALTER TABLE membership_applications DROP COLUMN {$column}");
        } else {
            // Older SQLite cannot drop columns: empty them instead.
            $db->exec(match ($column) {
                'payment_frequency' => "UPDATE membership_applications SET payment_frequency = 'Not Set'",
                'payment_status' => "UPDATE membership_applications SET payment_status = 'Not Recorded'",
                default => "UPDATE membership_applications SET {$column} = NULL",
            });
        }
    }
    $db->exec("DELETE FROM membership_audit WHERE event_type = 'membership_payment_recorded'");
    $clean = $db->prepare('UPDATE membership_audit SET details = :details WHERE id = :id');
    foreach ($inventory['toClean'] as $id => $details) {
        $clean->execute([':details' => $details, ':id' => $id]);
    }
    hwfcAudit($db, 'financial-data', 'financial_data_removed', [
        'tablesRemoved' => $inventory['tables'],
        'membersWithPaymentValues' => $inventory['membersWithValues'],
        'paymentEntriesDeleted' => $inventory['paymentEvents'],
        'historyEntriesCleaned' => count($inventory['toClean']),
        'columns' => $canDropColumns ? 'dropped' : 'emptied (SQLite ' . $sqliteVersion . ' cannot drop columns)',
        'backup' => basename($backup),
        'actor' => $actor,
    ]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    financialFail('Removal failed and was undone (' . $e->getMessage() . '). The database is unchanged; the backup is ' . $backup);
}

// 3. Compact so removed values do not remain in free space in the file.
try {
    $db->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    $db->exec('VACUUM');
} catch (Throwable $e) {
    fwrite(STDERR, 'Warning: the data was removed but the database could not be compacted (' . $e->getMessage() . "). Run the command again later to retry.\n");
}

echo 'Done. Financial data removed' . ($canDropColumns ? '' : " (payment columns emptied; SQLite {$sqliteVersion} cannot drop them)") . ".\n";
echo "The backup still contains the removed data: keep it somewhere safe or delete it, as the club decides.\n";
exit(0);
