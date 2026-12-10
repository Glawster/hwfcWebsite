<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/lib/conductDeclaration.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$activeNav = 'members';
$_SESSION['conductCsrf'] ??= bin2hex(random_bytes(24));
function conductEsc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
$notice = '';
$error = '';
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
// Keep the token out of the final URL and prevent a refresh from replaying it.
$result = $_SESSION['conductResult'] ?? null;
unset($_SESSION['conductResult']);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && array_key_exists('token', $_GET)) {
    try {
        $_SESSION['conductResult'] = hwfcConductConfirm(hwfcMemberDb(), $token) ? 'accepted' : 'invalid';
    } catch (Throwable $e) {
        error_log('Conduct confirmation failed: ' . $e->getMessage());
        $_SESSION['conductResult'] = 'error';
    }
    header('Location: /members/conduct.php', true, 303);
    exit;
}
if ($result === 'accepted') {
    $notice = 'Thank you. Your Code of Conduct declaration has been received.';
} elseif ($result === 'sent') {
    $notice = 'Please check your email. Follow the verification link within 30 minutes to complete your declaration.';
} elseif ($result === 'invalid') {
    $error = 'This link is invalid, expired or already used.';
} elseif ($result === 'error') {
    $error = 'We could not process the verification link. Please try again later or contact the club.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = array_filter($_POST, 'is_string');
    if (!hash_equals($_SESSION['conductCsrf'], $input['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form session.');
    }
    try {
        if (($input['website'] ?? '') !== '') {
            $_SESSION['conductResult'] = 'sent';
            header('Location: /members/conduct.php', true, 303);
            exit;
        } elseif (trim($input['firstName'] ?? '') === '' || trim($input['lastName'] ?? '') === '' || strlen($input['firstName'] ?? '') > 100 || strlen($input['lastName'] ?? '') > 100 || !filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL) || strlen($input['email'] ?? '') > 254 || ($input['agreed'] ?? '') !== 'yes' || (trim($input['membershipId'] ?? '') !== '' && !preg_match('/^HWFC-[0-9]{6}$/iD', trim($input['membershipId'])))) {
            $error = 'Enter your first name, last name, valid email address, optional Membership ID and confirm agreement.';
        } else {
            hwfcConductRequest(hwfcMemberDb(), $input, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $_SESSION['conductResult'] = 'sent';
            header('Location: /members/conduct.php', true, 303);
            exit;
        }
    } catch (Throwable $e) {
        error_log('Conduct declaration failed: ' . $e->getMessage());
        $error = 'We could not process the request. Please try again later or contact the club.';
    }
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Code of Conduct declaration | HWFC</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/site-header.php'; ?>
    <main id="mainContent">
        <section class="pageHero">
            <div class="shell narrow">
                <p class="eyebrow">Existing members</p>
                <h1>Code of Conduct declaration</h1>
                <p class="heroLead">Confirm your agreement to the club's Code of Conduct.</p>
            </div>
        </section>
        <section class="section">
            <div class="shell narrow">
                <?php if ($notice): ?><p class="notice" role="status"><?= conductEsc($notice) ?></p><?php endif; ?>
                <?php if ($error): ?><p class="notice noticeError" role="alert"><?= conductEsc($error) ?></p><?php endif; ?>
                <?php if ($result !== null): ?>
                <div class="buttonRow"><a class="button buttonPrimary" href="/members/">Back to Members</a><?php if ($result === 'invalid' || $result === 'error'): ?><a class="button buttonSecondary" href="/members/conduct.php">Request a new link</a><?php endif; ?></div>
                <?php else: ?>
                <p>Use the email address you have previously provided to the club, if possible. If we do not have a record for you, your verified declaration can create a pending record for review. This does not automatically approve or renew membership.</p>
                <p><a class="textLink" href="/code-of-conduct/" target="_blank" rel="noopener">Read the Code of Conduct</a> · <a class="textLink" href="/privacy/">Privacy Policy</a></p>
                <form method="post" action="/members/conduct.php"><input type="hidden" name="csrf" value="<?= conductEsc($_SESSION['conductCsrf']) ?>">
                    <div class="honeypot" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
                    <div class="formGrid">
                        <div class="field"><label for="firstName">First name</label><input id="firstName" name="firstName" autocomplete="given-name" maxlength="100" required></div>
                        <div class="field"><label for="lastName">Last name</label><input id="lastName" name="lastName" autocomplete="family-name" maxlength="100" required></div>
                        <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" required></div>
                        <div class="field"><label for="membershipId">Membership ID (optional)</label><input id="membershipId" name="membershipId" placeholder="HWFC-000123"></div>
                    </div>
                    <p class="humanCheck"><input type="checkbox" id="agreed" name="agreed" value="yes" required><label for="agreed">I have read and agree to the Code of Conduct.</label></p><button class="button buttonPrimary" type="submit">Send verification email</button>
                </form>
                <?php endif; ?>
            </div>
        </section>
    </main><?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body>
</html>
