<?php

declare(strict_types=1);

$activeNav = 'members';
session_start();
if (empty($_SESSION['member_csrf'])) {
    $_SESSION['member_csrf'] = bin2hex(random_bytes(24));
}
$errors = $_SESSION['member_errors'] ?? [];
$old = $_SESSION['member_old'] ?? [];
unset($_SESSION['member_errors'], $_SESSION['member_old']);

function old(string $key): string
{
    global $old;
    return htmlspecialchars((string) ($old[$key] ?? ''), ENT_QUOTES, 'UTF-8');
}

function selected(string $key, string $value): string
{
    global $old;
    return (($old[$key] ?? '') === $value) ? ' selected' : '';
}

function checked(string $key, string $value): string
{
    global $old;
    return (($old[$key] ?? '') === $value) ? ' checked' : '';
}

function errorFor(string $key): string
{
    global $errors;
    if (!isset($errors[$key])) {
        return '';
    }
    return '<p class="formNote" role="alert">' . htmlspecialchars($errors[$key], ENT_QUOTES, 'UTF-8') . '</p>';
}
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Members | Hillsborough Walking Football Club</title>
    <meta name="description" content="Apply for Hillsborough Walking Football Club membership or update existing member details.">
    <link rel="icon" type="image/png" href="/assets/hwfc-logo.png">
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/site-header.php'; ?>
    <main id="mainContent">
        <section class="pageHero">
            <div class="shell narrow">
                <p class="eyebrow">HWFC Membership</p>
                <h1>Members</h1>
                <p class="heroLead">Apply to join Hillsborough Walking Football Club, or keep the details we already hold about you up to date.</p>
                <div class="buttonRow"><a class="button buttonPrimary" href="#application">Apply for Membership</a><a class="button buttonSecondary" href="https://docs.google.com/forms/d/e/1FAIpQLScyUqbWcvOLKTFX0r_Er9qADa1iV08DMU2hHMEUonuDbf6NBw/viewform" target="_blank" rel="noopener">Update Existing Member Details</a></div>
            </div>
        </section>

        <section class="section sectionSoft">
            <div class="shell contentGrid">
                <article class="infoCard">
                    <p class="eyebrow">New members</p>
                    <h2>Apply for membership</h2>
                    <p>Use the HWFC application below. Your application is stored as a pending membership record for the club to review.</p>
                    <p><a class="textLink" href="#application">Go to the application form</a></p>
                </article>
                <article class="infoCard">
                    <p class="eyebrow">Existing members</p>
                    <h2>Update your details</h2>
                    <p>If you are already a member, use the current member-information form to make sure the club has the details it may need for communication and safety.</p>
                    <p><a class="textLink" href="https://docs.google.com/forms/d/e/1FAIpQLScyUqbWcvOLKTFX0r_Er9qADa1iV08DMU2hHMEUonuDbf6NBw/viewform" target="_blank" rel="noopener">Open the existing-member form</a></p>
                </article>
                <article class="infoCard">
                    <p class="eyebrow">Existing members</p>
                    <h2>Code of Conduct</h2>
                    <p>Read the club policy and confirm your agreement using your email address.</p>
                    <p><a class="textLink" href="/code-of-conduct/">Read the Code of Conduct</a></p>
                    <p><a class="textLink" href="/members/conduct.php">Confirm your agreement</a></p>
                </article>
                <article class="infoCard">
                    <p class="eyebrow">Reference</p>
                    <h2>Club documents</h2>
                    <p><a class="textLink" href="/code-of-conduct/">Code of Conduct</a> · <a class="textLink" href="/rules/">Walking football rules</a> · <a class="textLink" href="/privacy/">Privacy Policy</a></p>
                </article>
            </div>
        </section>

        <section class="section" id="application">
            <div class="shell narrow">
                <p class="eyebrow">Membership application</p>
                <h2>Apply to join HWFC</h2>
                <p class="lead">Please provide the information the club needs to administer membership and support safe participation.</p>
                <div class="infoStrip"><strong>Privacy:</strong> HWFC will use this information to administer your membership and club participation. Please read our <a class="textLink" href="/privacy/" target="_blank" rel="noopener">Privacy Policy</a> before submitting. Health information should be limited to information relevant to your safety or participation.</div>
                <?php if ($errors): ?><div class="notice noticeError" role="alert"><strong>Please check the highlighted form information and try again.</strong></div><?php endif; ?>
                <form method="post" action="/members/submit.php">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['member_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="honeypot" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

                    <h3>Your details</h3>
                    <div class="formGrid">
                        <div class="field"><label for="first_name">First name</label><input id="first_name" name="first_name" value="<?= old('first_name') ?>" autocomplete="given-name" required><?= errorFor('first_name') ?></div>
                        <div class="field"><label for="last_name">Last name</label><input id="last_name" name="last_name" value="<?= old('last_name') ?>" autocomplete="family-name" required><?= errorFor('last_name') ?></div>
                        <div class="field"><label for="preferred_name">Preferred name <span class="formNote">(optional)</span></label><input id="preferred_name" name="preferred_name" value="<?= old('preferred_name') ?>"></div>
                        <div class="field"><label for="date_of_birth">Date of birth</label><input type="date" id="date_of_birth" name="date_of_birth" value="<?= old('date_of_birth') ?>" autocomplete="bday" required><?= errorFor('date_of_birth') ?></div>
                        <div class="field fieldFull"><label for="addressLine1">Address line 1</label><input id="addressLine1" name="addressLine1" value="<?= old('addressLine1') ?>" autocomplete="address-line1" required><?= errorFor('addressLine1') ?></div>
                        <div class="field fieldFull"><label for="addressLine2">Address line 2 <span class="formNote">(optional)</span></label><input id="addressLine2" name="addressLine2" value="<?= old('addressLine2') ?>" autocomplete="address-line2"></div>
                        <div class="field"><label for="town">Town or city</label><input id="town" name="town" value="<?= old('town') ?>" autocomplete="address-level2" required><?= errorFor('town') ?></div>
                        <div class="field"><label for="county">County <span class="formNote">(optional)</span></label><input id="county" name="county" value="<?= old('county') ?>" autocomplete="address-level1"></div>
                        <div class="field"><label for="postcode">Postcode</label><input id="postcode" name="postcode" value="<?= old('postcode') ?>" autocomplete="postal-code" required><?= errorFor('postcode') ?></div>
                        <div class="field"><label for="phone">Telephone number</label><input id="phone" name="phone" value="<?= old('phone') ?>" autocomplete="tel" inputmode="tel" required><?= errorFor('phone') ?></div>
                        <div class="field"><label for="email">Email address</label><input type="email" id="email" name="email" value="<?= old('email') ?>" autocomplete="email" required><?= errorFor('email') ?></div>
                        <div class="field"><label for="preferred_contact">Preferred contact method</label><select id="preferred_contact" name="preferred_contact" required>
                                <option value="">Choose…</option>
                                <option value="phone" <?= selected('preferred_contact', 'phone') ?>>Phone call</option>
                                <option value="text" <?= selected('preferred_contact', 'text') ?>>Text message</option>
                                <option value="whatsapp" <?= selected('preferred_contact', 'whatsapp') ?>>WhatsApp</option>
                                <option value="email" <?= selected('preferred_contact', 'email') ?>>Email</option>
                            </select><?= errorFor('preferred_contact') ?></div>
                    </div>

                    <h3>Emergency contacts</h3>
                    <p class="formNote">Please tell each nominated emergency contact that you have supplied their details to HWFC. The first contact is required; the second is optional.</p>
                    <h4>Emergency contact 1</h4>
                    <div class="formGrid">
                        <div class="field"><label for="emergency_name">Full name</label><input id="emergency_name" name="emergency_name" value="<?= old('emergency_name') ?>" required><?= errorFor('emergency_name') ?></div>
                        <div class="field"><label for="emergency_relationship">Relationship to player</label><input id="emergency_relationship" name="emergency_relationship" value="<?= old('emergency_relationship') ?>" required><?= errorFor('emergency_relationship') ?></div>
                        <div class="field"><label for="emergency_phone">Telephone number</label><input id="emergency_phone" name="emergency_phone" value="<?= old('emergency_phone') ?>" inputmode="tel" required><?= errorFor('emergency_phone') ?></div>
                    </div>
                    <h4>Emergency contact 2 <span class="formNote">(optional)</span></h4>
                    <div class="formGrid">
                        <div class="field"><label for="second_emergency_name">Full name</label><input id="second_emergency_name" name="second_emergency_name" value="<?= old('second_emergency_name') ?>"><?= errorFor('second_emergency_name') ?></div>
                        <div class="field"><label for="second_emergency_relationship">Relationship to player</label><input id="second_emergency_relationship" name="second_emergency_relationship" value="<?= old('second_emergency_relationship') ?>"><?= errorFor('second_emergency_relationship') ?></div>
                        <div class="field"><label for="second_emergency_phone">Telephone number</label><input id="second_emergency_phone" name="second_emergency_phone" value="<?= old('second_emergency_phone') ?>" inputmode="tel"><?= errorFor('second_emergency_phone') ?></div>
                    </div>

                    <h3>Health and participation</h3>
                    <fieldset class="kitFulfilment">
                        <legend class="sentenceCase">Do you have any health conditions, allergies, medication, mobility needs or other information relevant to your safety or participation in walking football?</legend>
                        <div class="humanCheck"><input type="radio" id="health_no" name="health_relevant" value="no" <?= checked('health_relevant', 'no') ?> required><label for="health_no">No</label></div>
                        <div class="humanCheck"><input type="radio" id="health_yes" name="health_relevant" value="yes" <?= checked('health_relevant', 'yes') ?>><label for="health_yes">Yes</label></div><?= errorFor('health_relevant') ?>
                    </fieldset>
                    <div class="field"><label for="health_details">If yes, provide only the information relevant to your safety or participation</label><textarea id="health_details" name="health_details"><?= old('health_details') ?></textarea><?= errorFor('health_details') ?></div>

                    <h3>Photography and publicity</h3>
                    <fieldset class="kitFulfilment">
                        <legend class="sentenceCase">Do you consent to being photographed at club events and for photographs or video to be used for club publicity?</legend>
                        <div class="humanCheck"><input type="radio" id="photo_yes" name="photo_consent" value="yes" <?= checked('photo_consent', 'yes') ?> required><label for="photo_yes">Yes</label></div>
                        <div class="humanCheck"><input type="radio" id="photo_no" name="photo_consent" value="no" <?= checked('photo_consent', 'no') ?>><label for="photo_no">No</label></div><?= errorFor('photo_consent') ?>
                    </fieldset>
                    <p class="formNote">This choice is separate from the information required to administer membership and can be changed later.</p>

                    <div class="humanCheck"><input type="checkbox" id="accuracy_confirmed" name="accuracy_confirmed" value="yes" <?= checked('accuracy_confirmed', 'yes') ?> required><label for="accuracy_confirmed">I confirm that the information provided is accurate to the best of my knowledge.</label></div><?= errorFor('accuracy_confirmed') ?>
                    <p class="formNote">Submitting this form does not mean you are consenting to all data processing. HWFC processes necessary membership information under the lawful bases described in the <a class="textLink" href="/privacy/">Privacy Policy</a>.</p>
                    <h3>Code of Conduct</h3>
                    <p>Please read the <a class="textLink" href="/code-of-conduct/" target="_blank" rel="noopener">HWFC Code of Conduct (opens in a new tab)</a> before submitting your application.</p>
                    <div class="humanCheck"><input type="checkbox" id="codeOfConductAccepted" name="codeOfConductAccepted" value="yes" <?= checked('codeOfConductAccepted', 'yes') ?> required><label for="codeOfConductAccepted">I have read and agree to the Code of Conduct.</label></div><?= errorFor('codeOfConductAccepted') ?>
                    <div class="buttonRow"><button class="button buttonPrimary" type="submit">Submit membership application</button></div>
                </form>
            </div>
        </section>
    </main>
    <?php require __DIR__ . '/../includes/site-footer.php'; ?>
</body>
</html>
