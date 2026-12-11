<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/lib/adminGuides.php';

hwfcRequireAdmin();

$esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$guides = hwfcAdminGuides();
$key = (string) ($_GET['guide'] ?? '');
$guide = $guides[$key] ?? null;
$title = 'Admin Guides';
$body = null;

if ($key !== '' && $guide === null) {
    http_response_code(404);
} elseif ($guide !== null) {
    $markdown = @file_get_contents(hwfcAdminGuidePath($guide[0]));
    if ($markdown === false) {
        http_response_code(503);
    } else {
        [$heading, $body] = hwfcAdminGuideRender($markdown);
        $title = $heading !== '' ? $heading : $guide[1];
    }
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $esc($title) ?> | HWFC Administration</title>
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
            <?php if ($guide !== null): ?>
            <p><a class="textLink" href="/admin/guides.php">← Back To Admin Guides</a></p>
            <p class="eyebrow">Admin Guide</p>
            <h1><?= $esc($title) ?></h1>
            <?php if ($body === null): ?>
            <div class="adminError" role="alert">This guide could not be loaded.</div>
            <?php else: ?>
            <article class="adminDetailPanel adminGuide"><?= $body ?></article>
            <?php endif; ?>
            <?php else: ?>
            <p><a class="textLink" href="/admin/">← Back To Administration</a></p>
            <p class="eyebrow">Help</p>
            <h1>Admin Guides</h1>
            <?php if ($key !== ''): ?><div class="adminError" role="alert">That guide does not exist.</div><?php endif; ?>
            <?php foreach (HWFC_ADMIN_GUIDE_GROUPS as $group => $items): ?>
            <section>
                <div class="sectionHeading">
                    <div>
                        <h2><?= $esc($group) ?></h2>
                    </div>
                </div>
                <div class="adminPlaceholderGrid">
                    <?php foreach ($items as $itemKey => [, $itemTitle, $summary]): ?>
                    <article class="adminPlaceholder adminTile">
                        <h3><?= $esc($itemTitle) ?></h3>
                        <p><?= $esc($summary) ?></p>
                        <p><a class="textLink" href="/admin/guides.php?guide=<?= $esc($itemKey) ?>">Read Guide →</a></p>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
