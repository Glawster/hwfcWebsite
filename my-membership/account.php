<?php
declare(strict_types=1);
require_once __DIR__ . '/../members/lib/memberAuth.php';
require_once __DIR__ . '/../members/lib/memberPortal.php';
require_once __DIR__ . '/../members/lib/memberSelfService.php';
require_once __DIR__ . '/../members/lib/conductDeclaration.php';
memberAuthSessionStart();
try {
    $db = hwfcMemberDb();
    $identity = memberAuthRequire($db);
    // Ownership comes only from the signed-in identity; no request value selects a record.
    $summary = memberPortalSummary($db, (string) $identity['application_uuid']);
    if ($summary === null) {
        throw new RuntimeException('Signed-in member record not found.');
    }
    $conduct = hwfcConductEvidence($db, (string) $identity['application_uuid']);
    $conductCurrent = $conduct !== null && $conduct['code_of_conduct_version'] === HWFC_CONDUCT_VERSION && !empty($conduct['code_of_conduct_accepted_at']);
    $selfServiceRecord = memberSelfServiceRecord($db, (string) $identity['application_uuid']);
    $missing = $selfServiceRecord !== null ? memberSelfServiceMissing($selfServiceRecord) : [];
    $birthMissing = $selfServiceRecord !== null && memberSelfServiceDateOfBirthMissing($selfServiceRecord);
    $flash = is_string($_SESSION['memberFlash'] ?? null) ? $_SESSION['memberFlash'] : null;
    unset($_SESSION['memberFlash']);
} catch (Throwable $e) {
    error_log('My Membership dashboard unavailable.');
    http_response_code(503);
    exit('My Membership is temporarily unavailable.');
}
$activeNav = 'myMembership';
$esc = 'memberAuthEscape';
$notRecorded = 'Not recorded';
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Membership | HWFC</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/site-header.php'; ?>
    <main id="mainContent">
        <section class="pageHero">
            <div class="shell">
                <h1>My Membership</h1>
                <p class="heroLead">Hello <?= $esc($summary['greetingName']) ?>. You are securely signed in.</p>
            </div>
        </section>
        <section class="section">
            <div class="shell">
                <?php if ($flash !== null): ?>
                <div class="notice memberNotice" role="status"><strong><?= $esc($flash) ?></strong></div>
                <?php endif; ?>
                <?php if ($missing): ?>
                <div class="notice memberMissing" role="status">
                    <strong>Your record is missing some details:</strong> <?= $esc(implode(', ', $missing)) ?>. <a class="textLink" href="/my-membership/details.php">Add them now</a>.
                </div>
                <?php endif; ?>
                <?php if ($birthMissing): ?>
                <div class="notice memberMissing" role="status">Your date of birth is not recorded. <a class="textLink" href="/my-membership/identity.php">Request a membership details change</a>.</div>
                <?php endif; ?>
                <div class="memberDashboard">
                    <div class="memberDashboardDetails">
                        <h2>Membership Details</h2>
                        <p class="memberStanding<?= $summary['cardValid'] ? '' : ' memberStandingInactive' ?>" role="status"><?= $esc($summary['message']) ?></p>
                        <dl class="definitionList memberDetailList">
                            <?php if ($summary['status'] !== 'Pending'): ?>
                            <div>
                                <dt>Membership ID</dt>
                                <dd><?= $esc($summary['membershipId'] !== '' ? $summary['membershipId'] : $notRecorded) ?></dd>
                            </div>
                            <?php endif; ?>
                            <div>
                                <dt>Status</dt>
                                <dd><?= $esc($summary['status']) ?></dd>
                            </div>
                            <?php if ($summary['status'] !== 'Pending'): ?>
                            <div>
                                <dt>Member Since</dt>
                                <dd><?= $esc($summary['memberSince'] ?? $notRecorded) ?></dd>
                            </div>
                            <div>
                                <dt>Membership Start Date</dt>
                                <dd><?= $esc($summary['startDate'] ?? $notRecorded) ?></dd>
                            </div>
                            <div>
                                <dt>Expiry Date</dt>
                                <dd><?= $esc($summary['expiryDate'] ?? $notRecorded) ?></dd>
                            </div>
                            <?php endif; ?>
                        </dl>
                        <p class="formNote">If your membership details are wrong, please <a class="textLink" href="/contact/">contact the membership secretary</a>.</p>
                        <h2>Your Contact Details</h2>
                        <p>Check your address, telephone number, emergency contacts, health information and photography choice, and change them when they are out of date.</p>
                        <p><a class="button buttonPrimary" href="/my-membership/details.php">Update My Details</a></p>
                        <p><a class="textLink" href="/my-membership/identity.php">Request Membership Details Change</a></p>
                        <h2>Code Of Conduct</h2>
                        <p><a class="textLink" href="/code-of-conduct/" target="_blank" rel="noopener">Read the current Code of Conduct</a> (version <?= $esc(HWFC_CONDUCT_VERSION) ?>).</p>
                        <?php if ($conductCurrent): ?>
                        <p class="notice" role="status">Current Code of Conduct accepted on <?= $esc((string) $conduct['code_of_conduct_accepted_at']) ?>.</p>
                        <?php else: ?>
                        <form method="post" action="/my-membership/conduct.php">
                            <input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
                            <input type="hidden" name="version" value="<?= $esc(HWFC_CONDUCT_VERSION) ?>">
                            <p class="humanCheck"><input type="checkbox" id="conductAgreed" name="agreed" value="yes" required><label for="conductAgreed">I have read and agree to the current Code of Conduct.</label></p>
                            <button class="button buttonPrimary" type="submit">Record My Agreement</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($summary['cardValid']): ?>
                    <div class="memberCardColumn">
                        <h2>Virtual Membership Card</h2>
                        <article class="memberCard" aria-label="Virtual membership card">
                            <header class="memberCardHeader">
                                <img src="/assets/hwfc-logo.png" alt="" width="56" height="56">
                                <p class="memberCardClub">Hillsborough Walking Football Club</p>
                            </header>
                            <p class="memberCardName"><?= $esc($summary['cardName']) ?></p>
                            <dl class="memberCardFacts">
                                <div>
                                    <dt>Membership ID</dt>
                                    <dd><?= $esc($summary['membershipId']) ?></dd>
                                </div>
                                <div>
                                    <dt>Status</dt>
                                    <dd><?= $esc($summary['status']) ?></dd>
                                </div>
                                <div>
                                    <dt>Valid Until</dt>
                                    <dd><?= $esc((string) $summary['expiryDate']) ?></dd>
                                </div>
                            </dl>
                        </article>
                    </div>
                    <?php endif; ?>
                </div>
                <form class="memberSignOut" method="post" action="/my-membership/logout.php">
                    <input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
                    <button class="button buttonSecondary" type="submit">Sign Out</button>
                </form>
            </div>
        </section>
    </main>
    <?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body>
</html>
