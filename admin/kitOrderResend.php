<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/kitAdmin.php';

hwfcRequireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$csrf = (string) ($_POST['csrf'] ?? '');
if (!hash_equals($_SESSION['admin_csrf'] ?? '', $csrf)) {
    http_response_code(400);
    exit('Invalid admin form session.');
}

$reference = trim((string) ($_POST['ref'] ?? ''));
$recipient = (string) ($_POST['recipient'] ?? '');
if (!kitValidReference($reference) || !in_array($recipient, ['manager', 'member'], true)) {
    http_response_code(400);
    exit('Invalid request.');
}

try {
    $config = kitLoadConfig();
    $result = $recipient === 'member'
        ? kitResendMember($reference, $config, hwfcAdminActor())
        : kitResendManager($reference, $config, hwfcAdminActor());
    $to = $recipient === 'member' ? (string) $result['order']['member']['email'] : (string) $config['managerEmail'];
    if ($result['sent']) {
        $_SESSION['admin_flash'] = ($recipient === 'member' ? 'Member confirmation' : 'Kit manager email') . ' resent to ' . $to . '.';
    } else {
        $_SESSION['admin_error'] = 'The mail service did not accept the email to ' . $to . '. The attempt is recorded below; please try again later.';
    }
} catch (KitResendRefused $e) {
    $_SESSION['admin_error'] = $e->getMessage();
} catch (Throwable $e) {
    error_log('Admin kit resend failed: ' . $reference . ': ' . $e->getMessage());
    $_SESSION['admin_error'] = $e->getMessage() === 'Order not found.' ? 'Order not found.' : 'The email could not be resent. Please try again.';
}

header('Location: ' . adminKitOrderUrl($reference, 'emails'));
exit;
