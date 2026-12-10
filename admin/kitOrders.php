<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/kitAdmin.php';

hwfcRequireAdmin();

$orders = [];
$error = null;
try {
    $orders = kitListOrders(kitLoadConfig());
} catch (Throwable $e) {
    $error = 'Kit orders could not be read. Check HWFC_KIT_CONFIG and the private order storage.';
    error_log('Admin kit order list failed: ' . $e->getMessage());
}

$counts = array_fill_keys(array_keys(kitOrderStatuses()), 0);
$openCount = 0;
$mailProblems = 0;
foreach ($orders as $order) {
    $status = (string) ($order['status'] ?? '');
    $counts[$status] = ($counts[$status] ?? 0) + 1;
    if (kitStatusIsOpen($status)) {
        $openCount++;
    }
    if (($order['managerMail'] ?? '') !== 'sent' || ($order['memberMail'] ?? '') !== 'sent') {
        $mailProblems++;
    }
}

$filter = trim((string) ($_GET['status'] ?? 'open'));
if ($filter !== 'all' && $filter !== 'open' && !array_key_exists($filter, kitOrderStatuses())) {
    $filter = 'open';
}
$shown = array_values(array_filter($orders, fn ($order) => match ($filter) {
    'all' => true,
    'open' => kitStatusIsOpen((string) ($order['status'] ?? '')),
    default => ($order['status'] ?? '') === $filter,
}));
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kit Orders | HWFC Administration</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
    <link rel="icon" type="image/png" href="/assets/hwfc-logo.png">
    <link rel="stylesheet" href="/styles.css">
    <link rel="stylesheet" href="/admin/admin.css">
</head>
<body>
    <header class="adminHeader">
        <div class="adminShell adminHeaderInner">
            <p class="adminBrand"><strong>HWFC Administration</strong> <a class="adminSiteLink" href="/">← Club Website</a></p>
            <?= hwfcAdminHeaderStatus() ?>
        </div>
    </header>
    <main class="adminMain">
        <div class="adminShell">
            <p><a class="textLink" href="/admin/">← Back To Administration</a></p>
            <p class="eyebrow">Kit Orders</p>
            <h1>Kit Orders</h1>
            <p class="lead">Track each kit order from receipt through payment, supplier ordering and hand-over, and view the emails sent to the member and the kit manager.</p>

            <?php if ($error !== null): ?>
            <div class="adminError" role="alert"><?= adminEsc($error) ?></div>
            <?php else: ?>
            <div class="adminSummaryGrid" aria-label="Kit order summary">
                <div class="adminSummaryCard"><span>Orders Received</span><strong><?= count($orders) ?></strong></div>
                <div class="adminSummaryCard"><span>Open</span><strong><?= $openCount ?></strong></div>
                <div class="adminSummaryCard"><span>Payment Pending</span><strong><?= $counts['Payment Pending'] ?></strong></div>
                <div class="adminSummaryCard"><span>Email Problems</span><strong><?= $mailProblems ?></strong></div>
            </div>

            <section class="adminPanel" aria-labelledby="kitOrdersHeading">
                <div class="adminPanelHeader">
                    <h2 id="kitOrdersHeading">Orders</h2>
                    <form method="get" action="/admin/kitOrders.php" class="adminInlinePreferenceForm adminKitFilter">
                        <div>
                            <label for="statusFilter">Show</label>
                            <select id="statusFilter" name="status">
                                <option value="open" <?= $filter === 'open' ? ' selected' : '' ?>>Open Orders (<?= $openCount ?>)</option>
                                <option value="all" <?= $filter === 'all' ? ' selected' : '' ?>>All Orders (<?= count($orders) ?>)</option>
                                <?php foreach ($counts as $status => $count): ?>
                                <option value="<?= adminEsc($status) ?>" <?= $filter === $status ? ' selected' : '' ?>><?= adminEsc($status) ?> (<?= $count ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="button buttonSecondary" type="submit">Show</button>
                    </form>
                </div>
                <?php if (!$shown): ?>
                <div class="adminEmpty"><?= $orders ? 'No orders match this filter.' : 'No kit orders have been received yet.' ?></div>
                <?php else: ?>
                <div class="adminTableWrap">
                    <table class="adminTable">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Name</th>
                                <th>Received</th>
                                <th>Batch</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Since</th>
                                <th>Kit Manager Email</th>
                                <th>Member Email</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($shown as $order): ?>
                            <?php $url = adminKitOrderUrl((string) $order['reference']); ?>
                            <tr class="adminClickableRow" data-href="<?= adminEsc($url) ?>" tabindex="0" role="link" aria-label="Open kit order <?= adminEsc($order['reference']) ?>">
                                <td><a class="adminTableLink" href="<?= adminEsc($url) ?>"><?= adminEsc($order['reference']) ?></a></td>
                                <td><?= adminEsc($order['member']['name'] ?? '') ?></td>
                                <td><?= adminEsc(adminDate($order['submittedAt'] ?? null)) ?></td>
                                <td><?= adminEsc($order['batchName'] ?? '') ?></td>
                                <td><?= adminKitItemCount($order) ?></td>
                                <td><?= adminEsc(kitMoney((int) ($order['totalPence'] ?? 0))) ?></td>
                                <td><span class="adminStatus"><?= adminEsc($order['status'] ?? '') ?></span></td>
                                <td><?= adminEsc(adminDay(adminKitStatusSince($order))) ?></td>
                                <td><?= adminEsc(adminKitMailLabel((string) ($order['managerMail'] ?? ''))) ?></td>
                                <td><?= adminEsc(adminKitMailLabel((string) ($order['memberMail'] ?? ''))) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        </div>
    </main>
    <script>
        document.querySelectorAll('.adminClickableRow').forEach((row) => {
            const openRow = () => {
                window.location.href = row.dataset.href;
            };
            row.addEventListener('click', (event) => {
                if (event.target.closest('a, button, input, select, textarea')) return;
                openRow();
            });
            row.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    openRow();
                }
            });
        });

    </script>
</body>
</html>
