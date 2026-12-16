# 012: My Membership portal

## Status

InProgress

## Outcome

As a club member, I need secure access to my own membership record so that I can check my membership, maintain my details and record declarations without using a separate Google Form.

## Context

The membership register and administrative workflows remain governed by [REQ-004](004-membershipApplicationAndManagement.md). The portal is a separate member-facing access boundary. Existing Code of Conduct verification is not itself a membership login or approval. REQ-010 removed financial tracking.

## Scope

- Provide a top-level My Membership entry point and responsive club-branded dashboard.
- Use a registered email address to request an expiring, single-use sign-in link. Store only a token hash; enforce rate limits, generic responses, atomic consumption, replay prevention and revocation. Link destinations must use the configured trusted HTTPS origin.
- Do not copy authentication or declaration verification links, tokens or sensitive member information to the global email BCC recipient. Do not expose tokens in application logs, audit records, analytics or referrers. Prevent mail link scanners from consuming sign-in links before deliberate user confirmation.
- Resolve access to exactly one eligible membership, Pending application or Visiting Player record. Pending applications without a permanent Membership ID may sign in and complete their own details without approving or renewing membership; an inconsistent Pending record with an ID is ineligible. Shared or ambiguous email addresses require administrator resolution; name or Membership ID alone cannot authenticate a member.
- Use separate member and administrator authorisation boundaries, secure session cookies, session rotation, idle and absolute expiry, sign-out, CSRF protection and server-side record ownership checks on every request.
- Display own membership status, permanent Membership ID, section, member since, start and expiry dates. Derive expiry and status according to REQ-010; do not activate or renew via sign-in.
- Show a responsive club-branded virtual card for active, unexpired membership, including name, ID, section, status and expiry. Support an optional approved photograph with a usable no-photo layout, private storage and controlled access.
- Permit validated updates to personal, contact, emergency-contact, health and preference fields, with explicit Save/Cancel, stale-edit protection and attributable audit entries. Changes to name, date of birth and registered email require additional verification or administrator review.
- Extend passwordless self-service to verified Visiting Players without requiring a permanent Membership ID. Use the existing internal record identifier, uniqueness checks, session isolation and deliberate confirmation. Show Visiting Player (not an HWFC member), optional Home Club and their own permitted personal/safety details and declaration status; never display a membership card, membership dates or payment instructions for visitors. Permit Home Club and other allowed detail updates under the same validation/audit controls. No self-activation or self-reclassification. Visitor access must pass dedicated security tests before enabling it; until then existing portal eligibility remains unchanged.
- Never allow members to modify status, ID, membership dates, internal notes, audit records or another member's data.
- Show missing fields without inventing values or assuming health or photography consent. Preserve explicit unknown states.
- Display the current Code of Conduct and record explicit version-specific acceptance without changing membership status. Preserve prior acceptance evidence.
- Retire routine Google Form updates only after staging acceptance and approved cutover; retain authorised import/export.
- Review privacy notice, retention, deletion/anonymisation and subject-access workflows for portal data, tokens and audit records.

## Out of scope

- Membership payment tracking, session income, bank reconciliation and payment status (REQ-010).
- Administrator authentication redesign (REQ-003/009), native wallet passes and mandatory photographs.
- Public member lookup, directory or card verification endpoint.
- Automatic approval, renewal or identity merging.

## Acceptance criteria

1. Given any email address, requesting access yields the same generic public response; repeated requests are rate-limited.
2. Given an eligible unique account, a valid emailed link and deliberate confirmation create a session for that record only; expired, replayed, revoked or concurrently consumed tokens fail.
3. Given an ambiguous/shared address or unmatched record, no member session is granted; administrators can resolve the identity through controlled workflows.
4. Given configured global BCC, authentication and declaration verification emails are not copied; tokens and sensitive content are absent from logs and audit details.
5. Given an unauthenticated, expired or signed-out session, private pages and mutation endpoints deny access; member sessions cannot access admin endpoints or other member records.
6. Given a verified member, the dashboard shows their own authoritative details and an accurate mobile-friendly card only if active and unexpired; missing expiry must not imply valid card status.
7. Given a permitted edit, valid changes persist with attributable audit evidence; invalid, cancelled, stale or CSRF-invalid edits do not mutate the record.
8. Given tampered requests for protected fields or another record, no unauthorised change or disclosure occurs.
9. Given a change to name, date of birth or registered email, the controlled verification/review workflow is required before the change takes effect.
10. Given an incomplete record, missing values are identified and can be completed without inventing data or consent. Given a unique eligible Pending applicant, verified sign-in and self-service do not assign an ID, change status, or show a membership card or membership dates.
11. Given a current Code of Conduct declaration, explicit agreement records version, timestamp and method without approving or renewing membership.
12. Given a subject-access or deletion request, authorised operations include relevant portal data without retaining unnecessary secrets or personal data.
13. Given staging acceptance and approved migration, the existing-member update route points to the portal, with protected import/export retained.

14. Given a uniquely verified eligible Visiting Player, the portal allows access to their own permitted details and declarations with explicit non-member labelling, without an HWFC Membership ID, dates, payment instructions or card. Ambiguous addresses, cross-record access and protected-field tampering remain denied. Conversion to membership requires the authorised administrative workflow.

## Dependencies and decisions

- REQ-004 and REQ-006 for record maintenance, declarations and membership details change review; REQ-003 for administrator protection; REQ-005 for privacy; REQ-010 for membership status and financial exclusions.
- [ADR-004](../../adr/004-memberEmailSignIn.md) defines the authentication/session architecture and token delivery decisions.
- REQ-011 schema conversion is separate; coordinate migrations and avoid incompatible concurrent changes.

## Verification

- Membership details change requests: test pending/rejected/approved decisions, invalid dates/email, stale records, duplicate email across statuses, independent verification attestation, one-pending/hourly limit, authentication/CSRF/ownership, token and session invalidation, audit and request-data retention.

- Verify visitor-specific eligibility without permanent ID, ownership, email ambiguity, session revocation on eligibility changes, visitor labelling, permitted edits and no membership card or activation.

- Production-path HTTP tests using temporary SQLite and controlled test mail: token issuance/consumption, expiry, race/replay, rate limits, generic responses, BCC exclusion and session isolation.
- Test unauthorised access, CSRF, IDOR, protected-field tampering, validation, stale edits, audit attribution and retention/deletion.
- Test active, lapsed and incomplete records, card expiry, optional photo access, declaration versioning and mobile/desktop layouts.
- Run existing PHP syntax and HTTP regression suites, OMP checks and staging acceptance with synthetic data before production.

## Change history

- 2026-12-15: criterion 9 membership details change request and administrator review implemented on 0.7a5. New email requires independent verification by the administrator before approval, not an automated email challenge. Reject stale or duplicate-email approvals, revoke outstanding tokens on email change and recheck session identity. Additive request storage; membership details change tests and privacy/retention integration outstanding. Integrated self-service tests were reported passing before this addition. Requirement remains InProgress.

- 2026-12-12: 0.7a5 self-service details (criteria 7, 8 and 10) on `feature/012-myMemberSelfService`. Members edit preferred name, address, postcode, telephone, preferred contact, emergency contacts, health and photography consent with Save/Cancel, CSRF and stale-edit protection; a field allowlist ignores every other request value; History records `member_details_updated` with field names only. Missing required fields are listed; a missing or placeholder date of birth is left for the club. Name, date of birth and email changes (criterion 9) stay with the membership secretary until the verified workflow in the next 0.7a5 part. The schema still stores health and photography answers as yes/no, so imported records have no explicit unknown state; recording one needs a schema change (coordinate with REQ-011). Administrators also gained an Edit Details form (`/admin/memberEdit.php`) with the same validation, adding name, date of birth and email; this is the controlled administrator route for membership details changes until the criterion 9 workflow exists. Tests: `tests/test_memberSelfServiceHttp.py`.

- 2026-12-15: integrate existing 0.7a5 feature into current 0.7 development baseline; retesting required. Pending/visitor access remains a separate increment.

- 2026-12-14: add Visiting Player self-service to 0.7 scope, following implementation of REQ-004/006 visitor classification; implementation and security verification pending.

- 2026-12-12: 0.7a4 read-only dashboard and virtual card (criterion 6) on `feature/012-myMembershipDashboard`. Shows Membership ID, status, Member Since, start and expiry dates; card only for Active records with a valid expiry on or after today (Europe/London); missing or invalid expiry never shows a card; viewing never changes status. Not yet delivered from the scope above, by decision: **section** (the register holds no section field; REQ-004 forbids inferring it, so it waits for an agreed way to record it) and the **optional photograph** (upload, approval, private storage and access control deferred to a later increment). Tests: `tests/test_memberPortalHttp.py`.

- 2026-12-11: started authentication increment 0.7a3; ADR-004 recorded.

- 2026-12-11: created — split member-facing portal and virtual card from REQ-004 for release 0.7; preserve REQ-010 financial exclusions.
