<?php
declare(strict_types=1);
require_once __DIR__ . '/../members/lib/memberAuth.php';
require_once __DIR__ . '/../members/lib/memberPortal.php';
require_once __DIR__ . '/../members/lib/memberSelfService.php';
memberAuthSessionStart();
$errors = [];
$notice = null;
try {
    $db = hwfcMemberDb();
    $identity = memberAuthRequire($db);
    // Ownership comes only from the signed-in identity; no request value selects a record.
    $uuid = (string) $identity['application_uuid'];
    $record = memberSelfServiceRecord($db, $uuid);
    if ($record === null) {
        throw new RuntimeException('Signed-in member record not found.');
    }
    $values = memberSelfServiceFormValues($record);
    $pending = $identity['status'] === 'Pending';
    // Legacy flags can default to No even when an applicant never answered.
    // Require applicants to actively confirm both choices rather than assume.
    if ($pending) {
        $values['health_relevant'] = '';
        $values['photo_consent'] = '';
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        memberAuthCsrfCheck($_POST);
        $outcome = memberSelfServiceSave($db, $uuid, $_POST, is_string($_POST['version'] ?? null) ? $_POST['version'] : '');
        if (in_array($outcome['result'], ['saved', 'unchanged'], true)) {
            $_SESSION['memberFlash'] = $outcome['result'] === 'saved'
                ? 'Your details have been saved. Thank you for keeping them up to date.'
                : 'No changes were made to your details.';
            header('Location: /my-membership/account.php', true, 303);
            exit;
        }
        if ($outcome['result'] === 'forbidden') {
            http_response_code(403);
            exit('Member sign-in required.');
        }
        if ($outcome['result'] === 'stale') {
            // Show the record as it is now; the member checks it and saves again.
            http_response_code(409);
            $record = memberSelfServiceRecord($db, $uuid) ?? $record;
            $values = memberSelfServiceFormValues($record);
            if ($pending) {
                $values['health_relevant'] = '';
                $values['photo_consent'] = '';
            }
            $notice = 'Your details were changed by someone else after you opened this page, so nothing was saved. Please check the details below and make your changes again.';
        } else {
            http_response_code(422);
            $errors = $outcome['errors'];
            foreach (array_keys(HWFC_MEMBER_SELF_SERVICE_FIELDS) as $column) {
                $values[$column] = is_string($_POST[$column] ?? null) ? $_POST[$column] : '';
            }
        }
    }
    $version = memberSelfServiceVersion($record);
    $missing = memberSelfServiceMissing($record);
    $dateOfBirthMissing = memberSelfServiceDateOfBirthMissing($record);
} catch (Throwable $e) {
    error_log('My Membership details unavailable.');
    http_response_code(503);
    exit('My Membership is temporarily unavailable.');
}
$activeNav = 'myMembership';
$esc = 'memberAuthEscape';
$value = static fn (string $column): string => memberAuthEscape((string) ($values[$column] ?? ''));
$checked = static fn (string $column, string $option): string => ($values[$column] ?? '') === $option ? ' checked' : '';
$invalid = static fn (string $column): string => isset($errors[$column]) ? ' aria-invalid="true" aria-describedby="' . $column . 'Error"' : '';
$errorFor = static fn (string $column): string => isset($errors[$column])
    ? '<p class="formNote fieldError" id="' . $column . 'Error" role="alert">' . memberAuthEscape($errors[$column]) . '</p>' : '';
$textField = static function (string $column, string $label, string $attributes = '', bool $optional = false) use ($value, $invalid, $errorFor): string {
    $max = HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column] ?? 100;
    $note = $optional ? ' <span class="formNote">(optional)</span>' : '';
    return '<div class="field"><label for="' . $column . '">' . $label . $note . '</label><input id="' . $column . '" name="' . $column
        . '" value="' . $value($column) . '" maxlength="' . $max . '"' . $attributes . $invalid($column) . '>' . $errorFor($column) . '</div>';
};
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Update My Details | HWFC</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/site-header.php'; ?>
    <main id="mainContent">
        <section class="pageHero">
            <div class="shell">
                <h1>Update My Details</h1>
                <p class="heroLead">Check the details the club holds about you and correct anything that has changed.</p>
            </div>
        </section>
        <section class="section">
            <div class="shell">
                <?php if ($notice !== null): ?>
                <div class="notice noticeError" role="alert"><strong><?= $esc($notice) ?></strong></div>
                <?php elseif ($errors): ?>
                <div class="notice noticeError" role="alert"><strong>Nothing has been saved yet. Please correct the highlighted details and save again.</strong></div>
                <?php elseif ($missing): ?>
                <div class="notice memberMissing" role="status">
                    <strong>Your record is missing some details:</strong> <?= $esc(implode(', ', $missing)) ?>. Please add them below.
                </div>
                <?php endif; ?>
                <form class="memberDetailsForm" method="post" action="/my-membership/details.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
                    <input type="hidden" name="version" value="<?= $esc($version) ?>">
                    <h2>Your Details</h2>
                    <dl class="definitionList memberDetailList">
                        <div>
                            <dt>Name</dt>
                            <dd><?= $esc(trim($record['first_name'] . ' ' . $record['last_name'])) ?></dd>
                        </div>
                        <div>
                            <dt>Date Of Birth</dt>
                            <dd><?= $dateOfBirthMissing ? 'Not recorded' : $esc((string) memberPortalDateFormat((string) $record['date_of_birth'])) ?></dd>
                        </div>
                        <div>
                            <dt>Registered Email Address</dt>
                            <dd><?= $esc((string) $record['email']) ?></dd>
                        </div>
                        <div>
                            <dt>Membership ID</dt>
                            <dd><?= $pending ? 'Not allocated' : $esc((string) $record['membership_id']) ?></dd>
                        </div>
                    </dl>
                    <p class="formNote">To change your name, date of birth or registered email address, please <a class="textLink" href="/my-membership/identity.php">request a membership details change</a>.<?= $dateOfBirthMissing ? ' The club does not have your date of birth yet.' : '' ?></p>
                    <div class="formGrid">
                        <?= $textField('preferred_name', 'Preferred Name', ' autocomplete="nickname"', true) ?>
                        <div class="field fieldFull"><label for="address">Home Address</label><textarea id="address" name="address" rows="3" maxlength="300" autocomplete="street-address" <?= $invalid('address') ?>><?= $value('address') ?></textarea><?= $errorFor('address') ?></div>
                        <?= $textField('postcode', 'Postcode', ' autocomplete="postal-code"') ?>
                        <?= $textField('phone', 'Telephone Number', ' autocomplete="tel" inputmode="tel"') ?>
                        <div class="field"><label for="preferred_contact">Preferred Contact Method</label><select id="preferred_contact" name="preferred_contact" <?= $invalid('preferred_contact') ?>>
                                <option value="">Choose one</option>
                                <?php foreach (HWFC_MEMBER_PREFERRED_CONTACTS as $option => $label): ?>
                                <option value="<?= $esc($option) ?>" <?= ($values['preferred_contact'] ?? '') === $option ? ' selected' : '' ?>><?= $esc($label) ?></option>
                                <?php endforeach; ?>
                            </select><?= $errorFor('preferred_contact') ?></div>
                    </div>
                    <h2>Emergency Contacts</h2>
                    <p class="formNote">Please tell each emergency contact that you have given their details to the club. The second contact is optional; leave all three of its boxes blank to remove it.</p>
                    <h3>Emergency Contact 1</h3>
                    <div class="formGrid">
                        <?= $textField('emergency_name', 'Full Name') ?>
                        <?= $textField('emergency_relationship', 'Relationship To You') ?>
                        <?= $textField('emergency_phone', 'Telephone Number', ' inputmode="tel"') ?>
                    </div>
                    <h3>Emergency Contact 2 <span class="formNote">(optional)</span></h3>
                    <div class="formGrid">
                        <?= $textField('second_emergency_name', 'Full Name') ?>
                        <?= $textField('second_emergency_relationship', 'Relationship To You') ?>
                        <?= $textField('second_emergency_phone', 'Telephone Number', ' inputmode="tel"') ?>
                    </div>
                    <?php if ($pending): ?>
                    <p class="formNote">Please explicitly confirm your health and photography answers each time you save while your application is pending.</p>
                    <?php endif; ?>
                    <h2>Health And Participation</h2>
                    <fieldset class="kitFulfilment">
                        <legend class="sentenceCase">Do you have any health conditions, allergies, medication, mobility needs or other information relevant to your safety or participation in walking football?</legend>
                        <div class="humanCheck"><input type="radio" id="health_no" name="health_relevant" value="no" <?= $checked('health_relevant', 'no') ?>><label for="health_no">No</label></div>
                        <div class="humanCheck"><input type="radio" id="health_yes" name="health_relevant" value="yes" <?= $checked('health_relevant', 'yes') ?>><label for="health_yes">Yes</label></div><?= $errorFor('health_relevant') ?>
                    </fieldset>
                    <div class="field"><label for="health_details" class="sentenceCase">If yes, give only the information relevant to your safety or participation</label><textarea id="health_details" name="health_details" rows="4" maxlength="2000" <?= $invalid('health_details') ?>><?= $value('health_details') ?></textarea><?= $errorFor('health_details') ?></div>
                    <p class="formNote">If you choose No, any health information the club holds about you is removed when you save.</p>
                    <h2>Photography And Publicity</h2>
                    <fieldset class="kitFulfilment">
                        <legend class="sentenceCase">Do you consent to being photographed at club events and for photographs or video to be used for club publicity?</legend>
                        <div class="humanCheck"><input type="radio" id="photo_yes" name="photo_consent" value="yes" <?= $checked('photo_consent', 'yes') ?>><label for="photo_yes">Yes</label></div>
                        <div class="humanCheck"><input type="radio" id="photo_no" name="photo_consent" value="no" <?= $checked('photo_consent', 'no') ?>><label for="photo_no">No</label></div><?= $errorFor('photo_consent') ?>
                    </fieldset>
                    <p class="formNote">You can change this choice at any time. It does not affect your membership.</p>
                    <div class="buttonRow">
                        <button class="button buttonPrimary" type="submit">Save Changes</button>
                        <a class="button buttonSecondary" href="/my-membership/account.php">Cancel</a>
                    </div>
                </form>
            </div>
        </section>
    </main>
    <?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body>
</html>
