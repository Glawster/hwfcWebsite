<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberIdentity.php';

hwfcRequireAdmin();
header('Cache-Control: no-store, private');
$_SESSION['admin_csrf'] ??= bin2hex(random_bytes(24));
$error = '';
try {
    $db = hwfcMemberDb();
    memberIdentitySchema($db);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['admin_csrf'], $_POST['csrf'])) {
            http_response_code(403);
            exit('Invalid admin form session.');
        }
        try {
            memberIdentityDecide($db, (int) ($_POST['requestId'] ?? 0), (string) ($_POST['decision'] ?? ''), ($_POST['emailVerified'] ?? '') === 'yes', hwfcAdminActor());
            header('Location: /admin/identityRequests.php', true, 303);
            exit;
        } catch (DomainException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        }
    }
    $requests = $db->query("SELECT r.*, m.membership_id FROM member_identity_requests r JOIN membership_applications m ON m.application_uuid = r.member_uuid WHERE r.status = 'Pending' ORDER BY r.id")->fetchAll();
} catch (Throwable $e) {
    error_log('Membership details change review unavailable.');
    http_response_code(500);
    exit('Membership details change review unavailable.');
}
$esc = 'memberAuthEscape';
$labels = ['first_name' => 'First Name', 'last_name' => 'Last Name', 'date_of_birth' => 'Date Of Birth', 'email' => 'Registered Email Address'];
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Membership Details Change Requests | HWFC Administration</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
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
            <p><a class="textLink" href="/admin/">← Back To Administration</a></p>
            <h1>Membership Details Change Requests</h1>
            <?php if ($error !== ''): ?><p class="adminError" role="alert"><?= $esc($error) ?></p><?php endif; ?>
            <?php if (!$requests): ?><p>No pending requests.</p><?php endif; ?>
            <?php foreach ($requests as $request): ?>
            <?php $old = json_decode($request['original'], true, 512, JSON_THROW_ON_ERROR);
                $new = json_decode($request['proposed'], true, 512, JSON_THROW_ON_ERROR); ?>
            <section class="adminDetailPanel">
                <h2><a class="textLink" href="/admin/member.php?id=<?= $esc(rawurlencode($request['member_uuid'])) ?>"><?= $esc((string) $request['membership_id']) ?></a></h2>
                <p>Request <?= (int) $request['id'] ?> · <?= $esc($request['created_at']) ?></p>
                <div class="adminTableWrap">
                    <table class="adminTable">
                        <thead>
                            <tr>
                                <th>Field</th>
                                <th>Original Value</th>
                                <th>Requested Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($labels as $field => $label): ?>
                            <tr>
                                <th scope="row"><?= $esc($label) ?></th>
                                <td><?= $esc((string) $old[$field]) ?></td>
                                <td><?= $esc((string) $new[$field]) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <form method="post" action="/admin/identityRequests.php">
                    <input type="hidden" name="csrf" value="<?= $esc($_SESSION['admin_csrf']) ?>">
                    <input type="hidden" name="requestId" value="<?= (int) $request['id'] ?>">
                    <?php if ($old['email'] !== $new['email']): ?>
                    <p>Before approval, verify the member controls the proposed mailbox using an independent confirmation. Do not rely on the request alone.</p>
                    <label class="sentenceCase"><input type="checkbox" name="emailVerified" value="yes"> I have independently verified the new email address.</label>
                    <?php endif; ?>
                    <div class="buttonRow"><button class="button buttonPrimary" name="decision" value="Approved">Approve</button><button class="button buttonSecondary" name="decision" value="Rejected">Reject</button></div>
                </form>
            </section>
            <?php endforeach; ?>
        </div>
    </main>
</body>
</html>
