# 004: Passwordless member email sign-in

Date: 2026-12-11
Status: Accepted
Requirement: [012: My Membership portal](../requirements/features/012-myMembershipPortal.md)

## Context

Member access must not grant administrator rights or disclose other members' records. Existing declarations are not authentication.

## Decision

- Use 256-bit random tokens, SHA-256 hashes in protected SQLite, 30-minute expiry, transactional single consumption and revocation on new issuance of all but the three newest links per member. Rate-limit both address and source IP, including unknown addresses; retain short-lived hashed request counters. The per-address limit (five an hour) is counted per address and source IP together, with a wider per-address cap (30 an hour) and a per-IP cap (20 an hour), so requests from elsewhere cannot use up a member's allowance or cancel a link they have just received (amended 2026-12-11 after code review).
- Only a unique email across the entire register with an Active or Lapsed record and permanent Membership ID is eligible in this increment. Pending and Rejected records cannot sign in; incomplete-record eligibility is deferred to later review.
- Send links to the registered address only, using a configured HTTPS origin. Put the token in the URL fragment, not the query string, and transfer it to a deliberate CSRF-protected POST via local JavaScript. No external scripts or resources on the confirmation page. Never consume on GET.
- Separate cookie name and path from administration; strict cookie-only sessions, HttpOnly, Secure outside explicit loopback tests, SameSite=Lax, session rotation, 30-minute idle and eight-hour absolute expiry. Recheck identity and unique email on every protected request. Logout destroys the session.
- Secret-bearing email bypasses global BCC, including administrator temporary passwords. Test-only delivery capture requires explicit loopback test configuration, and must remain outside the web root.
- No member details are displayed in this increment; future pages must use the same ownership gate. No automatic approval, renewal or merge.
- Stage behind an explicit environment opt-in until security review, retention integration and hosting acceptance are complete.

## Consequences

Members need access to their registered mailbox and JavaScript for link confirmation. Shared addresses require administrator correction. Mailbox compromise can grant member access. The first increment deliberately excludes Pending accounts and self-service editing. Hosting logs must be verified before deployment; fragments avoid token exposure in normal HTTP access logs.
