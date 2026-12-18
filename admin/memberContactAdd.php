<?php

declare(strict_types=1);

/*
 * REQ-015 Add Contact (0.7a9): an administrator adds a person known only by a name and a
 * telephone number, for example from a club WhatsApp group, as a Pending record. No email is
 * sent. The record is completed later with Edit Contact Details, My Membership or Edit Details.
 */

require_once __DIR__ . '/lib/adminAuth.php';
require_once __DIR__ . '/../members/lib/memberContacts.php';
require_once __DIR__ . '/lib/sharedPhoneWarning.php';

hwfcRequireAdmin();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
}

function memberContactAddEsc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$fields = ['first_name', 'last_name', 'preferred_name', 'email', 'phone', 'source'];
$values = array_fill_keys($fields, '');
$errors = [];
$sharedPhone = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['admin_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Invalid admin form session.');
    }
    try {
        $db = hwfcMemberDb();
        $outcome = memberContactAdd($db, $_POST, hwfcAdminActor());
        if ($outcome['result'] === 'created') {
            $message = 'Contact added as a Pending record. No email has been sent.';
            // A blank email is not shared: most contacts added here have none.
            $email = strtolower(preg_replace('/\s+/u', '', (string) ($_POST['email'] ?? '')) ?? '');
            if ($email !== '') {
                $shared = $db->prepare('SELECT COUNT(*) FROM membership_applications WHERE lower(trim(email)) = ? AND application_uuid <> ?');
                $shared->execute([$email, $outcome['uuid']]);
                if ((int) $shared->fetchColumn() > 0) {
                    $message .= ' Another record has the same email address, so neither member can sign in to My Membership until one is changed.';
                }
            }
            $_SESSION['admin_flash'] = $message;
            header('Location: /admin/member.php?id=' . rawurlencode($outcome['uuid']) . '&tab=details', true, 303);
            exit;
        }
        if ($outcome['result'] === 'sharedPhone') {
            http_response_code(409);
            $sharedPhone = $outcome;
        } else {
            http_response_code(422);
            $errors = $outcome['errors'];
        }
    } catch (Throwable $e) {
        error_log('Admin add contact failed: ' . $e->getMessage());
        http_response_code(500);
        exit('The membership database could not be updated.');
    }
    foreach ($fields as $field) {
        $values[$field] = is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
    }
}

$maxLength = HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH + ['source' => HWFC_MEMBER_CONTACT_SOURCE_MAX_LENGTH];
$textField = static function (string $field, string $label, string $attributes = '', bool $optional = false) use ($values, $errors, $maxLength): string {
    $note = $optional ? ' <span class="formNote">(optional)</span>' : '';
    $invalid = isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . $field . 'Error"' : '';
    $error = isset($errors[$field]) ? '<p class="formNote fieldError" id="' . $field . 'Error" role="alert">' . memberContactAddEsc($errors[$field]) . '</p>' : '';
    return '<div class="field"><label for="' . $field . '">' . $label . $note . '</label><input id="' . $field . '" name="' . $field
        . '" value="' . memberContactAddEsc($values[$field]) . '" maxlength="' . $maxLength[$field] . '"' . $attributes . $invalid . '>' . $error . '</div>';
};
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Add Contact | HWFC Administration</title>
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
            <p><a class="textLink" href="/admin/members.php">← Back To Members</a></p>
            <p class="eyebrow">Members</p>
            <h1>Add Contact</h1>

            <?php if ($sharedPhone !== null): ?>
            <?= adminSharedPhoneNotice($sharedPhone['matches']) ?>
            <?php elseif ($errors): ?>
            <div class="adminError" role="alert">Nothing has been saved yet. Please correct the highlighted details and save again.</div>
            <?php endif; ?>

            <section class="adminDetailPanel">
                <form class="memberDetailsForm" method="post" action="/admin/memberContactAdd.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= memberContactAddEsc($_SESSION['admin_csrf']) ?>">
                    <h2>Name And Contact</h2>
                    <p class="adminHelp">Add someone the club knows only by name and telephone number, for example from a club WhatsApp group. The record is saved as Pending with every other detail blank and the Code of Conduct not accepted. No email is sent. Complete it later with Edit Contact Details, or the member can complete it through My Membership once it has their email address.</p>
                    <div class="formGrid">
                        <?= $textField('first_name', 'First Name', ' autocomplete="off" required') ?>
                        <?= $textField('last_name', 'Last Name', ' autocomplete="off"', true) ?>
                        <?= $textField('preferred_name', 'Preferred Name', ' autocomplete="off"', true) ?>
                        <?= $textField('email', 'Email Address', ' type="email" autocomplete="off"', true) ?>
                        <?= $textField('phone', 'Telephone Number', ' inputmode="tel" autocomplete="off" required') ?>
                        <?= $textField('source', 'Where The Details Came From', ' list="contactSources" autocomplete="off" required') ?>
                    </div>
                    <datalist id="contactSources">
                        <option value="Club WhatsApp group">
                        <option value="Phone contacts">
                        <option value="Session sign-in sheet">
                    </datalist>
                    <p class="adminHelp">History records that you added the record and where the details came from, but not the telephone number.</p>
                    <?php if ($sharedPhone !== null): ?>
                    <?= adminSharedPhoneConfirm($sharedPhone['phoneKey']) ?>
                    <?php endif; ?>
                    <div class="buttonRow">
                        <button class="button buttonPrimary" type="submit">Add Contact</button>
                        <a class="button buttonSecondary" href="/admin/members.php">Cancel</a>
                    </div>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
