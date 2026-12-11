<?php

declare(strict_types=1);

/*
 * REQ-010: a returning member's new Pending application rejoins their existing record.
 *
 * - The application must still be Pending and still match the chosen Active or Lapsed member.
 * - The application's personal details replace those on the existing record; notes, Form
 *   Answers and Member Since are kept, and the Membership ID is unchanged.
 * - The new membership year starts on the chosen date; expiry is derived; the member is Active.
 * - The duplicate application is removed and its History moves to the existing record, so the
 *   person has one record. History records field names only, never the values.
 */

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberDb.php';

hwfcRequireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
if (!hash_equals($_SESSION['admin_csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
    http_response_code(400);
    exit('Invalid admin form session.');
}

$applicationUuid = trim((string) ($_POST['id'] ?? ''));
$memberUuid = trim((string) ($_POST['member'] ?? ''));
$startDate = trim((string) ($_POST['membershipStartDate'] ?? ''));
if (!preg_match('/^[a-f0-9]{32}$/', $applicationUuid) || !preg_match('/^[a-f0-9]{32}$/', $memberUuid)) {
    http_response_code(400);
    exit('Invalid request.');
}

$applicationUrl = '/admin/member.php?id=' . rawurlencode($applicationUuid);
$parsedStart = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
if ($parsedStart === false || $parsedStart->format('Y-m-d') !== $startDate) {
    $_SESSION['admin_error'] = 'Enter the membership start date for the rejoin.';
    header('Location: ' . $applicationUrl);
    exit;
}

$db = hwfcMemberDb();
try {
    $db->beginTransaction();

    $matches = array_column(hwfcMemberReturningMatchesFind($db, $applicationUuid), null, 'applicationUuid');
    if (!isset($matches[$memberUuid])) {
        throw new RuntimeException('This application no longer matches that member. Check both records and try again.');
    }
    $columns = implode(', ', array_keys(HWFC_MEMBER_REJOIN_FIELDS));
    $load = $db->prepare("SELECT {$columns}, application_uuid, membership_id, member_since_date, membership_start_date, membership_expiry_date, status, admin_notes, submitted_at FROM membership_applications WHERE application_uuid = :uuid");
    $load->execute([':uuid' => $applicationUuid]);
    $application = $load->fetch();
    $load->execute([':uuid' => $memberUuid]);
    $member = $load->fetch();
    if (!$application || !$member) {
        throw new RuntimeException('Application not found.');
    }

    $changed = [];
    $set = [];
    foreach (array_keys(HWFC_MEMBER_REJOIN_FIELDS) as $column) {
        // An older/imported application without a declaration must not erase recorded acceptance.
        if (in_array($column, ['code_of_conduct_version', 'code_of_conduct_accepted_at'], true)
            && !$application['code_of_conduct_accepted_at']) {
            continue;
        }
        if ((string) $application[$column] !== (string) $member[$column]) {
            $set[$column] = $application[$column];
            $changed[HWFC_MEMBER_REJOIN_FIELDS[$column]] = true;
        }
    }
    $expiryDate = hwfcMemberExpiryCalculate($startDate);
    $reference = strtoupper(substr($applicationUuid, 0, 10));
    $note = 'Rejoined ' . $parsedStart->format('d/m/Y') . ' from application ' . $reference . ', submitted '
        . (new DateTimeImmutable((string) $application['submitted_at']))->setTimezone(new DateTimeZone('Europe/London'))->format('d/m/Y') . '.';
    $set += [
        'membership_start_date' => $startDate,
        'membership_expiry_date' => $expiryDate,
        'member_since_date' => $member['member_since_date'] ?: (string) $member['membership_start_date'] ?: $startDate,
        'status' => 'Active',
        'admin_notes' => trim((string) $member['admin_notes'] . "\n" . $note),
        'updated_at' => gmdate('c'),
    ];
    $assignments = implode(', ', array_map(static fn (string $column): string => "{$column} = :{$column}", array_keys($set)));
    $update = $db->prepare("UPDATE membership_applications SET {$assignments} WHERE application_uuid = :uuid");
    foreach ($set as $column => $value) {
        $update->bindValue(':' . $column, $value);
    }
    $update->bindValue(':uuid', $memberUuid);
    $update->execute();

    // One person, one record: the application's History moves across and the duplicate is removed.
    $db->prepare('UPDATE membership_audit SET application_uuid = :member WHERE application_uuid = :application')
        ->execute([':member' => $memberUuid, ':application' => $applicationUuid]);
    $db->prepare("DELETE FROM membership_applications WHERE application_uuid = :uuid AND status = 'Pending'")
        ->execute([':uuid' => $applicationUuid]);

    hwfcAudit($db, $memberUuid, 'member_rejoined', [
        'membershipId' => $member['membership_id'],
        'applicationReference' => $reference,
        'fromStatus' => $member['status'],
        'toStatus' => 'Active',
        'fromStartDate' => $member['membership_start_date'],
        'fromExpiryDate' => $member['membership_expiry_date'],
        'startDate' => $startDate,
        'expiryDate' => $expiryDate,
        'changedFields' => array_keys($changed),
        'actor' => hwfcAdminActor(),
    ]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Admin rejoin failed: ' . $e->getMessage());
    $_SESSION['admin_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'The member could not be rejoined.';
    header('Location: ' . $applicationUrl);
    exit;
}

$_SESSION['admin_flash'] = 'Rejoined as ' . $member['membership_id'] . ' and Active until '
    . (new DateTimeImmutable($expiryDate))->format('d M Y') . '. The new application was merged into this record.';
header('Location: /admin/memberAcceptanceEmail.php?id=' . rawurlencode($memberUuid));
exit;
