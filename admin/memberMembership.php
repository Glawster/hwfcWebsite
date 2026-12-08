<?php

declare(strict_types=1);

/*
 * REQ-010: change an accepted member's membership dates and Active/Lapsed status.
 *
 * - Member Since is when they first joined; blank defaults to the start date.
 * - The start date is the latest yearly subscription and drives expiry: a blank expiry, or a
 *   changed start with an unchanged expiry, becomes start + 1 year - 1 day.
 * - Setting Lapsed by hand is always allowed.
 * - Setting Active by hand needs an expiry date of today or later, or none.
 * - Changing a Lapsed member's expiry date to today or later makes them Active again.
 * - An Active member whose expiry date is moved into the past lapses automatically.
 * - When an accepted member's dates are first completed, continue to the acceptance email.
 */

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
$memberSince = trim((string) ($_POST['memberSinceDate'] ?? ''));
$startDate = trim((string) ($_POST['membershipStartDate'] ?? ''));
$expiryDate = trim((string) ($_POST['membershipExpiryDate'] ?? ''));
$requestedStatus = trim((string) ($_POST['status'] ?? ''));

if (!preg_match('/^[a-f0-9]{32}$/', $uuid)) {
    http_response_code(400);
    exit('Invalid request.');
}

$returnUrl = '/admin/member.php?id=' . rawurlencode($uuid) . '&tab=dates';
$today = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');

function membershipFail(string $message, string $returnUrl): never
{
    $_SESSION['admin_error'] = $message;
    header('Location: ' . $returnUrl);
    exit;
}

function validAdminDate(string $value): bool
{
    if ($value === '') {
        return true;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

if (!validAdminDate($memberSince) || !validAdminDate($startDate) || !validAdminDate($expiryDate)) {
    membershipFail('Membership dates must be valid dates.', $returnUrl);
}

$redirectToAcceptancePreview = false;

try {
    $db = hwfcMemberDb();
    $stmt = $db->prepare('SELECT status, membership_id AS membershipId, member_since_date AS memberSinceDate, membership_start_date AS membershipStartDate, membership_expiry_date AS membershipExpiryDate FROM membership_applications WHERE application_uuid = :uuid LIMIT 1');
    $stmt->execute([':uuid' => $uuid]);
    $member = $stmt->fetch();

    if (!$member) {
        throw new RuntimeException('Member not found.');
    }
    $currentStatus = (string) $member['status'];
    if (!$member['membershipId'] || !in_array($currentStatus, ['Active', 'Lapsed'], true)) {
        throw new RuntimeException('Membership dates can only be changed for an accepted member.');
    }
    if (!in_array($requestedStatus, ['Active', 'Lapsed'], true)) {
        $requestedStatus = $currentStatus;
    }

    $oldSince = (string) ($member['memberSinceDate'] ?? '');
    $oldStart = (string) ($member['membershipStartDate'] ?? '');
    $oldExpiry = (string) ($member['membershipExpiryDate'] ?? '');

    // The start date drives expiry unless the expiry date was changed as well.
    if ($startDate !== '' && ($expiryDate === '' || ($startDate !== $oldStart && $expiryDate === $oldExpiry))) {
        $expiryDate = (new DateTimeImmutable($startDate))->modify('+1 year -1 day')->format('Y-m-d');
    }
    if ($memberSince === '') {
        $memberSince = $startDate;
    }
    if ($startDate !== '' && $expiryDate !== '' && $expiryDate < $startDate) {
        membershipFail('Membership expiry date cannot be before the start date.', $returnUrl);
    }
    if ($memberSince !== '' && $startDate !== '' && $memberSince > $startDate) {
        membershipFail('Member Since cannot be after the membership start date.', $returnUrl);
    }
    if ($memberSince > $today) {
        membershipFail('Member Since cannot be in the future.', $returnUrl);
    }
    $expiryCurrent = $expiryDate === '' || $expiryDate >= $today;

    $newStatus = $currentStatus;
    $statusEvent = null;
    if ($requestedStatus === 'Active' && $currentStatus === 'Lapsed') {
        if (!$expiryCurrent) {
            membershipFail('To make this member Active, set an expiry date of today or later.', $returnUrl);
        }
        [$newStatus, $statusEvent] = ['Active', 'membership_reactivated'];
    } elseif ($requestedStatus === 'Lapsed' && $currentStatus === 'Active') {
        [$newStatus, $statusEvent] = ['Lapsed', 'membership_lapsed'];
    } elseif ($currentStatus === 'Lapsed' && $expiryDate !== $oldExpiry && $expiryDate !== '' && $expiryCurrent) {
        [$newStatus, $statusEvent] = ['Active', 'membership_reactivated'];
    }

    $db->beginTransaction();
    $db->prepare('UPDATE membership_applications SET member_since_date = :since, membership_start_date = :start, membership_expiry_date = :expiry, status = :status, updated_at = :now WHERE application_uuid = :uuid')
        ->execute([
            ':since' => $memberSince !== '' ? $memberSince : null,
            ':start' => $startDate !== '' ? $startDate : null,
            ':expiry' => $expiryDate !== '' ? $expiryDate : null,
            ':status' => $newStatus,
            ':now' => gmdate('c'),
            ':uuid' => $uuid,
        ]);
    if ($memberSince !== $oldSince || $startDate !== $oldStart || $expiryDate !== $oldExpiry) {
        hwfcAudit($db, $uuid, 'membership_details_updated', [
            'membershipId' => $member['membershipId'],
            'fromMemberSince' => $oldSince !== '' ? $oldSince : null,
            'memberSince' => $memberSince !== '' ? $memberSince : null,
            'fromStartDate' => $oldStart !== '' ? $oldStart : null,
            'fromExpiryDate' => $oldExpiry !== '' ? $oldExpiry : null,
            'startDate' => $startDate !== '' ? $startDate : null,
            'expiryDate' => $expiryDate !== '' ? $expiryDate : null,
            'actor' => hwfcAdminActor(),
        ]);
    }
    if ($statusEvent !== null) {
        hwfcAudit($db, $uuid, $statusEvent, [
            'membershipId' => $member['membershipId'],
            'fromStatus' => $currentStatus,
            'toStatus' => $newStatus,
            'expiryDate' => $expiryDate !== '' ? $expiryDate : null,
            'actor' => hwfcAdminActor(),
        ]);
    }
    $db->commit();

    // An Active member whose expiry date is now in the past lapses straight away.
    hwfcApplyMembershipLapses($db);

    $_SESSION['admin_flash'] = match ($statusEvent) {
        'membership_reactivated' => 'Membership dates saved. The member is Active again.',
        'membership_lapsed' => 'Membership dates saved. The member is now Lapsed.',
        default => 'Membership dates saved.',
    };

    if ($newStatus === 'Active' && !($oldStart !== '' && $oldExpiry !== '') && $startDate !== '' && $expiryDate !== '') {
        $sent = $db->prepare("SELECT 1 FROM membership_audit WHERE application_uuid = :uuid AND event_type = 'acceptance_email_sent_manually' LIMIT 1");
        $sent->execute([':uuid' => $uuid]);
        $redirectToAcceptancePreview = $sent->fetchColumn() === false;
    }
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Admin membership dates update failed: ' . $e->getMessage());
    $_SESSION['admin_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'The membership dates could not be saved.';
}

if ($redirectToAcceptancePreview) {
    header('Location: /admin/memberAcceptanceEmail.php?id=' . rawurlencode($uuid));
    exit;
}

header('Location: ' . $returnUrl);
exit;
