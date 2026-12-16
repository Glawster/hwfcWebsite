<?php
declare(strict_types=1);

require_once __DIR__ . '/../members/lib/memberIdentity.php';

memberAuthSessionStart();
$error = '';
try {
    $db = hwfcMemberDb();
    $identity = memberAuthRequire($db);
    $uuid = $identity['application_uuid'];
    memberIdentitySchema($db);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        memberAuthCsrfCheck($_POST);
        try {
            memberIdentityRequest($db, $uuid, $_POST);
            header('Location: /my-membership/identity.php', true, 303);
            exit;
        } catch (DomainException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        }
    }
    $record = memberIdentityRecord($db, $uuid);
    $q = $db->prepare('SELECT status, created_at FROM member_identity_requests WHERE member_uuid = ? ORDER BY id DESC LIMIT 10');
    $q->execute([$uuid]);
    $requests = $q->fetchAll();
} catch (Throwable $e) {
    error_log('Membership details change request unavailable.');
    http_response_code(503);
    exit('My Membership is temporarily unavailable.');
}
$activeNav = 'myMembership';
$esc = 'memberAuthEscape';
$labels = ['first_name' => 'First Name', 'last_name' => 'Last Name', 'date_of_birth' => 'Date Of Birth', 'email' => 'Registered Email Address'];
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request Membership Details Change | HWFC</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/site-header.php'; ?>
    <main id="mainContent">
        <section class="pageHero">
            <div class="shell">
                <h1>Request Membership Details Change</h1>
            </div>
        </section>
        <section class="section">
            <div class="shell">
                <p><a class="textLink" href="/my-membership/account.php">← My Membership</a></p>
                <p>Your current details remain in use until the membership secretary approves the request. A new email address must be independently verified by the secretary before approval.</p>
                <?php if ($error !== ''): ?><p role="alert" class="notice noticeError"><?= $esc($error) ?></p><?php endif; ?>
                <?php if (($requests[0]['status'] ?? '') === 'Pending'): ?>
                <p class="notice" role="status">Your membership details change request is pending administrator review.</p>
                <?php else: ?>
                <form method="post" action="/my-membership/identity.php" class="memberDetailsForm">
                    <input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
                    <input type="hidden" name="version" value="<?= $esc(memberIdentityVersion($record)) ?>">
                    <div class="formGrid">
                        <?php foreach ($labels as $field => $label): ?>
                        <div class="field">
                            <label for="<?= $esc($field) ?>"><?= $esc($label) ?></label>
                            <input id="<?= $esc($field) ?>" name="<?= $esc($field) ?>" type="<?= $field === 'email' ? 'email' : ($field === 'date_of_birth' ? 'date' : 'text') ?>" value="<?= $esc((string) ($record[$field] ?? '')) ?>" required>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="buttonRow"><button class="button buttonPrimary" type="submit">Submit Request</button><a class="button buttonSecondary" href="/my-membership/account.php">Cancel</a></div>
                </form>
                <?php endif; ?>
                <h2>Recent Requests</h2>
                <?php if (!$requests): ?><p>No requests submitted.</p><?php endif; ?>
                <?php foreach ($requests as $request): ?>
                <p><?= $esc($request['status']) ?> — <?= $esc(substr($request['created_at'], 0, 10)) ?></p>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
    <?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body>
</html>
