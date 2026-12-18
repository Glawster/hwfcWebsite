<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/conductDeclaration.php';

hwfcRequireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
if (empty($_SESSION['admin_csrf']) || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['admin_csrf'], $_POST['csrf'])) {
    http_response_code(400);
    exit('Invalid admin form session.');
}
$uuid = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
$paperSignedDate = is_string($_POST['paperSignedDate'] ?? null) ? $_POST['paperSignedDate'] : '';
$today = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $paperSignedDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $paperSignedDate) : false;
if (!preg_match('/^[a-f0-9]{32}$/D', $uuid) || ($_POST['evidence'] ?? null) !== 'yes'
    || ($_POST['version'] ?? null) !== HWFC_CONDUCT_VERSION || !$date || $date->format('Y-m-d') !== $paperSignedDate
    || $paperSignedDate > $today) {
    http_response_code(422);
    exit('A valid declaration date, current version and confirmation of paper evidence are required.');
}
try {
    $db = hwfcMemberDb();
    $db->exec('BEGIN IMMEDIATE');
    try {
        hwfcConductRecordCurrent($db, $uuid, 'paper declaration', hwfcAdminActor(), $paperSignedDate);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    $_SESSION['admin_flash'] = 'Paper Code of Conduct agreement recorded.';
    header('Location: /admin/member.php?id=' . rawurlencode($uuid) . '&tab=dataProtection', true, 303);
    exit;
} catch (DomainException $e) {
    http_response_code(409);
    exit('This member record is not eligible for the declaration.');
} catch (Throwable $e) {
    error_log('Admin paper declaration could not be recorded.');
    http_response_code(503);
    exit('Unable to record the declaration. Please try again.');
}
