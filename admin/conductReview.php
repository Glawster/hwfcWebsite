<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/conductDeclaration.php';
hwfcRequireAdmin();
header('Cache-Control: no-store');
$_SESSION['admin_csrf'] ??= bin2hex(random_bytes(24));
function conductAdminEsc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
$db = hwfcMemberDb();
hwfcConductSchema($db);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['admin_csrf'], is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '')) {
        http_response_code(400);
        exit('Invalid admin form session.');
    }
    $hash = is_string($_POST['declaration'] ?? null) ? $_POST['declaration'] : '';
    $uuid = is_string($_POST['member'] ?? null) ? $_POST['member'] : '';
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!preg_match('/^[a-f0-9]{64}$/D', $hash) || !in_array($action, ['attach', 'dismiss'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    $db->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $db->prepare("SELECT * FROM conduct_declarations WHERE token_hash = ? AND state = 'review'");
        $stmt->execute([$hash]);
        $d = $stmt->fetch();
        if (!$d) {
            throw new RuntimeException('Declaration no longer awaiting review.');
        }
        if ($action === 'attach') {
            $member = $db->prepare("SELECT application_uuid, status FROM membership_applications WHERE application_uuid = ? AND status <> 'Rejected'");
            $member->execute([$uuid]);
            if (!$member->fetch()) {
                throw new RuntimeException('Select a valid member record.');
            }
            if ($d['policy_version'] !== HWFC_CONDUCT_VERSION) {
                throw new RuntimeException('Declaration is for a superseded policy.');
            }
            hwfcConductRecord($db, $uuid, $d['policy_version'], $d['verified_at'], 'verified email, administrator matched', hwfcAdminActor());
        }
        $update = $db->prepare('UPDATE conduct_declarations SET state = ?, member_uuid = ? WHERE token_hash = ?');
        $update->execute([$action === 'attach' ? 'recorded' : 'dismissed', $action === 'attach' ? $uuid : null, $hash]);
        $db->exec('COMMIT');
        header('Location: /admin/conductReview.php');
        exit;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        $error = 'The declaration could not be updated. Check the selected record and try again.';
        error_log('Conduct review failed: ' . $e->getMessage());
    }
}
$declarations = $db->query("SELECT * FROM conduct_declarations WHERE state = 'review' ORDER BY verified_at")->fetchAll();
$members = $db->query("SELECT application_uuid, first_name, last_name, email, membership_id FROM membership_applications WHERE status <> 'Rejected' ORDER BY last_name, first_name")->fetchAll();
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Conduct review | HWFC Administration</title>
    <link rel="stylesheet" href="/styles.css">
    <link rel="stylesheet" href="/admin/admin.css">
</head>
<body>
    <header class="adminHeader">
        <div class="adminShell adminHeaderInner">
            <p class="adminBrand"><strong>HWFC Administration</strong></p><?= hwfcAdminHeaderStatus() ?>
        </div>
    </header>
    <main class="adminMain">
        <div class="adminShell">
            <p><a class="textLink" href="/admin/members.php">← Members</a></p>
            <h1>Code of Conduct review</h1>
            <p>Verify identity before attaching a declaration to a record. This does not change membership status or personal details.</p>
            <?php if ($error): ?><p class="adminError" role="alert"><?= conductAdminEsc($error) ?></p><?php endif; ?>
            <?php if (!$declarations): ?><p>No declarations awaiting review.</p><?php endif; ?>
            <?php foreach ($declarations as $d): ?><section class="adminPanel">
                <h2><?= conductAdminEsc($d['first_name'] . ' ' . $d['last_name']) ?></h2>
                <p>Email: <?= conductAdminEsc($d['email']) ?> · Supplied membership ID: <?= conductAdminEsc($d['membership_id'] ?: 'Not supplied') ?> · Verified: <?= conductAdminEsc($d['verified_at']) ?></p>
                <form method="post"><input type="hidden" name="csrf" value="<?= conductAdminEsc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="declaration" value="<?= conductAdminEsc($d['token_hash']) ?>"><label>Match to existing record<select name="member">
                            <option value="">Choose a verified match</option><?php foreach ($members as $m): ?><option value="<?= conductAdminEsc($m['application_uuid']) ?>"><?= conductAdminEsc($m['last_name'] . ', ' . $m['first_name'] . ' — ' . $m['email'] . ' — ' . ($m['membership_id'] ?: 'Pending')) ?></option><?php endforeach; ?>
                        </select></label>
                    <div class="buttonRow"><button class="button buttonPrimary" name="action" value="attach">Record agreement</button><button class="button buttonSecondary" name="action" value="dismiss">Dismiss declaration</button></div>
                </form>
            </section><?php endforeach; ?>
        </div>
    </main>
</body>
</html>
