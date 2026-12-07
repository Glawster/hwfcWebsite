# Admin access operations

How administrators sign in to `/admin/` and how accounts are managed. Implements [REQ-003](../project/requirements/features/003-adminAuthentication.md); see [ADR-003](../project/adr/003-adminPasswordSignIn.md) for the design.

## Signing in

Go to `https://<site>/admin/`. Anyone not signed in is sent to **Sign In** and, after signing in, returned to the page they asked for. The header shows who is signed in and a **Sign Out** button.

- A wrong username or password always shows "Invalid username or password." without saying which was wrong.
- After a failure, the same browser must wait a few seconds before trying again.
- After 5 failures for a username (or 20 from one address) within 15 minutes, sign-in is refused for that username or address until 15 minutes have passed, even with the right password.
- Sessions end after 30 minutes without activity, or when the browser is closed.

There is no "forgot password" link. Ask the website administrator to reset it.

## Managing accounts

Accounts are kept in the member database, so run the script on the hosting account with the same `HWFC_MEMBER_DB` the website uses. From the site folder:

```sh
php scripts/createAdmin.php --generate USERNAME # create with a random password, shown once
php scripts/createAdmin.php USERNAME            # create; prompts twice for a password you choose (hidden)
php scripts/createAdmin.php --reset --generate USERNAME  # new random password, shown once
php scripts/createAdmin.php --reset USERNAME    # set a new password you choose
php scripts/createAdmin.php --disable USERNAME  # stop sign-in and end any signed-in session
php scripts/createAdmin.php --enable USERNAME   # allow sign-in again
php scripts/createAdmin.php --list              # accounts, status and last sign-in
```

- Usernames are 3–100 letters, digits or `. _ @ -` and are not case-sensitive. Use one account per person, never a shared one, so audit records show who made each change.
- `--generate` creates a password like `K7mq-T9xd-W3pz`, the 14-character minimum (12 random characters without look-alikes such as `0`/`O`, `1`/`l`, in groups of four). It is printed once and only its hash is kept, so copy it before closing the terminal, and give it to the person in person or by phone, not by email or text.
- Passwords you choose must be at least 14 characters. Use a long, unique passphrase; until [REQ-009](../project/requirements/features/009-adminSecondFactor.md) adds a second factor the password is the only protection.
- When someone stops helping with administration, disable their account straight away.
- A password reset does not end sessions already signed in; disable and re-enable the account to force that.

If `HWFC_MEMBER_DB` is set only for the web server (for example in `.htaccess`), set it for the command too: `HWFC_MEMBER_DB=/path/to/members.sqlite php scripts/createAdmin.php USERNAME`.

There is no delete: disable accounts instead, so audit records still identify who made past changes.

Sign-in attempts and account changes are recorded in the `admin_login_log` table with time, username, address and who made the change (never passwords).

## Audit page

**Audit** on the dashboard (`/admin/adminAudit.php`) is read-only:

- **Accounts:** every administrator, whether active, and when they were created, last changed password and last signed in.
- **Sign-ins:** sign-ins, failures, lock-outs, sign-outs and account changes, including those made with the script (shown as *Server command line*).
- **Member Changes:** every audited change to a member record and who made it; open the member's History tab for the details.
- **Kit Order Changes:** every kit status change, with its date, note and who recorded it.

Use **Who** to show one administrator's records. Each tab shows the newest 500 records.

## Lost passwords

There is no self-service reset. The administrator asks someone with server access, who runs `php scripts/createAdmin.php --reset --generate USERNAME` and passes on the new password in person or by phone, never by email. A lock-out after 5 wrong passwords clears by itself after 15 minutes.

## Deployment

1. Deploy the code. The `admins` and `admin_login_log` tables are created automatically the first time the member database is opened.
2. Create an account for each administrator with the script above, on each site that needs one. Staging and production have separate member databases and therefore separate accounts.
3. Make sure the site is served over HTTPS only. The admin session cookie is marked `Secure`, so sign-in will not stick over plain HTTP.
4. Make sure `HWFC_ADMIN_DEV_MODE` is not set on staging or production. `HWFC_ADMIN_STAGING_MODE` no longer has any effect and can be removed.
5. Check that `/scripts/` and `/admin/lib/` return "Forbidden" in a browser.
6. Run the acceptance check below.

## Acceptance check

1. In a private browser window, open `/admin/kitOrders.php`. You should get the sign-in page, not order data.
2. Sign in with a wrong password: you should see the generic message.
3. Sign in correctly: you should land on Kit Orders, with "Signed in as …" in the header.
4. Save a member note, then check the member's History shows your username as the actor.
5. Sign out: you should see "You have signed out", and `/admin/` should ask you to sign in again.
6. Run `php scripts/createAdmin.php --list` and check your last sign-in time is shown.

## Local development

On a development machine, `HWFC_ADMIN_DEV_MODE=1` with requests from `127.0.0.1` or `::1` skips sign-in ([REQ-006](../project/requirements/features/006-adminPage.md)). Changes made this way are recorded as `local-development-admin`. Automated tests use this mode, except `tests/test_adminAuthHttp.py`, which tests sign-in itself.
