<?php

declare(strict_types=1);

require_once __DIR__ . '/../members/lib/memberAuth.php';
require_once __DIR__ . '/../members/lib/conductDeclaration.php';

memberAuthSessionStart();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
try {
    $db = hwfcMemberDb();
    $identity = memberAuthRequire($db);
    memberAuthCsrfCheck($_POST);
    if (($_POST['agreed'] ?? null) !== 'yes' || ($_POST['version'] ?? null) !== HWFC_CONDUCT_VERSION) {
        http_response_code(422);
        exit('Please read and agree to the current Code of Conduct.');
    }
    // Recheck identity while holding the write lock; the request cannot select a record.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $current = memberAuthCurrent($db);
        if ($current === null || $current['application_uuid'] !== $identity['application_uuid']) {
            $db->exec('ROLLBACK');
            http_response_code(403);
            exit('Member sign-in required.');
        }
        hwfcConductRecordCurrent($db, (string) $current['application_uuid'], 'My Membership', 'member (My Membership)');
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    $_SESSION['memberFlash'] = 'Your Code of Conduct agreement is recorded.';
    header('Location: /my-membership/account.php', true, 303);
    exit;
} catch (Throwable $e) {
    error_log('My Membership declaration could not be recorded.');
    http_response_code(503);
    exit('Unable to record your agreement. Please try again.');
}
