<?php
declare(strict_types=1);
require_once __DIR__ . '/../members/lib/memberAuth.php';
memberAuthSessionStart();
try {
    memberAuthRequire(hwfcMemberDb());
} catch (Throwable $e) {
    http_response_code(503);
    exit('My Membership is temporarily unavailable.');
}
$activeNav = 'myMembership';
?>
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Membership | HWFC</title><link rel="stylesheet" href="/styles.css"></head>
<body>
<?php require __DIR__ . '/../includes/site-header.php'; ?>
<main id="mainContent"><section class="section"><div class="shell">
<h1>My Membership</h1><p role="status">You are securely signed in.</p>
<p>Membership details will be available in a subsequent update.</p>
<form method="post" action="/my-membership/logout.php">
<input type="hidden" name="csrf" value="<?= memberAuthEscape($_SESSION['csrf']) ?>">
<button class="button buttonPrimary" type="submit">Sign Out</button>
</form></div></section></main>
<?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body></html>
