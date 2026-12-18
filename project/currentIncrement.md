# Current increment

## 0.7a9 — Member contact records: blank emails and identity-only edit (2026-12-18)

- [REQ-015](requirements/features/015-memberContactRecords.md) acceptance criteria 1 and 3 on `feature/015-blankEmailIdentityEdit`, based on `release/0.7` after 0.7a8 (#18) and the REQ-015 requirement (#17).
- Criterion 1: blank email and blank or placeholder date of birth never match in returning members and Rejoin, import duplicates, declaration matching, `memberAuthIdentity()` and the Edit Details shared-email warning.
- Criterion 3: **Edit Contact Details** (`admin/memberContactEdit.php`, `members/lib/memberContactEdit.php`) for Pending records still missing details: first name required; last name, preferred name, email and telephone optional; stale and eligibility rechecked in the write transaction; History records old and new values, as Edit Details does.
- Tests: `tests/test_memberContactRecordsHttp.py` (9 passing; the three criterion 1 tests fail with the fix removed). Full suite: 112 passed; 1 failure (`testReturningMemberRejoinsExistingRecord`, "one record for the person") and 7 kit errors (PHP test server did not start) also occur on unchanged `release/0.7`.
- 2026-12-18 decisions: records built from other sources may be accepted with partial details while the register is built (new website applications stay complete), so acceptance is unchanged; administrator edits record old and new values, consistent with Edit Details. REQ-015 criterion 3 updated.
- Next: staging retest from the [0.7a9 release notes](../documentation/v0.7a9.md), PR #19 into `release/0.7`. No production deployment.

## 0.7a8 — Complete membership records and declarations (2026-12-16)

Branch: `feature/012-completeMembershipDeclarations`, based on `release/0.7` at 0.7a7.
Requirements: [REQ-004](requirements/features/004-membershipApplicationAndManagement.md), [REQ-006](requirements/features/006-adminPage.md), [REQ-012](requirements/features/012-myMembershipPortal.md).

- Scope: explicit unknown health and photography information, approval readiness checks for incomplete records, evidenced paper Code of Conduct acceptance, and version-specific declarations through My Membership. Keep status changes separate from declarations; retain prior acceptance evidence. Visiting Player classification and the independent event calendar remain later increments.
- Show the current version beneath the public header's club name from `version.css`; retain the footer and existing administrator header version.
- Verification: membership and admin HTTP suites; PHP lint and formatting; migration and export/retention tests; desktop/mobile staging review including 1280, 820 and 375 px. No production deployment. Keep the member portal disabled on production until its security, privacy and retention gates pass.
- Carry forward outstanding 0.7a6 membership details change, sorting, acceptance-date, BCC/token-logging, parallel token consumption and session-expiry checks, and 0.7a7 photograph publication/visual checks. Live kit retry cron requires `--confirm` in 0.7. Do not retire the Google Form until approved cutover.
- Implemented for development: signed-in Code of Conduct acceptance, admin paper evidence entry and regression tests. HTTP and visual verification remain outstanding.
- Next: implement unknown-state migration and approval readiness; verify all declaration routes.

