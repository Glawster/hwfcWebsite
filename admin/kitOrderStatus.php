<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/lib/kitAdmin.php';

hwfcRequireAdminDevelopmentAccess();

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
if (!kitValidReference($reference)) {
    http_response_code(400);
    exit('Invalid request.');
}

$status = trim((string) ($_POST['status'] ?? ''));
$date = trim((string) ($_POST['date'] ?? ''));
$note = (string) ($_POST['note'] ?? '');

try {
    $order = kitRecordStatus($reference, kitLoadConfig(), $status, $date, $note, 'local-development-admin', new DateTimeImmutable());
    $_SESSION['admin_flash'] = 'Status recorded: ' . $order['status'] . '.';
} catch (InvalidArgumentException $e) {
    $_SESSION['admin_error'] = $e->getMessage();
    $_SESSION['admin_kit_form'] = ['status' => $status, 'date' => $date, 'note' => $note];
} catch (Throwable $e) {
    error_log('Admin kit status update failed: ' . $reference . ': ' . $e->getMessage());
    $_SESSION['admin_error'] = $e->getMessage() === 'Order not found.' ? 'Order not found.' : 'The status could not be saved. Please try again.';
}

header('Location: ' . adminKitOrderUrl($reference, 'status'));
exit;
