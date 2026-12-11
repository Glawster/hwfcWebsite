<?php
declare(strict_types=1);
require_once __DIR__ . '/../members/lib/memberAuth.php';
memberAuthSessionStart();
$activeNav = 'myMembership';
$notice = false;
try {
    $db = hwfcMemberDb();
    if (memberAuthCurrent($db) !== null) {
        header('Location: /my-membership/account.php', true, 303);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        memberAuthCsrfCheck($_POST);
        $email = is_string($_POST['email'] ?? null) ? substr($_POST['email'], 0, 254) : '';
        try {
            memberAuthRequest($db, $email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        } catch (Throwable $e) {
            error_log('Member sign-in delivery failed.');
        }
        $_SESSION['requestSent'] = true;
        header('Location: /my-membership/', true, 303);
        exit;
    }
    $notice = !empty($_SESSION['requestSent']);
    unset($_SESSION['requestSent']);
} catch (Throwable $e) {
    http_response_code(503);
    exit('My Membership is temporarily unavailable.');
}
?>
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Membership | HWFC</title><link rel="stylesheet" href="/styles.css"></head>
<body>
<?php require __DIR__ . '/../includes/site-header.php'; ?>
<main id="mainContent">
    <section class="pageHero"><div class="shell"><h1>My Membership</h1><p class="heroLead">Sign in securely using your registered email address.</p></div></section>
    <section class="section"><div class="shell">
        <?php if ($notice): ?>
            <p role="status">If your email address is eligible, we will send you a sign-in link. Check your inbox and junk folder. If you cannot sign in, contact the membership secretary.</p>
        <?php else: ?>
            <form method="post" action="/my-membership/">
                <input type="hidden" name="csrf" value="<?= memberAuthEscape($_SESSION['csrf']) ?>">
                <div class="field"><label for="email">Registered Email Address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" required></div>
                <button class="button buttonPrimary" type="submit">Send Sign-In Link</button>
            </form>
        <?php endif; ?>
        <p><a href="/privacy/">Privacy Policy</a> · <a href="/contact/">Contact Us</a></p>
    </div></section>
</main>
<?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body></html>
