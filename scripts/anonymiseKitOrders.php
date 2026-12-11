<?php

declare(strict_types=1);

/*
 * Copy kit orders into a staging or test order directory with personal data replaced.
 *
 *   php scripts/anonymiseKitOrders.php [-y|--confirm] <sourceOrderDir> <destinationOrderDir>
 *
 * Without --confirm it is a dry run: it lists the copies it would write and writes nothing.
 *
 * Each copy is rebuilt from an allowlist of non-personal fields (items, sizes, prices,
 * batch, dates, status), so fields added to orders later are dropped rather than copied.
 * Replaced or removed:
 *   - name, email, telephone, account holder and member notes (dummy values);
 *   - delivery address (dummy address with the same fields);
 *   - initials on items (XX);
 *   - the reference, which contains the surname (date and sequence kept, surname becomes TESTn);
 *   - stored email copies and status-history notes.
 * Both email states are marked sent so a notification retry cron never emails from the copies.
 *
 * The destination must already exist and its path must contain staging, test or dev
 * (set HWFC_ALLOW_TEST_DATA=1 to override). Existing files are never overwritten.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script may only be run from the command line.\n");
    exit(1);
}

require_once __DIR__ . '/../kit/lib/kitOrder.php';

$args = array_slice($argv, 1);
$dryRun = !array_intersect(['--confirm', '-y'], $args);
$paths = array_values(array_filter($args, fn ($arg) => !in_array($arg, ['--confirm', '-y'], true)));
if (count($paths) !== 2 || array_filter($paths, fn ($arg) => str_starts_with($arg, '-'))) {
    fwrite(STDERR, "Usage: php scripts/anonymiseKitOrders.php [-y|--confirm] <sourceOrderDir> <destinationOrderDir>\n");
    fwrite(STDERR, "Without --confirm it only lists the copies it would write.\n");
    exit(1);
}

$source = realpath($paths[0]);
$destination = realpath($paths[1]);
if (!$source || !is_dir($source)) {
    fwrite(STDERR, "Source order directory not found.\n");
    exit(1);
}
if (!$destination || !is_dir($destination) || !is_writable($destination)) {
    fwrite(STDERR, "Destination order directory must already exist and be writable.\n");
    exit(1);
}
if ($source === $destination) {
    fwrite(STDERR, "Refusing to write anonymised copies into the source directory.\n");
    exit(1);
}
if (!preg_match('/(?:staging|test|dev)/i', $destination) && getenv('HWFC_ALLOW_TEST_DATA') !== '1') {
    fwrite(STDERR, "Refusing to write to this directory. Its path must contain staging, test or dev.\n");
    fwrite(STDERR, "For an intentional non-production directory, set HWFC_ALLOW_TEST_DATA=1.\n");
    exit(1);
}

$orders = [];
foreach (glob($source . '/*.json') ?: [] as $path) {
    $reference = basename($path, '.json');
    if (!kitValidReference($reference)) {
        continue;
    }
    try {
        $orders[] = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        fwrite(STDERR, "Skipped an unreadable order file.\n");
    }
}
usort($orders, fn ($a, $b) => [$a['submittedAt'] ?? '', $a['reference']] <=> [$b['submittedAt'] ?? '', $b['reference']]);
if (count($orders) > 999) {
    fwrite(STDERR, "Too many orders to number uniquely (maximum 999).\n");
    exit(1);
}

$dummyAddress = ['recipient' => 'Test Recipient', 'address1' => '1 Test Street', 'address2' => '', 'city' => 'Test Town', 'county' => '', 'postcode' => 'TE1 1ST'];
$written = 0;
$skipped = 0;
foreach ($orders as $index => $order) {
    $number = $index + 1;
    [$date, , $sequence] = explode('-', (string) $order['reference']);
    $reference = sprintf('%s-TEST%d-%s', $date, $number, $sequence);

    $lines = [];
    foreach ($order['lines'] ?? [] as $line) {
        $lines[] = array_intersect_key($line, array_flip(['product', 'name', 'size', 'quantity', 'unitPence', 'initialsPence', 'freeUnits', 'totalPence']))
            + ['initials' => ($line['initials'] ?? '') !== '' ? 'XX' : ''];
    }

    $history = [];
    foreach ($order['statusHistory'] ?? [] as $entry) {
        $history[] = [
            'status' => (string) ($entry['status'] ?? ''),
            'from' => (string) ($entry['from'] ?? ''),
            'date' => (string) ($entry['date'] ?? ''),
            'recordedAt' => (string) ($entry['recordedAt'] ?? ''),
            'note' => ($entry['note'] ?? '') !== '' ? 'Note removed in anonymised copy.' : '',
            'actor' => ($entry['actor'] ?? '') === 'website' ? 'website' : 'administrator',
        ];
    }

    $copy = [
        'member' => [
            'name' => 'Test Member ' . $number,
            'email' => 'test' . $number . '@example.invalid',
            'phone' => sprintf('07700 900%03d', $number),
            'accountHolder' => ($order['member']['accountHolder'] ?? '') !== '' ? 'Test Account Holder' : '',
            'notes' => ($order['member']['notes'] ?? '') !== '' ? 'Member notes removed in anonymised copy.' : '',
        ],
        'lines' => $lines,
        'claimFree' => (bool) ($order['claimFree'] ?? false),
        'fulfilment' => (string) ($order['fulfilment'] ?? 'collection'),
        'address' => array_intersect_key($dummyAddress, $order['address'] ?? []),
        'deliveryPence' => (int) ($order['deliveryPence'] ?? 0),
        'totalPence' => (int) ($order['totalPence'] ?? 0),
        'reference' => $reference,
        'batchId' => (string) ($order['batchId'] ?? 'continuous'),
        'batchName' => (string) ($order['batchName'] ?? 'Continuous Ordering'),
        'submittedAt' => (string) $order['submittedAt'],
        'status' => (string) ($order['status'] ?? 'Payment Pending'),
        'managerMail' => 'sent',
        'memberMail' => 'sent',
        'managerAttempts' => max(1, (int) ($order['managerAttempts'] ?? 1)),
    ];
    if (isset($order['lastAttemptAt'])) {
        $copy['lastAttemptAt'] = (string) $order['lastAttemptAt'];
    }
    if ($history) {
        $copy['statusHistory'] = $history;
    }

    $target = $destination . '/' . $reference . '.json';
    if (file_exists($target)) {
        echo $reference . ": already exists, skipped\n";
        $skipped++;
        continue;
    }
    if ($dryRun) {
        echo $reference . ': would write (' . $copy['status'] . ")\n";
        continue;
    }
    try {
        kitStoreOrder($copy, ['storageDir' => $destination]);
    } catch (Throwable $e) {
        fwrite(STDERR, $reference . ": could not be written\n");
        exit(1);
    }
    echo $reference . ': written (' . $copy['status'] . ")\n";
    $written++;
}

echo ($dryRun ? 'Dry run: ' . (count($orders) - $skipped) . ' would be written' : $written . ' written') . ', ' . $skipped . " skipped.\n";
if ($dryRun) {
    echo "Nothing was written. Run again with --confirm (-y) to write the copies.\n";
}
