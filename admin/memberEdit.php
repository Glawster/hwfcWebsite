<?php

declare(strict_types=1);

/*
 * Administrator edit of a member's personal, contact, emergency-contact, health and
 * photography details, including name, date of birth and email (0.7a5). Uses the same
 * validation and stale-edit check as My Membership; status, Membership ID, dates, notes and
 * consent history stay on their own tabs.
 */

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberSelfService.php';
require_once __DIR__ . '/lib/sharedPhoneWarning.php';

hwfcRequireAdmin();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
}

function memberEditEsc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$uuid = trim((string) ($_GET['id'] ?? $_POST['id'] ?? ''));
if (!preg_match('/^[a-f0-9]{32}$/', $uuid)) {
    http_response_code(404);
    exit('Member not found.');
}
$detailsUrl = '/admin/member.php?id=' . rawurlencode($uuid) . '&tab=details';
$errors = [];
$notice = null;
$sharedPhone = null;

try {
    $db = hwfcMemberDb();
    $record = memberSelfServiceRecord($db, $uuid);
    if ($record === null) {
        http_response_code(404);
        exit('Member not found.');
    }
    $values = memberSelfServiceFormValues($record, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['admin_csrf'], (string) ($_POST['csrf'] ?? ''))) {
            http_response_code(400);
            exit('Invalid admin form session.');
        }
        $outcome = memberSelfServiceSave($db, $uuid, $_POST, is_string($_POST['version'] ?? null) ? $_POST['version'] : '', hwfcAdminActor());
        if (in_array($outcome['result'], ['saved', 'unchanged'], true)) {
            $message = $outcome['result'] === 'saved' ? 'Member details saved: ' . implode(', ', $outcome['changed']) . '.' : 'No changes were made.';
            if ($outcome['result'] === 'saved') {
                // A blank email is not shared: many records created from declarations or contact lists have none.
                $savedEmail = trim((string) (memberSelfServiceRecord($db, $uuid)['email'] ?? ''));
                $shared = $db->prepare('SELECT COUNT(*) FROM membership_applications WHERE lower(trim(email)) = lower(?) AND application_uuid <> ?');
                $shared->execute([$savedEmail, $uuid]);
                if ($savedEmail !== '' && (int) $shared->fetchColumn() > 0) {
                    $message .= ' Another record has the same email address, so neither member can sign in to My Membership until one is changed.';
                }
            }
            $_SESSION['admin_flash'] = $message;
            header('Location: ' . $detailsUrl, true, 303);
            exit;
        }
        if ($outcome['result'] === 'sharedPhone') {
            // Nothing saved: keep what was typed and ask for confirmation.
            http_response_code(409);
            $sharedPhone = $outcome;
            foreach (array_keys(memberDetailsFields(true)) as $column) {
                $values[$column] = is_string($_POST[$column] ?? null) ? $_POST[$column] : '';
            }
        } elseif ($outcome['result'] === 'stale') {
            http_response_code(409);
            $record = memberSelfServiceRecord($db, $uuid) ?? $record;
            $values = memberSelfServiceFormValues($record, true);
            $notice = 'This record was changed (by the member, an import or another administrator) after you opened it, so nothing was saved. The form now shows the current details; make your changes again.';
        } else {
            http_response_code(422);
            $errors = $outcome['errors'];
            foreach (array_keys(memberDetailsFields(true)) as $column) {
                $values[$column] = is_string($_POST[$column] ?? null) ? $_POST[$column] : '';
            }
        }
    }
    $version = memberSelfServiceVersion($record, true);
} catch (Throwable $e) {
    error_log('Admin member edit failed: ' . $e->getMessage());
    http_response_code(500);
    exit('The membership database could not be updated.');
}

$value = static fn (string $column): string => memberEditEsc((string) ($values[$column] ?? ''));
$checked = static fn (string $column, string $option): string => ($values[$column] ?? '') === $option ? ' checked' : '';
$invalid = static fn (string $column): string => isset($errors[$column]) ? ' aria-invalid="true" aria-describedby="' . $column . 'Error"' : '';
$errorFor = static fn (string $column): string => isset($errors[$column])
    ? '<p class="formNote fieldError" id="' . $column . 'Error" role="alert">' . memberEditEsc($errors[$column]) . '</p>' : '';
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
    <title>Edit Member Details | HWFC Administration</title>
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
            <p><a class="textLink" href="<?= memberEditEsc($detailsUrl) ?>">← Back To Member Record</a></p>
            <p class="eyebrow">Member Record</p>
            <h1>Edit Details: <?= memberEditEsc(trim($record['first_name'] . ' ' . $record['last_name'])) ?></h1>
            <?php if ($record['membership_id']): ?><p class="adminMeta"><?= memberEditEsc((string) $record['membership_id']) ?></p><?php endif; ?>

            <?php if ($sharedPhone !== null): ?>
            <?= adminSharedPhoneNotice($sharedPhone['matches']) ?>
            <?php elseif ($notice !== null): ?>
            <div class="adminError" role="alert"><?= memberEditEsc($notice) ?></div>
            <?php elseif ($errors): ?>
            <div class="adminError" role="alert">Nothing has been saved yet. Please correct the highlighted details and save again.</div>
            <?php endif; ?>

            <section class="adminDetailPanel">
                <form class="memberDetailsForm" method="post" action="/admin/memberEdit.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= memberEditEsc($_SESSION['admin_csrf']) ?>">
                    <input type="hidden" name="id" value="<?= memberEditEsc($uuid) ?>">
                    <input type="hidden" name="version" value="<?= memberEditEsc($version) ?>">
                    <h2>Personal Details</h2>
                    <p class="adminHelp">Changing the email address changes where My Membership sign-in links go and signs the member out. Status, Membership ID and dates are changed on the Member Details and Date Details tabs.</p>
                    <div class="formGrid">
                        <?= $textField('first_name', 'First Name', ' autocomplete="off"') ?>
                        <?= $textField('last_name', 'Last Name', ' autocomplete="off"') ?>
                        <?= $textField('preferred_name', 'Preferred Name', ' autocomplete="off"', true) ?>
                        <?= $textField('date_of_birth', 'Date Of Birth', ' type="date"') ?>
                        <div class="field fieldFull"><label for="address">Home Address</label><textarea id="address" name="address" rows="3" maxlength="300" <?= $invalid('address') ?>><?= $value('address') ?></textarea><?= $errorFor('address') ?></div>
                        <?= $textField('postcode', 'Postcode') ?>
                        <?= $textField('email', 'Email Address', ' type="email" autocomplete="off"') ?>
                        <?= $textField('phone', 'Telephone Number', ' inputmode="tel"') ?>
                        <div class="field"><label for="preferred_contact">Preferred Contact Method</label><select id="preferred_contact" name="preferred_contact" <?= $invalid('preferred_contact') ?>>
                                <option value="">Choose one</option>
                                <?php foreach (HWFC_MEMBER_PREFERRED_CONTACTS as $option => $label): ?>
                                <option value="<?= memberEditEsc($option) ?>" <?= ($values['preferred_contact'] ?? '') === $option ? ' selected' : '' ?>><?= memberEditEsc($label) ?></option>
                                <?php endforeach; ?>
                            </select><?= $errorFor('preferred_contact') ?></div>
                    </div>
                    <h2>Emergency Contacts</h2>
                    <h3>Emergency Contact 1</h3>
                    <div class="formGrid">
                        <?= $textField('emergency_name', 'Full Name') ?>
                        <?= $textField('emergency_relationship', 'Relationship To Member') ?>
                        <?= $textField('emergency_phone', 'Telephone Number', ' inputmode="tel"') ?>
                    </div>
                    <h3>Emergency Contact 2 <span class="formNote">(optional)</span></h3>
                    <div class="formGrid">
                        <?= $textField('second_emergency_name', 'Full Name') ?>
                        <?= $textField('second_emergency_relationship', 'Relationship To Member') ?>
                        <?= $textField('second_emergency_phone', 'Telephone Number', ' inputmode="tel"') ?>
                    </div>
                    <h2>Health And Participation</h2>
                    <fieldset class="kitFulfilment">
                        <legend class="sentenceCase">Has the member given health, allergy, medication, mobility or other information relevant to their safety or participation?</legend>
                        <div class="humanCheck"><input type="radio" id="health_no" name="health_relevant" value="no" <?= $checked('health_relevant', 'no') ?>><label for="health_no">No</label></div>
                        <div class="humanCheck"><input type="radio" id="health_yes" name="health_relevant" value="yes" <?= $checked('health_relevant', 'yes') ?>><label for="health_yes">Yes</label></div><?= $errorFor('health_relevant') ?>
                    </fieldset>
                    <div class="field"><label for="health_details">Health Details</label><textarea id="health_details" name="health_details" rows="4" maxlength="2000" <?= $invalid('health_details') ?>><?= $value('health_details') ?></textarea><?= $errorFor('health_details') ?></div>
                    <p class="adminHelp">Record only what the member has told the club. Choosing No removes the health details when you save. History notes that health details changed but not what they say.</p>
                    <h2>Photography And Publicity</h2>
                    <fieldset class="kitFulfilment">
                        <legend class="sentenceCase">Has the member consented to photographs or video being used for club publicity?</legend>
                        <div class="humanCheck"><input type="radio" id="photo_yes" name="photo_consent" value="yes" <?= $checked('photo_consent', 'yes') ?>><label for="photo_yes">Yes</label></div>
                        <div class="humanCheck"><input type="radio" id="photo_no" name="photo_consent" value="no" <?= $checked('photo_consent', 'no') ?>><label for="photo_no">No</label></div><?= $errorFor('photo_consent') ?>
                    </fieldset>
                    <p class="adminHelp">Only record Yes if the member clearly agreed.</p>
                    <?php if ($sharedPhone !== null): ?>
                    <?= adminSharedPhoneConfirm($sharedPhone['phoneKey']) ?>
                    <?php endif; ?>
                    <div class="buttonRow">
                        <button class="button buttonPrimary" type="submit">Save Changes</button>
                        <a class="button buttonSecondary" href="<?= memberEditEsc($detailsUrl) ?>">Cancel</a>
                    </div>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
