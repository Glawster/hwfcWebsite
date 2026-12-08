# 010: Remove membership and session financial tracking — implementation prompt

Requirement: [010: Remove membership and session financial tracking](../features/010-removeFinancialTracking.md)

## Role

Remove membership payment and session income tracking from the code and provide a one-off, backed-up command that deletes the stored financial data.

## Assigned acceptance criteria

All criteria 1–11 of REQ-010.

## Plan

1. **Member record** (`admin/member.php`): remove the Payment Details and Session Details tabs (and old `?tab=payments`/`sessions` links fall back to Member Details); remove payment rows from Date Details and add a Membership Dates form (start, expiry) for Active members.
2. **Dates and status handler** (`admin/memberMembership.php`): accept start date, expiry date and status (Active or Lapsed) for members with a Membership ID; keep date validation, audit (`membership_details_updated` without payment fields) and the redirect to the acceptance email when an accepted member's dates are first complete and no acceptance email has been sent. A Lapsed member saved with an expiry date of today or later becomes Active (`membership_reactivated`); a manual Active with a past expiry date is refused; a manual Lapsed is recorded as `membership_lapsed` with the administrator as actor.
2a. **Automatic lapsing** (`members/lib/memberDb.php`, new `hwfcApplyMembershipLapses(PDO $db): int`): one transaction setting Active members with `membership_expiry_date < today (Europe/London)` to Lapsed, auditing each as `membership_lapsed` by `automatic (expiry date passed)`; called from `admin/index.php`, `admin/members.php`, `admin/member.php` and the export before reading members.
3. **Delete** `admin/memberPayment.php` and `admin/sessionTakings.php`.
4. **Acceptance email** (`members/lib/memberMail.php`, `admin/memberAcceptanceEmail.php`): require Membership ID and dates only; drop the payment plan line and the "payment status will be updated" sentence; keep fee, bank details and payment reference. Renewal reminder unchanged.
5. **Import/export** (`members/lib/memberImport.php`, `admin/memberImport.php`): remove payment columns, constants and validation; recognise the old payment headings and ignore them; keep membership dates.
6. **Schema** (`members/lib/memberDb.php`): stop creating `membership_payments`, `session_takings` and the payment columns, and remove their migrations; leave existing ones for the deletion command.
7. **Deletion command** `scripts/removeFinancialData.php` (CLI only, `scripts/.htaccess` already denies web access): `--dry-run` / `--yes`; backup with `VACUUM INTO` to `members-backup-before-financial-removal-YYYYMMDD-HHMMSS.sqlite` (0600) beside the database; one transaction to drop tables, drop columns (SQLite 3.35+ `DROP COLUMN`; if unavailable, rebuild the table), delete `membership_payment_recorded` events and strip `paymentFrequency`, `paymentStatus`, `lastPaymentDate`, `paidThroughDate`, `nextPaymentDueDate`, `amountPence`, `paymentType` keys from other audit details; record `financial_data_removed`; then `VACUUM`. Idempotent.
8. **Wording**: dashboard lead and tiles, Members page lead, `admin/lib/adminGuides.php` summaries.
9. **Test data** (`scripts/seedTestData.php`): no payments or takings.
10. **Docs**: `documentation/membershipOperations.md` (remove payment and takings sections; add the deletion command with backup and retention advice), `adminUserGuide.md`, `membershipSecretaryGuide.md`, README; REQ-004 and REQ-006 change history; requirements index; `currentIncrement.md`.
11. **Release**: set `version.css` to `0.6a6` and add `documentation/v0.6a6.md` release notes when the increment is ready.

## Constraints

- Kit code and tests are untouched.
- Code must work before and after the deletion command runs.
- The deletion command never runs from the web, never deletes without `--yes`, and never continues if the backup fails.
- Keep `membership_start_date`, `membership_expiry_date`, the Lapsed status and renewal reminders; only members with a Membership ID can be Active or Lapsed.

## Allowed files

- `admin/member.php`, `admin/memberMembership.php`, `admin/memberAcceptanceEmail.php`, `admin/memberAcceptanceComplete.php`, `admin/memberImport.php`, `admin/members.php`, `admin/index.php`, `admin/lib/adminGuides.php`; delete `admin/memberPayment.php`, `admin/sessionTakings.php`
- `members/lib/memberDb.php`, `members/lib/memberImport.php`, `members/lib/memberMail.php`
- `scripts/removeFinancialData.php`, `scripts/seedTestData.php`
- `tests/test_memberImportHttp.py`, `tests/test_adminAuthHttp.py`, new `tests/test_removeFinancialDataHttp.py`
- The documentation and project records listed in step 10; `version.css` and `documentation/v0.6a6.md`

## Verification

```sh
for f in admin/*.php admin/lib/*.php members/lib/*.php scripts/*.php; do php -l "$f"; done
HWFC_TEST_PHP=php python3 tests/test_removeFinancialDataHttp.py
HWFC_TEST_PHP=php python3 tests/test_adminAuthHttp.py
HWFC_TEST_PHP=php python3 tests/test_kitAdminHttp.py
HWFC_TEST_PHP=php python3 tests/test_memberImportHttp.py
```

## Handoff evidence

Test output; staging dry run and real run output; confirmation the backup file exists and the admin pages show no financial data, before merging to `main`.
