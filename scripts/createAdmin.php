<?php

declare(strict_types=1);

/*
 * Manage REQ-003 administrator accounts in the member database (HWFC_MEMBER_DB).
 *
 * Every command except --list is a dry run unless --confirm (or -y) is given: it checks the
 * username and email and says what it would do, without asking for or changing a password.
 * The commands below are shown with --confirm.
 *
 *   php scripts/createAdmin.php --confirm --email ADDRESS firstname.lastname
 *       Create an account and email them a temporary password.
 *   php scripts/createAdmin.php --confirm --reset firstname.lastname
 *       Email a new temporary password to the address on record (add --email ADDRESS to change it first).
 *   php scripts/createAdmin.php --confirm --generate firstname.lastname | --reset --generate firstname.lastname
 *       As above, but show the temporary password here instead of emailing it.
 *   php scripts/createAdmin.php --confirm firstname.lastname | --reset firstname.lastname (no email on record)
 *       Type a password yourself (for your own account); it is not temporary.
 *   php scripts/createAdmin.php --confirm --disable firstname.lastname  stop the account signing in (ends its sessions)
 *   php scripts/createAdmin.php --confirm --enable firstname.lastname   allow a disabled account to sign in again
 *   php scripts/createAdmin.php --list              list accounts
 *
 * Temporary passwords must be changed at first sign-in and stop working after
 * HWFC_ADMIN_TEMPORARY_PASSWORD_DAYS days. Emails use HWFC_MAIL_MODE (send in production)
 * and give the sign-in link from HWFC_SITE_URL (default https://hillsboroughwalkingfootball.com).
 * Typed passwords are read with echo off, or as one line from standard input when piped;
 * passwords are never accepted as arguments, so they cannot appear in shell history.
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

$argList = array_slice($argv, 1);
$confirm = (bool) array_intersect(['--confirm', '-y'], $argList);
$argList = array_values(array_filter($argList, fn ($arg) => !in_array($arg, ['--confirm', '-y'], true)));
$email = null;
if (($i = array_search('--email', $argList, true)) !== false) {
    $email = $argList[$i + 1] ?? '';
    array_splice($argList, $i, 2);
}
$options = array_values(array_filter($argList, fn ($arg) => str_starts_with($arg, '--')));
$args = array_values(array_filter($argList, fn ($arg) => !str_starts_with($arg, '--')));
$generate = in_array('--generate', $options, true);
$actions = array_values(array_diff($options, ['--generate']));
$action = $actions ? substr($actions[0], 2) : 'create';
$usage = "Usage: php scripts/createAdmin.php [-y|--confirm] --email ADDRESS firstname.lastname\n"
    . "       php scripts/createAdmin.php [-y|--confirm] --reset [--email ADDRESS] firstname.lastname\n"
    . "       php scripts/createAdmin.php [-y|--confirm] [--reset] --generate firstname.lastname\n"
    . "       php scripts/createAdmin.php [-y|--confirm] [--reset] firstname.lastname   (type a password yourself)\n"
    . "       php scripts/createAdmin.php [-y|--confirm] --disable|--enable firstname.lastname\n"
    . "       php scripts/createAdmin.php --list\n"
    . 'Without --confirm nothing is changed; the command says what it would do.';
if (count($actions) > 1 || !in_array($action, ['create', 'reset', 'disable', 'enable', 'list'], true)
    || (($generate || $email !== null) && !in_array($action, ['create', 'reset'], true))) {
    adminCliFail($usage);
}

/** Reports what a command would do without --confirm, then stops. */
function adminCliDryRun(string $description): never
{
    echo "Dry run: would {$description}.\n";
    echo "Nothing was changed. Run again with --confirm (-y) to do it.\n";
    exit(0);
}

/**
 * Deliver a new temporary password: email it when the account has an address and --generate
 * was not given, otherwise (or if sending fails) show it here once.
 */
function adminCliDeliver(PDO $db, string $username, string $password, bool $reset, bool $show): void
{
    $account = hwfcAdminFindAccount($db, $username);
    $expires = (new DateTimeImmutable((string) $account['temporaryExpiresAt']))->setTimezone(new DateTimeZone('Europe/London'))->format('j M Y H:i');
    if (!$show && !empty($account['email'])) {
        try {
            $result = hwfcAdminSendPasswordEmail($account, $password, $reset);
            echo "Temporary password emailed to {$account['email']} with the sign-in link " . hwfcAdminSiteUrl() . "/admin/login.php\n";
            if ($result === 'logged') {
                echo "Note: HWFC_MAIL_MODE is not 'send', so the email was written to the mail log instead of being sent.\n";
            }
            echo "It must be changed at first sign-in and stops working after {$expires} (UK time).\n";
            return;
        } catch (Throwable $e) {
            fwrite(STDERR, "The email could not be sent ({$e->getMessage()}). The temporary password is shown below instead.\n");
        }
    }
    echo "Temporary password for {$username}: {$password}\n";
    echo "This is shown only once. Give it to them in person or by phone. It must be changed at first sign-in and stops working after {$expires} (UK time).\n";
}

try {
    $db = hwfcMemberDb();
} catch (Throwable $e) {
    adminCliFail('The member database could not be opened. Check HWFC_MEMBER_DB.');
}

if ($action === 'list') {
    foreach (hwfcAdminListAccounts($db) as $row) {
        $state = !$row['active'] ? 'disabled' : ($row['mustChangePassword'] ? (strtotime((string) $row['temporaryExpiresAt']) < time() ? 'expired' : 'temporary') : 'active');
        printf("%-25s %-35s %-9s created %s, last sign-in %s\n", $row['username'], $row['email'] ?: '-', $state, substr($row['createdAt'], 0, 10), $row['lastLoginAt'] ? substr($row['lastLoginAt'], 0, 16) : 'never');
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
    if ($email !== null) {
        hwfcAdminValidateEmail($email);
    }
    if ($action === 'create') {
        if (hwfcAdminFindAccount($db, $username) !== null) {
            adminCliFail('That username already exists. Use --reset to send a new password.');
        }
        if (!hwfcAdminUsernameFollowsConvention($username)) {
            fwrite(STDERR, "Note: club usernames are firstname.lastname in lower case, for example jane.smith. Creating '{$username}' anyway.\n");
        }
        $temporary = $generate || $email !== null;
        if (!$confirm) {
            adminCliDryRun("create administrator {$username}" . ($email !== null ? " with email {$email}" : '') . ', '
                . ($temporary ? ($generate || $email === null ? 'showing a temporary password here' : 'emailing a temporary password') : 'asking you to type their password'));
        }
        $password = $temporary ? hwfcAdminGeneratePassword() : adminCliPassword();
        hwfcAdminCreateAccount($db, $username, $password, $actor, $email, $temporary);
        echo "Administrator created.\n";
        if ($temporary) {
            adminCliDeliver($db, $username, $password, false, $generate);
        }
    } elseif (($account = hwfcAdminFindAccount($db, $username)) === null) {
        adminCliFail('No administrator has that username.');
    } elseif ($action === 'reset') {
        if (!$confirm) {
            $address = $email ?? (string) ($account['email'] ?? '');
            adminCliDryRun("reset the password of {$username}"
                . ($email !== null && strcasecmp($email, (string) ($account['email'] ?? '')) !== 0 ? " after changing their email to {$email}" : '') . ', '
                . ($generate ? 'showing a temporary password here' : ($address !== '' ? "emailing a temporary password to {$address}" : 'asking you to type a new password')));
        }
        if ($email !== null && strcasecmp($email, (string) ($account['email'] ?? '')) !== 0) {
            hwfcAdminSetEmail($db, $username, $email, $actor);
            echo "Email address changed to {$email}.\n";
        }
        $temporary = $generate || ($email ?? $account['email'] ?? '') !== '';
        $password = $temporary ? hwfcAdminGeneratePassword() : adminCliPassword();
        hwfcAdminSetPassword($db, $username, $password, $actor, $temporary);
        if ($temporary) {
            adminCliDeliver($db, $username, $password, true, $generate);
            echo "Anyone already signed in to this account must enter the temporary password and choose a new one before continuing.\n";
        } else {
            echo "Password changed. Sessions already signed in stay signed in until they sign out or time out; use --disable then --enable to end them now.\n";
        }
    } else {
        if (!$confirm) {
            adminCliDryRun("{$action} administrator {$username}");
        }
        hwfcAdminSetActive($db, $username, $action === 'enable', $actor);
        echo $action === 'enable' ? "Administrator enabled.\n" : "Administrator disabled; any signed-in session ends on its next request.\n";
    }
} catch (InvalidArgumentException $e) {
    adminCliFail($e->getMessage());
}
