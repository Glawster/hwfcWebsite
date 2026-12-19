# Membership operations

## 0.6 scope

Version 0.6 introduces the public `/members/` section and the first database-backed membership workflow for REQ-004.

Included in 0.6:

- public membership application;
- existing-member details link to the current Google Form;
- server-side validation and CSRF protection;
- SQLite membership application database;
- `Pending` application state;
- privacy-notice version and submission timestamp recording;
- separate photography/publicity consent;
- relevant health/safety information only;
- non-personal audit events;
- CLI subject-access export, correction and deletion tooling.

Deferred to 0.7 and later increments:

- authenticated browser administration;
- application acceptance/rejection UI;
- permanent Membership IDs;
- membership periods, expiry and renewals;
- shared bank-transfer instructions in the acceptance email (payments themselves are not tracked on the website; see [REQ-010](../project/requirements/features/010-removeFinancialTracking.md));
- spreadsheet/vCard import/export;
- virtual membership cards.

Browser administration requires [REQ-003](../project/requirements/features/003-adminAuthentication.md) sign-in; see [admin access operations](adminAccessOperations.md).

## Code of Conduct declarations (0.6.1)

New applications require an explicit Code of Conduct checkbox. Existing members can use `/members/conduct.php` without repeating the full application. First name, last name, email and agreement are required; Membership ID is optional.

The system emails a single-use confirmation link valid for 30 minutes, which completes the declaration immediately when opened; the initial form already captures explicit agreement. The page redirects to a token-free result screen, and the form is hidden after submission and confirmation. Email security scanners may automatically follow links, so acceptance evidence must distinguish the initial agreement from token redemption. Tokens are stored as hashes in the SQLite `conduct_declarations` table. Requests are limited to five per hour by email or IP hash. Use the existing `HWFC_MEMBER_DB`, `HWFC_MAIL_MODE`, `HWFC_MAIL_LOG` and `HWFC_SITE_URL` settings. Configure the site URL to the correct HTTPS staging or production origin, use log mode on test systems, and protect the mail log because it contains live verification links.

A unique case-insensitive name/email match records version and UTC acceptance time on the existing record without changing its status. A conflicting name, email or Membership ID or multiple plausible matches requires review. If there are no plausible matches and no supplied Membership ID, the system creates a Pending record with the supplied name/email and blank required text fields; it does not approve or renew membership. The current legacy health and photo flags default to zero, so these must not be interpreted as answered for a declaration-only record. Explicit unknown-state handling is outstanding.

Administrators can open Members, filter by acceptance, and use Review Code of Conduct declarations to attach a verified declaration to the correct record or dismiss it. Verify identity before attaching. The policy version and acceptance time are shown in Data Protection; declaration audit events record method and actor.

From 0.7a8, a signed-in member can agree to the current version directly from My Membership without another email verification. Administrators can record an existing signed paper declaration on the member's Data Protection tab; check the document against the current version, enter its signing date and confirm the evidence. The recorded timestamp is when the system records the agreement, and the paper signing date is retained separately in the audit. Repeating a current declaration does not replace its recorded evidence. Neither route approves an application, issues a membership ID or changes membership status.

### Declaration deployment and retest checklist

- Confirm the SQLite migration on a backup and a test copy; inspect nullable acceptance fields and the declaration table.
- Check PHP syntax and run existing HTTP suites and new declaration regression tests (new tests still to be written).
- Test mandatory fields, CSRF, generic response, email delivery, HTTPS origin, expiry, replay, rate limiting and link confirmation.
- Test a unique match, shared email, conflicting ID, multiple matches, rejected record, unmatched Pending creation and repeated submission; ensure no unwanted duplicates, membership activation or overwriting of existing details.
- Test admin review authentication, record selection, dismissal, acceptance display/filter and history; check that unauthorised requests cannot read or modify declarations.
- Verify direct editing and completion of incomplete records and distinguish unanswered health/photography fields from an explicit No.
- Integrate declaration records and mail logs with retention, subject-access and deletion workflows; review the published privacy notice and data minimisation before production.
- Paper declaration recording and acceptance summary counts remain outstanding. Member self-service ([My Membership](#my-membership-sign-in-07a3-and-dashboard-07a4)) and removal of the Google Form remain planned for 0.7.

**Status:** included in repository release 0.6.1; full verification and production deployment remain outstanding.

## My Membership sign-in (0.7a3), dashboard (0.7a4) and self-service details (0.7a5)

My Membership (`/my-membership/`) is the member-facing portal for [REQ-012](../project/requirements/features/012-myMembershipPortal.md). The design is recorded in [ADR-004](../project/adr/004-memberEmailSignIn.md). 0.7a3 added sign-in and sign-out; 0.7a4 added a read-only dashboard and virtual card; 0.7a5 lets members update their own contact, emergency-contact, health and photography details (`/my-membership/details.php`, logic in `members/lib/memberSelfService.php`). Members can change only the columns listed in `HWFC_MEMBER_SELF_SERVICE_FIELDS`; every other request value is ignored. Saves are CSRF-protected, refused when the record changed since the form was opened, and recorded in History as `member_details_updated` with field names only. Administrators edit the same fields plus name, date of birth and email at `/admin/memberEdit.php`; their History entries record old and new values (health details only as "Changed"). What members and the membership secretary see is in the [membership secretary guide](membershipSecretaryGuide.md#my-membership-members-signing-in).

### Membership details change requests

The signed-in member submits proposed changes to name, date of birth and registered email at `/my-membership/identity.php`; `/admin/identityRequests.php` reviews it. `members/lib/memberIdentity.php` creates the additive `member_identity_requests` table with original/proposed JSON, member UUID, request status and timestamps/actor. A partial unique index enforces one Pending request per member; the submission transaction also applies a one-hour rate limit. Both mutation routes require their own authentication and CSRF. Approval checks the original details against current data and uniqueness across all member statuses, and changes the record and audit atomically. New email control must be independently verified by the administrator; the checkbox records that attestation, not an automated proof. Email changes delete outstanding authentication tokens and existing sessions fail the email identity check. History records request ID, decision, actor and changed field names, not the proposed values.

Back up before upgrade. Request records contain personal data including previous/proposed identity details. Include them in the subject-access, retention and deletion review before enabling production; foreign-key cascade applies when deleting a member with foreign keys enabled, but existing CLI/export paths have not been verified for this new table. No automated decision email or automated mailbox verification in this increment. See the [0.7a5 release notes](v0.7a5.md) for retest steps.

### Switching it on

My Membership is **off unless `HWFC_MEMBER_AUTH_ENABLED=1`**. While it is off, every `/my-membership/` page returns HTTP 503 and the menu link is hidden. Keep it off on the live site until the production checks below have passed.

To switch it on, add these to the site's untracked `.htaccess`:

```apache
SetEnv HWFC_MEMBER_AUTH_ENABLED 1
SetEnv HWFC_SITE_URL https://hillsboroughwalkingfootball.com
SetEnv HWFC_MAIL_MODE send
```

- `HWFC_SITE_URL` must be the site's own `https://` address with no path; the sign-in link is built from it, never from the request. On staging, use the staging address.
- `HWFC_MEMBER_DB` must already point to the member database outside the web root.
- Pages refuse plain HTTP with 403, so PHP must see HTTPS (`$_SERVER['HTTPS']`).
- **Never set `HWFC_MEMBER_AUTH_TEST` or `HWFC_MEMBER_AUTH_TEST_MAIL` on hosting.** They exist only for the local test suite.

To switch it off again (rollback), remove `HWFC_MEMBER_AUTH_ENABLED`. Member records are not affected.

### How sign-in works

- A member or applicant enters their email address. The email (ignoring case and surrounding spaces) must appear on exactly one record across all statuses. Active and Lapsed records require a Membership ID; Pending records are eligible only without one. Rejected records and inconsistent status/ID combinations are ineligible. The response is the same whether or not the address is eligible.
- Pending applicants see their status and may complete details and request membership details corrections; they have no membership dates or card in the dashboard. Missing date of birth links to membership details correction. On the Pending edit form, health and photography choices are unselected on opening and must be explicitly answered when saving. This is a form safeguard only: the legacy database flags still cannot distinguish unknown from No. Do not treat a saved application or sign-in as approval. A newly allocated Membership ID invalidates the previous applicant session.
- The email contains a 256-bit random token in the link's `#` fragment, so it does not reach web server access logs. The confirmation page moves it into a CSRF-protected POST when the member selects **Confirm Sign-In**; opening the link alone (for example by a mail scanner) never signs anyone in. JavaScript is required.
- Tokens last 30 minutes and work once. Issuing a new link cancels any links beyond the three newest for that member.
- Sign-in emails are sent directly to the member, never copied to the `bccEmail` address.
- Sessions use their own `hwfc_member` cookie limited to `/my-membership/` (Secure, HttpOnly, SameSite=Lax), separate from the admin session. They end after 30 minutes idle, 8 hours in total, or on sign-out. Every page re-checks eligibility, so changing a member's email, status or Membership ID, or giving another record the same email, signs them out.

### Dashboard and virtual card (0.7a4)

`/my-membership/account.php` reads the signed-in member's record by the application UUID from their session; no request value selects a record. `members/lib/memberPortal.php` reads only name, preferred name, Membership ID, status and the three membership dates, and never writes. Dates display as, for example, `31 August 2027`; a missing or invalid date shows as "Not recorded".

The card is shown only when the record is Active, has a Membership ID and has a valid expiry date on or after today in Europe/London, the same rule the automatic lapse uses. An Active record whose expiry has passed shows as **Expired** without changing the stored status; one with no expiry shows no card. The card has no section (the register does not hold one yet) and no photograph; both are recorded as remaining work in REQ-012. Styles are in `/styles.css`; the page uses no inline styles or scripts, in line with its Content-Security-Policy.

### Request limits

Requests are counted for an hour and limited to:

- 5 per email address from the same IP address;
- 30 per email address from all IP addresses together;
- 20 per IP address for any email addresses.

Requests over a limit get the same generic response and send no email. Limits count unknown addresses too.

### Stored data

Two tables are created automatically in the member database:

- `member_auth_tokens`: SHA-256 hashes of unexpired sign-in tokens, the member's application UUID, a hash of the email and the issue and expiry times. Expired rows are removed on the next request.
- `member_auth_requests`: SHA-256 hashes of the requested email and source IP with the request time, kept for an hour for the limits.

No token or email address is stored in plain text or written to the PHP error log. Backups of the database contain these tables; review their retention before production.

### Production checks

Before switching it on in production, complete the outstanding checks in the [0.7a3 release notes](v0.7a3.md): that the BCC mailbox receives no sign-in emails, concurrent use of one link, idle and absolute timeouts, browser and mobile layout, hosting logs free of tokens, Code of Conduct declaration token handling, and retention of the authentication tables.

## Database location

Membership data must not be committed to Git or stored in a publicly downloadable location.

The application reads the database path from `HWFC_MEMBER_DB`.

For production, configure it to a path outside the website document root. On the hosting account databases live in `~/.local/state/hwfc/` (staging: `~/.local/state/hwfc-staging/`):

```bash
export HWFC_MEMBER_DB="$HOME/.local/state/hwfc/members.sqlite"
```

Script backups are written beside the database, and the mail log defaults to the same folder, so they stay there too.

The exact cPanel mechanism may be an environment setting, PHP-FPM configuration, or another protected server configuration available on the host.

A local-development fallback exists at `members/data/members.sqlite`. The directory contains an Apache `.htaccess` denial rule and database files are ignored by Git, but this fallback should not be used as the preferred production location.

The database file is chmod `0600` where supported and its containing directory is created with `0700` where supported.

PHP requires PDO SQLite support.

Check with:

```bash
php -m | grep -Ei 'pdo|sqlite'
```

## Data held in 0.6

A pending membership application stores:

- first and last name;
- optional preferred name;
- date of birth;
- home address (one line, parts separated by commas) and postcode (UK postcodes in standard form, such as `BT27 5EU`);
- email and telephone number;
- preferred contact method;
- explicitly selected membership section;
- emergency contact details;
- optional second emergency contact;
- whether relevant health/safety information exists and the supplied details;
- photography/publicity choice;
- privacy-notice version shown at submission;
- submission/update timestamps;
- application status.

The database does not store member banking credentials or account details.

## Accepting applications

The Pending member's Application Actions form includes Member Since and Membership Start Date. New applications without dates default to the UK current date; imported and declaration-origin records retain stored dates and leave unknown dates blank. Confirm the actual dates before accepting, rather than treating a declaration as payment. A blank Member Since defaults to the start date when known. The server validates dates, calculates expiry as one year less a day after start, assigns the Membership ID and records status and dates in the acceptance audit in one transaction. An expired period is accepted as Lapsed; unknown expiry remains Active without automatic lapsing. New applications with current dates continue to the manual acceptance-email preview, while declaration-origin and imported records return to the member record. No email is sent automatically.

Retest default and imported dates, unknown dates, invalid/future Member Since, expired periods, derived expiry, audit and email preview routing.

## Member administration tabs

The member record at `/admin/member.php?id=<application UUID>` groups administration into tabs under [REQ-006](../project/requirements/features/006-adminPage.md). Membership and data-protection rules remain defined by [REQ-004](../project/requirements/features/004-membershipApplicationAndManagement.md).

| Tab | Purpose |
| --- | --- |
| Member Details | Identity, contact information and application actions. |
| Date Details | Membership status, start and expiry dates and renewal date; change the dates or set Active/Lapsed; send a renewal reminder to Lapsed members. |
| Notes | Internal administration notes. Saving or validation errors return to this tab. |
| History | All stored audit events for this application, newest first, with timestamps and recorded details. |
| Data Protection | Privacy notice, photography/publicity consent and the home for subject-access, correction, retention and erasure workflows. |

The selected tab uses club red, with a darker red interaction state. Update Consent uses the same red primary-button style as other save actions, and returns to Data Protection after saving.

On desktop, Member Details places Membership ID beside the three name fields. Date Of Birth occupies the first column on its own row. Home Address starts the next row and spans three columns with Postcode in the fourth. Email starts a separate contact row followed by Telephone and Preferred Contact. The grid adapts to two columns on tablet and one on mobile, with Home Address spanning the available width.

### Edit Contact Details (0.7a9)

[REQ-015](../project/requirements/features/015-memberContactRecords.md) acceptance criterion 3. `/admin/memberContactEdit.php?id=<application UUID>` changes only first name, last name, preferred name, email address and telephone number, without the full Edit Details form's required contact, emergency, health and photography answers. Only first name is required; an email, when given, must be valid and is stored in lower case.

- **Eligibility:** status Pending, no Membership ID, and still missing details: a blank last name or email, any field `memberSelfServiceMissing()` lists, or a missing date of birth (blank, invalid or `1970-01-01`). The Member Details tab shows **Edit Contact Details** beside **Edit Details** only then; other records are redirected to Member Details with a message.
- **Concurrency:** the form carries a fingerprint of the five fields. The save runs in a `BEGIN IMMEDIATE` transaction, re-reads the record, and is refused if the fingerprint no longer matches (409, form reloaded) or the record is no longer eligible (redirect, nothing saved).
- **History:** `member_details_updated` in the same form as Edit Details: `membershipId`, a `fromX`/`toX` pair per changed field (built by `memberDetailsChangeValues()`) and `actor`.
- **Acceptance:** these records may be accepted with partial details while the register is being built. New applications through the website form still need complete details, which the form enforces.
- **Shared email:** a new email address another record already holds needs confirmation before it is saved; see Shared telephone numbers and email addresses below. Blank email addresses are never treated as shared.
- Code: `members/lib/memberContactEdit.php`, `admin/memberContactEdit.php`. Tests: `tests/test_memberContactRecordsHttp.py`.

### Add Contact (0.7a9)

[REQ-015](../project/requirements/features/015-memberContactRecords.md) acceptance criterion 2. **Add Contact** on the Members page (`/admin/memberContactAdd.php`) creates a Pending record from a first name, a telephone number and where the details came from; last name, preferred name and email are optional. It replaces the direct SQL used for the 2026-12-17 WhatsApp records.

- **Stored:** status `Pending`, no Membership ID, date of birth, address, postcode, preferred contact, emergency contact and privacy notice version blank, Code of Conduct not accepted. Email is stored in lower case. Admin notes record the source, never the telephone number.
- **History:** `member_contact_created` with `source` and `actor` only.
- **No email** is sent. The record then shows **Edit Contact Details**, and a member with a unique email can complete it through My Membership.
- **Acceptance:** like imported and declaration records (`memberRecordFromOtherSource()`), acceptance leaves the dates blank by default and does not open the new-member acceptance email.
- **Shared telephone:** see [Shared telephone numbers](#shared-telephone-numbers-07a9).
- Code: `members/lib/memberContacts.php`, `admin/memberContactAdd.php`. Tests: `tests/test_memberContactRecordsHttp.py`.

### Shared telephone numbers and email addresses (0.7a9)

[REQ-015](../project/requirements/features/015-memberContactRecords.md) acceptance criterion 4. Numbers are compared by `hwfcMemberPhoneKey()`: spaces, hyphens, dots, slashes and brackets are ignored, and `+44` or `0044` (with or without a following `(0)`) is the same as a leading `0`. Blank numbers never match. Stored numbers are not changed.

- **Add Contact, Edit Contact Details and Edit Details:** when the number being saved is held by another record, nothing is saved (HTTP 409). The form is shown again with what was typed, a notice naming each other record (name, Membership ID or reference, status, linked in a new tab) and a confirmation checkbox. The checkbox carries the compared number, so it only confirms that number. The edits check only when the number changes (by compared form); re-spacing a number or editing other fields does not ask again. The check runs inside the save's write transaction.
- **Email addresses (0.7a9 follow-up):** the same applies to a new email address, compared trimmed and in lower case (`hwfcMemberEmailKey()`); the notice adds that neither member can sign in to My Membership while the address is shared, and the confirmation is `confirmSharedEmail`. Both checks run together (`hwfcMemberSharedContactCheck()`), so one response can ask about both. This replaces the message that used to appear after saving.
- **My Membership:** members are never warned or shown other records. Members cannot change their email address there.
- **Import preview:** New rows, and Update rows that change the number, are flagged when another record or an earlier spreadsheet row holds the number. They start unticked, **Check All** leaves them unticked, and ticking one confirms it. The commit does not repeat the check.
- Code: `members/lib/memberDb.php` (`hwfcMemberPhoneKey`, `hwfcMemberPhoneMatches`, `hwfcMemberSharedPhoneConfirmed`, `hwfcMemberEmailMatches`, `hwfcMemberSharedEmailConfirmed`, `hwfcMemberSharedContactCheck`), `admin/lib/sharedContactWarning.php`, `hwfcMemberImportMarkSharedPhones()`.

### Membership dates and Lapsed

Membership payments, payment plans and session takings are not tracked on the website ([REQ-010](../project/requirements/features/010-removeFinancialTracking.md)). Members still pay by bank transfer using the details in the acceptance email; the treasurer keeps those records outside the website.

- **Dates:** Date Details on an Active or Lapsed member edits **Member Since** (`member_since_date`, when they first joined; unchanged on renewal; blank defaults to the start date; not after the start date or in the future) and **Membership Start Date** (latest yearly subscription). The expiry date is always start + 1 year − 1 day: it is shown but never entered, and a posted or imported expiry is ignored. Renew by setting the new start date. There is no separate renewal date.
- **Upgrade:** opening the database with 0.6a6 adds `member_since_date` once and fills it from each member's existing start date. Correct it on Date Details where a member joined earlier. Leaving expiry blank sets it to one year less a day after the start. Expiry cannot be before the start. Each change is recorded in History with the old and new dates.
- **Automatic lapsing:** an Active member whose expiry date has passed (UK date) becomes Lapsed the next time an administrator opens the dashboard, the Members page, a member record or the export. History records it with the actor `automatic (expiry date passed)`. Members with no expiry date never lapse automatically.
- **Renewing:** saving a start date that brings a Lapsed member's expiry to today or later makes them Active again, recorded as `membership_reactivated`.
- **By hand:** the Status choice on the same form marks an Active member Lapsed at any time, or a Lapsed member Active if their expiry date is today or later (or they have no dates yet). Both are recorded under the administrator's name.
- Only accepted members (with a Membership ID) can be Active or Lapsed. Pending and Rejected are handled on Member Details as before.
- Lapsed members show the **Send Renewal Reminder** button on Date Details.
- **Returning members:** a Pending application whose first and last name (case and surrounding spaces ignored) and date of birth, or email address (case ignored), match an Active or Lapsed member with a Membership ID shows a Possible Returning Member panel. Blank values never match: a blank email address or a blank date of birth is not treated as the same (0.7a9), and the import placeholder date of birth `1970-01-01` counts as blank. **Rejoin As HWFC-…** (`/admin/memberRejoin.php`) re-checks the match, copies the application's personal details, contacts, health, consent and privacy version onto the existing record, keeps Membership ID, Member Since, notes and Form Answers, sets the new start date with derived expiry and status Active, appends a note, moves the application's History to the member, deletes the duplicate application, records `member_rejoined` (field names only) and opens the acceptance email. It cannot be undone.

History is scoped to the application UUID, not a search across people with matching names or email addresses. Recorded lapse and return events appear together when they belong to that same application. Separate applications are not automatically linked, and missing historical events cannot be reconstructed. No audit events produces an explicit empty-history message. Audit details are displayed as escaped text in From, To and Who columns: previous values go under From, new values and other recorded context under To, and the recorded actor under Who. Missing values display a dash; historical actor labels are shown as recorded.

Undo Acceptance returns a mistakenly accepted application to Pending and releases its allocated Membership ID for reuse, with an audit record. A member lapsing or leaving does not release their ID.

### Member-page retest

Use test records and the same website build containing these changes.

1. Open each member tab and confirm the selected tab is red and the URL selects the corresponding section.
2. Open Notes, change and save a note, and confirm Notes remains selected and the saved text appears. Confirm notes no longer appear in Member Details.
3. Open Data Protection and confirm the privacy-notice link, consent controls and subject-access, correction and retention/erasure descriptions are present. Confirm those GDPR actions are clearly described as CLI-only.
4. Change photography/publicity consent on a test record. Confirm the red Update Consent button saves the choice and returns to Data Protection. Confirm consent controls no longer appear in Member Details.
5. Open History and confirm the note and consent audit events appear, newest first, with their recorded details. Check a second member to confirm events are isolated. A record with no events must show the empty-history message.
6. Where recorded lapse and return events exist for the same application, confirm both appear in History. This tab does not create lapse/return events or merge separate applications.
7. On a test member, change the expiry date to a past date and save: confirm the member becomes Lapsed. Change it to a future date and confirm they are Active again. Set Lapsed by hand and back to Active, and confirm each appears in History.
8. Repeat the tab checks at a narrow mobile width; confirm tabs remain reachable and history tables scroll within their container.

## Member import

The Member Import/Export page at `/admin/memberImport.php` imports existing members from the "Hillsborough Walking Football Club – Member Responses" Google Form under the [REQ-004](../project/requirements/features/004-membershipApplicationAndManagement.md) import rules. Download the responses sheet from Google Sheets as Microsoft Excel (`.xlsx`) or as CSV for the Form Responses sheet. The column headings must match the form; a file with missing headings is rejected before preview.

Uploading shows a preview and saves nothing. Each row is marked:

| Result | Meaning |
| --- | --- |
| New | Saved as a `Pending` application when the import is confirmed. |
| Update | Update mode only: the row's Membership ID matches a member and at least one value differs. The changed fields are listed with old and new values; health information shows only that it changed. |
| Unchanged | Update mode only: the row matches a member and nothing differs. |
| Duplicate | Matches an existing member, or an earlier row, by first and last name plus date of birth or email address, or by Membership ID when update mode is off. Skipped; the existing record is not changed. |
| Invalid | Missing or invalid required details, such as an invalid date of birth or one that makes the member under 16. Skipped; correct the spreadsheet and import again. |

Every New and Update row has a tick box, ticked by default. Check All and Uncheck All select or clear them all, and only ticked rows are applied. Duplicates are checked again when the import is confirmed. Each imported record gets a `member_imported` audit event with the file name and spreadsheet row. Re-importing the same spreadsheet is safe: rows already imported appear as duplicates.

A missing date of birth does not block the import: the member is saved with `01/01/1970` as a placeholder, the preview shows a warning, and Notes records that the date must be amended. Correct it on the member record once known.

Earlier imports kept the form answers as lines in Notes. Opening the database with this version moves those lines into Form Answers once, leaves any other notes in place, and records a `form_answers_moved_from_notes` History event.

Imported members remain `Pending`. Accept each one from their member record to allocate a Membership ID.

Mapping from the form:

- "Full name" is split at the last space: the final word becomes the last name. Check multi-word surnames after import and correct them if needed.
- Names written with a capital after a leading O, such as `OHara` or `ONeill`, are imported as `O'Hara` and `O'Neill`. This applies to member and emergency-contact names. Other spellings, such as `Ohara`, are left unchanged.
- Email addresses are saved in lowercase with any spaces removed.
- Addresses are stored as one line with commas between the parts. If the sheet has "Address line 1", "Address line 2", "Town or city" and "County" columns, they are used instead of "Home address" and joined with commas (blank parts are left out). A "Home address" typed on several lines has its lines joined with commas, spacing is tidied, and a postcode repeated at the end is removed. A one-line address such as `7, The Close Lisburn` is kept as typed, because the street and town cannot be told apart reliably; correct it by export, edit and re-import.
- UK postcodes are saved in standard form, capitals with one space before the last three characters (`bt275eu` becomes `BT27 5EU`). A postcode that is not a UK postcode, such as an Irish Eircode, is kept as typed in capitals and the preview shows a warning.
- An optional "Membership start date" column (`dd/mm/yyyy`) sets each member's start date; the club adds it to the sheet. Rows without one use the optional default start date on the upload form. Membership expiry is set to one year less a day after the start date, matching Date Details. Accepting the member keeps these dates.
- Medical, allergy, emergency-medication, mobility and other support answers are combined into the member's health information. "No", "None" and "N/A" style answers are ignored.
- Photography/publicity consent is recorded only for "Yes"; "Please ask me first" is stored as no consent, and the original answer is kept in Form Answers.
- Membership type, club news, WhatsApp group, photo, volunteering and the four confirmation answers are stored together in the member's **Form Answers** field, one labelled line each (for example `Membership type: Playing member`). Form Answers is shown as one block on Member Details and is separate from the administrators' Notes, which receive only the import line and any date-of-birth placeholder note.
- The form has no relationship field for the second emergency contact, so it is left blank unless the sheet has a "Second emergency contact relationship" column, as the export does.
- A "Membership expiry date" column is ignored: expiry is always one year less a day after the start date.
- An optional "Member since" column (`dd/mm/yyyy`) sets when the member first joined; without it, Member since is the start date. In update mode a changed Member since is shown and applied like other fields.
- Payment columns (Payment plan, Payment status, Last payment date, Paid through date, Next payment due date) in files exported before 0.6a6 are ignored.
- A row with a Membership ID that is not in the register is Invalid. Leave Membership ID blank to add a new member.
- The privacy-notice version is recorded as `Member Responses Google Form`.

### Member export

Export CSV on the same page downloads every `Pending`, `Active` and `Lapsed` member in the same column layout as the Google Form, followed by Member since, Membership start date, Membership ID, Status, Membership expiry date, Second emergency contact relationship and Application reference. The file can be worked on offline and read by the import. Rejected applications are excluded.

From 0.7a9 a blank date of birth or email address is written as `Not supplied`. The import treats a cell reading `Not supplied` (any capitals) as blank: in update mode it changes nothing, and for a new row it is the same as a missing value. The `memberData.php` JSON export keeps blank values blank.

- Health information is split back into the form's questions using the labels the import created. Health text from the website application form has no labels, so it is placed under the medical-condition question.
- Membership type, club news, WhatsApp, volunteering, the original photo answer and the four confirmation answers are read from Form Answers by their labels. They are blank for members who applied on the website.
- The trailing "Email Address" column is always blank.
- Values that a spreadsheet would treat as a formula are prefixed with an apostrophe; the import removes it again.

The file name defaults to `yyyymmdd HWFC Member Export.csv` using today's date and can be changed before downloading; `.csv` is added automatically.

### Not supplied (0.7a9)

On the member page, Member Details shows `Not supplied` for a blank last name, date of birth, home address, postcode, email, telephone or preferred contact, and the Data Protection tab for a blank privacy notice version. The Members list shows it for a blank email or telephone; those rows sort after the others and a search for "not supplied" finds them. A History event recorded without details shows `Not supplied` across From and To.

The import's placeholder date of birth (01/01/1970) is still shown as a date: it cannot be told apart from a real 1 January 1970 birthday.

### Phone contacts export (0.7a9)

[REQ-015](../project/requirements/features/015-memberContactRecords.md) acceptance criterion 5. **Export Contacts** on Member Import/Export downloads `yyyymmdd HWFC Contacts.vcf` (vCard 3.0, UTF-8, CRLF, lines folded at 75 octets) for importing into the organiser's phone, so WhatsApp and the organiseMyFooty attendance tool see the website's names.

- **Included:** `Pending` and `Active` records with a telephone number, sorted by name. `Lapsed` and `Rejected` records are left out. The page shows how many contacts will be exported and how many Pending or Active records are left out for having no telephone number.
- **Each card:** `N` and `FN` from first and last name, `NICKNAME` when a preferred name is held, `ORG:HWFC` for everyone (people can belong to both HWFC and HWWFC), `TEL;TYPE=CELL` as stored, `EMAIL` when held, `NOTE` with the emergency contacts when held (one line each, "Emergency contact: name (relationship) number" then "Second emergency contact: …"; added 2026-12-19 at the club's request), and `UID` from the application UUID so a phone can match a re-imported contact.
- **Visiting Players** are not in the register yet (REQ-004); the option to include them comes with that work.
- Automatic lapsing runs before the export, as for the CSV export.

### Updating members from an edited export

Tick "Update existing members matched by Membership ID" when uploading an edited export. Rows with a Membership ID are compared with that member in export format, so an unedited export shows every member as Unchanged.

- Blank cells leave the stored value unchanged; clear values on the member record instead.
- Membership ID, Status, Timestamp and Application reference are not changed by import. Set Active or Lapsed on the member's Date Details tab.
- Changed form answers (membership type, club news, WhatsApp, photo, volunteering, confirmations) are shown individually in the preview and rewrite the Form Answers block. A changed photo answer also sets the photography consent: only "Yes" counts as consent. A changed Status is reported as a warning; accept, reject or undo from the member record.
- Changing the start date sets expiry to one year less a day after the new start, as on Date Details. An edited Membership expiry date is ignored, with a warning in the preview.
- Health columns are compared together. If they differ, the member's health information is rebuilt from the row.
- When applying, a member edited on the website after the preview is skipped and reported; upload again to review the latest values.
- Each update records a `member_import_updated` History event listing the changed field names, file name and spreadsheet row. Values are not copied into the audit trail.
- Rows without a Membership ID are handled as new members, with the usual duplicate checks.

Open the CSV in a spreadsheet as text, or check telephone numbers and dates before saving: Excel and Google Sheets can drop the leading zero from telephone numbers that have no spaces.

The export contains health and emergency-contact details. Keep downloaded files on club devices only and delete them when finished.

### Member import and export retest

Run on staging (`HWFC_ENV=staging`, signed in with a staging administrator account) against a staging copy of the member database, never the production database.

1. Confirm the admin header shows the deployed version and the dashboard has a Member Import/Export tile.
2. Upload the member responses `.xlsx` and confirm the preview counts, that rows needing correction are marked Invalid with a reason, and that no health details appear.
3. Cancel and confirm no member records were added.
4. Upload again, confirm the import, and spot-check imported members: names, Pending status, health information, Notes and the `member_imported` History event.
5. Upload the same file again and confirm every imported row is a Duplicate and the import button is not offered.
6. Export CSV, open it in a spreadsheet, and confirm the columns match the Google Form and rejected applications are absent. Delete the downloaded file afterwards.
7. Upload the exported CSV and confirm all rows are Duplicates.
8. Accept two imported members, export, change one member's address and start date, and the other's address. Upload with update mode ticked and confirm both appear as Update with old and new values, and the rest as Unchanged.
9. Use Uncheck All, tick only the first member, apply, and confirm only that member changed and their History shows `member_import_updated` with field names only.
10. Confirm the export file name defaults to today's `yyyymmdd HWFC Member Export.csv` and that a typed name is used instead.

The preview omits health details. Uploaded files are not kept; the parsed preview is held in the administrator's server-side session until the import is confirmed or cancelled.

## GDPR / data-subject operations

The initial GDPR operations are deliberately CLI-only until authenticated administration is implemented.

The member record's Data Protection tab groups privacy-notice information and photography/publicity consent controls, and identifies the availability of subject-access, correction and retention/erasure workflows under [REQ-006](../project/requirements/features/006-adminPage.md). Export, personal-data correction and deletion continue to use the protected CLI tooling below; browser controls for those operations are not yet implemented.

Run them from the repository root using the same `HWFC_MEMBER_DB` environment value as the website.

### Finding the record (0.7a9)

Name the person with `--name='First Surname'`. The first name or the preferred name matches, together with the surname; capitals and extra spaces are ignored. A record with no surname is found by its first name alone. This works for records with no email address, such as those added with Add Contact.

`--email=member@example.com` still works.

The command acts only when exactly one record matches. When several do (two people with the same name, or a couple sharing an email address), it changes nothing, lists the matching records, and gives each one's `--uuid=…` to re-run with. The same value is the `id=` at the end of the record's admin page address.

### Export data held for a person

```bash
php members/bin/memberData.php export --name='Robin Example'
```

The command returns the record and its History events as JSON. Redirect to a protected file when preparing a subject-access response:

```bash
php members/bin/memberData.php export --name='Robin Example' > /secure/path/member-export.json
```

Do not store exports beneath the public web root.

### Correct inaccurate data

Example:

```bash
php members/bin/memberData.php correct \
  --name='Robin Example' \
  --field=phone \
  --value='07700 900000'
```

Without `--confirm` it is a dry run: it names the record and field it would change and changes nothing. Add `--confirm` to save the correction.

Only these fields can be corrected through this tool: `first_name`, `last_name`, `preferred_name`, `date_of_birth`, `address`, `postcode`, `email`, `phone`, `preferred_contact`, `emergency_name`, `emergency_relationship`, `emergency_phone`, `second_emergency_name`, `second_emergency_relationship`, `second_emergency_phone`, `health_details`, `photo_consent` and `form_answers`. Status, dates and Membership IDs are changed on the member's admin page. The correction creates a timestamped History event naming the field changed but does not copy the old or new value into it.

### Delete personal membership-application data

Before deletion, export and review the record and determine whether any legal/insurance/other retention requirement applies.

Without `--confirm` it is a dry run that names the record it would delete:

```bash
php members/bin/memberData.php delete --name='Robin Example'
php members/bin/memberData.php delete --name='Robin Example' --confirm
```

The personal application row is deleted. A non-personal audit event containing the application UUID, action and timestamp remains to record that a deletion process occurred.

Before 0.7a9 this command did not run: it printed its usage for every command. It also acted on every record sharing an email address.

## Tidying existing addresses and postcodes (0.6a6)

Records saved before 0.6a6 may have postcodes without the space and addresses typed on several lines. Tidy them once per site with:

```sh
cd <site folder>
DB=$(awk '$2=="HWFC_MEMBER_DB"{print $3}' .htaccess)
HWFC_MEMBER_DB="$DB" php scripts/tidyMemberAddresses.php
HWFC_MEMBER_DB="$DB" php scripts/tidyMemberAddresses.php --confirm
```

- Without `--confirm` (or `-y`) it is a dry run: it lists each member whose address or postcode would change, with the old and new values, and changes nothing.
- `--confirm` writes a backup beside the database, `membersBackupBeforeAddressTidy-YYYYMMDD-HHMMSS.sqlite`, then makes the changes and adds a `member_address_tidied` History entry to each changed record naming the fields changed (not the values). Delete the backup once you have checked the members.
- It applies the same rules as the import: UK postcodes in standard form, address lines joined with commas, spacing tidied, a repeated postcode removed. One-line addresses keep their wording.
- Postcodes that are not UK postcodes are listed for checking and left alone.
- Running it again reports "Nothing to tidy".

## Removing stored financial data (0.6a6)

Databases created before 0.6a6 still hold membership payments, session takings and payment fields. They are no longer shown or used, and are deleted once per site with:

```sh
cd <site folder>
DB=$(awk '$2=="HWFC_MEMBER_DB"{print $3}' .htaccess)
HWFC_MEMBER_DB="$DB" php scripts/removeFinancialData.php
HWFC_MEMBER_DB="$DB" php scripts/removeFinancialData.php --confirm
```

- Without `--confirm` (or `-y`) it is a dry run: it lists what would be removed and changes nothing.
- `--confirm` first writes a complete backup beside the database, `membersBackupBeforeFinancialRemoval-YYYYMMDD-HHMMSS.sqlite` (readable only by the hosting account), and stops if it cannot.
- It then removes the `membership_payments` and `session_takings` tables, the five payment columns on member records, "membership payment recorded" History entries, and payment fields inside other History entries, all in one step. It records a `financial_data_removed` event (shown on Audit → Member Changes) and compacts the database.
- Membership dates, statuses (including Lapsed), notes, consent and kit orders are not touched.
- Running it again reports "Nothing to remove". The website works the same before and after it runs.
- Run it on staging first, check a few member records, then on production.

**The backup still contains the financial data.** Decide whether the club needs to keep it (for example for the treasurer's records); if so, move it to a secure private location, otherwise delete it with `rm`. Do not leave it indefinitely next to the database.

## Privacy notice version

0.6 records the membership privacy version as `2026-10-27`, corresponding to the privacy policy currently published at `/privacy/`.

When the membership/privacy wording materially changes, update `hwfcPrivacyVersion()` in `members/lib/memberConfig.php` before accepting applications under the revised notice.

## Deployment checks

Before enabling the membership application in production:

1. Confirm PHP has PDO SQLite support.
2. Set `HWFC_MEMBER_DB` to a protected path outside the document root.
3. Confirm the web-server/PHP process can create/write the database and parent directory.
4. Submit a clearly labelled test application.
5. Confirm the row is present using the CLI export command.
6. Test a correction and verify a `data_corrected` audit event exists.
7. Test deletion on the test record and verify personal data is gone.
8. Confirm direct HTTP access to `/members/data/` is denied.
9. Confirm `/privacy/` is accessible from the form.
10. Confirm no SQLite database or exported member data appears in Git status.

## Security notes

- Membership administration is not exposed publicly in 0.6.
- State-changing form submissions use a session CSRF token.
- A honeypot field provides basic automated-form filtering.
- Application errors are logged without deliberately logging submitted personal fields.
- Health information is optional and requested only for safety/participation purposes.
- Photography/publicity consent is separate from required membership administration data.
