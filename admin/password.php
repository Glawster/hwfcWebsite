<?php

declare(strict_types=1);

/*
 * REQ-003: an administrator sets their own password. Required after signing in with an
 * emailed or generated temporary password (hwfcRequireAdmin sends them here); otherwise
 * available from the header as Change Password.
 */

require_once __DIR__ . '/lib/adminAuth.php';

hwfcRequireAdmin();

$esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$admin = hwfcAdmin();
$required = $admin !== null && !empty($admin['mustChangePassword']);
$error = null;
$done = !empty($_SESSION['admin_password_changed']);
unset($_SESSION['admin_password_changed']);

if ($admin !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $field = fn (string $name) => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    if (!hash_equals((string) $_SESSION['admin_csrf'], $field('csrf'))) {
        $error = 'Your form expired. Please try again.';
    } else {
        try {
            hwfcAdminChangeOwnPassword(hwfcMemberDb(), (int) $admin['id'], $field('current'), $field('password'), $field('repeat'));
            session_regenerate_id(true);
            $_SESSION['admin_password_changed'] = true;
            header('Location: ' . ($required ? '/admin/?password=changed' : HWFC_ADMIN_PASSWORD_PAGE));
            exit;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
            http_response_code(422);
        } catch (Throwable $e) {
            error_log('Admin password change failed: ' . $e->getMessage());
            http_response_code(503);
            exit('Administration is temporarily unavailable.');
        }
    }
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $required ? 'Choose Your Password' : 'Change Password' ?> | HWFC Administration</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
    <link rel="icon" type="image/png" href="/assets/hwfc-logo.png">
    <link rel="stylesheet" href="/styles.css">
    <link rel="stylesheet" href="/admin/admin.css">
</head>
<body>
    <header class="adminHeader">
        <div class="adminShell adminHeaderInner">
            <p class="adminBrand"><strong>HWFC Administration</strong> <a class="adminSiteLink" href="/">← Club Website</a></p><?= hwfcAdminHeaderStatus() ?>
        </div>
    </header>
    <main class="adminMain">
        <div class="adminShell adminLogin">
            <?php if (!$required): ?><p><a class="textLink" href="/admin/">← Back To Administration</a></p><?php endif; ?>
            <h1><?= $required ? 'Choose Your Password' : 'Change Password' ?></h1>
            <?php if ($admin === null): ?>
            <div class="adminNotice">Passwords cannot be changed in local development mode. Sign in with an administrator account instead.</div>
            <?php else: ?>
            <?php if ($done): ?><div class="adminSuccess" role="status">Your password has been changed.</div><?php endif; ?>
            <?php if ($required): ?><div class="adminNotice">You signed in with a temporary password. Choose your own password to continue.</div><?php endif; ?>
            <?php if ($error): ?><div class="adminError" role="alert"><?= $esc($error) ?></div><?php endif; ?>
            <form method="post" action="<?= HWFC_ADMIN_PASSWORD_PAGE ?>" class="adminDetailPanel adminLoginForm">
                <input type="hidden" name="csrf" value="<?= $esc((string) $_SESSION['admin_csrf']) ?>">
                <input type="text" name="username" value="<?= $esc((string) $admin['username']) ?>" autocomplete="username" hidden>
                <label for="current"><?= $required ? 'Temporary Password' : 'Current Password' ?></label>
                <input id="current" name="current" type="password" autocomplete="current-password" maxlength="1000" required autofocus>
                <label for="password">New Password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="14" maxlength="200" required>
                <label for="repeat">Repeat New Password</label>
                <input id="repeat" name="repeat" type="password" autocomplete="new-password" minlength="14" maxlength="200" required>
                <button class="button buttonPrimary" type="submit">Save Password</button>
            </form>
            <p class="adminHelp">Use at least 14 characters. A few unrelated words make a strong password that is easy to remember. Don't reuse a password from another website, and don't include your username.</p>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
