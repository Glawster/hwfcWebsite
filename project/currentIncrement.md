# Current increment

## 0.7a7 — Homepage photography (2026-12-16)

- [REQ-014](requirements/features/014-homepagePhotography.md) on `feature/014-homepagePhotography`, based on `release/0.7`. Five supplied club photos integrated into recruitment news, social football, team cards and club life; the minibus selfie is excluded. Women's recruitment remains first. Preview review approved cartoon replacements for the two purple-kit opponents in the action photo, preserving Hillsborough players. Other four source images are unchanged. Photo framing is smaller, the vertically cropped Over-65s photo is left of its text on desktop, and team images fill their cards at a matching 4:3 aspect ratio without letterboxing.
- Static photo and layout regression checks and link verification complete. PHP lint and desktop/mobile rendered review are outstanding because PHP and a working local Chromium binary are unavailable in this environment. Next: stage and review 1280, 820 and 375 px, confirm publication permissions and integrate through a feature PR. No production deployment.


- 2026-12-15: website administrator reports integrated 0.7a5 tests passed. Proceed with REQ-012 criterion 9. No independent test execution or production approval inferred.

## 0.7a5 — My Membership self-service details (2026-12-12)

- Branch `feature/012-myMemberSelfService` from release/0.7 after #13 was merged and tagged `v0.7a4`; version 0.7a5 checked unused on all branches and tags.
- REQ-012 criteria 7, 8 and 10: `/my-membership/details.php` edits the fields in `HWFC_MEMBER_SELF_SERVICE_FIELDS` (`members/lib/memberSelfService.php`) with validation matching the application form, Save/Cancel, CSRF, and a fingerprint of the editable fields to refuse stale edits (HTTP 409). Invalid saves return 422 and change nothing. History entry `member_details_updated` names changed fields, never values; photography consent also records before and after.
- The dashboard links to the form, shows a saved message, and lists missing required details. Date of birth is shown read-only ("Not recorded" when blank or the 1970-01-01 placeholder).
- Session idle (30 minutes) and absolute (8 hours) expiry were already in place from 0.7a3.
- Criterion 9 added in the second part: `/my-membership/identity.php` submits corrections; `/admin/identityRequests.php` reviews them with a dashboard pending count. Independent administrator confirmation of new mailbox control is mandatory (no automated verification email). Duplicate and stale approval blocked; email change revokes outstanding tokens and old sessions fail their next check. New additive request table, CSRF, one pending request per member and audited decisions. Explicit unknown health and photography states need a schema change; recorded in REQ-012.
- Admin **Edit Details** (`/admin/memberEdit.php`, requested at staging review): same validation and stale check with first name, last name, date of birth and email added; History records `fromX`/`toX` values per field under the administrator (health details as "Changed"); case-only email differences keep the stored address; a shared email is flagged after saving. The Member Details tab links to it, and its outdated notice about emergency and health information was replaced.
- Admin History: each event's From and To values now line up row by row; Membership ID shown only on `application_accepted` or when changed; null values read "Not set".
- Hosting PHP has no `mbstring`; the first staging run failed on `mb_strlen` and was fixed (recorded in `.github/additional-instructions.md`).
- Tests: new `tests/test_memberSelfServiceHttp.py` (13 tests: 9 member, 4 admin edit); all six existing HTTP suites pass locally and on the hosting Python 3.6.8 / PHP 8.4. Screenshots checked at 1280, 820 and 375 px.


- 2026-12-15 integration: existing feature branch was five commits ahead and 22 behind release/0.7. Ported its changes onto `feature/012-myMembershipSelfService` from the current release baseline, preserving sortable records, acceptance dates and new backlog requirements. Historical test results above apply to the original branch; the website administrator subsequently reported integrated self-service tests passed before identity requests were added. The identity-specific regression tests and staging retest remain outstanding. No production deployment. Explicit unknown health/photo state, Pending and Visiting Player access remain outstanding. The development integration is requested via squash PR #14; no production approval inferred.


## Planned 0.7 — Independent HWFC event calendar

- REQ-013 (ToDo): independent HWFC monthly calendar, upcoming list, Past Events archive, event proposals and approval via existing HWFC admin. NIWFF is only a design reference; no shared data, synchronisation or cross-site publication. Implement after current My Membership work; alpha allocation pending.

## Planned 0.7 — Visiting Players

- Approved scope: distinguish Visiting Players from Pending, Active, Lapsed and Rejected records. Add optional Home Club independent of membership status; preserve Code of Conduct acceptance, personal/safety details and History.
- Implementation order: REQ-004 database migration and controlled status transitions; REQ-006 admin classification, conversion, separate counts/filter and Home Club; REQ-012 visitor self-service with verified unique email and internal record identity, without membership ID or card.
- Visitors receive no membership ID, period, expiry, automatic lapse or acceptance/payment email. Conversion uses the same record and normal Pending approval after required details and external fee confirmation. Retain REQ-010 financial exclusions; review export, privacy and retention handling.
- Requirements updated; no code/schema change yet. Keep existing portal eligibility until visitor-specific security checks pass. Do not deploy unfinished visitor support. 

## Sortable admin member records — 0.7

- All eight Members table columns support ascending/descending sorting through keyboard-accessible headings, with active direction indicators. Default remains newest submissions first. Dates sort chronologically, text case-insensitively, IDs naturally, and missing values last. Search, Code of Conduct filtering and row navigation are retained. REQ-006 and membership secretary guide updated; browser regression verification outstanding.

## Membership dates on application acceptance

- Add editable Member Since and Membership Start Date to Pending Application Actions. New applications default to today (UK); imported and declaration-origin records retain dates or leave unknown dates blank. Expiry is derived on save; invalid dates are rejected; expired periods become Lapsed. Status, Membership ID and dates are saved atomically and audited. New applications with current dates open the manual email preview; existing-member records do not. No retrospective date updates.
- Add five HTTP regression cases to `tests/test_removeFinancialDataHttp.py`; execution and staging checks outstanding.

## Code of Conduct name capitalisation

- Normalise uniformly uppercase or lowercase first and last names on submission of a Code of Conduct declaration and creation of an unmatched Pending member. Preserve mixed-case names and existing matched membership data. Unicode case conversion uses mbstring when available; non-ASCII names are preserved without mbstring. No retrospective database update. Verify uppercase, lowercase, mixed-case, hyphenated and apostrophised names, and existing-member matching before release.

## 0.7a4 — My Membership read-only dashboard and card (2026-12-12)

- Branch `feature/012-myMembershipDashboard` from release/0.7; version 0.7a4 checked unused on all branches and tags.
- REQ-012 criterion 6: `/my-membership/account.php` shows the signed-in member's Membership ID, status, Member Since, start and expiry dates, and a virtual membership card only for an Active record with a Membership ID and a valid expiry on or after today (Europe/London). Expired-but-Active records show **Expired**; missing or invalid expiry shows "Not recorded" and no card. Read-only: no record changes, no auto-lapse from the portal.
- Logic in `members/lib/memberPortal.php` (reads only the displayed fields, by the session's application UUID); styles in `/styles.css`. On narrow screens the card appears above the details.
- Deferred by decision (recorded in REQ-012): section (no register field; not to be inferred) and the optional photograph.
- Tests: new `tests/test_memberPortalHttp.py` (7 tests: own details and escaping, no private fields or other records, expiry today valid, expired Active, missing/invalid expiry, Lapsed, request values cannot select another record, signed-out redirect). `tests/test_memberAuthHttp.py` setup moved into a shared `MemberHttpBase`. Screenshots checked at 1280, 820 and 375 px with Playwright and system Chrome.
- My Membership stays disabled by default (`HWFC_MEMBER_AUTH_ENABLED`); production gates from 0.7a3 still apply. Next: 0.7a5 self-service maintenance (criteria 7–10).

## 0.7a3 — My Membership authentication (2026-12-11)

- Branch `feature/012-myMembershipAuthentication`, based on integrated release/0.7. Version 0.7a3 requested explicitly; remote branches and v0.7a2/v0.7a3 refs checked, local refs not accessible.
- REQ-012 InProgress; ADR-004 records passwordless authentication. Added opt-in sign-in, fragment-based deliberate confirmation, hashed single-use tokens, request limits, identity uniqueness checks, isolated sessions and sign-out. Only Active/Lapsed records with permanent ID and unique email are eligible. No personal information displayed.
- Member sign-in mail bypasses global BCC; existing conduct verification send already bypasses BCC; removed BCC from administrator temporary-password send. Existing conduct GET confirmation and its ordinary log-mode capture remain separate outstanding security work.
- Staging acceptance reported by the website administrator on 2026-12-11: all five HTTP regression suites pass (admin authentication, kit admin, member import, financial removal and member authentication). Python 3.6.8 and legacy SQLite test compatibility fixes included. Member authentication suite covers generic responses, shared email, token hash, explicit confirmation, sequential replay, rate limiting, revocation, expiry, session isolation, logout and changed email.
- Manual staging acceptance reported: Code of Conduct email verification, database update and admin display; member sign-in email, browser confirmation and sign-out. Code inspection confirms member authentication, conduct verification and administrator temporary-password send paths omit the global BCC helper. Actual BCC mailbox delivery not independently verified.
- Approved for integration into development release/0.7 only. Keep portal disabled by default; do not enable on production until live BCC exclusion, parallel token consumption, idle/absolute session expiry, browser/mobile and hosting log checks, declaration GET/token logging hardening, and retention/cleanup review pass. OMP/linter checks not independently run. REQ-012 remains InProgress.
- Branch review fixes (2026-12-11), still 0.7a3:
  - Member sign-in: the five-an-hour address limit now counts address and source IP together, with a 30-an-hour cap per address and the existing 20-an-hour cap per IP. A new link revokes only links beyond the three newest, so another person cannot lock a member out by requesting links for their address. ADR-004 amended. Tests `testRevocationExpiryAndRateLimit`, `testOtherSourcesCannotUseUpMemberLimit`.
  - Kit member resend (admin button and `--resend-member`) is refused until the kit manager email has been sent, and the button is hidden until then. Complete and Cancelled orders are resent without bank details or a payment request; the scheduled retry uses the same status-aware wording. Tests `testResendMemberWaitsForManagerEmail`, `testResendMemberForClosedOrderAsksForNoPayment`.
  - `kit/retryNotifications.php` without `--confirm` now exits 2 with a stderr warning when unsent emails exist, so a cron job missing `--confirm` shows up as failing. **Deploying 0.7 still requires adding `--confirm` to the live cron job.**
- Next development increment: 0.7a4, read-only dashboard and virtual card; no member data exposed by 0.7a3. No production deployment.

## Release 0.7 — My Membership planning (2026-12-11)

- [PR #11](https://github.com/Glawster/hwfcWebsite/pull/11) integrates production main into release/0.7. Conflicts resolved on release/0.7 by merging `origin/main` (0.6.1 and 0.6.2); production main was not modified.
- [REQ-012](requirements/features/012-myMembershipPortal.md) captured as ToDo with implementation prompt; REQ-004 reconciled with REQ-010 and portal scope. Authentication ADR pending.
- Proposed sequence (alpha numbers provisional until checked against all branches and tags): 0.7a2 integration and declaration verification; 0.7a3 authentication; 0.7a4 read-only portal/card; 0.7a5 self-service; 0.7a6 declaration/incomplete-record workflows; 0.7a7 staging and Google Form cutover.
- First security gate: exclude authentication and declaration verification links from global BCC; review existing declaration flow, shared-email ambiguity, retention and administrator maintenance. Complete regression tests before implementing member access.
- Version remains 0.7a1 pending integration and version allocation checks. No new runtime code, tests or deployment completed by this planning change.

## 0.7a1: Integration of 0.6.1 and 0.6.2 releases (2026-12-11)

- Merged `origin/main` into release/0.7. Conflicted PHP files were re-merged after applying html-beautify and PHP CS Fixer to the base and both sides, so main's formatting commits did not hide release changes.
- Kept the release/0.7 CLI `--confirm`, `bccEmail` and kit-email resend changes; took main's 0.6.1 wording (Title Case labels, `sentenceCase` question legends, Code of Conduct link text), released documentation status and 0.6.2 panel and privacy changes.
- REQ-004 keeps the release/0.7 split of member-facing portal scope into REQ-012, with main's 0.6.1 delivery status.
- Version remains 0.7a1; the next alpha is still to be allocated after checking all branches and tags.

## Page panel alignment

- Public sections already use the full standard shell; admin guide panels now use the same width. Retain responsive gutters and intentional compact controls and card grids. Visual verification outstanding.

## 0.7a1: Command-line confirm flag — branch `release/0.7`

- `scripts/createAdmin.php` (all but `--list`), `scripts/seedTestData.php`, `scripts/removeFinancialData.php`, `scripts/tidyMemberAddresses.php`, `scripts/anonymiseKitOrders.php` and `kit/retryNotifications.php` (retry and `--resend-manager`) are a dry run by default and change data only with `--confirm` (`-y`), per the shared Dry-Run Pattern. `--dry-run` and `--yes` are refused.
- **Deploying 0.7:** any cron job running `kit/retryNotifications.php` must add `--confirm`, or it will only list unsent emails.
- Tests updated: `tests/test_kitAdminHttp.py`, `tests/test_removeFinancialDataHttp.py`, `tests/test_memberImportHttp.py`, `tests/test_adminAuthHttp.py` (61 tests pass).

## 0.7a1: Copy of every website email — branch `release/0.7`

- New optional `bccEmail` in `config/kitConfig.json`. When set, every email the website sends (kit orders, membership, administrator passwords, contact form) gets a Bcc to it, so an administrator can confirm emails leave the server. The address is not stored in order records. Documented in `documentation/kitOrderOperations.md`.
- Test `testBccCopiesEveryEmailWhenConfigured` in `tests/test_kitAdminHttp.py`; 62 tests pass.

## 0.7a1: Resend kit order emails (command and admin buttons) — branch `release/0.7`

- `php kit/retryNotifications.php --resend-member [--confirm] REFERENCE ...` sends the member's confirmation again to the address on the order, recorded as Resent on the Emails tab; named orders only. Documented in `documentation/kitOrderOperations.md`. Test `testResendMemberConfirmation`.
- The order's Emails tab in admin has **Resend To Kit Manager** and **Resend To Member** buttons (`admin/kitOrderResend.php`), recorded with the signed-in administrator's name. Test `testResendButtonsOnEmailsTab`; 64 tests pass.

## 0.7a1: Integration of 0.6.1 Code of Conduct

- Incorporated the 0.6.1a1 declaration code and documentation; retained 0.7a1 version, email and CLI changes. Outstanding verification and membership maintenance work carry forward.

## Release 0.6.2 — 2026-12-11

- Carry the full-width public section rule from 0.7 back to the 0.6.1 release baseline; remove the narrower admin guide panel limit. Retain responsive gutters, readable paragraph lengths and intentional compact login forms or card grids.
- Replace “for everyone” with “for all” in the Privacy Policy.
- Visual verification outstanding; production deployment not confirmed. See `documentation/v0.6.2.md`.

## Release 0.6.1 — 2026-12-11

- Publish `/code-of-conduct/` with the supplied club document and link from the shared footer and membership form.
- Require explicit unchecked-by-default agreement and reject submissions without it on the server. Record version 1 and UTC acceptance timestamp; migrate existing databases with nullable fields. Display acceptance in member Data Protection; retain recorded acceptance when an older application is merged on rejoin.
- REQ-004 updated. HTTP regression test updated for missing and valid agreement. Tests and staging deployment outstanding.
- This patch is based on released 0.6. The initial declaration changes were carried into `release/0.7`; subsequent typography, formatting and release changes require reconciliation there.
- Apply shared title-case presentation to headings and form labels, legends and table headers on public and admin pages. Record the convention in `.github/additional-instructions.md`; Full-sentence agreement labels and question legends are exceptions and retain sentence case; visual retest outstanding.

## Membership workflow extension — included in 0.6.1, verification pending

- Existing-member declaration at `/members/conduct.php`: mandatory first name, last name, email and agreement; optional Membership ID. Single-use email confirmation link expires after 30 minutes. Requests are rate-limited. Opening the link completes the declaration directly; submission and verification show result screens rather than the empty form.
- Verified unique name/email match records acceptance without changing membership status. No plausible match and no supplied Membership ID creates an incomplete Pending record; conflicting or ambiguous matches go to `/admin/conductReview.php` for administrator attachment or dismissal.
- Members page and policy links updated; admin member list has acceptance column and filter. Acceptance version/time and audit method are recorded.
- Direct admin editing, paper declarations, explicit unknown health/photography states and acceptance counts remain deferred. Declaration data retention/deletion integration, automated tests, formatter checks and final staging verification remain outstanding. Do not deploy this extension until the required privacy/security and verification checks are complete.
- PHP CS Fixer and html-beautify now format source code through repository configuration and pre-commit hooks.
- Proposed 0.7 follow-on: secure My Membership email-link access, restricted personal-data self-service, and replacement of routine Google Form updates. Retain import/export for migration and bulk operations.
- See `documentation/v0.6.1.md`, `documentation/membershipOperations.md` and `documentation/membershipSecretaryGuide.md`.

## Release 0.6 — 2026-12-08

Version 0.6 is the final release of the 0.6a1–0.6a6 builds; release notes in `documentation/v0.6.md`. Deployed to the live site on 2026-12-08: financial removal and address tidy commands run, footer shows 0.6. REQ-010 Completed.

## 010: Remove membership and session financial tracking — 0.6a6, staging retest passed 2026-12-08; awaiting production deployment

Branch `feature/010-remove-financial-tracking`. [REQ-010](requirements/features/010-removeFinancialTracking.md).

- Removed: member Payment Details and Session Details tabs, `admin/memberPayment.php`, `admin/sessionTakings.php` and its dashboard tile, payment columns in import/export (old exports' payment columns are ignored), payment tables and columns in a new database's schema, and payments/takings in `scripts/seedTestData.php`.
- Kept: kit ordering unchanged; acceptance email keeps the fee, bank details and payment reference, without the payment plan line.
- Date Details edits Member Since (new `member_since_date`, first joined; filled once from the start date on upgrade), the start date (latest yearly subscription, drives expiry) and expiry, plus Active/Lapsed. Expiry is always start + 1 year − 1 day (no field; imported expiry ignored). Renewal Date display removed.
- Returning members: Pending applications matching an Active/Lapsed member by name + date of birth or email show a Possible Returning Member panel; `admin/memberRejoin.php` merges the application into the existing record (details replaced, ID and Member Since kept, Active with new start), deletes the duplicate and moves its History. `hwfcMembershipLapsesApply` lapses expired Active members when the dashboard, Members, a member record or the export is opened.
- `scripts/removeFinancialData.php --dry-run|--yes` backs up the database, then deletes payment/takings tables, payment columns and payment history, and records `financial_data_removed`.
- Tests: new `tests/test_removeFinancialDataHttp.py` (8); `test_memberImportHttp.py` updated (13); `test_adminAuthHttp.py` (19) and `test_kitAdminHttp.py` (16) unchanged. All pass.
- Version 0.6a6; release notes `documentation/v0.6a6.md`.
- Outstanding: deploy to staging, run the removal command there (dry run first), and retest using the membership operations member-page retest; then production. Decide whether to keep or delete each backup.

## 004: Address and postcode formatting — 0.6a6, staging retest passed 2026-12-08; awaiting production deployment

- The website application form asks for Address line 1, Address line 2, Town or city and County, stored as one comma-separated address; UK postcodes are stored as `BT27 5EU`.
- Import accepts the same four columns in place of Home address (the club may split the Google Form question to match), joins addresses typed on several lines with commas, and warns about non-UK postcodes. One-line addresses keep their wording.
- `scripts/tidyMemberAddresses.php --dry-run` / `--yes` tidies existing records once per site, with a backup and `member_address_tidied` History entries.
- Tests: `tests/test_memberImportHttp.py` (16, including the website form and the tidy command). Retest on staging: submit an application, import a sheet with the four address columns, and run the tidy command dry run.

## Project guidelines — 2026-12-08

- The organiseMyProjects master guidelines had never been applied to this repository (it started from the 27 Oct starter template and no sync pull request had reached it). `manageProject update --confirm` was run on 2026-12-08: full `.github/agent-instructions.md`, `CLAUDE.md`, `documentation/linter.md`, `documentation/runtimeDeployment.md` and `project/project.yaml` (`localRuntime: false`).
- `.github/additional-instructions.md` now records the hosting set-up, the verification commands and the naming exceptions that stay until [REQ-011](requirements/features/011-camelCaseNamingConversion.md).
- REQ-010's new functions, tests and backup file name follow the Naming Standard. REQ-006's out-of-scope heading and a dead `/privacy/` link in the membership secretary guide were fixed for `manageProject check`.
- Next: REQ-011 (ToDo) converts the remaining code, the member database schema and stored History event types, after REQ-010 is merged.

## 006: Administration page — member-tab changes awaiting retest

Branch: `feature/006-admin-page`

Version: `0.6a5` (staging build)

[Requirement](requirements/features/006-adminPage.md) · [Operations and retest checklist](../documentation/membershipOperations.md#member-page-retest)

The current local changes add separate Notes, History and Data Protection tabs, move consent controls to Data Protection, return note/consent saves to their respective tabs, use club red for the active tab and consent button, and remove inline-code styling from the Session Takings attendance-report help text. History shows stored events for the selected application only; GDPR export, correction and deletion remain CLI-only.

PHP syntax and diff checks passed. Temporary SQLite rendering checks passed for History ordering, member isolation, escaped details, the empty state, and Data Protection tab selection and consent placement. Browser retesting and deployment remain outstanding.

Member Import/Export (`/admin/memberImport.php`) has been added for the member responses Google Form spreadsheet, with a CSV export in the same layout and an opt-in update mode matched by Membership ID; see [member import](../documentation/membershipOperations.md#member-import). `tests/test_memberImportHttp.py` passes. Staging retest is in progress for `0.6a5`; follow the [member import and export retest](../documentation/membershipOperations.md#member-import-and-export-retest).

## 003: Admin authentication — awaiting staging acceptance

[Requirement](requirements/features/003-adminAuthentication.md) · [ADR-003](adr/003-adminPasswordSignIn.md) · [Operations](../documentation/adminAccessOperations.md)

Every `/admin/` page now requires username and password sign-in, following the niwff website. Accounts are managed with `scripts/createAdmin.php` and stored in the member database. The staging bypass (`HWFC_ADMIN_STAGING_MODE`) is removed, so staging needs its own accounts; the local development bypass remains for tests. The second factor moved to REQ-009.

The dashboard is now navigation tiles; the member list moved to Members (`/admin/members.php`), and a read-only Audit page (`/admin/adminAudit.php`) shows accounts, sign-ins and member and kit changes. Account management stays on the command line.

`php kit/retryNotifications.php --resend-manager` resends kit manager emails after the live `managerEmail` was found to be wrong (2026-12-08); see [resending to the kit manager](../documentation/kitOrderOperations.md#resending-to-the-kit-manager).

`tests/test_adminAuthHttp.py` (13 tests), `tests/test_kitAdminHttp.py` (15) and `tests/test_memberImportHttp.py` (12) pass. Next: deploy to staging, create accounts and run the [acceptance check](../documentation/adminAccessOperations.md#acceptance-check), then merge to `main` and repeat on production.

## 002: Kit order tracking — awaiting staging retest

[Requirement](requirements/features/002-kitOrderTracking.md) · [ADR-002](adr/002-kitOrderTrackingInOrderRecords.md) · [Operations](../documentation/kitOrderOperations.md#kit-order-tracking)

Kit Orders (`/admin/kitOrders.php`) lists received orders with status and email state; each order has Order Details, Status and Emails tabs. Status changes are dated, noted and kept as history in the order record. New orders keep exact copies of every email attempt; older orders show a labelled reconstruction. Still on `0.6a5`.

`scripts/anonymiseKitOrders.php` copies live orders to staging with personal data replaced; see [copying live orders to staging](../documentation/kitOrderOperations.md#copying-live-orders-to-staging).

`tests/test_kitAdminHttp.py` (11 tests) and `tests/test_memberImportHttp.py` pass and PHP syntax checks pass. Browser retest on staging remains outstanding. `tests/test_kitHttp.py` already failed before this change: its temporary config sits outside the webroot `/config` directory, which `kitValidateConfigPath` refuses.

The newer remote admin implementation and matching database/payment code have been integrated into `feature/006-admin-page`. Browser retesting remains outstanding.

## Previous membership foundation increment

## 004: Membership application and management — 0.6a1

[Requirement](requirements/features/004-membershipApplicationAndManagement.md)

Branch: `feature/004-membership-application-and-management`

Version: `0.6a1`

The 0.6 increment introduces the public `/members/` section and the first database-backed membership workflow. It includes a new membership application, a link for existing members to update their details, secure server-side validation and storage, privacy-notice version recording, separate photography/publicity consent, relevant health/safety information, and GDPR-supporting CLI export/correction/deletion operations. See [membership operations](../documentation/membershipOperations.md).

The application database is SQLite-backed. Production deployment must set `HWFC_MEMBER_DB` to a protected path outside the public document root. A protected local fallback exists under `members/data/` for development only.

### Deliberately deferred to 0.7

The browser administration page is not part of 0.6. Once membership data exists and the operational workflow can be evaluated, 0.7 will implement the authenticated Members administration interface. REQ-003 Admin Authentication must protect that private interface before member data is exposed through the browser.

Later REQ-004 work also includes application approval/rejection, permanent Membership IDs, membership periods and expiry, payment tracking, import/export, contacts export and virtual membership cards.

### Verification still required

Before 0.6 is deployed for real applications:

- run PHP syntax checks on all new membership PHP files;
- confirm PDO SQLite is enabled on the cPanel host;
- configure `HWFC_MEMBER_DB` outside the web root;
- submit a clearly labelled test membership application;
- verify subject-access export, audited correction and confirmed deletion against the test record;
- verify `/members/data/`, `/members/lib/` and `/members/bin/` cannot be accessed over HTTP;
- verify no database file or exported personal data is tracked by Git;
- review the production retention process against the published privacy policy.

REQ-004 remains `InProgress`/partially implemented until the full requirement is delivered; this increment intentionally delivers only the public/data foundation needed before the 0.7 administration work.

## Merged to main — 2026-12-08

`feature/006-admin-page` was merged into `main`, bringing in main's 0.5a3 changes (Over 65s session, women's international trials news, `/rules/` page). Main's per-page header and footer edits were resolved into the shared `includes/site-header.php` and `site-footer.php`, which now include Rules; `/rules/` was converted to `rules/index.php` to use them. The version stays `0.6a5`. All three HTTP suites (40 tests) pass after the merge; 45 with the emailed-password tests.

Admin accounts now record an email address; `php scripts/createAdmin.php --email ADDRESS firstname.lastname` emails a temporary password that must be changed at first sign-in and expires after 7 days, and `/admin/password.php` lets administrators change their own password (2026-12-08, not yet committed or tried on staging).

Deployed to production on 2026-12-08: settings in the site `.htaccess`, admin accounts created, HTTPS redirect confirmed, kit page fixed after the merge (`3df9f05`). Remaining: the kit manager's first sign-in, resending missed kit manager emails, and asking the host to enable DKIM. Administrator usernames are `firstname.lastname` (club convention, 2026-12-08); `createAdmin.php` warns on others. Accounts created earlier under another name can be replaced by creating the new account and disabling the old one, since usernames cannot be renamed. Every admin header links back to the club website.

Signed-in administrators can read the role and operations guides under **Admin Guides** (`/admin/guides.php`), rendered from `documentation/`: [using the admin area](../documentation/adminUserGuide.md), [membership secretary](../documentation/membershipSecretaryGuide.md) (member maintenance only, no payment or subscription guidance) and [kit manager](../documentation/kitManagerGuide.md).

Before production use: set `HWFC_MEMBER_DB` outside the web root, set `HWFC_MAIL_MODE=send`, create administrator accounts with `scripts/createAdmin.php --email`, run the [admin acceptance check](../documentation/adminAccessOperations.md#acceptance-check), then resend the missed kit manager emails with `php kit/retryNotifications.php --resend-manager --open`.

## Integration with main

Main's kit-order fixes and requirement statuses have been integrated while retaining the administration branch's shared PHP pages and member layouts. Requirements 001 and 005 are Completed; 004 remains InProgress. The incoming kit-window requirement was renumbered to 008 because 006 already identifies the Administration Page. Requirement 007 now references 008; the next available requirement number is 009.

Merge verification: PHP syntax checks passed for 35 admin, kit, membership and public-page files. History and Data Protection SQLite rendering checks passed. The HTTP suite could not start because this session blocks local sockets (`PermissionError`); PHPUnit was not available in this environment. Browser/HTTP retesting remains required.
