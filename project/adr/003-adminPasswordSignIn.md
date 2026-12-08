# 003: Username and password admin sign-in in the member database

Date: 2026-12-07
Status: Accepted
Requirement: [003: Admin authentication](../requirements/features/003-adminAuthentication.md)

## Context

The administration area must go live before the planned SMS second factor can be provided. The club already runs the niwff website with a simple username-and-password admin sign-in, and wants HWFC to work the same way. HWFC's admin data is held in the SQLite member database (`HWFC_MEMBER_DB`, outside the web root) and in private kit-order files.

## Decision

- Follow the niwff pattern: an `admins` table (username, password hash, active flag), a command-line `scripts/createAdmin.php` to create accounts with a hidden password prompt of at least 14 characters, a dedicated hardened session cookie with a 30-minute idle timeout, a generic failure message with a short wait after failures, and sign-out by CSRF-protected POST.
- Store `admins` and `admin_login_log` in the existing member database rather than a new store, so they share its protection, backups and deployment setting.
- Go beyond niwff where the per-session wait is easily bypassed: also refuse sign-in for 15 minutes after 5 logged failures per username or 20 per address, and extend the script with reset, disable, enable and list.
- One gate, `hwfcRequireAdmin()`, protects every admin page; the only bypass is the REQ-006 local development mode (explicit flag and loopback). The staging environment bypass is removed so staging is tested exactly as production.
- Keep account management on the command line only, with no deletion; the browser offers a read-only Audit page. Confirmed by the club on 2026-12-07.
- Usernames follow the club convention `firstname.lastname` in lower case (club decision, 2026-12-08), so audit records name the person without a lookup. The account script warns rather than refuses when a new username differs, so unusual names and duplicates (`john.smith2`) are never blocked.
- Record each administrator's email address and email them a temporary password when their account is created or reset, rather than passing passwords on by hand (club decision, 2026-12-08). Because an emailed password can sit in a mailbox, it is only temporary: it must be replaced at the first sign-in before anything else can be used, and it stops working after 7 days. Administrators can change their own password from the header.
- Defer a second factor to REQ-009.

## Consequences

A stolen or guessed password is enough to open the admin area until REQ-009 is delivered, so passwords must be long, unique and only given to people who need access. Every administrator can see and change everything; there are no roles. Account management needs shell access to the hosting account. The per-username lock-out lets someone deliberately lock an administrator out for 15 minutes by guessing; this is accepted for a small club site. Staging now needs its own administrator accounts in the staging member database.
