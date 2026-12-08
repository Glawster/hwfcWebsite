# 003: Admin authentication

## Status

InProgress

## Outcome

As a `club administrator`, I need to sign in to the private administration area with my own username and password so that membership and kit administration can be used on the live website while unauthorised visitors are kept out.

## Context

HWFC requires a private administration area at `/admin/` ([REQ-006](006-adminPage.md)) for membership, kit orders and future club administration. Until this requirement, `/admin/` was reachable only from a local development machine or the staging host with environment flags, and returned "Not found" everywhere else.

This requirement originally specified a six-digit SMS PIN on every login. The club decided on 2026-12-07 to go live with username and password only, using the same approach as the niwff website, and to add a second factor later under [REQ-009](009-adminSecondFactor.md).

## Scope

- Require a signed-in, active administrator for every `/admin/` page except the sign-in page; unauthenticated page requests go to sign-in and return to the requested admin page afterwards, and unauthenticated form submissions are refused without changing data.
- Identify each administrator by a unique username (case-insensitive) following the club convention `firstname.lastname` in lower case, with the account script warning when a new username does not follow it, record their email address, and store only a `password_hash()` hash.
- Create, reset, disable, enable and list accounts with a command-line script on the hosting account; there is no browser self-registration or password reset.
- When an account is created or reset, generate a random temporary password and email it with the username and sign-in link to the administrator's recorded address, or show it once on the command line when asked or if the email fails. A temporary password must be replaced at the first sign-in before any other admin page can be used, and stops working 7 days after it was set.
- Require passwords of at least 14 characters; a password typed on the command line is entered without echo or piped, never as an argument, and is not temporary.
- Let a signed-in administrator change their own password after entering their current one; the new password must differ from it and must not contain the username.
- Show one generic failure message whatever the reason (unknown username, wrong password, disabled account or rate limit).
- Rate-limit failures: a short wait in the same browser after a failure, and refusal for 15 minutes after 5 failures for a username or 20 from one address.
- Use a dedicated session cookie for `/admin/` that is `Secure` (except plain-HTTP loopback development), `HttpOnly` and `SameSite=Lax`, renew the session ID at sign-in, and end sessions after 30 minutes without activity.
- Provide sign-out that ends the session, protected by the admin CSRF token; protect sign-in with a CSRF token too.
- End a signed-in session on its next request if the account is disabled.
- Record the signed-in username as the actor in membership and kit audit records.
- Log sign-in successes, failures, rate-limited attempts, sign-outs and account changes with time, username, address and who made the change, never passwords.
- Provide a read-only Audit page listing administrator accounts, the sign-in and account log, audited member changes and kit order status changes, filterable by administrator. Accounts cannot be changed from the browser.
- Do not provide account deletion; disabled accounts are kept so audit records stay attributable.
- Keep the local-only development bypass from REQ-006 for development and automated tests; remove the staging environment bypass so staging also requires sign-in.

## Out of scope

- A second factor (SMS PIN, authenticator app or similar); this is [REQ-009](009-adminSecondFactor.md).
- Administrator roles or per-page permissions; every active administrator can use every admin page.
- Browser-based account management, or a self-service "forgotten password" link on the sign-in page.
- Public self-registration, passwordless login and remember-this-device.

## Acceptance criteria

1. Given an unauthenticated visitor, when they request any `/admin/` page, then they are sent to sign-in and no administration content is returned; when they submit any admin form, then it is refused and nothing changes.
2. Given an active administrator, when the correct username and password are submitted, then a new session is established and they are returned to the admin page they asked for, limited to `/admin/` paths.
3. Given an unknown username, disabled account or wrong password, when sign-in fails, then the same message is shown and no session is established.
4. Given 5 failed sign-ins for one username within 15 minutes, when the correct password is then submitted, then sign-in is still refused with the generic message until the period ends.
5. Given a signed-in administrator, when they sign out, then the session ends and admin pages require sign-in again; sign-out requires the CSRF token.
6. Given a session idle for more than 30 minutes, when another admin page is requested, then sign-in is required and the reason is shown.
7. Given a signed-in administrator whose account is then disabled, when they make another request, then they are signed out and cannot sign in again until re-enabled.
8. Given an administrator changes member or kit data, when the audit record is viewed, then it names their username.
9. Given the account script, when accounts are created or reset, then passwords shorter than 14 characters are refused, duplicate usernames and invalid email addresses are refused and only password hashes are stored.
10. Given the public website, when navigation is displayed, then no `/admin/` link is present.
11. Given a signed-in administrator, when they open Audit, then they can see every account and its last sign-in, the sign-in and account log, and member and kit changes with who made them, filtered by administrator if chosen, and no page offers account changes.
12. Given an account created or reset with an email address, when the script runs, then the administrator is emailed their username, the sign-in link and a temporary password that the script does not display.
13. Given an administrator signed in with a temporary password, when they request any other admin page or submit any admin form, then they are sent to choose a new password or refused, until they set a valid new password; afterwards the temporary password no longer works.
14. Given a temporary password more than 7 days old, when it is used, then sign-in is refused with a message to ask for a new one; a wrong password still gives the generic message.
15. Given a signed-in administrator, when they change their password with the correct current password, then the new password works and the old one does not; with a wrong current password nothing changes.

## Dependencies and decisions

- [ADR-003: Username and password admin sign-in in the member database](../../adr/003-adminPasswordSignIn.md).
- Delivers the authentication boundary for [REQ-006](006-adminPage.md), [REQ-002](002-kitOrderTracking.md) and [REQ-004](004-membershipApplicationAndManagement.md) administration.
- [REQ-009](009-adminSecondFactor.md) adds a second factor later.

## Verification

- `tests/test_adminAuthHttp.py` runs without the development bypass and covers every admin page and form, sign-in and the return path, generic failures, the post-failure wait and username lock-out, CSRF on sign-in and sign-out, idle expiry, disabling a signed-in account, the account script, emailed temporary passwords, the forced first-sign-in change, temporary-password expiry, changing your own password, password hashing, the audit actor and the Audit page; `tests/test_kitAdminHttp.py` covers its kit changes tab.
- `tests/test_kitAdminHttp.py` and `tests/test_memberImportHttp.py` continue to pass through the local development bypass.
- Staging and production acceptance following [admin access operations](../../../documentation/adminAccessOperations.md).

## Change history

- 2026-12-08: updated — club convention that administrator usernames are `firstname.lastname`.
- 2026-12-08: updated — club decision to record each administrator's email address, email temporary passwords that must be changed at first sign-in and expire after 7 days, and let administrators change their own password.
- 2026-12-07: updated — the account script can generate a random password for new and reset accounts.
- 2026-12-07: updated — add the read-only Audit page and confirm account management stays on the command line with no deletion.
- 2026-12-07: changed — club decision to use username and password without a second factor for now, following the niwff website; SMS PIN moved to REQ-009; username replaces email as the account identity; scope, criteria and verification rewritten for implementation; set to InProgress.
- 2026-10-10: created — define reusable two-factor administrator authentication for the private `/admin/` area using email, password and a six-digit SMS PIN on every login.
