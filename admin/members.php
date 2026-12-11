<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberDb.php';

hwfcRequireAdmin();

$applications = [];
$counts = [
    'total' => 0,
    'pending' => 0,
    'active' => 0,
    'lapsed' => 0,
    'rejected' => 0,
];
$error = null;

try {
    $db = hwfcMemberDb();
    hwfcMembershipLapsesApply($db);
    $applications = $db->query(<<<'SQL'
        SELECT application_uuid AS applicationUuid,
               membership_id AS membershipId,
               first_name AS firstName,
               last_name AS lastName,
               email,
               phone,
               code_of_conduct_version AS conductVersion,
               code_of_conduct_accepted_at AS conductAt,
               status,
               submitted_at AS submittedAt
        FROM membership_applications
        ORDER BY submitted_at DESC, id DESC
        SQL)->fetchAll();

    foreach ($applications as $application) {
        $counts['total']++;
        $key = strtolower((string) $application['status']);
        if (array_key_exists($key, $counts)) {
            $counts[$key]++;
        }
    }

} catch (Throwable $e) {
    $error = 'The membership database could not be read. Check HWFC_MEMBER_DB and SQLite support.';
    error_log('Admin member list failed: ' . $e->getMessage());
}

function adminEsc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function adminReference(string $uuid): string
{
    return strtoupper(substr($uuid, 0, 10));
}

function adminDate(string $iso): string
{
    try {
        return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Europe/London'))->format('d M Y H:i');
    } catch (Throwable) {
        return $iso;
    }
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Members | HWFC Administration</title>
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
            <p class="eyebrow">Members</p>
            <h1>Members</h1>
            <p class="lead">Every member record, newest first. Open a member to review their application, change membership dates and see their history.</p>

            <div class="adminSummaryGrid" aria-label="Membership summary">
                <div class="adminSummaryCard"><span>Member Records</span><strong><?= $counts['total'] ?></strong></div>
                <div class="adminSummaryCard"><span>Pending</span><strong><?= $counts['pending'] ?></strong></div>
                <div class="adminSummaryCard"><span>Active</span><strong><?= $counts['active'] ?></strong></div>
                <div class="adminSummaryCard"><span>Lapsed</span><strong><?= $counts['lapsed'] ?></strong></div>
                <div class="adminSummaryCard"><span>Rejected</span><strong><?= $counts['rejected'] ?></strong></div>
            </div>

            <p><a class="textLink" href="/admin/conductReview.php">Review Code of Conduct declarations</a></p>
            <section class="adminPanel" aria-labelledby="memberDetailsHeading">
                <div class="adminPanelHeader">
                    <h2 id="memberDetailsHeading">Member Records</h2>
                    <p>Select a member to open their details. Health and emergency-contact information is only shown on the member record.</p>
                    <?php if ($applications): ?>
                    <div class="adminKitFilter adminMemberSearch">
                        <label for="memberSearch">Search</label>
                        <input id="memberSearch" type="search" placeholder="Name, email, telephone or Membership ID" autocomplete="off">
                        <label for="conductFilter">Code of Conduct</label><select id="conductFilter">
                            <option value="">All</option>
                            <option value="accepted">Accepted</option>
                            <option value="outstanding">Outstanding</option>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($error !== null): ?>
                <div class="adminError" role="alert"><?= adminEsc($error) ?></div>
                <?php elseif (!$applications): ?>
                <div class="adminEmpty">No member records have been submitted to this database yet.</div>
                <?php else: ?>
                <div class="adminTableWrap">
                    <table class="adminTable">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Telephone</th>
                                <th>Status</th>
                                <th>Submitted</th>
                                <th>Membership ID</th>
                                <th>Code of Conduct</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $application): ?>
                            <?php $detailUrl = '/admin/member.php?id=' . rawurlencode((string) $application['applicationUuid']); ?>
                            <tr class="adminClickableRow" data-conduct="<?= $application['conductAt'] && $application['conductVersion'] === '1' ? 'accepted' : 'outstanding' ?>" data-href="<?= adminEsc($detailUrl) ?>" tabindex="0" role="link" aria-label="Open <?= adminEsc(trim($application['firstName'] . ' ' . $application['lastName'])) ?>">
                                <td><?= adminEsc(adminReference((string) $application['applicationUuid'])) ?></td>
                                <td><a class="adminTableLink" href="<?= adminEsc($detailUrl) ?>"><?= adminEsc(trim($application['firstName'] . ' ' . $application['lastName'])) ?></a></td>
                                <td><?= adminEsc($application['email']) ?></td>
                                <td><?= adminEsc($application['phone']) ?></td>
                                <td><span class="adminStatus"><?= adminEsc($application['status']) ?></span></td>
                                <td><?= adminEsc(adminDate((string) $application['submittedAt'])) ?></td>
                                <td><?= adminEsc($application['membershipId'] ?: '—') ?></td>
                                <td><?= $application['conductAt'] && $application['conductVersion'] === '1' ? 'Accepted' : 'Outstanding' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="adminEmpty" id="memberSearchEmpty" hidden>No members match this search.</div>
                <?php endif; ?>
            </section>

        </div>
    </main>
    <script>
        const search = document.getElementById('memberSearch');
        if (search) {
            const conductFilter = document.getElementById('conductFilter');
            const applyFilters = () => {
                const term = search.value.trim().toLowerCase();
                let shown = 0;
                document.querySelectorAll('.adminClickableRow').forEach((row) => {
                    const match = (term === '' || row.textContent.toLowerCase().includes(term)) && (!conductFilter.value || row.dataset.conduct === conductFilter.value);
                    row.hidden = !match;
                    if (match) shown++;
                });
                document.getElementById('memberSearchEmpty').hidden = shown > 0;
            };
            search.addEventListener('input', applyFilters);
            conductFilter.addEventListener('change', applyFilters);
        }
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
