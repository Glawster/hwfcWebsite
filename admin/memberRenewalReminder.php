<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberDb.php';
require_once __DIR__ . '/../members/lib/memberMail.php';

hwfcRequireAdmin();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
}

function reminderEsc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$uuid = trim((string) ($_GET['id'] ?? ''));
if (!preg_match('/^[a-f0-9]{32}$/', $uuid)) {
    http_response_code(400);
    exit('Invalid request.');
}

try {
    $db = hwfcMemberDb();
    $stmt = $db->prepare(<<<'SQL'
        SELECT application_uuid AS applicationUuid,
               membership_id AS membershipId,
               first_name AS firstName,
               last_name AS lastName,
               preferred_name AS preferredName,
               email,
               membership_expiry_date AS membershipExpiryDate,
               status
        FROM membership_applications
        WHERE application_uuid = :uuid
        LIMIT 1
        SQL);
    $stmt->execute([':uuid' => $uuid]);
    $member = $stmt->fetch();

    if (!$member || $member['status'] !== 'Lapsed' || !$member['membershipId']) {
        throw new RuntimeException('Renewal reminders are only available for lapsed members.');
    }

    $config = kitLoadConfig();
    $message = hwfcMembershipRenewalReminderMessage($member, $config);

    $sentCheck = $db->prepare("SELECT event_at AS eventAt FROM membership_audit WHERE application_uuid = :uuid AND event_type = 'renewal_reminder_sent_manually' ORDER BY id DESC LIMIT 1");
    $sentCheck->execute([':uuid' => $uuid]);
    $sentRecord = $sentCheck->fetch();
} catch (Throwable $e) {
    error_log('Admin renewal reminder preview failed: ' . $e->getMessage());
    $_SESSION['admin_error'] = $e->getMessage();
    header('Location: /admin/member.php?id=' . rawurlencode($uuid));
    exit;
}

$name = trim((string) (($member['preferredName'] ?: $member['firstName']) . ' ' . $member['lastName']));
$mailto = 'mailto:' . $message['to'] . '?subject=' . rawurlencode($message['subject']) . '&body=' . rawurlencode($message['body']);
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Membership Renewal Reminder | HWFC Administration</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
    <link rel="icon" type="image/png" href="/assets/hwfc-logo.png">
    <link rel="stylesheet" href="/styles.css">
    <link rel="stylesheet" href="/admin/admin.css">
</head>
<body>
    <header class="adminHeader">
        <div class="adminShell adminHeaderInner">
            <p class="adminBrand"><strong>HWFC Administration</strong> <a class="adminSiteLink" href="/">← Club Website</a></p><?= hwfcAdminHeaderStatus() ?>
        </div>
    </header>
    <main class="adminMain">
        <div class="adminShell">
            <p><a class="textLink" href="/admin/member.php?id=<?= reminderEsc($uuid) ?>">← Back To Member</a></p>
            <p class="eyebrow">Membership Renewal</p>
            <h1>Reminder Email</h1>

            <section class="adminDetailPanel">
                <h2><?= reminderEsc($name) ?></h2>
                <dl class="adminDetailGrid">
                    <div>
                        <dt>Membership ID</dt>
                        <dd><strong><?= reminderEsc($member['membershipId']) ?></strong></dd>
                    </div>
                    <div>
                        <dt>Email</dt>
                        <dd><?= reminderEsc($member['email']) ?></dd>
                    </div>
                    <div>
                        <dt>Membership Status</dt>
                        <dd><?= reminderEsc($member['status']) ?></dd>
                    </div>
                    <div>
                        <dt>Expiry Date</dt>
                        <dd><?= reminderEsc((string) $member['membershipExpiryDate']) ?></dd>
                    </div>
                </dl>

                <h3>Email Preview</h3>
                <p><strong><?= reminderEsc($message['subject']) ?></strong></p>
                <pre style="white-space:pre-wrap"><?= reminderEsc($message['body']) ?></pre>

                <?php if ($sentRecord): ?>
                <div class="adminSuccess">A renewal reminder has previously been marked as sent.</div>
                <?php endif; ?>

                <div class="adminActionRow">
                    <a class="button buttonPrimary" href="<?= reminderEsc($mailto) ?>">Open Reminder In Email Client</a>
                    <form method="post" action="/admin/memberRenewalReminderComplete.php">
                        <input type="hidden" name="csrf" value="<?= reminderEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= reminderEsc($uuid) ?>">
                        <button class="button buttonSecondary" type="submit">Mark Reminder Sent</button>
                    </form>
                </div>
                <p class="adminHelp">Open the prepared reminder, send it from your normal mail client, then mark it sent here so the membership audit record is complete.</p>
            </section>
        </div>
    </main>
</body>
</html>
