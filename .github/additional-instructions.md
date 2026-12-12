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

On the hosting account, SQLite databases and log files live under
`~/.local/state`, in one folder per site: `~/.local/state/hwfc/` for live and
`~/.local/state/hwfc-staging/` for staging (mode `0700`). This holds the member
database (`HWFC_MEMBER_DB`), the backups scripts write beside it, the mail log
(which defaults to the database's folder) and command logs such as the kit retry
cron log. Nothing of this kind goes in the site folder or under `public_html`.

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

Feature pull requests into a release branch are merged with **Create a merge
commit**, and the `v0.7aN` tag goes on that merge commit. Squash merges are used
only when a release goes to `main`.

## Page layout

All full-page content panels use the standard responsive 1180px shell, aligned with the header and footer. Do not apply narrower maximum widths to section or panel containers. Running text, individual controls, login forms and intentional multi-column cards may retain appropriate widths. Check alignment on desktop and mobile.

## Website typography

Use Title Case for all visible headings and form field labels, including fieldset legends and table headings, on the public website and administration pages. Capitalise the initial letter of each word consistently (for example, `First Name`, `Date Of Birth`, `Code Of Conduct`); preserve established acronyms such as HWFC, ID, GDPR and proper names. Write new UI strings accordingly. The shared stylesheet provides a capitalisation fallback. Do not capitalise user-entered values, body copy or validation messages. Use normal sentence case for full-sentence checkbox/radio declarations, consent statements and question-style legends; use the `sentenceCase` class for other sentence-style labels or legends. Preserve proper nouns and acronyms.

## Naming exceptions

Follow the shared Naming Standard and `domainAction` function pattern for all new
and changed code. Until [REQ-011](../project/requirements/features/011-camelCaseNamingConversion.md)
converts them, these existing names keep their current spelling so that stored
data and code stay consistent:

- SQLite table and column names in the member database (`membership_applications`,
  `member_since_date` and so on). New columns follow the existing snake_case
  spelling until REQ-011 migrates the schema.
- Stored History event types (`membership_lapsed`, `member_rejoined` and so on).
- Existing PHP functions in action-first order. Rename them only as part of
  REQ-011, not piecemeal.
- PHP and Python names defined outside the project (`$_POST`, `row_factory`,
  `setUpClass`, `redirect_request` and similar) always keep their spelling.

## Verification

There is no build step. Check changed PHP files for syntax errors:

```sh
for f in $(git diff --name-only -- '*.php'); do php -l "$f"; done
```

PHP is formatted with [PHP CS Fixer](https://cs.symfony.com/) using the rules in
`.php-cs-fixer.dist.php` (PSR-12 plus PHP 8.1 migration rules, no risky fixers).
Install it once with `composer global require friendsofphp/php-cs-fixer`, then
check or fix formatting from the repository root:

```sh
php-cs-fixer check --diff   # report only
php-cs-fixer fix            # apply
```

The `php-cs-fixer` pre-commit hook fixes staged PHP files automatically; it finds
the tool on `PATH` or in `~/.config/composer/vendor/bin`.

HTML embedded in PHP files is formatted with `html-beautify` from
[js-beautify](https://github.com/beautifier/js-beautify) using `.jsbeautifyrc`
(4-space indent, no line wrapping, PHP tags left untouched). Run it before
PHP CS Fixer, because PHP CS Fixer re-indents some PHP blocks inside templates:

```sh
html-beautify --config .jsbeautifyrc --replace $(git ls-files '*.php')
php-cs-fixer fix
```

The `html-beautify` pre-commit hook installs its own pinned js-beautify and runs
before the `php-cs-fixer` hook. Because formatting moves whitespace between tags,
HTTP tests that check rendered markup should match with `assertRegex` and `\s*`
between tags rather than exact strings.

Run the HTTP test suites from the repository root. Each starts its own `php -S`
server with a temporary database and needs PHP 8.1+ with `pdo_sqlite`:

```sh
for t in tests/test_adminAuthHttp.py tests/test_kitAdminHttp.py \
         tests/test_memberImportHttp.py tests/test_removeFinancialDataHttp.py \
         tests/test_memberAuthHttp.py tests/test_memberPortalHttp.py \
         tests/test_memberSelfServiceHttp.py; do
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

Before a staging retest or release, `pre-commit run html-beautify --all-files`
and `pre-commit run php-cs-fixer --all-files` must pass with no files changed. This is in addition to the `runLinter` and Black steps in
`documentation/howToRelease.md`, which cover Python only.

## Hosting PHP extensions

The hosting PHP (8.4 on clanneolas) has no `mbstring` extension. Do not call
`mb_*` functions unguarded: count or cut UTF-8 text with `preg_*` and the `u`
modifier, or guard with `function_exists('mb_strlen')` as existing code does.

## Hosting Python compatibility

The clanneolas staging host runs Python 3.6.8. HTTP regression tests must remain compatible with Python 3.6: pass string paths to sqlite3.connect, avoid Path.unlink(missing_ok=True), and avoid newer standard-library APIs and syntax. Run tests on the hosting interpreter before staging acceptance.
