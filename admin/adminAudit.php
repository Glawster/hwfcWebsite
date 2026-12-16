<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/kitAdmin.php';

hwfcRequireAdmin();

const ADMIN_AUDIT_LIMIT = 500;

$tabs = ['accounts' => 'Accounts', 'signins' => 'Sign-ins', 'members' => 'Member Changes', 'kit' => 'Kit Order Changes'];
$tab = (string) ($_GET['tab'] ?? 'accounts');
if (!array_key_exists($tab, $tabs)) {
    $tab = 'accounts';
}
$who = substr(trim((string) ($_GET['who'] ?? '')), 0, 100);

$signInEvents = [
    'login_success' => 'Signed in',
    'login_failed' => 'Sign-in failed',
    'login_blocked' => 'Sign-in refused (locked)',
    'logout' => 'Signed out',
    'account_created' => 'Account created',
    'login_expired' => 'Sign-in refused (temporary password expired)',
    'password_reset' => 'Password reset by administrator',
    'password_changed' => 'Password changed by user',
    'password_change_failed' => 'Password change failed (wrong current password)',
    'email_changed' => 'Email address changed',
    'account_disabled' => 'Account disabled',
    'account_enabled' => 'Account enabled',
];

/** Turn stored event names such as admin_notes_updated into "Admin notes updated". */
function adminAuditLabel(string $event): string
{
    return ucfirst(str_replace('_', ' ', memberAuditDisplayKey($event)));
}

function adminAuditUrl(string $tab, string $who = ''): string
{
    return '/admin/adminAudit.php?tab=' . rawurlencode($tab) . ($who !== '' ? '&who=' . rawurlencode($who) : '');
}

$rows = [];
$accounts = [];
$error = null;
$truncated = false;
try {
    if ($tab === 'accounts') {
        $accounts = hwfcAdminListAccounts(hwfcMemberDb());
    } elseif ($tab === 'signins') {
        $sql = 'SELECT event_at AS at, username, ip, event_type AS event, actor FROM admin_login_log';
        $params = [];
        if ($who !== '') {
            $sql .= ' WHERE username = ? COLLATE NOCASE OR actor = ? COLLATE NOCASE';
            $params = [$who, $who];
        }
        $q = hwfcMemberDb()->prepare($sql . ' ORDER BY event_at DESC, id DESC LIMIT ' . (ADMIN_AUDIT_LIMIT + 1));
        $q->execute($params);
        $rows = $q->fetchAll();
    } elseif ($tab === 'members') {
        $q = hwfcMemberDb()->query(<<<'SQL'
            SELECT a.event_at AS at, a.event_type AS event, a.details, a.application_uuid AS uuid,
                   m.first_name AS firstName, m.last_name AS lastName, m.membership_id AS membershipId
            FROM membership_audit a
            LEFT JOIN membership_applications m ON m.application_uuid = a.application_uuid
            ORDER BY a.event_at DESC, a.id DESC
            SQL);
        foreach ($q as $row) {
            $details = json_decode((string) $row['details'], true);
            $row['actor'] = is_array($details) ? (string) ($details['actor'] ?? $details['who'] ?? '') : '';
            if ($who !== '' && strcasecmp($row['actor'], $who) !== 0) {
                continue;
            }
            $rows[] = $row;
            if (count($rows) > ADMIN_AUDIT_LIMIT) {
                break;
            }
        }
    } else {
        foreach (kitListOrders(kitLoadConfig()) as $order) {
            foreach (kitStatusHistory($order) as $entry) {
                $actor = (string) ($entry['actor'] ?? '');
                if ($who !== '' && strcasecmp($actor, $who) !== 0) {
                    continue;
                }
                $rows[] = ['at' => (string) ($entry['recordedAt'] ?? ''), 'date' => (string) ($entry['date'] ?? ''), 'reference' => (string) $order['reference'],
                    'name' => (string) ($order['member']['name'] ?? ''), 'status' => (string) ($entry['status'] ?? ''), 'from' => (string) ($entry['from'] ?? ''),
                    'note' => (string) ($entry['note'] ?? ''), 'actor' => $actor];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($b['at'], $a['at']));
    }
} catch (Throwable $e) {
    error_log('Admin audit failed: ' . $e->getMessage());
    $error = $tab === 'kit' ? 'Kit orders could not be read. Check HWFC_KIT_CONFIG and the private order storage.' : 'The audit records could not be read. Check HWFC_MEMBER_DB.';
}
if (count($rows) > ADMIN_AUDIT_LIMIT) {
    $rows = array_slice($rows, 0, ADMIN_AUDIT_LIMIT);
    $truncated = true;
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Audit | HWFC Administration</title>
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
        <div class="adminShell adminTabbedMember">
            <p><a class="textLink" href="/admin/">← Back To Administration</a></p>
            <p class="eyebrow">Access</p>
            <h1>Audit</h1>
            <p class="lead">Who has access, every sign-in and account change, and who changed members and kit orders. Newest first.</p>

            <nav class="adminMemberTabs" aria-label="Audit sections">
                <?php foreach ($tabs as $key => $label): ?>
                <a href="<?= adminEsc(adminAuditUrl($key, $key === 'accounts' ? '' : $who)) ?>" class="adminMemberTab<?= $tab === $key ? ' adminMemberTabActive' : '' ?>" <?= $tab === $key ? ' aria-current="page"' : '' ?>><?= adminEsc($label) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="adminMemberTabContent">
                <?php if ($error !== null): ?>
                <div class="adminError" role="alert"><?= adminEsc($error) ?></div>
                <?php elseif ($tab === 'accounts'): ?>
                <section class="adminPanel" aria-labelledby="accountsHeading">
                    <div class="adminPanelHeader">
                        <h2 id="accountsHeading">Administrator Accounts</h2>
                        <p>Everyone with an active account can use every part of the administration area. Select a username to see their activity.</p>
                    </div>
                    <?php if (!$accounts): ?>
                    <div class="adminEmpty">No administrator accounts exist yet.</div>
                    <?php else: ?>
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Password Changed</th>
                                    <th>Last Sign-In</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($accounts as $account): ?>
                                <tr>
                                    <td><a class="adminTableLink" href="<?= adminEsc(adminAuditUrl('signins', (string) $account['username'])) ?>"><?= adminEsc($account['username']) ?></a></td>
                                    <td><?= adminEsc((string) ($account['email'] ?? '') ?: '—') ?></td>
                                    <td><span class="adminStatus"><?= $account['active'] ? 'Active' : 'Disabled' ?></span><?php if ($account['active'] && $account['mustChangePassword']): ?>
                                        <span class="adminStatus"><?= $account['temporaryExpiresAt'] && strtotime((string) $account['temporaryExpiresAt']) < time() ? 'Temporary password expired' : 'Temporary password' ?></span><?php endif; ?>
                                    </td>
                                    <td><?= adminEsc(adminDate($account['createdAt'])) ?></td>
                                    <td><?= adminEsc(adminDate($account['passwordChangedAt'])) ?></td>
                                    <td><?= adminEsc($account['lastLoginAt'] ? adminDate($account['lastLoginAt']) : 'Never') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </section>
                <section class="adminDetailPanel">
                    <h2>Managing Accounts</h2>
                    <p>Accounts are managed on the server, from the site folder in cPanel Terminal or over SSH. Full instructions are in <code>documentation/adminAccessOperations.md</code>. There is no delete: disable accounts that are no longer needed so their audit history still identifies them.</p>
                    <pre class="adminKitEmailBody">php scripts/createAdmin.php --confirm --email ADDRESS firstname.lastname  # add, and email a temporary password
php scripts/createAdmin.php --confirm --reset firstname.lastname          # email a new temporary password
php scripts/createAdmin.php --confirm --email ADDRESS --reset firstname.lastname  # change their email, then reset
php scripts/createAdmin.php --confirm --disable firstname.lastname  # remove access
php scripts/createAdmin.php --confirm --enable firstname.lastname   # restore access
php scripts/createAdmin.php --list              # list accounts</pre>
                </section>
                <?php else: ?>
                <form method="get" action="/admin/adminAudit.php" class="adminInlinePreferenceForm adminKitFilter">
                    <input type="hidden" name="tab" value="<?= adminEsc($tab) ?>">
                    <div><label for="auditWho">Who</label><input id="auditWho" name="who" maxlength="100" value="<?= adminEsc($who) ?>" placeholder="Any administrator"></div>
                    <button class="button buttonSecondary" type="submit">Filter</button>
                </form>
                <?php if ($who !== ''): ?><p class="adminHelp">Showing records for <strong><?= adminEsc($who) ?></strong>. <a class="textLink" href="<?= adminEsc(adminAuditUrl($tab)) ?>">Show everyone</a></p><?php endif; ?>
                <?php if ($truncated): ?><p class="adminHelp">Showing the newest <?= ADMIN_AUDIT_LIMIT ?> records. Filter by administrator to see further back.</p><?php endif; ?>

                <?php if (!$rows): ?>
                <div class="adminEmpty adminPanel">No records<?= $who !== '' ? ' for this administrator' : '' ?> yet.</div>
                <?php elseif ($tab === 'signins'): ?>
                <section class="adminPanel">
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th>When</th>
                                    <th>Event</th>
                                    <th>Username</th>
                                    <th>Changed By</th>
                                    <th>From</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?= adminEsc(adminDate($row['at'])) ?></td>
                                    <td><span class="adminStatus"><?= adminEsc($signInEvents[$row['event']] ?? adminAuditLabel((string) $row['event'])) ?></span></td>
                                    <td><?= adminEsc($row['username']) ?></td>
                                    <td><?= adminEsc($row['actor'] ?? '') ?: '—' ?></td>
                                    <td><?= adminEsc($row['ip'] === 'cli' ? 'Server command line' : $row['ip']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
                <p class="adminHelp">Usernames typed at a failed sign-in are recorded as entered, so they may not be real accounts.</p>
                <?php elseif ($tab === 'members'): ?>
                <section class="adminPanel">
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th>When</th>
                                    <th>Change</th>
                                    <th>Member</th>
                                    <th>By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                <?php $name = trim((string) $row['firstName'] . ' ' . (string) $row['lastName']); ?>
                                <tr>
                                    <td><?= adminEsc(adminDate($row['at'])) ?></td>
                                    <td><?= adminEsc(adminAuditLabel((string) $row['event'])) ?></td>
                                    <td><?php if ($name !== ''): ?><a class="adminTableLink" href="/admin/member.php?id=<?= adminEsc(rawurlencode((string) $row['uuid'])) ?>&amp;tab=history"><?= adminEsc($name) ?></a><?= $row['membershipId'] ? ' · ' . adminEsc($row['membershipId']) : '' ?><?php else: ?>Deleted record<?php endif; ?></td>
                                    <td><?= adminEsc($row['actor'] !== '' ? $row['actor'] : 'Member or website') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
                <p class="adminHelp">Open a member to see the full details of each change on their History tab.</p>
                <?php else: ?>
                <section class="adminPanel">
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th>Recorded</th>
                                    <th>Order</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Note</th>
                                    <th>By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?= adminEsc(adminDate($row['at'])) ?></td>
                                    <td><a class="adminTableLink" href="<?= adminEsc(adminKitOrderUrl($row['reference'], 'status')) ?>"><?= adminEsc($row['reference']) ?></a><br><small><?= adminEsc($row['name']) ?></small></td>
                                    <td><span class="adminStatus"><?= adminEsc($row['status']) ?></span><?php if ($row['from'] !== '' && $row['from'] !== $row['status']): ?><br><small>from <?= adminEsc($row['from']) ?></small><?php endif; ?></td>
                                    <td><?= adminEsc(adminDay($row['date'])) ?></td>
                                    <td class="adminKitNote"><?= nl2br(adminEsc($row['note'] !== '' ? $row['note'] : '—')) ?></td>
                                    <td><?= adminEsc($row['actor']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
