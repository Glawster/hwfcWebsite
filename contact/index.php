<?php
$activeNav = 'contact';
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contact HWFC | Hillsborough Walking Football Club</title>
    <meta name="description" content="Contact Hillsborough Walking Football Club about trying walking football, sessions, fixtures or general enquiries.">
    <link rel="icon" type="image/png" href="/assets/hwfc-logo.png">
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/site-header.php'; ?>
    <main id="mainContent">
        <section class="pageHero">
            <div class="shell narrow">
                <p class="eyebrow">Get in touch</p>
                <h1>Contact Hillsborough Walking Football Club</h1>
                <p class="heroLead">Have a question about walking football, our sessions, fixtures or visiting HWFC? Send us a message and someone from the club will get back to you.</p>
                <p>If you are thinking about playing, you do not need to commit to joining. Tell us which session interests you and we can help you get started.</p>
            </div>
        </section>
        <section class="section">
            <div class="shell contentGrid">
                <div>
                    <div id="formStatus" aria-live="polite"></div>
                    <form action="/contact/send.php" method="post">
                        <div class="formGrid">
                            <div class="field"><label for="name">Name</label><input id="name" name="name" autocomplete="name" required maxlength="120"></div>
                            <div class="field"><label for="email">Email Address</label><input id="email" name="email" type="email" autocomplete="email" required maxlength="200"></div>
                            <div class="field fieldFull"><label for="phone">Phone number <span class="formNote">(optional)</span></label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="50"></div>
                            <div class="field fieldFull"><label for="topic">What are you contacting us about?</label><select id="topic" name="topic" required>
                                    <option value="">Select an option</option>
                                    <option value="try">I'd like to try walking football</option>
                                    <option value="mens">Men's sessions</option>
                                    <option value="ladies">Ladies' sessions</option>
                                    <option value="fixtures">Fixtures / visiting club</option>
                                    <option value="general">General enquiry</option>
                                </select></div>
                            <div class="field fieldFull"><label for="message">Message</label><textarea id="message" name="message" required maxlength="4000"></textarea></div>
                            <div class="honeypot" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
                            <div class="fieldFull humanCheck"><input id="human" name="human" type="checkbox" value="yes" required><label for="human">I am human</label></div>
                            <div class="fieldFull"><button class="button buttonPrimary" type="submit">Send Enquiry</button></div>
                        </div>
                        <p class="formNote">We will use the information you provide only to respond to your enquiry and any related follow-up. We will not publish your details or share them outside HWFC unless required to deal with your request. See our <a href="/privacy/">Privacy Policy</a> for more information.</p>
                    </form>
                </div>
                <aside>
                    <article class="infoCard">
                        <p class="eyebrow">First time?</p>
                        <h2>Coming along for the first time?</h2>
                        <p>Get in touch beforehand and tell us which session interests you. We will make sure someone is there to greet you, introduce you to the group and help you get settled.</p><a class="textLink" href="/play/#sessions">See session details →</a>
                    </article>
                    <article class="infoCard" style="margin-top:1rem">
                        <p class="eyebrow">Other ways to contact us</p>
                        <h3>Facebook Messenger</h3>
                        <p>If you already use Facebook, you can message HWFC through our Facebook page.</p>
                        <p><a class="textLink" href="https://www.facebook.com/profile.php?id=100082995559544" target="_blank" rel="noopener">Message HWFC on Facebook →</a></p>
                        <h3>Email</h3>
                        <p><a class="textLink" href="mailto:info@hillsboroughwalkingfootball.com">info@hillsboroughwalkingfootball.com</a></p>
                    </article>
                </aside>
            </div>
        </section>
    </main>
    <?php require __DIR__ . '/../includes/site-footer.php'; ?>
    <script>
        (function() {
            const params = new URLSearchParams(window.location.search);
            const topic = params.get('topic');
            const select = document.getElementById('topic');
            if (topic && select && Array.from(select.options).some(option => option.value === topic)) select.value = topic;
            const status = document.getElementById('formStatus');
            if (params.get('sent') === '1') status.innerHTML = '<div class="notice"><strong>Thank you.</strong> Your enquiry has been sent to HWFC.</div>';
            if (params.get('error') === '1') status.innerHTML = '<div class="notice noticeError"><strong>We could not send your enquiry.</strong> Please check the form and try again, or email info@hillsboroughwalkingfootball.com.</div>';
        })();

    </script>
</body>
</html>
