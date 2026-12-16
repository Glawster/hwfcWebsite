# Current increment

## 0.7a7 — Homepage photography (2026-12-16)

- [REQ-014](requirements/features/014-homepagePhotography.md) on `feature/014-homepagePhotography`, based on `release/0.7`. Five supplied club photos integrated into recruitment news, social football, team cards and club life; the minibus selfie is excluded. Women's recruitment remains first. Preview review approved cartoon replacements for the two purple-kit opponents in the action photo, preserving Hillsborough players. Other four source images are unchanged. Photo framing is smaller, the vertically cropped Over-65s photo is left of its text on desktop, and team images fill their cards at a matching 4:3 aspect ratio without letterboxing.
- Static photo and layout regression checks and link verification complete. PHP lint and desktop/mobile rendered review are outstanding because PHP and a working local Chromium binary are unavailable in this environment. Next: stage and review 1280, 820 and 375 px, confirm publication permissions and integrate through a feature PR. No production deployment.

## 0.7a6 — Pending applicant self-service

Branch: `feature/012-pendingMemberAccess`, based on release/0.7 after PR #14.
[REQ-012](requirements/features/012-myMembershipPortal.md) remains InProgress.

- Allow a unique Pending record without a permanent Membership ID to use the existing passwordless sign-in and own-record editing/membership details change workflows. Active/Lapsed rules unchanged; Rejected, shared email and inconsistent status/ID combinations denied.
- Pending dashboard shows application status, not membership dates, ID or card; missing date of birth directs to membership details correction. Health and photography answers are deliberately unselected for Pending edits and require an explicit choice on Save. This is not a migration to explicit unknown values.
- Recheck member ownership inside the details update transaction to prevent approval, rejection or email changes racing with an edit. Approval assigning an ID requires a fresh sign-in.
- Regression cases added to member authentication, portal and self-service HTTP suites: Pending access, rejection, shared-email revocation, approval/session invalidation, no card, validation and protected-field tampering.
- 2026-12-16: website administrator reports all three requested HTTP suites passed (member authentication, portal and self-service). No independent execution or production approval inferred. Remaining verification: PHP lint, formatting, other HTTP suites, desktop/mobile views, membership details change regression and staging acceptance.
- Before production: preserve prior security/retention gates, ensure authentication/declaration BCC exclusion and declaration GET/token logging hardening, verify parallel token consumption/session expiry and retention/deletion. Keep portal disabled on production. Existing kit HTTP configuration issue and outstanding sorting/acceptance date regression checks carry forward. Live kit retry cron needs `--confirm` for 0.7.
- Next: represent unknown health and photography explicitly, complete declaration and approval readiness checks, then implement Visiting Player classification and Home Club (REQ-004/006) before visitor portal eligibility (REQ-012). REQ-013 independent club calendar follows membership work. Do not retire Google Form until accepted cutover.

- 2026-12-16: rename the member-facing and administration workflow to Membership Details Change, including audit display labels. Existing request URLs, storage, event keys and verification controls are unchanged. Retest labels after this change.
