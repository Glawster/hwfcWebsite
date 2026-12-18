# Current increment

## 0.7a8 — Complete membership records and declarations (2026-12-16)

Branch: `feature/012-completeMembershipDeclarations`, based on `release/0.7` at 0.7a7.
Requirements: [REQ-004](requirements/features/004-membershipApplicationAndManagement.md), [REQ-006](requirements/features/006-adminPage.md), [REQ-012](requirements/features/012-myMembershipPortal.md).

- Scope: explicit unknown health and photography information, approval readiness checks for incomplete records, evidenced paper Code of Conduct acceptance, and version-specific declarations through My Membership. Keep status changes separate from declarations; retain prior acceptance evidence. Visiting Player classification and the independent event calendar remain later increments.
- Show the current version beneath the public header's club name from `version.css`; retain the footer and existing administrator header version.
- Verification: membership and admin HTTP suites; PHP lint and formatting; migration and export/retention tests; desktop/mobile staging review including 1280, 820 and 375 px. No production deployment. Keep the member portal disabled on production until its security, privacy and retention gates pass.
- Carry forward outstanding 0.7a6 membership details change, sorting, acceptance-date, BCC/token-logging, parallel token consumption and session-expiry checks, and 0.7a7 photograph publication/visual checks. Live kit retry cron requires `--confirm` in 0.7. Do not retire the Google Form until approved cutover.
- Implemented for development: signed-in Code of Conduct acceptance, admin paper evidence entry and regression tests. HTTP and visual verification remain outstanding.
- Next: implement unknown-state migration and approval readiness; verify all declaration routes.

