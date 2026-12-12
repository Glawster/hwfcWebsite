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
php scripts/createAdmin.php --confirm --email ADDRESS firstname.lastname   # create, and email them a temporary password
php scripts/createAdmin.php --confirm --reset firstname.lastname           # email a new temporary password to their address
php scripts/createAdmin.php --confirm --reset --email ADDRESS firstname.lastname  # change their email address, then reset
php scripts/createAdmin.php --confirm --generate firstname.lastname        # create, showing the temporary password here instead
php scripts/createAdmin.php --confirm --reset --generate firstname.lastname  # reset, showing the temporary password here
php scripts/createAdmin.php --confirm firstname.lastname                   # create your own account; prompts twice for a password (hidden)
php scripts/createAdmin.php --confirm --disable firstname.lastname         # stop sign-in and end any signed-in session
php scripts/createAdmin.php --confirm --enable firstname.lastname          # allow sign-in again
php scripts/createAdmin.php --list                     # accounts, email, status and last sign-in
```

- **Every command except `--list` is a dry run without `--confirm`** (or `-y`): it checks the username and email address and says what it would do, without asking for a password or changing anything. Run it first without `--confirm` to check, then add `--confirm`.
- **Usernames are `firstname.lastname`** in lower case, for example `jane.smith`, so audit records clearly show who made each change. Leave out apostrophes and spaces (`sean.ohara`, `mary.van-dyke`); if two administrators share a name, add a number (`john.smith2`). The script warns when a new username doesn't follow this pattern. Technically usernames are 3–100 letters, digits or `. _ @ -` and are not case-sensitive. Use one account per person, never a shared one, so audit records show who made each change.
- **Temporary passwords** are random, like `K7mq-T9xd-W3pz` (12 characters without look-alikes such as `0`/`O`, `1`/`l`, in groups of four). The person must choose their own password the first time they sign in, before they can use anything else, and a temporary password stops working after **7 days** if unused; send a new one with `--reset`. Only its hash is kept.
- **The email** comes from the kit configuration's `fromEmail` (or `info@hillsboroughwalkingfootball.com`) and contains the sign-in link, the username and the temporary password. It is sent only when `HWFC_MAIL_MODE=send`; otherwise it is written to the mail log (`HWFC_MAIL_LOG`, or `membership-mail.log` next to the member database) and the script says so. If the kit configuration has a `bccEmail`, that address also gets a copy, including the temporary password (see the kit order operations guide). Set `HWFC_SITE_URL` for the command on staging (for example `HWFC_SITE_URL=https://staging.hillsboroughwalkingfootball.com`) so the link points there; it defaults to the live site.
- If the email cannot be sent, the script shows the temporary password once instead; pass it on in person or by phone. Emails from the site can land in spam until DKIM is enabled for the club domain, so tell the person to expect it.
- A password you type yourself is not temporary. Use that for your own account. It must be at least 14 characters; use a long, unique passphrase, since until [REQ-009](../project/requirements/features/009-adminSecondFactor.md) adds a second factor the password is the only protection.
- When someone stops helping with administration, disable their account straight away.
- A reset with a temporary password makes anyone already signed in to that account enter it and choose a new password before continuing. A reset with a typed password does not end sessions; disable and re-enable the account to force that.

If `HWFC_MEMBER_DB` is set only for the web server (for example in `.htaccess`), set it for the command too: `HWFC_MEMBER_DB=/path/to/members.sqlite php scripts/createAdmin.php --confirm firstname.lastname`.

There is no delete: disable accounts instead, so audit records still identify who made past changes.

Sign-in attempts and account changes are recorded in the `admin_login_log` table with time, username, address and who made the change (never passwords).

## Audit page

**Audit** on the dashboard (`/admin/adminAudit.php`) is read-only:

- **Accounts:** every administrator, their email address, whether active or still on a temporary password, and when they were created, last changed password and last signed in.
- **Sign-ins:** sign-ins, failures, lock-outs, sign-outs and account changes, including those made with the script (shown as *Server command line*).
- **Member Changes:** every audited change to a member record and who made it; open the member's History tab for the details.
- **Kit Order Changes:** every kit status change, with its date, note and who recorded it.

Use **Who** to show one administrator's records. Each tab shows the newest 500 records.

## Changing your password

Signed-in administrators can change their own password with **Change Password** in the header. They must enter their current password; the new one must be at least 14 characters, different from the current one and must not contain their username.

## Lost passwords

Someone with server access runs `php scripts/createAdmin.php --confirm --reset firstname.lastname`, which emails a new temporary password to the address on record. The person must choose a new password when they sign in. A lock-out after 5 wrong passwords clears by itself after 15 minutes.

## Deployment

The live and staging sites are git checkouts on the same cPanel account, each with its own site folder, settings and member database.

1. **Create the private folder for the member database and logs,** outside `public_html`: `mkdir -p ~/.local/state/hwfc && chmod 700 ~/.local/state/hwfc` (staging uses `~/.local/state/hwfc-staging`). Databases, their backups, the mail log and command logs all go in this folder.
2. **Give the website its settings** in the site folder's `.htaccess`, which is not in git (`/.htaccess` is in `.gitignore`), so pulling new code leaves it alone. Start from the template `config/siteHtaccess.example`, which also has the HTTPS redirect: `cp config/siteHtaccess.example .htaccess`, then edit the values. Use the full path from `echo $HOME`, not `~`:

   ```apache
   # HWFC private settings (not in git)
   SetEnv HWFC_MEMBER_DB /home/ACCOUNT/.local/state/hwfc/members.sqlite
   SetEnv HWFC_MAIL_MODE send
   ```

   Staging also needs `SetEnv HWFC_ENV staging`. Never set `HWFC_ADMIN_DEV_MODE` on a server; `HWFC_ADMIN_STAGING_MODE` no longer has any effect and can be removed.
3. **Check the website sees them.** Commands run in Terminal do not read `.htaccess`, so this has to be checked in a browser: create a temporary page in the site folder, open it, then delete it straight away.

   ```sh
   echo '<?php echo getenv("HWFC_MEMBER_DB") ? "member db: set\n" : "member db: NOT SET\n"; echo "mail mode: ", getenv("HWFC_MAIL_MODE") ?: "NOT SET", "\n"; echo "dev mode: ", getenv("HWFC_ADMIN_DEV_MODE") ? "ON - REMOVE IT" : "off", "\n";' > envcheck.php
   # open https://<site>/envcheck.php, expect "set", "send" and "off", then:
   rm envcheck.php
   ```

4. **Deploy the code** with `git status` (expect `.htaccess` as untracked; don't commit it) then `git pull origin main`. The `admins` and `admin_login_log` tables are created the first time the database is opened.
5. **Run account commands with the site's settings in front.** Read the database path from `.htaccess` for the current terminal only; don't put it in `~/.bashrc`, or staging commands would use the live database:

   ```sh
   cd ~/public_html/hillsboroughwalkingfootball.com
   DB=$(awk '$2=="HWFC_MEMBER_DB"{print $3}' .htaccess); echo "$DB"
   HWFC_MEMBER_DB="$DB" php scripts/createAdmin.php --confirm firstname.lastname             # your own account, typed password
   HWFC_MEMBER_DB="$DB" HWFC_MAIL_MODE=send php scripts/createAdmin.php --confirm --email ADDRESS firstname.lastname   # everyone else
   ```

   On staging also put `HWFC_SITE_URL=https://staging.hillsboroughwalkingfootball.com` in front, so emailed sign-in links point to staging. `ls -l "$DB"` should show `-rw-------`. Send new kit managers the [kit manager guide](kitManagerGuide.md).
6. **HTTPS only.** The admin session cookie is marked `Secure`, so sign-in will not stick over plain HTTP. hillsboroughwalkingfootball.com is a cPanel *addon domain*, so **Domains** shows no Force HTTPS switch for it; it follows a hidden subdomain whose redirect is on. Check that `http://<site>/admin/` switches to `https://` by itself. If it doesn't, add this to the site's `.htaccess`:

   ```apache
   RewriteEngine On
   RewriteCond %{HTTPS} !=on
   RewriteCond %{REQUEST_URI} !^/\.well-known/
   RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   ```

7. **Private files are blocked.** Each of these should show Forbidden or Not Found, never contents: `/config/kitConfig.json`, `/orders/<any reference>.json`, `/scripts/createAdmin.php`, `/admin/lib/adminAuth.php`, `/members/lib/memberDb.php`.
8. Run the acceptance check below.

## Acceptance check

Use a private browser window.

1. Open `/admin/kitOrders.php`. You should get the sign-in page, not order data.
2. Sign in once with a wrong password (5 failures lock the username for 15 minutes): you should see the generic message.
3. Sign in correctly: you should land on Kit Orders with "Signed in as … · Change Password · Sign Out" in the header. An account with a temporary password is first asked to choose its own.
4. Make a harmless recorded change and check it shows your username: save a member note and check the member's History, or, if there are no members yet, add a note to a kit order without changing its status and check **Audit → Kit Order Changes**. Notes cannot be deleted, so word it accordingly, for example "Admin sign-in check, no change".
5. Sign out: you should see "You have signed out", and `/admin/` should ask you to sign in again.
6. Run `--list` (with `HWFC_MEMBER_DB` in front, as above) and check your account shows as `active` with your last sign-in time (UTC). **Audit → Sign-ins** should show the failed attempt, your sign-in and sign-out.

## Local development

On a development machine, `HWFC_ADMIN_DEV_MODE=1` with requests from `127.0.0.1` or `::1` skips sign-in ([REQ-006](../project/requirements/features/006-adminPage.md)). Changes made this way are recorded as `local-development-admin`. Automated tests use this mode, except `tests/test_adminAuthHttp.py`, which tests sign-in itself.
