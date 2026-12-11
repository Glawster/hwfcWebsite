<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/kitAdmin.php';

hwfcRequireAdmin();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
}
$flash = $_SESSION['admin_flash'] ?? null;
$error = $_SESSION['admin_error'] ?? null;
$formValues = $_SESSION['admin_kit_form'] ?? [];
unset($_SESSION['admin_flash'], $_SESSION['admin_error'], $_SESSION['admin_kit_form']);

$reference = trim((string) ($_GET['ref'] ?? ''));
$allowedTabs = ['details', 'status', 'emails'];
$activeTab = trim((string) ($_GET['tab'] ?? 'details'));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'details';
}

try {
    $config = kitLoadConfig();
} catch (Throwable $e) {
    error_log('Admin kit order detail failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Kit orders could not be read.');
}
try {
    $order = kitLoadOrder($reference, $config);
} catch (Throwable) {
    http_response_code(404);
    exit('Order not found.');
}

$member = $order['member'];
$history = array_reverse(kitStatusHistory($order));
$emailCopies = kitEmailCopies($order, $config);
$today = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
$receivedDay = (new DateTimeImmutable($order['submittedAt']))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d');
$selectedStatus = (string) ($formValues['status'] ?? '');
if ($selectedStatus === '') {
    $choices = kitStatusesFor($order);
    $index = array_search($order['status'], $choices, true);
    $selectedStatus = $index !== false && isset($choices[$index + 1]) && $choices[$index + 1] !== 'Cancelled' ? $choices[$index + 1] : $order['status'];
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kit Order <?= adminEsc($order['reference']) ?> | HWFC Administration</title>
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
        <div class="adminShell adminTabbedMember">
            <p><a class="textLink" href="/admin/kitOrders.php">← Back To Kit Orders</a></p>
            <p class="eyebrow">Kit Order</p>
            <h1><?= adminEsc($order['reference']) ?> · <?= adminEsc($member['name']) ?></h1>
            <p class="adminMeta">Received <?= adminEsc(adminDate($order['submittedAt'])) ?> · Status <?= adminEsc($order['status']) ?> since <?= adminEsc(adminDay(adminKitStatusSince($order))) ?></p>

            <?php if ($flash): ?><div class="adminSuccess" role="status"><?= adminEsc($flash) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="adminError" role="alert"><?= adminEsc($error) ?></div><?php endif; ?>

            <nav class="adminMemberTabs" aria-label="Kit order sections">
                <?php foreach (['details' => 'Order Details', 'status' => 'Status', 'emails' => 'Emails'] as $tabKey => $tabLabel): ?>
                <a href="<?= adminEsc(adminKitOrderUrl($order['reference'], $tabKey)) ?>" class="adminMemberTab<?= $activeTab === $tabKey ? ' adminMemberTabActive' : '' ?>" <?= $activeTab === $tabKey ? ' aria-current="page"' : '' ?>><?= adminEsc($tabLabel) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="adminMemberTabContent">
                <?php if ($activeTab === 'details'): ?>
                <section class="adminDetailPanel">
                    <h2>Member</h2>
                    <dl class="adminDetailGrid">
                        <div>
                            <dt>Name</dt>
                            <dd><?= adminEsc($member['name']) ?></dd>
                        </div>
                        <div>
                            <dt>Email</dt>
                            <dd><?= adminEsc($member['email']) ?></dd>
                        </div>
                        <div>
                            <dt>Telephone</dt>
                            <dd><?= adminEsc($member['phone']) ?></dd>
                        </div>
                        <div>
                            <dt>Account Holder (If Different)</dt>
                            <dd><?= adminEsc(($member['accountHolder'] ?? '') !== '' ? $member['accountHolder'] : '—') ?></dd>
                        </div>
                        <div class="adminDetailWide">
                            <dt>Member Notes</dt>
                            <dd><?= nl2br(adminEsc(($member['notes'] ?? '') !== '' ? $member['notes'] : '—')) ?></dd>
                        </div>
                    </dl>
                </section>

                <section class="adminDetailPanel">
                    <h2>Order</h2>
                    <dl class="adminDetailGrid">
                        <div>
                            <dt>Reference</dt>
                            <dd><?= adminEsc($order['reference']) ?></dd>
                        </div>
                        <div>
                            <dt>Received</dt>
                            <dd><?= adminEsc(adminDate($order['submittedAt'])) ?></dd>
                        </div>
                        <div class="adminDetailSpanTwo">
                            <dt>Batch</dt>
                            <dd><?= adminEsc($order['batchName']) ?> (<?= adminEsc($order['batchId']) ?>)</dd>
                        </div>
                        <div>
                            <dt>Fulfilment</dt>
                            <dd><?= adminEsc(ucfirst((string) $order['fulfilment'])) ?></dd>
                        </div>
                        <div>
                            <dt>New-Member Free Shirt</dt>
                            <dd><?= $order['claimFree'] ? 'Claimed — check eligibility' : 'Not claimed' ?></dd>
                        </div>
                        <div>
                            <dt>Delivery Charge</dt>
                            <dd><?= adminEsc(kitMoney((int) $order['deliveryPence'])) ?></dd>
                        </div>
                        <div>
                            <dt>Amount Due</dt>
                            <dd><?= adminEsc(kitMoney((int) $order['totalPence'])) ?></dd>
                        </div>
                        <?php if (!empty($order['address'])): ?>
                        <div class="adminDetailWide">
                            <dt>Delivery Address</dt>
                            <dd><?= nl2br(adminEsc(implode("\n", array_filter(array_map('strval', $order['address']), fn ($line) => $line !== '')))) ?></dd>
                        </div>
                        <?php endif; ?>
                    </dl>
                </section>

                <section class="adminPanel" aria-labelledby="kitLinesHeading">
                    <div class="adminPanelHeader">
                        <h2 id="kitLinesHeading">Items</h2>
                    </div>
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Size</th>
                                    <th>Quantity</th>
                                    <th>Initials</th>
                                    <th>Unit Price</th>
                                    <th>Initials Per Unit</th>
                                    <th>Line Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($order['lines'] as $line): ?>
                                <tr>
                                    <td><?= adminEsc($line['name']) ?><?= !empty($line['freeUnits']) ? ' <span class="adminStatus">Free Shirt</span>' : '' ?></td>
                                    <td><?= adminEsc($line['size']) ?></td>
                                    <td><?= (int) $line['quantity'] ?></td>
                                    <td><?= adminEsc($line['initials'] !== '' ? $line['initials'] : '—') ?></td>
                                    <td><?= adminEsc(kitMoney((int) $line['unitPence'])) ?></td>
                                    <td><?= adminEsc((int) $line['initialsPence'] > 0 ? kitMoney((int) $line['initialsPence']) : '—') ?></td>
                                    <td><?= adminEsc(kitMoney((int) $line['totalPence'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <?php elseif ($activeTab === 'status'): ?>
                <section class="adminActionPanel" aria-labelledby="kitStatusHeading">
                    <h2 id="kitStatusHeading">Update Status</h2>
                    <p>Current status: <span class="adminStatus"><?= adminEsc($order['status']) ?></span> since <?= adminEsc(adminDay(adminKitStatusSince($order))) ?>. Record each step as it happens; the date is when it happened, which can be earlier than today. To add a note without changing status, keep the current status and enter a note.</p>
                    <form method="post" action="/admin/kitOrderStatus.php">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="ref" value="<?= adminEsc($order['reference']) ?>">
                        <div class="adminFormGrid">
                            <div class="adminDetailSpanTwo">
                                <label for="kitStatus">Status</label>
                                <select id="kitStatus" name="status">
                                    <?php foreach (kitStatusesFor($order) as $status): ?>
                                    <option value="<?= adminEsc($status) ?>" <?= $selectedStatus === $status ? ' selected' : '' ?>><?= adminEsc($status) ?><?= $status === $order['status'] ? ' (current)' : '' ?> — <?= adminEsc(kitOrderStatuses()[$status]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="kitStatusDate">Date</label>
                                <input id="kitStatusDate" name="date" type="date" min="<?= adminEsc($receivedDay) ?>" max="<?= adminEsc($today) ?>" value="<?= adminEsc((string) ($formValues['date'] ?? $today)) ?>" required>
                            </div>
                        </div>
                        <div class="adminNotesForm">
                            <label for="kitStatusNote">Note (optional)</label>
                            <textarea id="kitStatusNote" name="note" maxlength="1000" rows="3"><?= adminEsc((string) ($formValues['note'] ?? '')) ?></textarea>
                            <p class="adminHelp">For example the payment amount matched, the supplier order number or who collected the kit. Changing status here does not email the member.</p>
                        </div>
                        <button class="button buttonPrimary" type="submit">Record Status</button>
                    </form>
                </section>

                <section class="adminPanel" aria-labelledby="kitHistoryHeading">
                    <div class="adminPanelHeader">
                        <h2 id="kitHistoryHeading">Status History</h2>
                        <p>Newest first. Each entry shows when the step happened and when it was recorded.</p>
                    </div>
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Note</th>
                                    <th>Recorded</th>
                                    <th>By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($history as $entry): ?>
                                <tr>
                                    <td><?= adminEsc(adminDay($entry['date'] ?? '')) ?></td>
                                    <td><span class="adminStatus"><?= adminEsc($entry['status'] ?? '') ?></span><?php if (($entry['from'] ?? '') !== '' && $entry['from'] !== $entry['status']): ?><br><small>from <?= adminEsc($entry['from']) ?></small><?php endif; ?></td>
                                    <td class="adminKitNote"><?= nl2br(adminEsc(($entry['note'] ?? '') !== '' ? $entry['note'] : '—')) ?></td>
                                    <td><?= adminEsc(adminDate($entry['recordedAt'] ?? null)) ?></td>
                                    <td><?= adminEsc($entry['actor'] ?? '') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <?php else: ?>
                <section class="adminDetailPanel">
                    <h2>Emails</h2>
                    <dl class="adminDetailGrid">
                        <div>
                            <dt>Kit Manager Email</dt>
                            <dd><?= adminEsc(adminKitMailLabel((string) $order['managerMail'])) ?></dd>
                        </div>
                        <div>
                            <dt>Kit Manager Attempts</dt>
                            <dd><?= (int) ($order['managerAttempts'] ?? 0) ?></dd>
                        </div>
                        <div>
                            <dt>Member Email</dt>
                            <dd><?= adminEsc(adminKitMailLabel((string) $order['memberMail'])) ?></dd>
                        </div>
                        <div>
                            <dt>Last Attempt</dt>
                            <dd><?= adminEsc(adminDate($order['lastAttemptAt'] ?? null)) ?></dd>
                        </div>
                    </dl>
                    <?php if ($order['managerMail'] !== 'sent' || $order['memberMail'] !== 'sent'): ?>
                    <p class="adminHelp adminSectionAction">Unsent notifications are retried by the scheduled <code>kit/retryNotifications.php --confirm</code> command. The member email is only sent after the kit manager email succeeds. “Sent” means the mail service accepted the message, not that it reached the inbox.</p>
                    <?php endif; ?>
                    <div class="adminActionRow adminSectionAction">
                        <form method="post" action="/admin/kitOrderResend.php">
                            <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                            <input type="hidden" name="ref" value="<?= adminEsc($order['reference']) ?>">
                            <input type="hidden" name="recipient" value="manager">
                            <button class="button buttonSecondary" type="submit">Resend To Kit Manager</button>
                        </form>
                        <?php if ($order['managerMail'] === 'sent'): ?>
                        <form method="post" action="/admin/kitOrderResend.php">
                            <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                            <input type="hidden" name="ref" value="<?= adminEsc($order['reference']) ?>">
                            <input type="hidden" name="recipient" value="member">
                            <button class="button buttonSecondary" type="submit">Resend To Member</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($order['managerMail'] !== 'sent'): ?>
                    <p class="adminHelp">The member email can be resent once the kit manager email has been sent.</p>
                    <?php endif; ?>
                    <p class="adminHelp">Resending sends the email again straight away: the kit manager's copy goes to <?= adminEsc($config['managerEmail']) ?>, the member's to <?= adminEsc($member['email']) ?>. The member's copy includes the bank details unless the order is Complete or Cancelled. Each resend is marked “(resent)” in its subject and recorded below with your name.</p>
                </section>

                <?php if ($emailCopies['reconstructed']): ?>
                <div class="adminNotice">This order was received before exact email copies were stored. Emails marked “Rebuilt” have been rebuilt from the order record and current club configuration, so details such as the address or bank instructions may differ from what was actually sent.</div>
                <?php endif; ?>
                <?php if (!$emailCopies['emails']): ?>
                <div class="adminDetailPanel">
                    <p class="adminHelp">No email has been attempted for this order yet.</p>
                </div>
                <?php endif; ?>
                <?php foreach (array_reverse($emailCopies['emails']) as $email): ?>
                <section class="adminDetailPanel adminKitEmail">
                    <h2><?= $email['recipient'] === 'manager' ? 'To Kit Manager' : 'To Member' ?> <span class="adminStatus"><?= adminEsc(adminKitMailLabel((string) $email['result'])) ?></span><?php if (!empty($email['resent'])): ?> <span class="adminStatus">Resent</span><?php endif; ?><?php if (!empty($email['reconstructed'])): ?> <span class="adminStatus">Rebuilt</span><?php endif; ?></h2>
                    <dl class="adminDetailGrid">
                        <div class="adminDetailSpanTwo">
                            <dt>To</dt>
                            <dd><?= adminEsc($email['to']) ?></dd>
                        </div>
                        <div class="adminDetailSpanTwo">
                            <dt><?= !empty($email['reconstructed']) ? 'Recorded' : 'Attempted' ?></dt>
                            <dd><?= adminEsc(adminDate($email['attemptedAt'] ?? null)) ?></dd>
                        </div>
                        <?php if (!empty($email['resent'])): ?><div class="adminDetailSpanTwo">
                            <dt>Resent By</dt>
                            <dd><?= adminEsc((string) ($email['actor'] ?? '')) ?></dd>
                        </div><?php endif; ?>
                        <div class="adminDetailWide">
                            <dt>Subject</dt>
                            <dd><?= adminEsc($email['subject']) ?></dd>
                        </div>
                        <?php foreach ($email['headers'] ?? [] as $header): ?>
                        <?php [$name, $value] = array_pad(explode(':', (string) $header, 2), 2, ''); ?>
                        <div class="adminDetailSpanTwo">
                            <dt><?= adminEsc($name) ?></dt>
                            <dd><?= adminEsc(trim($value)) ?></dd>
                        </div>
                        <?php endforeach; ?>
                    </dl>
                    <pre class="adminKitEmailBody"><?= adminEsc($email['body']) ?></pre>
                </section>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
