# Hillsborough Walking Football Club Website

Website for Hillsborough Walking Football Club.

The site is intended to be the authoritative source of permanent club information. The Facebook Page is used for public news, photographs and reports; WhatsApp is used for member event publication and session-attendance polls; YouTube is used for club video. HWFC will not operate a Facebook Group. The longer-term website approach for event publication is still to be decided.

## Phase 1 Structure

- `/` — Home
- `/rules/` — Quick pitchside rules guide
- `/play/` — Walking football information, sessions, costs and first-visit guidance
- `/mens/` — Men's walking football
- `/ladies/` — Ladies' walking football
- `/about/` — About HWFC
- `/contact/` — Club contact form and contact routes
- `/kit/` — Member kit ordering during configured windows
- `/members/` — Membership applications and existing-member declarations
- `/code-of-conduct/` — Club Code of Conduct

Design and content specifications are stored under `documentation/`.

## Current Status

Phase 1 site implementation is now in place. Current repository release: [0.6.1](documentation/v0.6.1.md). Production deployment and final verification are tracked separately.

The implementation is deliberately lightweight:

- Plain HTML.
- Shared responsive CSS.
- No JavaScript framework.
- A small amount of progressive JavaScript on the Contact page for query-string preselection and form status messages.
- PHP contact-form handler for cPanel hosting.

The approved Hillsborough club badge is stored at `assets/hwfc-logo.png` and appears in
the shared page header and browser icon. The adjacent club name remains visible for clear
identification and accessibility.

The About page also deliberately leaves the formal Hillsborough Boys FC relationship, affiliations and proposed values visibly unconfirmed until the club confirms them.

## Contact Form

The form posts to `contact/send.php` and performs server-side validation before using PHP `mail()` to send the enquiry to:

`info@hillsboroughwalkingfootball.com`

It also includes a simple honeypot field for basic bot filtering.

The form should be tested on the production cPanel host because successful delivery depends on the server's PHP mail configuration and domain mail setup.

## Deployment

The production site is hosted at:

`hillsboroughwalkingfootball.com`

The live document root is intended to be a checkout of this repository. Deployment can therefore remain a simple pull from `main` once changes have been reviewed.

## Kit ordering

The `/kit/` workflow uses PHP 8.1+ and private server-side configuration for the catalogue, ordering window, bank destination and notification addresses. See [kit ordering operations](documentation/kitOrderOperations.md) for deployment, recovery and tests. Production cPanel outbound-email acceptance is still required before REQ-001 is complete.

## Administration

The private `/admin/` area (members, kit orders, member import/export, audit and admin guides) requires an administrator account. See [admin access operations](documentation/adminAccessOperations.md) for accounts and deployment, and the role guides — [using the admin area](documentation/adminUserGuide.md), [membership secretary](documentation/membershipSecretaryGuide.md) and [kit manager](documentation/kitManagerGuide.md). Signed-in administrators can also read these under **Admin Guides** in the admin area.

## Code formatting

PHP is formatted with PHP CS Fixer (`.php-cs-fixer.dist.php`) and the HTML
inside PHP files with html-beautify (`.jsbeautifyrc`). Both run as pre-commit
hooks. Set up once per clone:

```bash
composer global require friendsofphp/php-cs-fixer
pre-commit install
git config blame.ignoreRevsFile .git-blame-ignore-revs
```

Format the whole repository (html-beautify first, then PHP CS Fixer):

```bash
pre-commit run html-beautify --all-files
pre-commit run php-cs-fixer --all-files
```

See [additional instructions](.github/additional-instructions.md#verification)
for running each tool directly.

## Tests

Run the PHP HTTP and browser acceptance suite from the repository root:

```bash
HWFC_TEST_PHP=php python -m unittest discover -s tests -p 'test_*.py'
```

Requires PHP 8.1+, Python Playwright and its Chromium browser. See
[kit ordering operations](documentation/kitOrderOperations.md#local-verification)
for the PHPUnit command and verification details.
