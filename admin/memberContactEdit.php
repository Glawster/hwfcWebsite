<?php

declare(strict_types=1);

/*
 * REQ-015 Edit Contact Details (0.7a9): an administrator changes only the name, preferred name,
 * email and telephone number of a Pending record that is still missing details, without the
 * full Edit Details form's required contact, emergency, health and photography answers.
 */

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberContactEdit.php';
require_once __DIR__ . '/lib/sharedPhoneWarning.php';

hwfcRequireAdmin();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
}

function memberContactEditEsc(?string $value): string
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
    $record = memberContactEditRecord($db, $uuid);
    if ($record === null) {
        http_response_code(404);
        exit('Member not found.');
    }
    if (!memberContactEditEligible($record)) {
        $_SESSION['admin_flash'] = 'Edit Contact Details is only for Pending records that are missing details. Use Edit Details instead.';
        header('Location: ' . $detailsUrl, true, 303);
        exit;
    }
    $values = memberContactEditFormValues($record);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['admin_csrf'], (string) ($_POST['csrf'] ?? ''))) {
            http_response_code(400);
            exit('Invalid admin form session.');
        }
        $outcome = memberContactEditSave($db, $uuid, $_POST, is_string($_POST['version'] ?? null) ? $_POST['version'] : '', hwfcAdminActor());
        if (in_array($outcome['result'], ['saved', 'unchanged'], true)) {
            $message = $outcome['result'] === 'saved' ? 'Contact details saved: ' . implode(', ', $outcome['changed']) . '.' : 'No changes were made.';
            if ($outcome['result'] === 'saved') {
                // A blank email is not shared: many records created from declarations or contact lists have none.
                $savedEmail = trim((string) (memberContactEditRecord($db, $uuid)['email'] ?? ''));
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
        if ($outcome['result'] === 'ineligible') {
            $_SESSION['admin_flash'] = 'This record is no longer a Pending record missing details, so nothing was saved. Use Edit Details instead.';
            header('Location: ' . $detailsUrl, true, 303);
            exit;
        }
        if ($outcome['result'] === 'sharedPhone') {
            // Nothing saved: keep what was typed and ask for confirmation.
            http_response_code(409);
            $sharedPhone = $outcome;
            foreach (array_keys(HWFC_MEMBER_CONTACT_EDIT_FIELDS) as $column) {
                $values[$column] = is_string($_POST[$column] ?? null) ? $_POST[$column] : '';
            }
        } elseif ($outcome['result'] === 'stale') {
            http_response_code(409);
            $record = memberContactEditRecord($db, $uuid) ?? $record;
            $values = memberContactEditFormValues($record);
            $notice = 'This record was changed (by the member, an import or another administrator) after you opened it, so nothing was saved. The form now shows the current details; make your changes again.';
        } else {
            http_response_code(422);
            $errors = $outcome['errors'];
            foreach (array_keys(HWFC_MEMBER_CONTACT_EDIT_FIELDS) as $column) {
                $values[$column] = is_string($_POST[$column] ?? null) ? $_POST[$column] : '';
            }
        }
    }
    $version = memberContactEditVersion($record);
} catch (Throwable $e) {
    error_log('Admin member contact edit failed: ' . $e->getMessage());
    http_response_code(500);
    exit('The membership database could not be updated.');
}

$value = static fn (string $column): string => memberContactEditEsc((string) ($values[$column] ?? ''));
$invalid = static fn (string $column): string => isset($errors[$column]) ? ' aria-invalid="true" aria-describedby="' . $column . 'Error"' : '';
$errorFor = static fn (string $column): string => isset($errors[$column])
    ? '<p class="formNote fieldError" id="' . $column . 'Error" role="alert">' . memberContactEditEsc($errors[$column]) . '</p>' : '';
$textField = static function (string $column, string $label, string $attributes = '', bool $optional = false) use ($value, $invalid, $errorFor): string {
    $max = HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column];
    $note = $optional ? ' <span class="formNote">(optional)</span>' : '';
    return '<div class="field"><label for="' . $column . '">' . $label . $note . '</label><input id="' . $column . '" name="' . $column
        . '" value="' . $value($column) . '" maxlength="' . $max . '"' . $attributes . $invalid($column) . '>' . $errorFor($column) . '</div>';
};
$displayName = trim($record['first_name'] . ' ' . $record['last_name']);
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Contact Details | HWFC Administration</title>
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
            <p><a class="textLink" href="<?= memberContactEditEsc($detailsUrl) ?>">← Back To Member Record</a></p>
            <p class="eyebrow">Member Record</p>
            <h1>Edit Contact Details: <?= memberContactEditEsc($displayName) ?></h1>

            <?php if ($sharedPhone !== null): ?>
            <?= adminSharedPhoneNotice($sharedPhone['matches']) ?>
            <?php elseif ($notice !== null): ?>
            <div class="adminError" role="alert"><?= memberContactEditEsc($notice) ?></div>
            <?php elseif ($errors): ?>
            <div class="adminError" role="alert">Nothing has been saved yet. Please correct the highlighted details and save again.</div>
            <?php endif; ?>

            <section class="adminDetailPanel">
                <form class="memberDetailsForm" method="post" action="/admin/memberContactEdit.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= memberContactEditEsc($_SESSION['admin_csrf']) ?>">
                    <input type="hidden" name="id" value="<?= memberContactEditEsc($uuid) ?>">
                    <input type="hidden" name="version" value="<?= memberContactEditEsc($version) ?>">
                    <h2>Name And Contact</h2>
                    <p class="adminHelp">This record is Pending and still missing details. Change the name, email or telephone number here without completing the rest; use Edit Details once you have the address, emergency contact, health and photography answers. Changing the email address changes where My Membership sign-in links go.</p>
                    <div class="formGrid">
                        <?= $textField('first_name', 'First Name', ' autocomplete="off"') ?>
                        <?= $textField('last_name', 'Last Name', ' autocomplete="off"', true) ?>
                        <?= $textField('preferred_name', 'Preferred Name', ' autocomplete="off"', true) ?>
                        <?= $textField('email', 'Email Address', ' type="email" autocomplete="off"', true) ?>
                        <?= $textField('phone', 'Telephone Number', ' inputmode="tel"', true) ?>
                    </div>
                    <p class="adminHelp">Each change is recorded in History with the old and new value.</p>
                    <?php if ($sharedPhone !== null): ?>
                    <?= adminSharedPhoneConfirm($sharedPhone['phoneKey']) ?>
                    <?php endif; ?>
                    <div class="buttonRow">
                        <button class="button buttonPrimary" type="submit">Save Changes</button>
                        <a class="button buttonSecondary" href="<?= memberContactEditEsc($detailsUrl) ?>">Cancel</a>
                    </div>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
