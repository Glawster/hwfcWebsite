<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';

hwfcAdminSessionStart();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
if (!hash_equals((string) $_SESSION['admin_csrf'], (string) ($_POST['csrf'] ?? ''))) {
    http_response_code(400);
    exit('Invalid admin form session.');
}

try {
    $admin = hwfcAdmin();
    if ($admin !== null) {
        hwfcAdminLog(hwfcMemberDb(), (string) $admin['username'], 'logout');
    }
} catch (Throwable $e) {
    error_log('Admin logout log failed: ' . $e->getMessage());
}

$_SESSION = [];
session_regenerate_id(true);
$_SESSION['admin_signed_out'] = true;
header('Location: /admin/login.php');
exit;
