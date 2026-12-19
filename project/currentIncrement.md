# Current increment

## 0.7a9 — Member contact records: blank emails and identity-only edit (2026-12-18)

- [REQ-015](requirements/features/015-memberContactRecords.md) acceptance criteria 1 and 3 on `feature/015-blankEmailIdentityEdit`, based on `release/0.7` after 0.7a8 (#18) and the REQ-015 requirement (#17).
- Criterion 1: blank email and blank or placeholder date of birth never match in returning members and Rejoin, import duplicates, declaration matching, `memberAuthIdentity()` and the Edit Details shared-email warning.
- Criterion 3: **Edit Contact Details** (`admin/memberContactEdit.php`, `members/lib/memberContactEdit.php`) for Pending records still missing details: first name required; last name, preferred name, email and telephone optional; stale and eligibility rechecked in the write transaction; History records old and new values, as Edit Details does.
- Tests: `tests/test_memberContactRecordsHttp.py` (9 passing; the three criterion 1 tests fail with the fix removed). Full suite: 112 passed; 1 failure (`testReturningMemberRejoinsExistingRecord`, "one record for the person") and 7 kit errors (PHP test server did not start) also occur on unchanged `release/0.7`.
- 2026-12-18 decisions: records built from other sources may be accepted with partial details while the register is built (new website applications stay complete), so acceptance is unchanged; administrator edits record old and new values, consistent with Edit Details. REQ-015 criterion 3 updated.
- Criteria 1 and 3 merged into `release/0.7` (#19, tagged `v0.7a9`) and deployed to staging; staging retest from the [0.7a9 release notes](../documentation/v0.7a9.md) still to do.
- 0.7a9 continues on `feature/015-completeContactRecords` (version stays 0.7a9): REQ-015 criteria 2 (add a contact-only record from name and telephone), 4 (shared telephone warning), 5 (vCard contacts export: Pending and Active, organisation `HWFC`), 6 (`memberData.php` by name) and 7 ("Not supplied" for blank values).
- Done on that branch: criterion 2, **Add Contact** (`admin/memberContactAdd.php`, `members/lib/memberContacts.php`, History `member_contact_created`, treated as another-source record on acceptance); criterion 5, **Export Contacts** vCard on Member Import/Export with exported and left-out counts; criterion 4, shared-telephone warning with confirmation on Add Contact, Edit Contact Details and Edit Details, and flagged unticked rows in the import preview; criterion 6, `memberData.php` finds one record by `--name` (or `--email`, or `--uuid` when several match), refuses when several match, and dry-runs correct and delete until `--confirm`. The command had never run before: `getopt()` stopped at the command word. Criterion 7, "Not supplied" for blank values on Member Details, Data Protection, the Members list, History and the member responses export; the import reads it back as blank.
- Tests: full suite 135 passed, 0 failed. The tests failing on `release/0.7` before 0.7a9 are fixed (kit tests now serve a webroot with a protected config folder; the Rejoin test counts displayed Membership ID cells). PHPUnit: `~/.config/composer/vendor/bin/phpunit tests/KitOrderTest.php`, 18 passed.
- Still to do: the staging retest (steps 1–12 in the release notes), including importing the vCard file into a phone. All seven REQ-015 criteria are implemented; REQ-015 stays InProgress until that check.
- Tidy-up on that branch: the public Members and Play pages send existing members to My Membership instead of the Google Form (approved 2026-12-18); the Google Form import stays on the admin Member Import/Export page.
- Follow-up on `feature/006-editDetailsTopButtons` (2026-12-19, during the staging retest): the admin Edit Details form has Save Changes and Cancel at the top as well as the bottom; a new email address another record holds now needs confirming before it is saved on Add Contact, Edit Contact Details and Edit Details (same pattern as shared telephone numbers), replacing the after-save message; the phone contacts export puts each person's emergency contacts in the vCard NOTE.
- No production deployment.

## 0.7a8 — Complete membership records and declarations (2026-12-16)

Branch: `feature/012-completeMembershipDeclarations`, based on `release/0.7` at 0.7a7.
Requirements: [REQ-004](requirements/features/004-membershipApplicationAndManagement.md), [REQ-006](requirements/features/006-adminPage.md), [REQ-012](requirements/features/012-myMembershipPortal.md).

- Scope: explicit unknown health and photography information, approval readiness checks for incomplete records, evidenced paper Code of Conduct acceptance, and version-specific declarations through My Membership. Keep status changes separate from declarations; retain prior acceptance evidence. Visiting Player classification and the independent event calendar remain later increments.
- Show the current version beneath the public header's club name from `version.css`; retain the footer and existing administrator header version.
- Verification: membership and admin HTTP suites; PHP lint and formatting; migration and export/retention tests; desktop/mobile staging review including 1280, 820 and 375 px. No production deployment. Keep the member portal disabled on production until its security, privacy and retention gates pass.
- Carry forward outstanding 0.7a6 membership details change, sorting, acceptance-date, BCC/token-logging, parallel token consumption and session-expiry checks, and 0.7a7 photograph publication/visual checks. Live kit retry cron requires `--confirm` in 0.7. The Google Form cutover for existing members was approved on 2026-12-18 (see 0.7a9).
- Implemented for development: signed-in Code of Conduct acceptance, admin paper evidence entry and regression tests. HTTP and visual verification remain outstanding.
- Next: implement unknown-state migration and approval readiness; verify all declaration routes.

