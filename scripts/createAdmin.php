<?php

declare(strict_types=1);

/*
 * Manage REQ-003 administrator accounts in the member database (HWFC_MEMBER_DB).
 *
 *   php scripts/createAdmin.php USERNAME            create an account (prompts for the password)
 *   php scripts/createAdmin.php --generate USERNAME create an account with a random password, shown once
 *   php scripts/createAdmin.php --reset USERNAME    set a new password (add --generate for a random one)
 *   php scripts/createAdmin.php --disable USERNAME  stop the account signing in (ends its sessions)
 *   php scripts/createAdmin.php --enable USERNAME   allow a disabled account to sign in again
 *   php scripts/createAdmin.php --list              list accounts
 *
 * The password is read with echo off from the terminal, or as one line from standard input
 * when piped. It is never accepted as an argument, so it cannot appear in shell history.
 * A generated password is printed once and only its hash is stored.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../admin/lib/adminAuth.php';

function adminCliFail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function adminCliPassword(): string
{
    $state = trim((string) shell_exec('stty -g 2>/dev/null'));
    if ($state !== '') {
        fwrite(STDERR, 'Enter a strong password (at least 14 characters; input hidden): ');
        try {
            shell_exec('stty -echo');
            $password = rtrim((string) fgets(STDIN), "\r\n");
            fwrite(STDERR, "\nRepeat the password: ");
            $repeat = rtrim((string) fgets(STDIN), "\r\n");
        } finally {
            shell_exec('stty ' . escapeshellarg($state));
            fwrite(STDERR, "\n");
        }
        if (!hash_equals($password, $repeat)) {
            adminCliFail('The passwords did not match.');
        }
    } else {
        $password = rtrim((string) fgets(STDIN), "\r\n");
    }
    try {
        hwfcAdminValidatePassword($password);
    } catch (InvalidArgumentException $e) {
        adminCliFail($e->getMessage());
    }
    return $password;
}

$options = array_values(array_filter(array_slice($argv, 1), fn($arg) => str_starts_with($arg, '--')));
$args = array_values(array_filter(array_slice($argv, 1), fn($arg) => !str_starts_with($arg, '--')));
$generate = in_array('--generate', $options, true);
$actions = array_values(array_diff($options, ['--generate']));
$action = $actions ? substr($actions[0], 2) : 'create';
$usage = "Usage: php scripts/createAdmin.php [--generate] USERNAME\n       php scripts/createAdmin.php --reset [--generate] USERNAME\n       php scripts/createAdmin.php --disable|--enable USERNAME\n       php scripts/createAdmin.php --list";
if (count($actions) > 1 || !in_array($action, ['create', 'reset', 'disable', 'enable', 'list'], true)
    || ($generate && !in_array($action, ['create', 'reset'], true))) {
    adminCliFail($usage);
}

/** Prompt for a password, or generate one to show after the change succeeds. */
function adminCliNewPassword(bool $generate): string
{
    return $generate ? hwfcAdminGeneratePassword() : adminCliPassword();
}

function adminCliShowGenerated(string $username, string $password): void
{
    echo "Password for {$username}: {$password}\n";
    echo "This is shown only once. Give it to them in person or by phone, not by email or text.\n";
}

try {
    $db = hwfcMemberDb();
} catch (Throwable $e) {
    adminCliFail('The member database could not be opened. Check HWFC_MEMBER_DB.');
}

if ($action === 'list') {
    foreach (hwfcAdminListAccounts($db) as $row) {
        printf("%-30s %-9s created %s, last sign-in %s\n", $row['username'], $row['active'] ? 'active' : 'disabled', substr($row['createdAt'], 0, 10), $row['lastLoginAt'] ? substr($row['lastLoginAt'], 0, 16) : 'never');
    }
    exit(0);
}

if (count($args) !== 1) {
    adminCliFail($usage);
}
$username = $args[0];
$actor = 'command line (' . (get_current_user() ?: 'unknown') . ')';

try {
    hwfcAdminValidateUsername($username);
    if ($action === 'create') {
        if (hwfcAdminFindAccount($db, $username) !== null) {
            adminCliFail('That username already exists. Use --reset to change its password.');
        }
        $password = adminCliNewPassword($generate);
        hwfcAdminCreateAccount($db, $username, $password, $actor);
        echo "Administrator created.\n";
        if ($generate) {
            adminCliShowGenerated($username, $password);
        }
    } elseif (hwfcAdminFindAccount($db, $username) === null) {
        adminCliFail('No administrator has that username.');
    } elseif ($action === 'reset') {
        $password = adminCliNewPassword($generate);
        hwfcAdminSetPassword($db, $username, $password, $actor);
        if ($generate) {
            adminCliShowGenerated($username, $password);
        }
        echo "Password changed. Sessions already signed in stay signed in until they sign out or time out; use --disable then --enable to end them now.\n";
    } else {
        hwfcAdminSetActive($db, $username, $action === 'enable', $actor);
        echo $action === 'enable' ? "Administrator enabled.\n" : "Administrator disabled; any signed-in session ends on its next request.\n";
    }
} catch (InvalidArgumentException $e) {
    adminCliFail($e->getMessage());
}
