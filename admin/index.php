<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/kitAdmin.php';
require_once __DIR__ . '/lib/adminGuides.php';

hwfcRequireAdmin();

require_once __DIR__ . '/../members/lib/memberIdentity.php';

$identityPending = null;
$pending = null;
$memberTotal = null;
try {
    $db = hwfcMemberDb();
    hwfcMembershipLapsesApply($db);
    memberIdentitySchema($db);
    $identityPending = (int) $db->query("SELECT COUNT(*) FROM member_identity_requests WHERE status = 'Pending'")->fetchColumn();
    $memberTotal = (int) $db->query('SELECT COUNT(*) FROM membership_applications')->fetchColumn();
    $pending = (int) $db->query("SELECT COUNT(*) FROM membership_applications WHERE status = 'Pending'")->fetchColumn();
} catch (Throwable $e) {
    error_log('Admin dashboard member summary failed: ' . $e->getMessage());
}

$openKitOrders = null;
try {
    $openKitOrders = count(array_filter(kitListOrders(kitLoadConfig()), fn ($order) => kitStatusIsOpen((string) ($order['status'] ?? ''))));
} catch (Throwable $e) {
    error_log('Admin dashboard kit summary failed: ' . $e->getMessage());
}

/** One dashboard tile; $stat is a short count line or null when unavailable. */
function adminTile(string $title, string $description, string $href, string $link, ?string $stat = null): string
{
    return '<article class="adminPlaceholder adminTile"><h3>' . adminEsc($title) . '</h3>'
        . ($stat !== null ? '<p class="adminTileStat">' . adminEsc($stat) . '</p>' : '')
        . '<p>' . adminEsc($description) . '</p><p><a class="textLink" href="' . adminEsc($href) . '">' . adminEsc($link) . ' →</a></p></article>';
}

$plural = fn (int $n, string $word) => $n . ' ' . $word . ($n === 1 ? '' : 's');
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administration | Hillsborough Walking Football Club</title>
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
            <p class="eyebrow">Administration Dashboard</p>
            <h1>Club Administration</h1>
            <?php if (($_GET['password'] ?? '') === 'changed'): ?><div class="adminSuccess" role="status">Your password has been changed. Welcome to the administration area.</div><?php endif; ?>
            <p class="lead">Manage members and kit orders, and review administrator activity.</p>

            <section aria-labelledby="clubToolsHeading">
                <div class="sectionHeading">
                    <div>
                        <p class="eyebrow">Club</p>
                        <h2 id="clubToolsHeading">Club Administration</h2>
                    </div>
                </div>
                <div class="adminPlaceholderGrid">
                    <?= adminTile('Members', 'Review applications, member details, membership dates, notes and history.', '/admin/members.php', 'Open Members',
                        $memberTotal !== null ? $plural($memberTotal, 'member record') . ' · ' . $pending . ' pending' : null) ?>
                    <?= adminTile(
                        'Kit Orders',
                        'Track kit orders through payment, supplier ordering and hand-over, and view the emails sent.',
                        '/admin/kitOrders.php',
                        'Open Kit Orders',
                        $openKitOrders !== null ? $plural($openKitOrders, 'open order') : null
                    ) ?>
                    <?= adminTile('Membership Details Change Requests', 'Review requests to change member names, dates of birth and registered emails.', '/admin/identityRequests.php', 'Review Requests', $identityPending !== null ? $identityPending . ' pending' : null) ?>
                    <?= adminTile('Member Import/Export', 'Import from the member responses Google Form, update from an edited export, export the register as CSV, or export phone contacts.', '/admin/memberImport.php', 'Open Member Import/Export') ?>
                </div>
            </section>

            <section aria-labelledby="accessToolsHeading">
                <div class="sectionHeading">
                    <div>
                        <p class="eyebrow">Access</p>
                        <h2 id="accessToolsHeading">Administrators And Audit</h2>
                    </div>
                </div>
                <div class="adminPlaceholderGrid">
                    <?= adminTile('Audit', 'See administrator accounts, sign-ins and account changes, and who changed members and kit orders.', '/admin/adminAudit.php', 'Open Audit') ?>
                </div>
            </section>

            <section aria-labelledby="guidesHeading">
                <div class="sectionHeading">
                    <div>
                        <p class="eyebrow">Help</p>
                        <h2 id="guidesHeading">Admin Guides</h2>
                    </div>
                </div>
                <div class="adminPlaceholderGrid">
                    <?php foreach (HWFC_ADMIN_GUIDE_GROUPS['For Club Officers'] as $guideKey => [, $guideTitle, $guideSummary]): ?>
                    <?= adminTile($guideTitle, $guideSummary, '/admin/guides.php?guide=' . $guideKey, 'Read Guide') ?>
                    <?php endforeach; ?>
                    <?= adminTile('All Guides', 'Every admin guide, including technical guides for the website administrator.', '/admin/guides.php', 'Open Admin Guides') ?>
                </div>
            </section>

            <section aria-labelledby="futureAdminHeading">
                <div class="sectionHeading">
                    <div>
                        <p class="eyebrow">Next Admin Functions</p>
                        <h2 id="futureAdminHeading">Planned Work</h2>
                    </div>
                </div>
                <div class="adminPlaceholderGrid">
                    <article class="adminPlaceholder">
                        <h3>Data Protection</h3>
                        <p>Subject-access export, correction and deletion/anonymisation workflows building on the existing GDPR tooling.</p>
                    </article>
                    <article class="adminPlaceholder">
                        <h3>Configuration</h3>
                        <p>Protected management of club settings already defined by the kit and membership requirements.</p>
                    </article>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
