<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberDb.php';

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

$uuid = trim((string) ($_POST['id'] ?? ''));
$action = trim((string) ($_POST['action'] ?? ''));
if (!preg_match('/^[a-f0-9]{32}$/', $uuid) || !in_array($action, ['accept', 'reject', 'undoAcceptance', 'undoRejection'], true)) {
    http_response_code(400);
    exit('Invalid request.');
}

$db = hwfcMemberDb();
$successMessage = null;
$redirectToAcceptancePreview = false;

try {
    $db->beginTransaction();

    $stmt = $db->prepare('SELECT status, membership_id AS membershipId, member_since_date AS memberSinceDate, membership_start_date AS membershipStartDate, membership_expiry_date AS membershipExpiryDate FROM membership_applications WHERE application_uuid = :uuid LIMIT 1');
    $stmt->execute([':uuid' => $uuid]);
    $application = $stmt->fetch();

    if (!$application) {
        throw new RuntimeException('Application not found.');
    }

    $now = gmdate('c');

    if ($action === 'accept') {
        if ($application['status'] !== 'Pending') {
            throw new RuntimeException('Only pending applications can be accepted.');
        }
        // Older requests without date fields retain any existing dates; the current form posts both.
        $dates = [];
        foreach (['memberSinceDate', 'membershipStartDate'] as $key) {
            $value = $_POST[$key] ?? $application[$key] ?? '';
            if (!is_string($value)) {
                throw new RuntimeException('Membership dates must be valid dates.');
            }
            $value = trim($value);
            if ($value !== '') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) {
                    throw new RuntimeException('Membership dates must be valid dates.');
                }
            }
            $dates[$key] = $value;
        }
        $startDate = $dates['membershipStartDate'];
        $memberSince = $dates['memberSinceDate'] ?: $startDate;
        $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
        if ($memberSince > $today) {
            throw new RuntimeException('Member Since cannot be in the future.');
        }
        if ($memberSince !== '' && $startDate !== '' && $memberSince > $startDate) {
            throw new RuntimeException('Member Since cannot be after the membership start date.');
        }
        $expiryDate = $startDate !== '' ? hwfcMemberExpiryCalculate($startDate) : null;
        $newStatus = $expiryDate !== null && $expiryDate < $today ? 'Lapsed' : 'Active';
        $membershipId = $application['membershipId'] ?: hwfcNextMembershipId($db);
        $update = $db->prepare("UPDATE membership_applications SET status = :status, membership_id = :membership_id,
            member_since_date = :since, membership_start_date = :start, membership_expiry_date = :expiry,
            updated_at = :updated_at WHERE application_uuid = :uuid AND status = 'Pending'");
        $update->execute([
            ':status' => $newStatus,
            ':since' => $memberSince !== '' ? $memberSince : null,
            ':start' => $startDate !== '' ? $startDate : null,
            ':expiry' => $expiryDate,
            ':membership_id' => $membershipId,
            ':updated_at' => $now,
            ':uuid' => $uuid,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Application status changed before it could be accepted.');
        }
        hwfcAudit($db, $uuid, 'application_accepted', [
            'fromStatus' => 'Pending',
            'toStatus' => $newStatus,
            'membershipId' => $membershipId,
            'memberSince' => $memberSince !== '' ? $memberSince : null,
            'startDate' => $startDate !== '' ? $startDate : null,
            'expiryDate' => $expiryDate,
            'actor' => hwfcAdminActor(),
        ]);
        $successMessage = 'Application accepted and Membership ID ' . $membershipId . ' assigned. Status: ' . $newStatus . '.';
        // Do not prompt existing members to pay again merely because they supplied a declaration.
        $source = $db->prepare("SELECT 1 FROM membership_audit WHERE application_uuid = ? AND event_type IN ('member_imported', 'conduct_pending_member_created') LIMIT 1");
        $source->execute([$uuid]);
        $redirectToAcceptancePreview = $newStatus === 'Active' && $expiryDate !== null
            && array_key_exists('membershipStartDate', $_POST) && $source->fetchColumn() === false;
    } elseif ($action === 'reject') {
        if ($application['status'] !== 'Pending') {
            throw new RuntimeException('Only pending applications can be rejected.');
        }
        $update = $db->prepare("UPDATE membership_applications SET status = 'Rejected', updated_at = :updated_at WHERE application_uuid = :uuid AND status = 'Pending'");
        $update->execute([
            ':updated_at' => $now,
            ':uuid' => $uuid,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Application status changed before it could be rejected.');
        }
        hwfcAudit($db, $uuid, 'application_rejected', [
            'fromStatus' => 'Pending',
            'toStatus' => 'Rejected',
            'actor' => hwfcAdminActor(),
        ]);
        $successMessage = 'Application rejected.';
    } elseif ($action === 'undoAcceptance') {
        if ($application['status'] !== 'Active') {
            throw new RuntimeException('Only active applications can have acceptance undone.');
        }
        $releasedMembershipId = (string) ($application['membershipId'] ?? '');
        $update = $db->prepare("UPDATE membership_applications SET status = 'Pending', membership_id = NULL, member_since_date = NULL, membership_start_date = NULL, membership_expiry_date = NULL, updated_at = :updated_at WHERE application_uuid = :uuid AND status = 'Active'");
        $update->execute([
            ':updated_at' => $now,
            ':uuid' => $uuid,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Application status changed before acceptance could be undone.');
        }
        hwfcAudit($db, $uuid, 'application_acceptance_undone', [
            'fromStatus' => 'Active',
            'toStatus' => 'Pending',
            'releasedMembershipId' => $releasedMembershipId,
            'membershipDetailsCleared' => true,
            'actor' => hwfcAdminActor(),
        ]);
        $successMessage = $releasedMembershipId !== ''
            ? 'Acceptance undone. Membership ID ' . $releasedMembershipId . ' released for reuse.'
            : 'Acceptance undone.';
    } else {
        if ($application['status'] !== 'Rejected') {
            throw new RuntimeException('Only rejected applications can have rejection undone.');
        }
        $update = $db->prepare("UPDATE membership_applications SET status = 'Pending', updated_at = :updated_at WHERE application_uuid = :uuid AND status = 'Rejected'");
        $update->execute([
            ':updated_at' => $now,
            ':uuid' => $uuid,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Application status changed before rejection could be undone.');
        }
        hwfcAudit($db, $uuid, 'application_rejection_undone', [
            'fromStatus' => 'Rejected',
            'toStatus' => 'Pending',
            'actor' => hwfcAdminActor(),
        ]);
        $successMessage = 'Rejection undone. Application returned to Pending.';
    }

    $db->commit();
    $_SESSION['admin_flash'] = $successMessage;
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Admin application status update failed: ' . $e->getMessage());
    $_SESSION['admin_error'] = $e->getMessage();
}

header('Location: ' . ($redirectToAcceptancePreview && $successMessage !== null && !isset($_SESSION['admin_error'])
    ? '/admin/memberAcceptanceEmail.php?id=' : '/admin/member.php?id=') . rawurlencode($uuid));
exit;
