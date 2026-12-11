<?php
declare(strict_types=1);
require_once __DIR__ . '/../members/lib/memberAuth.php';
memberAuthSessionStart();
$activeNav = 'myMembership';
$error = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    memberAuthCsrfCheck($_POST);
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    try {
        $identity = memberAuthConsume(hwfcMemberDb(), $token);
        if ($identity !== null) {
            memberAuthSignIn($identity);
            header('Location: /my-membership/account.php', true, 303);
            exit;
        }
    } catch (Throwable $e) {
        error_log('Member sign-in confirmation failed.');
    }
    $error = true;
}
?>
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Confirm Sign-In | HWFC</title><link rel="stylesheet" href="/styles.css"><script src="/my-membership/confirm.js" defer></script></head>
<body>
<?php require __DIR__ . '/../includes/site-header.php'; ?>
<main id="mainContent"><section class="section"><div class="shell">
<h1>Confirm Sign-In</h1>
<?php if ($error): ?>
<p role="alert">This link is invalid, expired or already used.</p>
<?php else: ?>
<p>Select Confirm Sign-In to open My Membership.</p>
<form method="post" action="/my-membership/confirm.php">
<input type="hidden" name="csrf" value="<?= memberAuthEscape($_SESSION['csrf']) ?>">
<input type="hidden" id="token" name="token" value="">
<button id="confirmButton" class="button buttonPrimary" type="submit" disabled>Confirm Sign-In</button>
</form>
<noscript><p>JavaScript is required to securely confirm this link.</p></noscript>
<?php endif; ?>
<p><a href="/my-membership/">Request a New Link</a></p>
</div></section></main>
<?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body></html>
