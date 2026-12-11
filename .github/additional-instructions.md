# Project-specific instructions

## Project context

Record the project's purpose, conventions and layout exceptions here.

The authoritative website version source is `/version.css`, using the `--siteVersion` custom property. The shared `/styles.css` renders this value in every public site footer. When preparing a development build or release, update `/version.css` in line with `documentation/howToRelease.md`.

The site is plain PHP 8.1 with no build step, served by Apache on cPanel shared
hosting. Live and staging are git checkouts on the same hosting account; their
private settings (`HWFC_MEMBER_DB`, `HWFC_MAIL_MODE`, `HWFC_ENV`, `HWFC_SITE_URL`)
are set with `SetEnv` in each site's untracked `.htaccess`. Command-line scripts
do not read `.htaccess`, so they are run with the settings in front, for example
`HWFC_MEMBER_DB="$DB" php scripts/createAdmin.php --list`.

## Command-line scripts

PHP command-line scripts that change data follow the shared Dry-Run Pattern: they
are a dry run by default and make changes only with `--confirm` (short `-y`). They
do not accept `--dry-run` or `--yes`. This covers `scripts/createAdmin.php` (except
`--list`), `scripts/seedTestData.php`, `scripts/removeFinancialData.php`,
`scripts/tidyMemberAddresses.php`, `scripts/anonymiseKitOrders.php` and
`kit/retryNotifications.php`.

## Release history note

From 0.7 this project follows the shared release-branch model in
`documentation/howToRelease.md`: development for 0.7 happens on `release/0.7`,
which starts at `0.7a1`. Releases up to 0.6 had no release branches: each feature
branch was merged straight into `main` and tagged with its alpha version
(`v0.6a5`, `v0.6a6`), and `v0.6` was a final commit on `main`. `main` is what the
live site runs.

## Page layout

All full-page content panels use the standard responsive 1180px shell, aligned with the header and footer. Do not apply narrower maximum widths to section or panel containers. Running text, individual controls, login forms and intentional multi-column cards may retain appropriate widths. Check alignment on desktop and mobile.

## Naming exceptions

Follow the shared Naming Standard and `domainAction` function pattern for all new
and changed code. Until [REQ-011](../project/requirements/features/011-camelCaseNamingConversion.md)
converts them, these existing names keep their current spelling so that stored
data and code stay consistent:

- SQLite table and column names in the member database (`membership_applications`,
  `member_since_date` and so on). New columns follow the existing snake_case
  spelling until REQ-011 migrates the schema.
- Stored History event types (`membership_lapsed`, `member_rejoined` and so on).
- Existing PHP functions in action-first order and existing snake_case Python test
  methods. Rename them only as part of REQ-011, not piecemeal.
- PHP and Python names defined outside the project (`$_POST`, `row_factory`,
  `setUpClass`, `redirect_request` and similar) always keep their spelling.

## Verification

There is no build step. Check changed PHP files for syntax errors:

```sh
for f in $(git diff --name-only -- '*.php'); do php -l "$f"; done
```

Run the HTTP test suites from the repository root. Each starts its own `php -S`
server with a temporary database and needs PHP 8.1+ with `pdo_sqlite`:

```sh
for t in tests/test_adminAuthHttp.py tests/test_kitAdminHttp.py \
         tests/test_memberImportHttp.py tests/test_removeFinancialDataHttp.py; do
    HWFC_TEST_PHP=php python3 "$t" || break
done
```

`tests/test_kitHttp.py` currently fails before running (its test config sits
outside `/config`); this is a known pre-existing problem recorded in
`project/currentIncrement.md`. Screenshot checks use Playwright with the system
Chrome (`executable_path='/usr/bin/google-chrome'`).

Before a staging retest, follow the retest checklists in
`documentation/membershipOperations.md`, `documentation/kitOrderOperations.md` and
`documentation/adminAccessOperations.md`.
