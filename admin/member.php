<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberDb.php';
require_once __DIR__ . '/../members/lib/memberContacts.php';
require_once __DIR__ . '/../members/lib/conductDeclaration.php';

hwfcRequireAdmin();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
}
$flash = $_SESSION['admin_flash'] ?? null;
$error = $_SESSION['admin_error'] ?? null;
unset($_SESSION['admin_flash'], $_SESSION['admin_error']);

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

function adminDisplayDate(?string $iso): string
{
    $value = trim((string) $iso);
    if ($value === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))->format('d M Y');
    } catch (Throwable) {
        return $value;
    }
}

function adminAuditColumns(?string $json): array
{
    $columns = ['from' => [], 'to' => [], 'who' => []];
    $details = json_decode((string) $json, true);
    if (!is_array($details)) {
        if ($json !== null && $json !== '') {
            $columns['to']['Recorded details'] = $json;
        }
        return $columns;
    }
    foreach ($details as $key => $value) {
        $key = (string) $key;
        $column = 'to';
        if (in_array($key, ['actor', 'who'], true)) {
            $column = 'who';
        } elseif (preg_match('/^from(?:_|[A-Z]|$)|(?:Before|_before)$/', $key)) {
            $column = 'from';
        }
        $label = preg_replace('/^(?:from|to)(?:_|(?=[A-Z]))|(?:Before|After|_before|_after)$/', '', $key);
        $label = ucfirst(str_replace('_', ' ', (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', (string) $label)));
        $columns[$column][$label] = is_bool($value) ? ($value ? 'Yes' : 'No')
            : ($value === null || $value === '' ? 'Not set'
                : (is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
    }
    return $columns;
}

/**
 * One History event as aligned rows: each row pairs a field's From and To values (either may
 * be null), so a changed value lines up with what it changed from. The member's own Membership
 * ID is context, not a change, so it is shown only when it was assigned or changed.
 */
function adminAuditRows(?string $json, string $eventType): array
{
    $columns = adminAuditColumns($json);
    if ($eventType !== 'application_accepted' && !isset($columns['from']['Membership Id'])) {
        unset($columns['to']['Membership Id']);
    }
    $rows = [];
    foreach (array_unique(array_merge(array_keys($columns['from']), array_keys($columns['to']))) as $label) {
        $rows[] = ['label' => (string) $label, 'from' => $columns['from'][$label] ?? null, 'to' => $columns['to'][$label] ?? null];
    }
    return ['rows' => $rows, 'who' => $columns['who']];
}

$uuid = trim((string) ($_GET['id'] ?? ''));
if (!preg_match('/^[a-f0-9]{32}$/', $uuid)) {
    http_response_code(404);
    exit('Application not found.');
}

$allowedTabs = ['details', 'dates', 'notes', 'history', 'dataProtection'];
$activeTab = trim((string) ($_GET['tab'] ?? 'details'));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'details';
}

$contactEditAvailable = false;
try {
    $db = hwfcMemberDb();
    hwfcMembershipLapsesApply($db);
    $stmt = $db->prepare(<<<'SQL'
        SELECT application_uuid AS applicationUuid,
               membership_id AS membershipId,
               first_name AS firstName,
               last_name AS lastName,
               preferred_name AS preferredName,
               date_of_birth AS dateOfBirth,
               address,
               postcode,
               email,
               phone,
               preferred_contact AS preferredContact,
               photo_consent AS photoConsent,
               privacy_version AS privacyVersion,
               code_of_conduct_version AS codeOfConductVersion,
               code_of_conduct_accepted_at AS codeOfConductAcceptedAt,
               admin_notes AS adminNotes,
               form_answers AS formAnswers,
               member_since_date AS memberSinceDate,
               membership_start_date AS membershipStartDate,
               membership_expiry_date AS membershipExpiryDate,
               submitted_at AS submittedAt,
               updated_at AS updatedAt,
               status
        FROM membership_applications
        WHERE application_uuid = :uuid
        LIMIT 1
        SQL);
    $stmt->execute([':uuid' => $uuid]);
    $application = $stmt->fetch();

    $returningMatches = $application && $application['status'] === 'Pending' ? hwfcMemberReturningMatchesFind($db, $uuid) : [];
    // REQ-015: a Pending record still missing details can have its name and contact changed on their own.
    $contactRecord = $application ? memberContactEditRecord($db, $uuid) : null;
    $contactEditAvailable = $contactRecord !== null && memberContactEditEligible($contactRecord);

    $acceptanceSince = '';
    $acceptanceStart = '';
    $existingApplication = false;
    if ($application && $application['status'] === 'Pending') {
        $existingApplication = memberRecordFromOtherSource($db, $uuid);
        $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
        $acceptanceStart = (string) ($application['membershipStartDate'] ?? '');
        $acceptanceSince = (string) ($application['memberSinceDate'] ?? '');
        if (!$existingApplication && $acceptanceStart === '' && $acceptanceSince === '') {
            $acceptanceStart = $today;
            $acceptanceSince = $today;
        }
    }

    $auditHistory = [];
    if ($activeTab === 'history') {
        $auditStmt = $db->prepare('SELECT event_type, event_at, details FROM membership_audit WHERE application_uuid = :uuid ORDER BY event_at DESC, id DESC');
        $auditStmt->execute([':uuid' => $uuid]);
        $auditHistory = $auditStmt->fetchAll();
    }
} catch (Throwable $e) {
    error_log('Admin membership detail failed: ' . $e->getMessage());
    http_response_code(500);
    exit('The membership database could not be read.');
}

if (!$application) {
    http_response_code(404);
    exit('Application not found.');
}

function memberTabUrl(string $uuid, string $tab): string
{
    return '/admin/member.php?id=' . rawurlencode($uuid) . '&tab=' . rawurlencode($tab);
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Member Details | HWFC Administration</title>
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
            <p><a class="textLink" href="/admin/members.php">← Back To Members</a></p>
            <p class="eyebrow">Member Record</p>
            <h1><?= adminEsc(trim($application['firstName'] . ' ' . $application['lastName'])) ?></h1>
            <p class="adminMeta">Reference <?= adminEsc(adminReference((string) $application['applicationUuid'])) ?> · Status <?= adminEsc($application['status']) ?><?php if ($application['membershipId']): ?> · <?= adminEsc($application['membershipId']) ?><?php endif; ?></p>

            <?php if ($flash): ?><div class="adminSuccess" role="status"><?= adminEsc($flash) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="adminError" role="alert"><?= adminEsc($error) ?></div><?php endif; ?>

            <nav class="adminMemberTabs" aria-label="Member record sections">
                <?php foreach ([
                'details' => 'Member Details',
                'dates' => 'Date Details',
                'notes' => 'Notes',
                'history' => 'History',
                'dataProtection' => 'Data Protection',
            ] as $tabKey => $tabLabel): ?>
                <a href="<?= adminEsc(memberTabUrl($uuid, $tabKey)) ?>" class="adminMemberTab<?= $activeTab === $tabKey ? ' adminMemberTabActive' : '' ?>" <?= $activeTab === $tabKey ? ' aria-current="page"' : '' ?>><?= adminEsc($tabLabel) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="adminMemberTabContent">
                <?php if ($activeTab === 'details'): ?>
                <?php if ($application['status'] === 'Pending'): ?>
                <section class="adminActionPanel" aria-labelledby="applicationActionsHeading">
                    <h2 id="applicationActionsHeading">Application Actions</h2>
                    <p>Accepting assigns the next available HWFC Membership ID. Rejecting records the application as rejected and does not issue a Membership ID.</p>
                    <form method="post" action="/admin/applicationStatus.php" class="adminMembershipForm">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <input type="hidden" name="action" value="accept">
                        <div class="adminFormGrid">
                            <label>Member Since
                                <input type="date" name="memberSinceDate" value="<?= adminEsc($acceptanceSince) ?>">
                            </label>
                            <label>Membership Start Date
                                <input type="date" name="membershipStartDate" value="<?= adminEsc($acceptanceStart) ?>">
                            </label>
                            <div>
                                <strong>Expiry Date</strong>
                                <p>Calculated on acceptance.</p>
                            </div>
                            <div>
                                <strong>Membership Status</strong>
                                <p>Active, or Lapsed if the membership has expired.</p>
                            </div>
                        </div>
                        <p class="adminHelp">
                            Confirm the actual membership dates before accepting. Member Since is when
                            the member first joined; the start date is the latest annual subscription.
                            Expiry is one year after the start date, less a day. A blank Member Since
                            defaults to the start date. Leave unknown dates blank; acceptance does not
                            confirm payment. With no start date, automatic lapsing is unavailable.
                        </p>
                        <button class="button buttonPrimary" type="submit">Accept Application</button>
                    </form>
                    <div class="adminActionRow adminSectionAction">
                        <form method="post" action="/admin/applicationStatus.php">
                            <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                            <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                            <input type="hidden" name="action" value="reject">
                            <button class="button buttonSecondary" type="submit">Reject Application</button>
                        </form>
                    </div>
                </section>
                <?php if ($returningMatches): ?>
                <section class="adminActionPanel adminReturningMember" aria-labelledby="returningMemberHeading">
                    <h2 id="returningMemberHeading">Possible Returning Member</h2>
                    <p>This application may be from someone who is already a member. If it is the same person, rejoin them instead of accepting: their existing record and Membership ID are kept, this application's details replace the old ones, Member Since stays the same, and this application is merged into that record. This cannot be undone.</p>
                    <?php foreach ($returningMatches as $match): ?>
                    <form method="post" action="/admin/memberRejoin.php" class="adminRejoinForm">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <input type="hidden" name="member" value="<?= adminEsc($match['applicationUuid']) ?>">
                        <p><a class="adminTableLink" href="<?= adminEsc(memberTabUrl((string) $match['applicationUuid'], 'details')) ?>"><?= adminEsc(trim($match['firstName'] . ' ' . $match['lastName'])) ?> · <?= adminEsc($match['membershipId']) ?></a>
                            — <?= adminEsc($match['status']) ?><?php if ($match['membershipExpiryDate']): ?>, expiry <?= adminEsc(adminDisplayDate($match['membershipExpiryDate'])) ?><?php endif; ?><?php if ($match['memberSinceDate']): ?>, member since <?= adminEsc(adminDisplayDate($match['memberSinceDate'])) ?><?php endif; ?>
                            <small>(matched by <?= adminEsc(implode(' and ', array_filter([(int) $match['nameMatch'] ? 'name and date of birth' : '', (int) $match['emailMatch'] ? 'email address' : '']))) ?>)</small>
                        </p>
                        <div class="adminActionRow">
                            <label>New Membership Start Date
                                <input type="date" name="membershipStartDate" value="<?= adminEsc((new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d')) ?>" required>
                            </label>
                            <button class="button buttonPrimary" type="submit">Rejoin As <?= adminEsc($match['membershipId']) ?></button>
                        </div>
                    </form>
                    <?php endforeach; ?>
                </section>
                <?php endif; ?>
                <?php elseif ($application['status'] === 'Active' && $application['membershipId']): ?>
                <section class="adminActionPanel" aria-labelledby="applicationActionsHeading">
                    <h2 id="applicationActionsHeading">Application Actions</h2>
                    <p>If this application was accepted by mistake, undoing acceptance returns it to Pending and releases Membership ID <?= adminEsc($application['membershipId']) ?> for reuse.</p>
                    <form method="post" action="/admin/applicationStatus.php">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <input type="hidden" name="action" value="undoAcceptance">
                        <button class="button buttonSecondary" type="submit">Undo Acceptance</button>
                    </form>
                </section>
                <?php elseif ($application['status'] === 'Rejected'): ?>
                <section class="adminActionPanel" aria-labelledby="applicationActionsHeading">
                    <h2 id="applicationActionsHeading">Application Actions</h2>
                    <p>If this application was rejected by mistake, undoing rejection returns it to Pending so it can be reviewed again.</p>
                    <form method="post" action="/admin/applicationStatus.php">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <input type="hidden" name="action" value="undoRejection">
                        <button class="button buttonSecondary" type="submit">Undo Rejection</button>
                    </form>
                </section>
                <?php endif; ?>

                <section class="adminDetailPanel">
                    <h2>Member Details</h2>
                    <dl class="adminDetailGrid adminMemberDetailGrid">
                        <div>
                            <dt>First Name</dt>
                            <dd><?= adminEsc($application['firstName']) ?></dd>
                        </div>
                        <div>
                            <dt>Last Name</dt>
                            <dd><?= adminEsc(hwfcNotSupplied($application['lastName'])) ?></dd>
                        </div>
                        <div>
                            <dt>Preferred Name</dt>
                            <dd><?= adminEsc($application['preferredName'] ?: '—') ?></dd>
                        </div>
                        <?php if ($application['membershipId']): ?><div>
                            <dt>Membership ID</dt>
                            <dd><strong><?= adminEsc($application['membershipId']) ?></strong></dd>
                        </div><?php endif; ?>
                        <div class="adminDetailRowStart adminMemberDob">
                            <dt>Date Of Birth</dt>
                            <dd><?= adminEsc(hwfcNotSupplied(trim((string) $application['dateOfBirth']) === '' ? '' : adminDisplayDate($application['dateOfBirth']))) ?></dd>
                        </div>
                        <div class="adminDetailSpanThree adminDetailRowStart adminMemberAddress">
                            <dt>Home Address</dt>
                            <dd><?= nl2br(adminEsc(hwfcNotSupplied($application['address']))) ?></dd>
                        </div>
                        <div class="adminMemberPostcode">
                            <dt>Postcode</dt>
                            <dd><?= adminEsc(hwfcNotSupplied($application['postcode'])) ?></dd>
                        </div>
                        <div class="adminDetailRowStart adminMemberEmail">
                            <dt>Email</dt>
                            <dd><?= adminEsc(hwfcNotSupplied($application['email'])) ?></dd>
                        </div>
                        <div class="adminMemberTelephone">
                            <dt>Telephone</dt>
                            <dd><?= adminEsc(hwfcNotSupplied($application['phone'])) ?></dd>
                        </div>
                        <div class="adminMemberContact">
                            <dt>Preferred Contact</dt>
                            <dd><?= adminEsc(hwfcNotSupplied(match ((string) $application['preferredContact']) {
                                'whatsapp' => 'WhatsApp',
                                'text' => 'Text Message',
                                'phone' => 'Phone Call',
                                default => ucfirst((string) $application['preferredContact']),
                            })) ?></dd>
                        </div>
                    </dl>
                    <p class="adminHelp">Edit Details changes these details, the emergency contacts, health information and photography consent. Each change is recorded in History.</p>
                    <?php if ($contactEditAvailable): ?>
                    <p class="adminHelp">This record is missing details. Edit Contact Details changes just the name, email and telephone number without completing the rest.</p>
                    <?php endif; ?>
                    <p class="buttonRow"><a class="button buttonPrimary" href="/admin/memberEdit.php?id=<?= adminEsc(rawurlencode($uuid)) ?>">Edit Details</a><?php if ($contactEditAvailable): ?> <a class="button buttonSecondary" href="/admin/memberContactEdit.php?id=<?= adminEsc(rawurlencode($uuid)) ?>">Edit Contact Details</a><?php endif; ?></p>
                </section>

                <section class="adminDetailPanel" aria-labelledby="formAnswersHeading">
                    <h2 id="formAnswersHeading">Form Answers</h2>
                    <?php if (trim((string) ($application['formAnswers'] ?? '')) === ''): ?>
                    <p class="adminHelp">No member responses form answers are recorded for this member.</p>
                    <?php else: ?>
                    <p class="adminFormAnswers"><?= nl2br(adminEsc($application['formAnswers'])) ?></p>
                    <p class="adminHelp">Answers from the member responses Google Form. Change them by importing an edited export with update mode on the Member Import/Export page.</p>
                    <?php endif; ?>
                </section>

                <div class="adminNotice">Emergency contacts and health information are not shown on this tab. Open <strong>Edit Details</strong> to see or change them.</div>

                <?php elseif ($activeTab === 'dates'): ?>
                <section class="adminDetailPanel">
                    <h2>Date Details</h2>
                    <?php if (!$application['membershipId']): ?>
                    <p class="adminHelp">Membership dates become available after the application is accepted and a Membership ID is assigned.</p>
                    <?php else: ?>
                    <dl class="adminDetailGrid">
                        <div>
                            <dt>Membership Status</dt>
                            <dd><?= adminEsc($application['status']) ?></dd>
                        </div>
                        <div>
                            <dt>Member Since</dt>
                            <dd><?= adminEsc(adminDisplayDate($application['memberSinceDate'])) ?></dd>
                        </div>
                        <div>
                            <dt>Membership Start</dt>
                            <dd><?= adminEsc(adminDisplayDate($application['membershipStartDate'])) ?></dd>
                        </div>
                        <div>
                            <dt>Expiry Date</dt>
                            <dd><?= adminEsc(adminDisplayDate($application['membershipExpiryDate'])) ?></dd>
                        </div>
                    </dl>
                    <?php if ($application['status'] === 'Lapsed' && filter_var($application['email'], FILTER_VALIDATE_EMAIL)): ?>
                    <div class="adminActionRow adminSectionAction">
                        <a class="button buttonPrimary" href="/admin/memberRenewalReminder.php?id=<?= adminEsc(rawurlencode($uuid)) ?>">Send Renewal Reminder</a>
                    </div>
                    <?php endif; ?>

                    <?php if (in_array($application['status'], ['Active', 'Lapsed'], true)): ?>
                    <h3>Change Membership Dates Or Status</h3>
                    <form method="post" action="/admin/memberMembership.php" class="adminMembershipForm">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <div class="adminFormGrid">
                            <label>Member Since
                                <input type="date" name="memberSinceDate" value="<?= adminEsc($application['memberSinceDate'] ?? '') ?>">
                            </label>
                            <label>Membership Start Date
                                <input type="date" name="membershipStartDate" value="<?= adminEsc($application['membershipStartDate'] ?? '') ?>">
                            </label>
                            <label>Membership Status
                                <select name="status">
                                    <?php foreach (['Active', 'Lapsed'] as $statusOption): ?>
                                    <option value="<?= adminEsc($statusOption) ?>" <?= $application['status'] === $statusOption ? ' selected' : '' ?>><?= adminEsc($statusOption) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <p class="adminHelp">Member Since is when they first joined the club and does not change when they renew; blank sets it to the start date. Membership Start Date is when they paid their latest yearly subscription. The expiry date is always one year after the start date, less a day. To renew, set the new start date. Members become Lapsed automatically once their expiry date has passed; a new start date that brings expiry to today or later makes a Lapsed member Active again. To make a member Active by hand, their expiry date must be today or later, or they must have no dates yet.</p>
                        <button class="button buttonPrimary" type="submit">Save Membership Dates</button>
                    </form>
                    <?php endif; ?>
                    <?php endif; ?>
                </section>

                <?php elseif ($activeTab === 'dataProtection'): ?>
                <section class="adminDetailPanel">
                    <h2>Data Protection</h2>
                    <p>Manage this member's privacy choices and data protection requests.</p>
                    <p><a class="textLink" href="/privacy/">View Club Privacy Notice →</a></p>
                    <h3>Subject Access Requests</h3>
                    <p>Prepare the information held about this member for review and disclosure. Data export currently uses the club's protected administration command-line tool.</p>
                    <h3>Data Correction</h3>
                    <p>Record requests to correct inaccurate personal information. Corrections currently use the protected administration command-line tool.</p>
                    <h3>Retention And Erasure</h3>
                    <p>Review the reason for retaining this member's information before processing a deletion request. Deletion currently uses the protected administration command-line tool; browser deletion and anonymisation are not yet available.</p>
                    <p class="adminHelp">Browser controls for these requests will be housed here as they become available.</p>
                </section>
                <section class="adminDetailPanel">
                    <h2>Privacy And Consent</h2>
                    <form method="post" action="/admin/memberPhotoConsent.php" class="adminInlinePreferenceForm">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <label>Photography / Publicity Consent
                            <select name="photoConsent">
                                <option value="1" <?= ((int) $application['photoConsent']) === 1 ? ' selected' : '' ?>>Yes</option>
                                <option value="0" <?= ((int) $application['photoConsent']) === 0 ? ' selected' : '' ?>>No</option>
                            </select>
                        </label>
                        <button class="button buttonPrimary" type="submit">Update Consent</button>
                    </form>
                    <dl class="adminDetailGrid">
                        <div>
                            <dt>Privacy Notice Version</dt>
                            <dd><?= adminEsc(hwfcNotSupplied($application['privacyVersion'])) ?></dd>
                        </div>
                        <div>
                            <dt>Code of Conduct</dt>
                            <dd><?= $application['codeOfConductAcceptedAt'] ? 'Accepted — version ' . adminEsc($application['codeOfConductVersion']) . ' on ' . adminEsc($application['codeOfConductAcceptedAt']) : 'Not recorded' ?></dd>
                            <?php if ($application['status'] !== 'Rejected' && ($application['codeOfConductVersion'] !== HWFC_CONDUCT_VERSION || !$application['codeOfConductAcceptedAt'])): ?>
                            <dd>
                                <form method="post" action="/admin/memberConduct.php">
                                    <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                                    <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                                    <input type="hidden" name="version" value="<?= adminEsc(HWFC_CONDUCT_VERSION) ?>">
                                    <label for="paperSignedDate">Paper Declaration Date</label>
                                    <input type="date" id="paperSignedDate" name="paperSignedDate" required>
                                    <p class="humanCheck"><input type="checkbox" id="paperEvidence" name="evidence" value="yes" required><label for="paperEvidence">I have checked the signed paper declaration against the current Code of Conduct (version <?= adminEsc(HWFC_CONDUCT_VERSION) ?>).</label></p>
                                    <button class="button buttonPrimary" type="submit">Record Paper Agreement</button>
                                </form>
                            </dd>
                            <?php endif; ?>
                        </div>
                        <div>
                            <dt>Submitted</dt>
                            <dd><?= adminEsc(adminDate((string) $application['submittedAt'])) ?></dd>
                        </div>
                        <div>
                            <dt>Last Updated</dt>
                            <dd><?= adminEsc(adminDate((string) $application['updatedAt'])) ?></dd>
                        </div>
                    </dl>
                </section>

                <?php elseif ($activeTab === 'history'): ?>
                <section class="adminDetailPanel">
                    <h2>History</h2>
                    <p class="adminHelp">All recorded audit events for this member, newest first. Events that were not recorded cannot be shown.</p>
                    <?php if (!$auditHistory): ?>
                    <p>No audit history has been recorded for this member.</p>
                    <?php else: ?>
                    <div class="adminTableWrap">
                        <table class="adminTable">
                            <thead>
                                <tr>
                                    <th scope="col">Date And Time</th>
                                    <th scope="col">Event</th>
                                    <th scope="col">From</th>
                                    <th scope="col">To</th>
                                    <th scope="col">Who</th>
                                </tr>
                            </thead>
                            <?php foreach ($auditHistory as $event): ?>
                            <tbody class="adminAuditGroup">
                                <?php $audit = adminAuditRows($event['details'], (string) $event['event_type']); ?>
                                <?php $parts = $audit['rows'] ?: [['label' => '', 'from' => null, 'to' => null, 'notSupplied' => true]]; ?>
                                <?php foreach ($parts as $index => $part): ?>
                                <tr>
                                    <?php if ($index === 0): ?>
                                    <td rowspan="<?= count($parts) ?>"><?= adminEsc(adminDate((string) $event['event_at'])) ?></td>
                                    <td rowspan="<?= count($parts) ?>"><?= adminEsc(ucwords(str_replace('_', ' ', memberAuditDisplayKey((string) $event['event_type'])))) ?></td>
                                    <?php endif; ?>
                                    <?php if (!empty($part['notSupplied'])): ?>
                                    <td colspan="2"><?= adminEsc(HWFC_NOT_SUPPLIED) ?></td>
                                    <?php else: ?>
                                    <?php foreach (['from', 'to'] as $column): ?>
                                    <td>
                                        <?php if ($part[$column] !== null): ?>
                                        <dl class="adminAuditDetails">
                                            <dt><?= adminEsc($part['label']) ?></dt>
                                            <dd><?= adminEsc($part[$column]) ?></dd>
                                        </dl>
                                        <?php else: ?>
                                        —
                                        <?php endif; ?>
                                    </td>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                    <?php if ($index === 0): ?>
                                    <td rowspan="<?= count($parts) ?>"><?= $audit['who'] ? adminEsc(implode(', ', $audit['who'])) : '—' ?></td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <?php endforeach; ?>
                        </table>
                    </div>
                    <?php endif; ?>
                </section>

                <?php elseif ($activeTab === 'notes'): ?>
                <section class="adminDetailPanel">
                    <h2>Notes</h2>
                    <form method="post" action="/admin/memberNotes.php" class="adminNotesForm">
                        <input type="hidden" name="csrf" value="<?= adminEsc($_SESSION['admin_csrf']) ?>">
                        <input type="hidden" name="id" value="<?= adminEsc($uuid) ?>">
                        <label for="adminNotes">Internal free-form notes</label>
                        <textarea id="adminNotes" name="adminNotes" maxlength="5000" rows="6"><?= adminEsc($application['adminNotes'] ?? '') ?></textarea>
                        <p class="adminHelp">For club administration notes only. Avoid recording unnecessary sensitive information.</p>
                        <button class="button buttonPrimary" type="submit">Save Notes</button>
                    </form>
                </section>

                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
