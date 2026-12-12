# Kit ordering operations

Implements [REQ-001](../project/requirements/features/001-memberKitOrdering.md) using PHP 8.1+, shared CSS and progressive JavaScript. `/kit/` remains available outside ordering windows. No order data is sent in query strings.

For how the kit manager processes orders day to day, see the [kit manager guide](kitManagerGuide.md).

## Private deployment configuration

1. Copy `kit/config.example.json` to `config/kitConfig.json` in the site folder. The website only accepts a configuration in that folder, and only while `config/.htaccess` contains `Require all denied`, so the file can never be downloaded. `config/kitConfig.json` is not in git; set its permissions to `0600`. The example catalogue, charges and bank values are illustrative and need club approval before use.
2. Orders are stored in the folder named by `storageDir` (default `orders`, in the site folder), which `orders/.htaccess` blocks from the web. An absolute path outside the public folder also works. Restrict the folder to `0700`.
3. Set `managerEmail`, `fromEmail` (an address on the club domain), optionally `bccEmail` (see below), the club bank details, the approved products and prices, and the delivery charge. A `window` with `id`, `name`, `opens` and `closes` (ISO 8601 with an explicit UTC offset) limits ordering to a batch; leave `window` out for continuous ordering, which the live site uses. Display dates use Europe/London; the opening instant is inclusive and the closing instant exclusive.
4. Command-line tools (`kit/retryNotifications.php`, `scripts/anonymiseKitOrders.php`) find the configuration from the current folder, so run them from the site folder. `HWFC_KIT_CONFIG` can name the file instead, but it must still be the one in `config/`.
5. Confirm PHP sessions and `mail()` work on the host, and that the site is HTTPS only. Configuration errors hide the form and return HTTP 503; they never activate the example catalogue automatically.

**Copy of every website email (`bccEmail`).** When `bccEmail` holds an email address, every email the website sends gets a blind copy to it: kit order emails to the kit manager and the member, membership acceptance and renewal emails, administrator temporary-password emails and contact-form enquiries. It lets one administrator confirm that emails are actually leaving the server. Leave it empty (`""`) or out to send no copies. Things to know:
- The copies contain members' personal details and, for new or reset administrators, their temporary passwords, so use a private mailbox that only a site administrator reads, and turn it off when it is no longer needed.
- The address is not stored in order records, so it does not appear on an order's Emails tab.
- An invalid address is treated like any other configuration error: the kit page stops taking orders until it is fixed.
- Command-line tools read the same file, so emails sent by `kit/retryNotifications.php` and `scripts/createAdmin.php` are copied too.

Product amounts are whole pence. Each product controls allowed sizes, aggregate maximum quantity across its order lines, initials support/charge and free-shirt eligibility. Initials are optional, one to four ASCII letters, preserved exactly as entered. A claim discounts the base cost of one eligible unit, choosing the first eligible line in catalogue/form order. Initials charges apply to every personalised unit and delivery is added separately. The kit manager must check eligibility and previous entitlement use manually.

`delivery_required` must contain `address1`, `city`, `postcode` and can also require recipient, county or address line 2. Collection does not retain an address. The form offers three size/initials lines per product without JavaScript and additional lines with JavaScript, up to 60 lines per order. All product quantity limits still apply across lines.

## Acceptance and notifications

The first POST validates and calculates a review. The final POST revalidates the server-held input against the current window and configuration. If settings change, the member must review again. A session token prevents a repeated final POST from creating a second order. Opening a fresh order/review remains possible; there is no identity-level duplicate-order or entitlement database.

Accepted records have an order reference, batch ID/name (`continuous` without a window), timestamp, full validated summary and initial `Payment Pending` status. A reference is `YYMMDD-SURNAME-NN` (UK date, up to 8 letters or digits of the member's surname, and a sequence number for that day), at most 18 characters, for example `261126-SMITH-01`; members use it as their bank transfer reference. Private order creation is exclusive, so a collision cannot overwrite another order (the member receives a save failure and can retry). No notification is sent until the record has been written and flushed.

The kit-manager summary is submitted immediately to PHP `mail()`. A successful return means the mail service accepted it, **not proof of inbox delivery**. If the kit manager says emails are not arriving, first check `managerEmail` in the configuration, then their spam folder. Mail from the site is sent by the hosting server on behalf of the club domain; while the domain has no DKIM signing and a DMARC policy of `quarantine`, receivers such as Gmail and BT Mail may file it as spam. Ask the host to enable DKIM for the club domain. cPanel **Track Delivery** only keeps recent history and may not show mail sent by PHP. A member confirmation email is attempted after manager-mail acceptance. The complete confirmation and bank instructions are always available on screen in the submitting session, even if mail fails. Save/print the page if needed; refreshing it does not accept another order. It is not a member status portal.

## Recovery

Each private JSON record tracks `manager_mail` (`pending`, `failed`, `sent`), attempt count and `member_mail`. A false return or exception from mail preserves the order and displays an explicit warning with its reference. Failures also write a reference-only PHP error-log entry. Orders are not silently dropped and members are told not to resubmit.

Run from the hosting account:

```sh
cd ~/public_html/hillsboroughwalkingfootball.com   # the site folder
php kit/retryNotifications.php             # dry run: list unsent notifications
php kit/retryNotifications.php --confirm   # retry them (-y for short)
```

Like every command that changes data, it is a dry run unless `--confirm` (or `-y`) is given. A cron job must include `--confirm`; one set up before 0.7 without it now only lists and sends nothing, so add `--confirm` when deploying 0.7. A dry run that finds unsent emails exits with status 2 and prints a warning on stderr, so a cron job still missing `--confirm` shows up as a failing job instead of running quietly. With `--confirm` the command scans private records, retries manager notifications that are pending/failed and member confirmations that remain unsent, and reports reference/status only. Already-sent notifications are skipped. A per-order lock prevents competing retries. The command returns nonzero when delivery or storage still fails and cannot run through HTTP. Configure a monitored cron invocation every two hours and inspect both failures and PHP logs. Confirm the cron user can access the same private configuration and files. Run it from the site folder so it finds `config/kitConfig.json`, and give the full path to PHP 8.1 or later if cron's `php` is a different version. For example, with `crontab -e`:

```cron
0 */2 * * * cd /path/to/live/site && php kit/retryNotifications.php --confirm >>/home/ACCOUNT/.local/state/hwfc/kitRetry.log 2>&1
```

Replace the site folder and `ACCOUNT` with the real ones. Logs go in `~/.local/state/hwfc/` (staging: `~/.local/state/hwfc-staging/`), outside the web root, because they list order references. The minute field must be `0`: `* */2 * * *` would run it every minute through every other hour. A failed email can wait up to two hours; use the resend buttons on the order's Emails tab when it cannot wait.

### Resending to the kit manager

If kit manager emails went to the wrong address, or the kit manager has lost them, correct `managerEmail` in the configuration and send them again:

```sh
php kit/retryNotifications.php --resend-manager --open                            # dry run: list what would be sent, and to which address
php kit/retryNotifications.php --resend-manager --confirm --open                  # every order not Complete or Cancelled
php kit/retryNotifications.php --resend-manager --confirm 261126-SMITH-01 [more refs] # named orders only
```

The command prints the kit manager address first; check it in the dry run before adding `--confirm`. Each email is marked "(resent)" in its subject and starts with the order's submitted date and current status. Member emails are never resent. Every resend, including failures, is recorded on the order's Emails tab with who resent it. The command exits nonzero if any order was not found or not accepted by the mail service.

### Resending the member's confirmation

The quickest way is the **Resend To Member** (or **Resend To Kit Manager**) button on the order's Emails tab in admin, which sends one email straight away and records who resent it. The command below does the same from the server.

If a member did not receive their order confirmation, or has lost it, send it again to the email address on the order:

```sh
php kit/retryNotifications.php --resend-member 261126-SMITH-01            # dry run: shows the order, its status and the member's address
php kit/retryNotifications.php --resend-member --confirm 261126-SMITH-01  # send it
```

Orders must be named; there is no `--open` form, so members are never emailed in bulk. Like the first confirmation, it is refused (in admin the button is hidden) until the kit manager email has been sent, so a member is never asked to pay for an order the kit manager has no record of; resend to the kit manager first. The email is marked "(resent)" in its subject and repeats the order summary. It starts by giving the order date and current status. While the order is open it repeats the bank details, and if the order is no longer Payment Pending it tells the member they do not need to pay again. For a Complete or Cancelled order it leaves out the bank details and payment request: a Cancelled order tells the member not to pay, and a Complete one says nothing further is needed. Each resend is recorded on the order's Emails tab as **Resent**, with who resent it. If the member's email address on the order is wrong, the command cannot change it; forward the text from the Emails tab instead.

If the process dies after mail-service acceptance but before saving notification state, retry may send a duplicate email. The order reference is unchanged: kit managers must deduplicate supplier orders by reference. Before retrying a suspected crash, check the inbox/log and reconcile the saved status. Do not promise exactly-once external email delivery.

Protect and back up the private directory with access restricted to authorised club administrators. Agree an operational retention/deletion period with the club; the application does not introduce automatic deletion. Personal data and bank configuration must not enter Git, public backup files or public URLs. Monitor pending/failed records, including records created immediately before a process failure.

Records initially carry `Payment Pending`; later progress is recorded in the admin area described below. There is no automated payment verification or member status portal.

## Kit order tracking

Implements [REQ-002](../project/requirements/features/002-kitOrderTracking.md) in the private administration area; see [ADR-002](../project/adr/002-kitOrderTrackingInOrderRecords.md) for why tracking lives in the order records.

- **Kit Orders** (`/admin/kitOrders.php`, the Kit Orders tile on the dashboard) lists orders newest first with received time, batch, items, total, status, the date of that status and the kit-manager and member email states. It shows open orders by default; use **Show** to pick a single status or all orders. *Email Problems* counts orders with an email not yet accepted by the mail service.
- **Order Details** shows the member, order, delivery address and items.
- **Status** records progress: Payment Pending → Paid → Ordered → Goods Received → Ready For Collection (collection orders) or Dispatched (delivery orders) → Complete, or Cancelled. Enter the date it happened (today or earlier, not before the order was received) and an optional note such as the amount matched, the supplier order number or who collected. Keep the current status and enter a note to record an update without a change. Entries cannot be edited or removed; correct a mistake by recording the right status with a note. Changing status does not email the member.
- **Emails** shows an exact copy of every attempt to email the kit manager and the member, newest first, including failed attempts and retries. "Sent" means the mail service accepted the message, not that it reached the inbox. Orders received before copies were stored show a reconstruction of each original email from the order record and current configuration, marked **Rebuilt**; its address and bank details may differ from what was actually sent. Resent kit manager emails are marked **Resent** with who resent them.

Each order record holds `status`, an append-only `statusHistory` and an append-only `emails` list alongside the REQ-001 fields. Admin updates and notification retries share the per-order lock. Because records now hold copies of the bank-transfer instructions sent, keep the private storage protections and backups described above.

### Copying live orders to staging

Never copy live order files to staging as they are: staging should not hold real members' details, and a retry cron there could email real members. Use the anonymiser instead, run on the hosting account so live data never leaves the server:

```sh
php scripts/anonymiseKitOrders.php /path/to/live/orders /path/to/staging/orders             # dry run: list the copies
php scripts/anonymiseKitOrders.php --confirm /path/to/live/orders /path/to/staging/orders   # write them (-y for short)
```

It reads the live files without changing them and writes new copies built only from non-personal fields: items, sizes, prices, batch, dates and status history. Names, emails, telephones, account holders, member notes, delivery addresses, initials, status notes and stored email copies are replaced or removed. The surname in the reference becomes `TESTn`, keeping the date and sequence. Both emails are marked sent so retries ignore the copies. The destination must exist and its path must contain `staging`, `test` or `dev` (or set `HWFC_ALLOW_TEST_DATA=1`). Existing files are skipped, never overwritten. Copied orders show rebuilt emails on the Emails tab because live orders predate stored copies.

### Kit order tracking retest

1. Place a test order on `/kit/` for collection and another for delivery.
2. Open Kit Orders: both appear under Open Orders with Payment Pending and both emails Sent.
3. On the collection order record Paid with a note, then Ordered, Goods Received, Ready For Collection and Complete; check history order, dates and notes, and that Complete removes it from Open Orders but not from All Orders.
4. On the delivery order check Dispatched is offered instead of Ready For Collection.
5. Try a future date and an unchanged status without a note; each shows an error and changes nothing.
6. Compare the Emails tab with the messages received in the kit-manager and member inboxes.
7. Check the pages on a phone-sized screen.

## Local verification

Install PHP 8.1+ with PHPUnit 10's required extensions and PHPUnit 10 (a PHAR is sufficient). Then run:

```sh
php /path/to/phpunit-10.phar -c phpunit.xml
python3 -m pip install playwright
python3 -m playwright install chromium
HWFC_TEST_PHP=php python3 tests/test_kitHttp.py
```

PHPUnit checks rules and the real validation → calculation → persistence → summary → notification composition, replacing only mail delivery. The Python suite creates a fresh private config/storage/session directory and actual PHP HTTP server. PHP `mail()` invokes `tests/mailSink.py`, which captures messages without sending network mail. It checks POST tampering, windows, closure after review, confirmation, idempotent repeat POST, mail failures and real CLI retry. Playwright exercises four viewports and the no-JavaScript flow. Test addresses use `example.invalid`; no live configuration is needed. Python modules follow `test_camelCaseName.py`; when invoking pytest use `python_files = test_[a-z]*.py`.

## Required production evidence

Before marking REQ-001 complete, follow [kitOrderTesting.md](kitOrderTesting.md#7-production-acceptance-checks) on cPanel with a test destination and temporary window. Verify actual inbox receipt, complete manager/member content, free-shirt totals, bank/reference instructions, window rejection and private configuration behavior. Record evidence in `project/currentIncrement.md`. Local mail-sink success cannot establish production inbox delivery. Deploy only after approving catalogue/payment details and configuring monitored recovery.
