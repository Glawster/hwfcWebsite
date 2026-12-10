<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';

hwfcAdminSessionStart();

$next = hwfcAdminSafeNext((string) ($_POST['next'] ?? $_GET['next'] ?? '/admin/'));
$error = null;
$notice = null;
if (!empty($_SESSION['admin_timed_out'])) {
    $notice = 'You were signed out after 30 minutes without activity. Please sign in again.';
    unset($_SESSION['admin_timed_out']);
}
if (!empty($_SESSION['admin_signed_out'])) {
    $notice = 'You have signed out.';
    unset($_SESSION['admin_signed_out']);
}

try {
    if (hwfcAdminDevelopmentBypass() || hwfcAdmin() !== null) {
        header('Location: ' . $next);
        exit;
    }
} catch (Throwable $e) {
    error_log('Admin login check failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Administration is temporarily unavailable.');
}

$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = is_string($_POST['username'] ?? null) ? substr(trim($_POST['username']), 0, 100) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!hash_equals((string) $_SESSION['admin_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your sign-in form expired. Please try again.';
    } elseif (time() < (int) ($_SESSION['login_wait'] ?? 0)) {
        $error = 'Please wait a few seconds before trying again.';
    } else {
        $expired = false;
        try {
            $adminId = hwfcAdminAuthenticate($username, $password);
        } catch (HwfcAdminTemporaryPasswordExpired $e) {
            $adminId = null;
            $expired = true;
        } catch (Throwable $e) {
            error_log('Admin login failed: ' . $e->getMessage());
            http_response_code(503);
            exit('Administration is temporarily unavailable.');
        }
        if ($adminId !== null) {
            session_regenerate_id(true);
            $_SESSION = ['admin_id' => $adminId, 'last_seen' => time(), 'admin_csrf' => bin2hex(random_bytes(24))];
            header('Location: ' . $next);
            exit;
        }
        $_SESSION['login_wait'] = time() + 3;
        $error = $expired
            ? 'Your temporary password has expired. Please ask the website administrator to send you a new one.'
            : 'Invalid username or password.';
        http_response_code(401);
    }
}

$esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In | HWFC Administration</title>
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
            <h1>Sign In</h1>
            <?php if ($notice): ?><div class="adminSuccess" role="status"><?= $esc($notice) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="adminError" role="alert"><?= $esc($error) ?></div><?php endif; ?>
            <form method="post" action="/admin/login.php" class="adminDetailPanel adminLoginForm">
                <input type="hidden" name="csrf" value="<?= $esc((string) $_SESSION['admin_csrf']) ?>">
                <input type="hidden" name="next" value="<?= $esc($next) ?>">
                <label for="username">Username</label>
                <input id="username" name="username" autocomplete="username" maxlength="100" value="<?= $esc($username) ?>" required autofocus>
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" maxlength="1000" required>
                <button class="button buttonPrimary" type="submit">Sign In</button>
            </form>
            <p class="adminHelp">Administrator accounts are set up by the website administrator. If you have forgotten your password, ask them to reset it.</p>
        </div>
    </main>
</body>
</html>
