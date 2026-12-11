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
 *       --confirm. A dry run that finds unsent emails exits with status 2 and a warning on
 *       stderr, so a cron job that is missing --confirm is reported rather than silently idle.
 *
 *   php kit/retryNotifications.php --resend-manager [-y|--confirm] REFERENCE [REFERENCE ...]
 *   php kit/retryNotifications.php --resend-manager [-y|--confirm] --open
 *       Send the kit manager email again to the configured address, for named orders or every
 *       order that is not Complete or Cancelled (for example after the address was wrong).
 *       Member emails are never resent by this form. Each resend is recorded on the order's Emails tab.
 *
 *   php kit/retryNotifications.php --resend-member [-y|--confirm] REFERENCE [REFERENCE ...]
 *       Send the member's order confirmation again to the email address on each named order
 *       (with the bank details unless the order is Complete or Cancelled). Orders must be named;
 *       there is no --open form for members. It is refused while the kit manager email is unsent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/lib/kitTracking.php';

$args = array_slice($argv, 1);
$usage = "Usage: php kit/retryNotifications.php [-y|--confirm]\n"
    . "       php kit/retryNotifications.php --resend-manager [-y|--confirm] REFERENCE [REFERENCE ...]\n"
    . "       php kit/retryNotifications.php --resend-manager [-y|--confirm] --open\n"
    . "       php kit/retryNotifications.php --resend-member [-y|--confirm] REFERENCE [REFERENCE ...]\n"
    . "Without --confirm nothing is sent; the command lists what it would send.\n";
$dryRun = !array_intersect(['--confirm', '-y'], $args);
$args = array_values(array_filter($args, fn ($arg) => !in_array($arg, ['--confirm', '-y'], true)));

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
            if (!kitValidReference($reference)) {
                continue;
            }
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
            if ($o['managerMail'] !== 'sent' || $o['memberMail'] !== 'sent') {
                $failed = true;
            }
        }
        if ($dryRun && $pending) {
            echo "Dry run: nothing was sent. Run again with --confirm (-y) to retry them.\n";
            fwrite(STDERR, "{$pending} order(s) have unsent kit emails and nothing was sent. A cron job must run this command with --confirm.\n");
            exit(2);
        }
        if ($dryRun) {
            echo "Nothing to retry.\n";
        }
        exit($failed ? 1 : 0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Kit notification retry failed; check private configuration and storage.\n");
        exit(1);
    }
}

if (!in_array($args[0], ['--resend-manager', '--resend-member'], true)) {
    fwrite(STDERR, $usage);
    exit(1);
}
$toMember = $args[0] === '--resend-member';
$args = array_slice($args, 1);
$open = in_array('--open', $args, true);
$references = array_values(array_diff($args, ['--open']));
$unknownOptions = array_filter($references, fn ($arg) => str_starts_with($arg, '-'));
if ($unknownOptions || ($open === (bool) $references) || ($toMember && $open)) {
    fwrite(STDERR, $usage);
    exit(1);
}

if ($open) {
    $references = array_map(
        fn ($o) => (string) $o['reference'],
        array_filter(kitListOrders($c), fn ($o) => kitStatusIsOpen((string) ($o['status'] ?? '')))
    );
    sort($references);
}

if (!$toMember) {
    echo 'Kit manager address: ' . $c['managerEmail'] . PHP_EOL;
}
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
    $label = $reference . ' (' . ($order['status'] ?? '') . ')' . ($toMember ? ' to ' . ($order['member']['email'] ?? '') : '');
    if ($toMember && ($order['managerMail'] ?? '') !== 'sent') {
        echo $label . ": not resent — the kit manager email has not been sent yet; resend it with --resend-manager first\n";
        $failed = true;
        continue;
    }
    if ($dryRun) {
        echo $label . ": would resend\n";
        continue;
    }
    try {
        $result = $toMember ? kitResendMember($reference, $c, $actor) : kitResendManager($reference, $c, $actor);
        echo $label . ': ' . ($result['sent'] ? 'resent' : 'FAILED — the mail service did not accept it') . PHP_EOL;
        $failed = $failed || !$result['sent'];
    } catch (KitResendRefused $e) {
        echo $label . ': not resent — ' . $e->getMessage() . PHP_EOL;
        $failed = true;
    } catch (Throwable $e) {
        echo $label . ": FAILED — the order could not be updated\n";
        $failed = true;
    }
}
if ($dryRun) {
    echo "Dry run: nothing was sent. Run again with --confirm (-y) to resend.\n";
}
exit($failed ? 1 : 0);
