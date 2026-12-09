# 010: Remove membership and session financial tracking

## Status

Completed

## Outcome

As the `club`, I need the website to stop recording membership payments and session income so that it holds less financial data, while members are still told how much to pay and where, and the treasurer keeps payment records outside the website.

## Context

REQ-004 added membership payment recording (payment plan, payment status, payment dates and a payment history) and REQ-006 added Session Takings (session attendance totals and income reconciliation). The club decided on 2026-12-08, for version 0.6a6, to remove this financial tracking from the website and delete the data already recorded. Members still pay the membership fee by bank transfer; the website continues to tell them the fee and the club bank details.

Club decisions on 2026-12-08:

- Kit ordering and kit order tracking ([REQ-001](001-memberKitOrdering.md), [REQ-002](002-kitOrderTracking.md)) are unchanged, including prices, bank-transfer instructions and the Payment Pending and Paid steps.
- Membership start and expiry dates, the Lapsed status and renewal reminder emails are kept, and administrators can edit the dates and the Active or Lapsed status on the website. Last payment, paid-through and next-payment-due dates are payment tracking and are deleted.
- Members lapse automatically when their expiry date passes, and administrators can also set Active or Lapsed by hand.
- Financial data already stored is deleted by a one-off command that takes a backup first.
- The acceptance email keeps the welcome, the Membership ID, the fee and the bank details; it stops saying the website will record the payment.

## Scope

- Remove the member record's **Payment Details** tab: payment plan, payment status, last payment, paid-through and next-payment-due dates, recording payments and the payment history table.
- Move the membership start and expiry date form to the **Date Details** tab, without payment fields. Date Details shows Membership Status, Member Since, Renewal Date and Expiry Date only.
- Lapsed status, for members with a Membership ID:
  - **Automatically:** whenever an administrator opens the dashboard, Members, a member record or the export, every Active member whose expiry date is before today (Europe/London) becomes Lapsed, recorded in History as `membership_lapsed` by `automatic (expiry date passed)`. Members without an expiry date never lapse automatically.
  - **Renewed by date:** saving a Lapsed member's expiry date as today or later makes them Active again, recorded as `membership_reactivated`.
  - **By hand:** Date Details lets an administrator set an Active member to Lapsed at any time, or a Lapsed member to Active when their expiry date is today or later or blank; otherwise the change is refused with a message to move the expiry date forward. Each change is recorded in History with who made it.
- Keep the acceptance flow: after accepting, the administrator sets the membership dates and is then taken to the acceptance email. The acceptance email requires a Membership ID and membership dates but no payment plan.
- Change the acceptance email to remove the payment plan line and the statement that the club will update the payment status; keep the fee wording, bank details and the Membership ID as payment reference.
- Keep renewal reminders for Lapsed members unchanged.
- Remove **Session Takings**: the page, the dashboard tile, the member record's Session Details tab and the session-income wording.
- Remove payment columns from member import and export (payment plan, payment status, last payment date, paid through date, next payment due date). Importing a file that still has those columns ignores them without error. Membership start and expiry dates stay.
- Stop creating the `membership_payments` and `session_takings` tables and the payment columns for new databases, and stop all code reading or writing them, so the site works whether or not the deletion command has been run.
- Provide `scripts/removeFinancialData.php`, run once per database (staging, then production), which:
  - shows what it will delete with `--dry-run` and requires `--yes` to change anything;
  - first writes a complete backup copy of the database beside it, readable only by the hosting account, and stops if the backup fails;
  - in one transaction, drops `membership_payments` and `session_takings`, clears and drops the five payment columns of `membership_applications`, deletes `membership_payment_recorded` audit events and removes payment fields from the details of other audit events, recording one `financial_data_removed` event with counts and who ran it;
  - then compacts the database so deleted values are not left in free space;
  - is safe to run again (reports nothing to do).
- Update dashboard, Members and admin guide wording that mentions membership payments or session income.

## Out of scope

- Any change to kit ordering, kit tracking or kit emails.
- Changing renewal reminder emails.
- Changing Pending or Rejected handling; Lapsed applies only to members with a Membership ID.
- Deleting the backup made by the deletion command; the website administrator keeps or deletes it under the club's retention decision.
- A replacement payment record outside the website (the treasurer's own records).

## Acceptance criteria

1. Given an Active member, when an administrator opens their record, then there is no Payment Details or Session Details tab and no payment information anywhere on it; Date Details shows status, member since, renewal and expiry dates and lets the administrator change the start and expiry dates.
2. Given a newly accepted member, when the administrator saves their membership dates, then they are taken to the acceptance email, which contains the welcome, Membership ID, membership period, fee, club bank details and Membership ID as payment reference, and does not mention a payment plan or the website recording the payment.
3. Given a Lapsed member, when the administrator opens the renewal reminder, then it is unchanged.
4. Given the dashboard and admin pages, when an administrator signs in, then there is no Session Takings tile or page (`/admin/sessionTakings.php` returns Not Found) and no wording about membership payments or session income.
5. Given a member export, when it is downloaded, then it has no payment columns; given an older export that still has payment columns, when it is imported in either mode, then those columns are ignored and the import otherwise behaves as before.
6. Given a database with payment records, session takings and payment fields, when `scripts/removeFinancialData.php --dry-run` runs, then it lists what would be removed and changes nothing; when it runs with `--yes`, then a backup is written first, the tables, columns and payment audit details are gone, a `financial_data_removed` audit event records the counts, and running it again reports nothing to do.
7. Given a database where the command has not yet run, when any admin page or import is used, then it works and does not read or write financial data.
8. Given kit ordering and kit tracking, when used, then behaviour is unchanged.
9. Given an Active member whose expiry date has passed, when an administrator opens the admin pages, then the member is Lapsed with an automatic History entry; given a member with no expiry date, then they stay Active.
10. Given a Lapsed member, when an administrator saves an expiry date of today or later, then they become Active with a History entry; when an administrator tries to set them Active by hand while the expiry date is past, then it is refused with a message and nothing changes.
11. Given an Active member, when an administrator sets them Lapsed by hand, then they are Lapsed with a History entry naming the administrator, and they appear under Lapsed on the Members page and in the export.
12. Given an accepted member, Date Details shows Member Since (first joined the club), Membership Start (latest yearly subscription) and Expiry Date, with no Renewal Date, and edits Member Since and the start date only; when the start date is saved, then expiry is always start + 1 year − 1 day, a posted or imported expiry is ignored, and Member Since is unchanged; existing members' Member Since is filled once from their start date.
13. Given a Pending application whose name and date of birth (not the import placeholder), or email address, match an Active or Lapsed member, when an administrator opens it, then a Possible Returning Member panel offers **Rejoin As** that member; applications with no match show no panel.
14. Given that panel, when an administrator rejoins with a start date, then the existing record keeps its Membership ID, Member Since and notes, takes the application's personal details, becomes Active with the new start and derived expiry, gains a note; the application is removed and its History moves to the member; a `member_rejoined` event records field names only and the administrator; the acceptance email page opens. A rejoin whose match no longer holds is refused and changes nothing.

## Dependencies and decisions

- Changes the payment scope of [REQ-004](004-membershipApplicationAndManagement.md) and the Session Takings scope of [REQ-006](006-adminPage.md).
- No ADR needed: removal of features within existing designs.

## Verification

- Updated `tests/test_memberImportHttp.py` and `tests/test_adminAuthHttp.py`; a new `tests/test_removeFinancialDataHttp.py` covering criteria 1, 2, 4–7 and 9–11 against a database seeded with financial data; `tests/test_kitAdminHttp.py` unchanged and passing for criterion 8.
- Staging, then production: dry run, real run, check the backup exists and the admin pages, per [membership operations](../../../documentation/membershipOperations.md).

## Change history

- 2026-12-08: status InProgress -> Completed — released in 0.6; removal and address tidy commands run on the live site and the footer shows 0.6. From 0.7 the command is a dry run by default and takes `--confirm` (`-y`) in place of `--dry-run` / `--yes`.
- 2026-12-08: updated — new functions and tests renamed to the OMP Naming Standard (`hwfcMembershipLapsesApply`, `hwfcMemberExpiryCalculate`, `hwfcMemberReturningMatchesFind`, camelCase test methods) and the backup renamed `membersBackupBeforeFinancialRemoval-…sqlite`; the rest of the code base is left to REQ-011.
- 2026-12-08: updated — expiry is always derived from the start date (no expiry field; imported expiry ignored), and a Pending application from a returning member can be rejoined to their existing record.
- 2026-12-08: updated — add a separate Member Since date (first joined), keep the start date as the latest yearly subscription driving expiry, and remove the Renewal Date display.
- 2026-12-08: updated — keep and edit membership dates; Lapsed set automatically from the expiry date and by hand.
- 2026-12-08: created — club decision to remove membership payment and session income tracking for 0.6a6, keeping kit, membership dates, Lapsed and renewal reminders, and deleting stored financial data with a backed-up command.
