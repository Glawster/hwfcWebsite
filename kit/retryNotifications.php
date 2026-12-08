<?php
declare(strict_types=1);

/*
 * Kit notification recovery (CLI only).
 *
 * Every form is a dry run unless --confirm (or -y) is given: it lists what it would send and
 * sends nothing.
 *
 *   php kit/retryNotifications.php [-y|--confirm]
 *       Retry kit manager and member emails that have not been sent. A cron job must include
 *       --confirm.
 *
 *   php kit/retryNotifications.php --resend-manager [-y|--confirm] REFERENCE [REFERENCE ...]
 *   php kit/retryNotifications.php --resend-manager [-y|--confirm] --open
 *       Send the kit manager email again to the configured address, for named orders or every
 *       order that is not Complete or Cancelled (for example after the address was wrong).
 *       Member emails are never resent. Each resend is recorded on the order's Emails tab.
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/lib/kitTracking.php';

$args = array_slice($argv, 1);
$usage = "Usage: php kit/retryNotifications.php [-y|--confirm]\n"
    . "       php kit/retryNotifications.php --resend-manager [-y|--confirm] REFERENCE [REFERENCE ...]\n"
    . "       php kit/retryNotifications.php --resend-manager [-y|--confirm] --open\n"
    . "Without --confirm nothing is sent; the command lists what it would send.\n";
$dryRun = !array_intersect(['--confirm', '-y'], $args);
$args = array_values(array_filter($args, fn($arg) => !in_array($arg, ['--confirm', '-y'], true)));

try {
    $c = kitLoadConfig();
} catch (Throwable $e) {
    fwrite(STDERR, "Kit configuration could not be loaded; check HWFC_KIT_CONFIG and private storage.\n");
    exit(1);
}

if (!$args) {
    try {
        $failed = false;
        $pending = 0;
        foreach (glob($c['storageDir'] . '/*.json') as $path) {
            $reference = basename($path, '.json');
            if (!kitValidReference($reference)) continue;
            if ($dryRun) {
                $o = kitLoadOrder($reference, $c);
                if (($o['managerMail'] ?? '') !== 'sent' || ($o['memberMail'] ?? '') !== 'sent') {
                    echo $reference . ': would retry (manager=' . ($o['managerMail'] ?? 'pending') . ', member=' . ($o['memberMail'] ?? 'pending') . ")\n";
                    $pending++;
                }
                continue;
            }
            $o = kitNotify($reference, $c);
            echo $reference . ': manager=' . $o['managerMail'] . ', member=' . $o['memberMail'] . PHP_EOL;
            if ($o['managerMail'] !== 'sent' || $o['memberMail'] !== 'sent') $failed = true;
        }
        if ($dryRun) {
            echo ($pending ? "Dry run: nothing was sent. Run again with --confirm (-y) to retry them.\n" : "Nothing to retry.\n");
        }
        exit($failed ? 1 : 0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Kit notification retry failed; check private configuration and storage.\n");
        exit(1);
    }
}

if ($args[0] !== '--resend-manager') {
    fwrite(STDERR, $usage);
    exit(1);
}
$args = array_slice($args, 1);
$open = in_array('--open', $args, true);
$references = array_values(array_diff($args, ['--open']));
$unknownOptions = array_filter($references, fn($arg) => str_starts_with($arg, '--'));
if ($unknownOptions || ($open === (bool) $references)) {
    fwrite(STDERR, $usage);
    exit(1);
}

if ($open) {
    $references = array_map(fn($o) => (string) $o['reference'],
        array_filter(kitListOrders($c), fn($o) => kitStatusIsOpen((string) ($o['status'] ?? ''))));
    sort($references);
}

echo 'Kit manager address: ' . $c['managerEmail'] . PHP_EOL;
if (!$references) {
    echo "No open orders to resend.\n";
    exit(0);
}

$actor = 'command line (' . (get_current_user() ?: 'unknown') . ')';
$failed = false;
foreach ($references as $reference) {
    try {
        $order = kitLoadOrder($reference, $c);
    } catch (Throwable $e) {
        echo $reference . ": order not found\n";
        $failed = true;
        continue;
    }
    $label = $reference . ' (' . ($order['status'] ?? '') . ')';
    if ($dryRun) {
        echo $label . ": would resend\n";
        continue;
    }
    try {
        $result = kitResendManager($reference, $c, $actor);
        echo $label . ': ' . ($result['sent'] ? 'resent' : 'FAILED — the mail service did not accept it') . PHP_EOL;
        $failed = $failed || !$result['sent'];
    } catch (Throwable $e) {
        echo $label . ": FAILED — the order could not be updated\n";
        $failed = true;
    }
}
if ($dryRun) {
    echo "Dry run: nothing was sent. Run again with --confirm (-y) to resend.\n";
}
exit($failed ? 1 : 0);
