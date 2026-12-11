"""REQ-002 kit order tracking through the real PHP admin pages and kit order form.
Run: HWFC_TEST_PHP=php python3 tests/test_kitAdminHttp.py

The PHP server uses a temporary webroot of symlinks to this checkout plus its own
protected config/ directory, so the production config-path rules apply unchanged.
Mail is captured by tests/mailSink.py; no network email is sent.
"""

import http.cookiejar
import html as htmllib
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timedelta, timezone
from httpTestCompat import londonToday

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("HWFC_TEST_PHP", "php")
SINK = f'sendmail_path=/usr/bin/python3 {ROOT / "tests/mailSink.py"}'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirectRefuse(self, *args, **kwargs):
        return None

    # urllib dispatches on this exact name, so it stays as an alias.
    redirect_request = redirectRefuse


class KitAdminHttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory(prefix="hwfc-kit-admin-")
        base = Path(cls.temp.name)
        cls.private = base / "private"
        cls.orders = cls.private / "orders"
        cls.orders.mkdir(parents=True, mode=0o700)
        cls.webroot = base / "webroot"
        cls.webroot.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in ("config", ".git"):
                (cls.webroot / entry.name).symlink_to(entry)
        (cls.webroot / "config").mkdir()
        (cls.webroot / "config/.htaccess").write_text("Require all denied\n")
        config = json.loads((ROOT / "kit/config.example.json").read_text())
        config["storageDir"] = str(cls.orders)
        now = datetime.now(timezone.utc)
        config["window"]["opens"] = (now - timedelta(days=1)).isoformat(
            timespec="seconds"
        )
        config["window"]["closes"] = (now + timedelta(days=1)).isoformat(
            timespec="seconds"
        )
        cls.config_path = cls.webroot / "config/kitConfig.json"
        cls.config_path.write_text(json.dumps(config))
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        cls.url = f"http://127.0.0.1:{port}"
        cls.env = dict(
            os.environ,
            HWFC_KIT_CONFIG=str(cls.config_path),
            HWFC_TEST_MAIL_DIR=str(cls.private),
            HWFC_ADMIN_DEV_MODE="1",
        )
        cls.log = (cls.private / "server.log").open("w")
        cls.proc = subprocess.Popen(
            [
                PHP,
                "-d",
                SINK,
                "-d",
                f"session.save_path={cls.private}",
                "-S",
                f"127.0.0.1:{port}",
                "-t",
                str(cls.webroot),
            ],
            env=cls.env,
            stdout=cls.log,
            stderr=cls.log,
        )
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.url + "/admin/kitOrders.php")
                return
            except (OSError, urllib.error.URLError):
                if cls.proc.poll() is not None:
                    cls.log.flush()
                    raise RuntimeError((cls.private / "server.log").read_text())
                time.sleep(0.05)
        cls.log.flush()
        raise RuntimeError(
            "PHP test server did not start: " + (cls.private / "server.log").read_text()
        )

    @classmethod
    def tearDownClass(cls):
        cls.proc.terminate()
        cls.proc.wait(timeout=10)
        cls.log.close()
        cls.temp.cleanup()

    def setUp(self):
        for path in list(self.orders.glob("*")) + list(self.orders.glob(".*")):
            if path.is_file():
                path.unlink()
        for name in ["messages.jsonl", "fail"]:
            try:
                (self.private / name).unlink()
            except FileNotFoundError:
                pass
        jar = http.cookiejar.CookieJar()
        self.client = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(jar)
        )
        self.noredirect = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(jar), NoRedirect
        )

    def request(self, url, data=None, follow=True):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            response = (self.client if follow else self.noredirect).open(
                urllib.request.Request(self.url + url, data=body)
            )
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.read().decode(), response.headers

    def placeOrder(self, **changes):
        _, page, _ = self.request("/kit/")
        data = {
            "csrf": re.search(r'name="csrf" value="([^"]+)"', page)[1],
            "action": "review",
            "name": "Test Member",
            "email": "member@example.invalid",
            "phone": "07700 900123",
            "human": "yes",
            "fulfilment": "collection",
            "lines[0][product]": "playingShirt",
            "lines[0][size]": "L",
            "lines[0][quantity]": "2",
            "lines[0][initials]": "AW",
        }
        data.update(changes)
        status, review, _ = self.request("/kit/", data)
        self.assertEqual(200, status, review)
        token = re.search(r'name="review_token" value="([^"]+)"', review)[1]
        status, done, _ = self.request(
            "/kit/", {"csrf": data["csrf"], "action": "confirm", "review_token": token}
        )
        self.assertEqual(200, status)
        return json.loads(
            sorted(self.orders.glob("*.json"), key=os.path.getmtime)[-1].read_text()
        )

    def stored(self, reference):
        return json.loads((self.orders / f"{reference}.json").read_text())

    def messages(self):
        path = self.private / "messages.jsonl"
        return (
            [json.loads(line) for line in path.read_text().splitlines()]
            if path.exists()
            else []
        )

    def csrf(self, reference):
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={reference}&tab=status")
        return re.search(r'name="csrf" value="([^"]+)"', page)[1]

    def record(self, reference, status, date=None, note="", csrf=None):
        date = date or londonToday().isoformat()
        return self.request(
            "/admin/kitOrderStatus.php",
            {
                "csrf": csrf or self.csrf(reference),
                "ref": reference,
                "status": status,
                "date": date,
                "note": note,
            },
            follow=False,
        )

    def testReceivedOrderIsListedWithStatusAndEmailState(self):
        order = self.placeOrder(name="Ann <b>Smith</b>")
        status, page, _ = self.request("/admin/kitOrders.php")
        self.assertEqual(200, status)
        self.assertIn(order["reference"], page)
        self.assertIn("Ann &lt;b&gt;Smith&lt;/b&gt;", page)
        self.assertNotIn("<b>Smith</b>", page)
        self.assertIn("Payment Pending", page)
        self.assertEqual(2, page.count("<td>Sent</td>"))
        status, dashboard, _ = self.request("/admin/")
        self.assertIn("/admin/kitOrders.php", dashboard)

    def testEmailCopiesMatchWhatWasSent(self):
        order = self.placeOrder()
        sent = self.messages()
        self.assertEqual(2, len(sent))
        stored = order["emails"]
        self.assertEqual(["manager", "member"], [e["recipient"] for e in stored])
        for copy, message in zip(stored, sent):
            self.assertEqual(message["to"], copy["to"])
            self.assertEqual("sent", copy["result"])
            self.assertEqual(
                message["body"].replace("\r\n", "\n").strip(), copy["body"].strip()
            )
        self.assertIn(
            "Please use " + order["reference"] + " as the payment reference",
            stored[1]["body"],
        )
        self.assertIn("Reply-To: member@example.invalid", stored[0]["headers"])
        _, page, _ = self.request(
            f'/admin/kitOrder.php?ref={order["reference"]}&tab=emails'
        )
        text = htmllib.unescape(page)
        self.assertIn("To Kit Manager", page)
        self.assertIn("To Member", page)
        self.assertIn(stored[0]["subject"], text)
        self.assertIn(stored[1]["subject"], text)
        self.assertIn("as the payment reference", text)
        self.assertNotIn("rebuilt from the order record", page)

    def testStatusChangesAreRecordedWithHistory(self):
        order = self.placeOrder()
        ref = order["reference"]
        self.assertEqual(
            ["Payment Pending"], [h["status"] for h in order["statusHistory"]]
        )
        today = londonToday().isoformat()
        status, _, headers = self.record(
            ref, "Paid", today, "Matched £25.00 <transfer>"
        )
        self.assertEqual(302, status)
        self.assertEqual(
            f"/admin/kitOrder.php?ref={ref}&tab=status", headers["Location"]
        )
        self.record(ref, "Ordered", today, "Supplier order 123")
        saved = self.stored(ref)
        self.assertEqual("Ordered", saved["status"])
        self.assertEqual(
            ["Payment Pending", "Paid", "Ordered"],
            [h["status"] for h in saved["statusHistory"]],
        )
        self.assertEqual("Paid", saved["statusHistory"][2]["from"])
        self.assertEqual("local-development-admin", saved["statusHistory"][1]["actor"])
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=status")
        self.assertIn("Status recorded: Ordered.", page)
        self.assertIn("Matched £25.00 &lt;transfer&gt;", page)
        self.assertLess(page.index("Supplier order 123"), page.index("Matched £25.00"))
        self.assertRegex(page, r'value="Goods Received"\s+selected')
        _, paid_list, _ = self.request("/admin/kitOrders.php?status=Ordered")
        self.assertIn(ref, paid_list)
        _, pending_list, _ = self.request("/admin/kitOrders.php?status=Payment+Pending")
        self.assertNotIn(ref, pending_list)
        self.record(ref, "Complete", today)
        _, open_list, _ = self.request("/admin/kitOrders.php")
        self.assertNotIn(ref, open_list)
        _, all_list, _ = self.request("/admin/kitOrders.php?status=all")
        self.assertIn(ref, all_list)

    def testKitStatusChangesAppearInAudit(self):
        ref = self.placeOrder(name="Audit Person")["reference"]
        self.record(ref, "Paid", note="Audit note <b>")
        _, page, _ = self.request("/admin/adminAudit.php?tab=kit")
        self.assertIn(ref, page)
        self.assertIn("Audit Person", page)
        self.assertIn("Audit note &lt;b&gt;", page)
        self.assertIn("local-development-admin", page)
        self.assertIn(f"/admin/kitOrder.php?ref={ref}&amp;tab=status", page)
        _, filtered, _ = self.request("/admin/adminAudit.php?tab=kit&who=website")
        self.assertIn("Payment Pending", filtered)
        self.assertNotIn("Audit note", filtered)

    def testNoteCanBeAddedWithoutChangingStatus(self):
        ref = self.placeOrder()["reference"]
        self.record(ref, "Payment Pending", note="Member says payment sent Friday")
        saved = self.stored(ref)
        self.assertEqual("Payment Pending", saved["status"])
        self.assertEqual(
            "Member says payment sent Friday", saved["statusHistory"][-1]["note"]
        )

    def testInvalidStatusChangesAreRefusedAndChangeNothing(self):
        ref = self.placeOrder()["reference"]
        before = (self.orders / f"{ref}.json").read_text()
        today = londonToday()
        cases = [
            ("Dispatched", today.isoformat(), "", "Choose a valid status"),
            ("Shipped", today.isoformat(), "", "Choose a valid status"),
            (
                "Paid",
                (today + timedelta(days=1)).isoformat(),
                "",
                "cannot be in the future",
            ),
            (
                "Paid",
                (today - timedelta(days=30)).isoformat(),
                "",
                "before the order was received",
            ),
            ("Paid", "2026-02-30", "", "valid date"),
            ("Payment Pending", today.isoformat(), "", "already Payment Pending"),
            ("Paid", today.isoformat(), "x" * 1001, "1,000 characters"),
        ]
        for status, date, note, message in cases:
            with self.subTest(status=status, date=date):
                self.assertEqual(302, self.record(ref, status, date, note)[0])
                _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=status")
                self.assertIn(message, page)
                self.assertEqual(before, (self.orders / f"{ref}.json").read_text())
        self.assertEqual(400, self.record(ref, "Paid", csrf="bad")[0])
        self.assertEqual(
            400,
            self.request(
                "/admin/kitOrderStatus.php",
                {
                    "csrf": self.csrf(ref),
                    "ref": "../config/kitConfig",
                    "status": "Paid",
                    "date": today.isoformat(),
                },
            )[0],
        )
        self.assertEqual(405, self.request("/admin/kitOrderStatus.php")[0])
        self.assertEqual(before, (self.orders / f"{ref}.json").read_text())

    def testDeliveryOrdersOfferDispatchedInsteadOfCollection(self):
        ref = self.placeOrder(
            fulfilment="delivery",
            address1="1 Test Street",
            city="Test Town",
            postcode="TE1 1ST",
        )["reference"]
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=status")
        self.assertIn('value="Dispatched"', page)
        self.assertNotIn('value="Ready For Collection"', page)
        _, details, _ = self.request(f"/admin/kitOrder.php?ref={ref}")
        self.assertIn("1 Test Street", details)
        self.assertIn("Delivery Address", details)

    def testFailedAndRetriedEmailsAreAllKept(self):
        (self.private / "fail").touch()
        ref = self.placeOrder()["reference"]
        self.assertEqual(["failed"], [e["result"] for e in self.stored(ref)["emails"]])
        (self.private / "fail").unlink()
        retry = [PHP, "-d", SINK, str(ROOT / "kit/retryNotifications.php")]
        dry = subprocess.run(
            retry,
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertIn(f"{ref}: would retry (manager=failed", dry.stdout)
        self.assertIn("Dry run: nothing was sent.", dry.stdout)
        self.assertEqual(2, dry.returncode)
        self.assertIn("must run this command with --confirm", dry.stderr)
        self.assertEqual(1, len(self.stored(ref)["emails"]))
        self.assertEqual(
            1,
            subprocess.run(
                retry + ["--dry-run"],
                env=self.env,
                cwd=self.webroot,
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
            ).returncode,
        )
        proc = subprocess.run(
            retry + ["--confirm"],
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertEqual(0, proc.returncode, proc.stderr + proc.stdout)
        saved = self.stored(ref)
        self.assertEqual(
            [("manager", "failed"), ("manager", "sent"), ("member", "sent")],
            [(e["recipient"], e["result"]) for e in saved["emails"]],
        )
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertEqual(3, page.count('class="adminDetailPanel adminKitEmail"'))
        self.assertIn("Failed", page)

    def resend(self, *args):
        return subprocess.run(
            [
                PHP,
                "-d",
                SINK,
                str(ROOT / "kit/retryNotifications.php"),
                "--resend-manager",
                *args,
            ],
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )

    def useManagerEmail(self, address):
        original = self.config_path.read_text()
        self.addCleanup(self.config_path.write_text, original)
        config = json.loads(original)
        config["managerEmail"] = address
        self.config_path.write_text(json.dumps(config))

    def testContinuousOrderingWithoutAWindow(self):
        """Live configuration: no order window, so ordering is always open (REQ-001)."""
        original = self.config_path.read_text()
        self.addCleanup(self.config_path.write_text, original)
        config = json.loads(original)
        config.pop("window", None)
        self.config_path.write_text(json.dumps(config))
        status, page, _ = self.request("/kit/")
        self.assertEqual(200, status)
        self.assertNotIn("kit window close", page)
        self.assertIn("Review Order", page)
        self.assertIn('href="/rules/">Rules</a>', page)
        self.assertIn("</footer>", page)
        order = self.placeOrder(name="Continuous Order")
        self.assertEqual("continuous", order["batchId"])
        _, page, _ = self.request(f'/admin/kitOrder.php?ref={order["reference"]}')
        self.assertIn("Continuous Order", page)

    def testBccCopiesEveryEmailWhenConfigured(self):
        """The optional bccEmail setting copies every website email, without storing the address in orders."""
        order = self.placeOrder(name="No Bcc Order")
        self.assertEqual([None, None], [m["bcc"] for m in self.messages()])
        original = self.config_path.read_text()
        self.addCleanup(self.config_path.write_text, original)
        config = json.loads(original)
        config["bccEmail"] = "copies@example.invalid"
        self.config_path.write_text(json.dumps(config))
        (self.private / "messages.jsonl").unlink()
        order = self.placeOrder(name="Bcc Order")
        sent = self.messages()
        self.assertEqual(2, len(sent))
        self.assertEqual(["copies@example.invalid"] * 2, [m["bcc"] for m in sent])
        self.assertNotIn("copies@example.invalid", json.dumps(order))
        self.request(
            "/contact/send.php",
            {
                "name": "Bcc Contact",
                "email": "enquirer@example.invalid",
                "topic": "general",
                "message": "Hello",
                "human": "yes",
            },
            follow=False,
        )
        contact = [m for m in self.messages() if "enquiry" in (m["subject"] or "")]
        self.assertEqual(1, len(contact))
        self.assertEqual("copies@example.invalid", contact[0]["bcc"])
        config["bccEmail"] = "not an address"
        self.config_path.write_text(json.dumps(config))
        status, _, _ = self.request("/kit/")
        self.assertNotEqual(200, status)

    def testResendManagerEmailToCorrectedAddress(self):
        first = self.placeOrder(name="Ann Resend")
        second = self.placeOrder(name="Bob Resend")
        self.record(first["reference"], "Paid")
        self.useManagerEmail("corrected-manager@example.invalid")
        before = len(self.messages())

        dry = self.resend(first["reference"])
        self.assertEqual(0, dry.returncode, dry.stderr)
        self.assertIn(
            "Kit manager address: corrected-manager@example.invalid", dry.stdout
        )
        self.assertIn(f'{first["reference"]} (Paid): would resend', dry.stdout)
        self.assertEqual(before, len(self.messages()))

        run = self.resend("--confirm", first["reference"])
        self.assertEqual(0, run.returncode, run.stderr + run.stdout)
        self.assertIn(f'{first["reference"]} (Paid): resent', run.stdout)
        sent = self.messages()[before:]
        self.assertEqual(1, len(sent))
        self.assertEqual("corrected-manager@example.invalid", sent[0]["to"])
        self.assertIn("(resent)", sent[0]["subject"])
        self.assertIn("its current status is Paid", sent[0]["body"])
        self.assertIn("Name: Ann Resend", sent[0]["body"])
        emails = self.stored(first["reference"])["emails"]
        self.assertEqual(3, len(emails))
        self.assertTrue(emails[-1]["resent"])
        self.assertTrue(emails[-1]["actor"].startswith("command line ("))
        self.assertEqual(["manager", "member"], [e["recipient"] for e in emails[:2]])
        self.assertNotIn("resent", self.stored(second["reference"])["emails"][-1])
        _, page, _ = self.request(
            f'/admin/kitOrder.php?ref={first["reference"]}&tab=emails'
        )
        self.assertIn(">Resent</span>", page)
        self.assertIn("Resent By", page)
        self.assertIn("corrected-manager@example.invalid", page)
        self.assertNotIn(">Rebuilt</span>", page)

    def testResendOpenOrdersSkipsFinishedOnes(self):
        open_ref = self.placeOrder(name="Open Order")["reference"]
        done_ref = self.placeOrder(name="Done Order")["reference"]
        cancelled_ref = self.placeOrder(name="Cancelled Order")["reference"]
        self.record(done_ref, "Complete")
        self.record(cancelled_ref, "Cancelled")
        before = len(self.messages())
        run = self.resend("-y", "--open")
        self.assertEqual(0, run.returncode, run.stderr + run.stdout)
        self.assertIn(open_ref, run.stdout)
        self.assertNotIn(done_ref, run.stdout)
        self.assertNotIn(cancelled_ref, run.stdout)
        self.assertEqual(1, len(self.messages()) - before)

    def testResendMemberConfirmation(self):
        """--resend-member sends the member confirmation again for named orders only."""
        order = self.placeOrder(
            name="Resend Member", email="resend.member@example.invalid"
        )
        ref = order["reference"]
        self.record(ref, "Paid")
        before = len(self.messages())
        command = [
            PHP,
            "-d",
            SINK,
            str(ROOT / "kit/retryNotifications.php"),
            "--resend-member",
        ]
        run = subprocess.run(
            command + [ref],
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertEqual(0, run.returncode, run.stderr + run.stdout)
        self.assertIn(
            f"{ref} (Paid) to resend.member@example.invalid: would resend", run.stdout
        )
        self.assertEqual(before, len(self.messages()))
        run = subprocess.run(
            command + ["--open"],
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertEqual(1, run.returncode)
        run = subprocess.run(
            command + ["--confirm", ref],
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertEqual(0, run.returncode, run.stderr + run.stdout)
        self.assertIn("resent", run.stdout)
        sent = self.messages()[before:]
        self.assertEqual(1, len(sent))
        self.assertEqual("resend.member@example.invalid", sent[0]["to"])
        self.assertEqual(f"Your HWFC Kit Order {ref} (resent)", sent[0]["subject"])
        self.assertIn("current status is Paid", sent[0]["body"])
        self.assertIn("you do not need to pay again", sent[0]["body"])
        self.assertNotIn("Your order is Payment Pending", sent[0]["body"])
        for bank in [
            "Please pay by bank transfer",
            "Account Name:",
            "Sort Code:",
            "Account No.:",
            f"Please use {ref} as the payment reference",
        ]:
            self.assertIn(bank, sent[0]["body"])
        copy = self.stored(ref)["emails"][-1]
        self.assertEqual(("member", True), (copy["recipient"], copy["resent"]))
        self.assertTrue(copy["actor"].startswith("command line"))

    def testResendMemberWaitsForManagerEmail(self):
        """A member resend is refused, and its button hidden, until the kit manager email is sent."""
        (self.private / "fail").touch()
        ref = self.placeOrder(
            name="Wait Manager", email="wait.manager@example.invalid"
        )["reference"]
        (self.private / "fail").unlink()
        before = len(self.messages())
        command = [
            PHP,
            "-d",
            SINK,
            str(ROOT / "kit/retryNotifications.php"),
            "--resend-member",
        ]
        for args in ([ref], ["--confirm", ref]):
            run = subprocess.run(
                command + args,
                env=self.env,
                cwd=self.webroot,
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
                universal_newlines=True,
            )
            self.assertEqual(1, run.returncode, run.stderr + run.stdout)
            self.assertIn("not resent", run.stdout)
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertIn("Resend To Kit Manager", page)
        self.assertNotIn("Resend To Member", page)
        self.assertIn("can be resent once the kit manager email has been sent", page)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        self.assertEqual(
            302,
            self.request(
                "/admin/kitOrderResend.php",
                {"csrf": csrf, "ref": ref, "recipient": "member"},
                follow=False,
            )[0],
        )
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertIn("The kit manager email has not been sent yet.", page)
        self.assertEqual(before, len(self.messages()))
        self.assertNotEqual("sent", self.stored(ref)["memberMail"])

    def testResendMemberForClosedOrderAsksForNoPayment(self):
        """Complete and Cancelled orders are resent without the bank details or payment request."""
        for status, wording in [
            ("Cancelled", "Please do not make a payment for it."),
            ("Complete", "No payment or further action is needed."),
        ]:
            with self.subTest(status=status):
                ref = self.placeOrder(name=f"Closed {status}")["reference"]
                self.assertEqual(302, self.record(ref, status)[0])
                before = len(self.messages())
                run = subprocess.run(
                    [
                        PHP,
                        "-d",
                        SINK,
                        str(ROOT / "kit/retryNotifications.php"),
                        "--resend-member",
                        "-y",
                        ref,
                    ],
                    env=self.env,
                    cwd=self.webroot,
                    stdout=subprocess.PIPE,
                    stderr=subprocess.PIPE,
                    universal_newlines=True,
                )
                self.assertEqual(0, run.returncode, run.stderr + run.stdout)
                body = self.messages()[before:][0]["body"]
                self.assertIn(f"current status is {status}", body)
                self.assertIn(wording, body)
                for text in [
                    "Please pay by bank transfer",
                    "Sort Code:",
                    "payment reference",
                    "ready for collection or dispatched",
                    "do not need to pay again",
                ]:
                    self.assertNotIn(text, body)

    def testResendButtonsOnEmailsTab(self):
        """Signed-in administrators can resend either email from the order's Emails tab."""
        order = self.placeOrder(
            name="Button Resend", email="button.member@example.invalid"
        )
        ref = order["reference"]
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertIn("Resend To Kit Manager", page)
        self.assertIn("Resend To Member", page)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        before = len(self.messages())
        status, _, _ = self.request(
            "/admin/kitOrderResend.php",
            {"csrf": csrf, "ref": ref, "recipient": "member"},
            follow=False,
        )
        self.assertEqual(302, status)
        status, _, _ = self.request(
            "/admin/kitOrderResend.php",
            {"csrf": csrf, "ref": ref, "recipient": "manager"},
            follow=False,
        )
        self.assertEqual(302, status)
        sent = self.messages()[before:]
        self.assertEqual(
            ["button.member@example.invalid", "kit-manager@example.invalid"],
            [m["to"] for m in sent],
        )
        self.assertTrue(all(m["subject"].endswith("(resent)") for m in sent))
        self.assertIn("Please pay by bank transfer", sent[0]["body"])
        self.assertIn("Sort Code:", sent[0]["body"])
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertIn("Kit manager email resent to kit-manager@example.invalid.", page)
        self.assertEqual(2, page.count("Resent By"))
        for bad in [
            {"csrf": "wrong", "ref": ref, "recipient": "member"},
            {"csrf": csrf, "ref": ref, "recipient": "everyone"},
        ]:
            status, _, _ = self.request("/admin/kitOrderResend.php", bad, follow=False)
            self.assertEqual(400, status)
        self.assertEqual(before + 2, len(self.messages()))

    def testResendKeepsRebuiltOriginalsForOlderOrders(self):
        order = self.placeOrder()
        ref = order["reference"]
        for key in ["emails", "statusHistory"]:
            del order[key]
        (self.orders / f"{ref}.json").write_text(json.dumps(order))
        self.assertEqual(0, self.resend("--confirm", ref).returncode)
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertEqual(3, page.count('class="adminDetailPanel adminKitEmail"'))
        self.assertEqual(2, page.count(">Rebuilt</span>"))
        self.assertEqual(1, page.count(">Resent</span>"))
        self.assertIn("rebuilt from the order record", page)

    def testResendReportsFailuresAndBadUsage(self):
        ref = self.placeOrder()["reference"]
        (self.private / "fail").touch()
        failed = self.resend("--confirm", ref, "260101-NOBODY-01")
        (self.private / "fail").unlink()
        self.assertEqual(1, failed.returncode)
        self.assertIn("FAILED", failed.stdout)
        self.assertIn("260101-NOBODY-01: order not found", failed.stdout)
        last = self.stored(ref)["emails"][-1]
        self.assertEqual(("failed", True), (last["result"], last["resent"]))
        self.assertEqual("sent", self.stored(ref)["managerMail"])
        for args in [(), ("--open", ref), ("--bogus", ref), ("--dry-run", ref)]:
            with self.subTest(args=args):
                self.assertEqual(1, self.resend(*args).returncode)

    def testOrdersFromBeforeTrackingShowReconstructedEmails(self):
        order = self.placeOrder()
        ref = order["reference"]
        for key in ["emails", "statusHistory"]:
            del order[key]
        (self.orders / f"{ref}.json").write_text(json.dumps(order))
        _, page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=emails")
        self.assertIn("rebuilt from the order record", page)
        self.assertIn("To Kit Manager", page)
        self.assertIn("as the payment reference", page)
        _, status_page, _ = self.request(f"/admin/kitOrder.php?ref={ref}&tab=status")
        self.assertIn("Order received from the website.", status_page)
        self.record(ref, "Paid")
        self.assertEqual(
            ["Payment Pending", "Paid"],
            [h["status"] for h in self.stored(ref)["statusHistory"]],
        )

    def anonymise(self, *args, env=None):
        return subprocess.run(
            [PHP, str(ROOT / "scripts/anonymiseKitOrders.php"), *map(str, args)],
            env=env or self.env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )

    def testAnonymisedCopiesContainNoPersonalData(self):
        first = self.placeOrder(
            name="Jane Privateperson",
            email="jane.private@example.invalid",
            phone="07700 900555",
            notes="Ring my private mobile",
            accountHolder="Jane Accountholder",
            **{"lines[0][initials]": "JPP"},
        )
        second = self.placeOrder(
            name="Bob Secretname",
            email="bob.secret@example.invalid",
            fulfilment="delivery",
            address1="42 Hidden Road",
            address2="Flat 3",
            city="Secretville",
            postcode="S1 2XX",
            **{"lines[0][product]": "trainingTop", "lines[0][initials]": ""},
        )
        self.record(first["reference"], "Paid", note="Paid by Jane Accountholder")
        (self.private / "fail").touch()
        third = self.placeOrder(
            name="Carol Unsent", email="carol.unsent@example.invalid"
        )
        (self.private / "fail").unlink()
        target = self.private / "staging-orders"
        target.mkdir()

        refused = self.anonymise(self.orders, self.private)
        self.assertEqual(1, refused.returncode)
        self.assertIn("must contain staging, test or dev", refused.stderr)
        self.assertEqual(
            1,
            self.anonymise(
                self.orders, self.orders, env=dict(self.env, HWFC_ALLOW_TEST_DATA="1")
            ).returncode,
        )

        dry = self.anonymise(self.orders, target)
        self.assertEqual(0, dry.returncode, dry.stderr)
        self.assertIn("3 would be written", dry.stdout)
        self.assertEqual([], list(target.iterdir()))

        run = self.anonymise("--confirm", self.orders, target)
        self.assertEqual(0, run.returncode, run.stderr)
        self.assertIn("3 written, 0 skipped", run.stdout)
        copies = sorted(target.glob("*.json"))
        self.assertEqual(3, len(copies))
        everything = "".join(path.read_text() for path in copies) + "".join(
            p.name for p in copies
        )
        for secret in [
            "Privateperson",
            "PRIVATEP",
            "jane.private",
            "900555",
            "private mobile",
            "Accountholder",
            "JPP",
            "Secretname",
            "SECRETNA",
            "bob.secret",
            "Hidden Road",
            "Flat 3",
            "Secretville",
            "S1 2XX",
            "Unsent",
            "UNSENT",
            "carol.unsent",
            "REPLACE",
        ]:
            self.assertNotIn(secret, everything)
        for path in copies:
            self.assertEqual(0o600, path.stat().st_mode & 0o777)
            copy = json.loads(path.read_text())
            self.assertEqual(
                ("sent", "sent"), (copy["managerMail"], copy["memberMail"])
            )
            self.assertNotIn("emails", copy)
        stored_copies = [json.loads(path.read_text()) for path in copies]
        copied_first = next(c for c in stored_copies if c["status"] == "Paid")
        self.assertEqual(first["reference"][:7], copied_first["reference"][:7])
        self.assertEqual(first["reference"][-3:], copied_first["reference"][-3:])
        self.assertEqual(first["totalPence"], copied_first["totalPence"])
        self.assertEqual("XX", copied_first["lines"][0]["initials"])
        self.assertEqual(
            ["Payment Pending", "Paid"],
            [h["status"] for h in copied_first["statusHistory"]],
        )
        self.assertEqual(
            "Note removed in anonymised copy.", copied_first["statusHistory"][1]["note"]
        )
        copied_second = next(c for c in stored_copies if c["fulfilment"] == "delivery")
        self.assertEqual("1 Test Street", copied_second["address"]["address1"])
        self.assertEqual("", copied_second["lines"][0]["initials"])

        again = self.anonymise("-y", self.orders, target)
        self.assertIn("0 written, 3 skipped", again.stdout)

        for path in list(self.orders.glob("*.json")):
            path.unlink()
        for path in copies:
            (self.orders / path.name).write_text(path.read_text())
        _, page, _ = self.request(
            f'/admin/kitOrder.php?ref={copied_first["reference"]}&tab=emails'
        )
        self.assertIn("rebuilt from the order record", page)
        self.assertIn("@example.invalid", page)
        self.assertNotIn("jane.private", page)
        _, listing, _ = self.request("/admin/kitOrders.php?status=all")
        self.assertEqual(3, listing.count("Test Member "))
        proc = subprocess.run(
            [PHP, "-d", SINK, str(ROOT / "kit/retryNotifications.php"), "--confirm"],
            env=self.env,
            cwd=self.webroot,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertEqual(0, proc.returncode, proc.stdout + proc.stderr)
        self.assertEqual(5, len(self.messages()))

    def testUnknownOrderIsNotFound(self):
        self.assertEqual(
            404, self.request("/admin/kitOrder.php?ref=260101-NOBODY-01")[0]
        )
        self.assertEqual(
            404, self.request("/admin/kitOrder.php?ref=../config/kitConfig")[0]
        )


if __name__ == "__main__":
    unittest.main(verbosity=2)
