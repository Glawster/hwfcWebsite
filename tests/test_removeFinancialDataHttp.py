"""REQ-010: membership payment and session income tracking removed; membership dates and Lapsed kept.
Run: HWFC_TEST_PHP=php python3 tests/test_removeFinancialDataHttp.py

Each test starts from a member database laid out as before REQ-010 (payment columns,
membership_payments and session_takings tables, payment history entries), as on the live site.
"""

from contextlib import closing
from datetime import date, datetime, timedelta
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import re
import socket
import sqlite3
import stat
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
from httpTestCompat import londonToday, legacyMemberColumnRemove

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("HWFC_TEST_PHP", "php")
TODAY = londonToday()


def expiryCalculate(start):
    """Expiry for a start date: one year later less a day, as PHP's '+1 year -1 day'."""
    d = datetime.strptime(start, "%Y-%m-%d").date()
    nxt = (
        date(d.year + 1, 3, 1)
        if (d.month, d.day) == (2, 29)
        else d.replace(year=d.year + 1)
    )
    return (nxt - timedelta(days=1)).isoformat()


EXPIRED_START = (TODAY - timedelta(days=395)).isoformat()
PAST = expiryCalculate(EXPIRED_START)
CURRENT_START = (TODAY - timedelta(days=60)).isoformat()
FUTURE = expiryCalculate(CURRENT_START)
UUIDS = {
    "expired": "a" * 32,
    "current": "b" * 32,
    "noexpiry": "c" * 32,
    "pending": "d" * 32,
}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirectRefuse(self, *args, **kwargs):
        return None

    # urllib dispatches on this exact name, so it stays as an alias.
    redirect_request = redirectRefuse


class RemoveFinancialDataHttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory(prefix="hwfc-req010-")
        base = Path(cls.temp.name)
        cls.private = base / "private"
        cls.private.mkdir(mode=0o700)
        cls.dbPath = cls.private / "members.sqlite"
        webroot = base / "webroot"
        webroot.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in ("config", ".git"):
                (webroot / entry.name).symlink_to(entry)
        (webroot / "config").mkdir()
        (webroot / "config/.htaccess").write_text("Require all denied\n")
        config = json.loads((ROOT / "kit/config.example.json").read_text())
        config["storageDir"] = str(cls.private / "orders")
        (cls.private / "orders").mkdir(mode=0o700)
        (webroot / "config/kitConfig.json").write_text(json.dumps(config))
        cls.env = dict(
            os.environ,
            HWFC_MEMBER_DB=str(cls.dbPath),
            HWFC_ADMIN_DEV_MODE="1",
            HWFC_MAIL_MODE="log",
            HWFC_KIT_CONFIG=str(webroot / "config/kitConfig.json"),
        )
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        cls.url = f"http://127.0.0.1:{port}"
        cls.log = (cls.private / "server.log").open("w")
        cls.proc = subprocess.Popen(
            [
                PHP,
                "-d",
                f"session.save_path={cls.private}",
                "-S",
                f"127.0.0.1:{port}",
                "-t",
                str(webroot),
                str(ROOT / "router.php"),
            ],
            env=cls.env,
            stdout=cls.log,
            stderr=cls.log,
        )
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.url + "/privacy/")
                return
            except (OSError, urllib.error.URLError):
                if cls.proc.poll() is not None:
                    cls.log.flush()
                    raise RuntimeError((cls.private / "server.log").read_text())
                time.sleep(0.05)
        raise RuntimeError("PHP test server did not start")

    @classmethod
    def tearDownClass(cls):
        cls.proc.terminate()
        cls.proc.wait(timeout=10)
        cls.log.close()
        cls.temp.cleanup()

    def setUp(self):
        for path in self.private.glob("members*.sqlite*"):
            path.unlink()
        openDb = [
            PHP,
            "-r",
            f"require '{ROOT}/members/lib/memberDb.php'; hwfcMemberDb();",
        ]
        subprocess.run(openDb, env=self.env, check=True)
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            # The pre-REQ-010 layout, as found on the live site: no Member Since column, plus financial data.
            legacyMemberColumnRemove(db, "member_since_date")
            for column in [
                "payment_frequency TEXT NOT NULL DEFAULT 'Not Set'",
                "payment_status TEXT NOT NULL DEFAULT 'Not Recorded'",
                "last_payment_date TEXT",
                "paid_through_date TEXT",
                "next_payment_due_date TEXT",
            ]:
                db.execute(f"ALTER TABLE membership_applications ADD COLUMN {column}")
            db.execute(
                """CREATE TABLE membership_payments (id INTEGER PRIMARY KEY AUTOINCREMENT, application_uuid TEXT NOT NULL,
                membership_id TEXT NOT NULL, payment_date TEXT NOT NULL, amount_pence INTEGER NOT NULL, payment_type TEXT NOT NULL,
                paid_through_date TEXT, recorded_at TEXT NOT NULL)"""
            )
            db.execute(
                """CREATE TABLE session_takings (id INTEGER PRIMARY KEY AUTOINCREMENT, session_date TEXT NOT NULL,
                session_name TEXT NOT NULL, member_count INTEGER NOT NULL DEFAULT 0, visitor_count INTEGER NOT NULL DEFAULT 0,
                total_pence INTEGER NOT NULL, recorded_at TEXT NOT NULL)"""
            )
            members = [
                (
                    "expired",
                    "Ann",
                    "Expired",
                    "Active",
                    "HWFC-000001",
                    EXPIRED_START,
                    PAST,
                ),
                (
                    "current",
                    "Ben",
                    "Current",
                    "Active",
                    "HWFC-000002",
                    CURRENT_START,
                    FUTURE,
                ),
                ("noexpiry", "Cat", "Noexpiry", "Active", "HWFC-000003", None, None),
                ("pending", "Dan", "Pending", "Pending", None, None, None),
            ]
            for key, first, last, status, membership_id, start, expiry in members:
                db.execute(
                    """INSERT INTO membership_applications (application_uuid, membership_id, first_name, last_name, date_of_birth,
                    address, postcode, email, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone,
                    privacy_version, submitted_at, updated_at, status, membership_start_date, membership_expiry_date,
                    payment_frequency, payment_status, last_payment_date, paid_through_date, next_payment_due_date)
                    VALUES (?, ?, ?, ?, '1955-01-01', '1 Test Street', 'TE1 1ST', ?, '07700 900123', 'email', 'Contact', 'Friend',
                    '07700 900124', 'test', '2026-01-01T10:00:00+00:00', '2026-01-01T10:00:00+00:00', ?, ?, ?, 'Annual', 'Paid In Full',
                    '2026-01-02', '2026-12-31', '2027-01-01')""",
                    (
                        UUIDS[key],
                        membership_id,
                        first,
                        last,
                        f"{key}@example.test",
                        status,
                        start,
                        expiry,
                    ),
                )
            db.execute(
                "INSERT INTO membership_payments VALUES (NULL, ?, 'HWFC-000002', '2026-01-02', 6000, 'annual', '2026-12-31', 'now')",
                (UUIDS["current"],),
            )
            db.execute(
                "INSERT INTO session_takings VALUES (NULL, '2026-11-03', 'Tuesday', 12, 2, 3000, 'now')"
            )
            audit = [
                (
                    "current",
                    "membership_payment_recorded",
                    {
                        "membershipId": "HWFC-000002",
                        "paymentType": "annual",
                        "amountPence": 6000,
                        "paidThroughDate": "2026-12-31",
                        "actor": "old.admin",
                    },
                ),
                (
                    "current",
                    "membership_details_updated",
                    {
                        "membershipId": "HWFC-000002",
                        "paymentFrequency": "Annual",
                        "paymentStatus": "Paid In Full",
                        "actor": "old.admin",
                    },
                ),
                (
                    "current",
                    "member_import_updated",
                    {
                        "membershipId": "HWFC-000002",
                        "changedFields": [
                            "Home address",
                            "Payment plan",
                            "Paid through date",
                        ],
                        "actor": "old.admin",
                    },
                ),
                ("current", "admin_notes_updated", {"actor": "old.admin"}),
            ]
            for key, event, details in audit:
                db.execute(
                    "INSERT INTO membership_audit (application_uuid, event_type, event_at, details) VALUES (?, ?, ?, ?)",
                    (
                        UUIDS[key],
                        event,
                        "2026-11-01T10:00:00+00:00",
                        json.dumps(details),
                    ),
                )
        subprocess.run(
            openDb, env=self.env, check=True
        )  # upgrade: adds and fills Member Since
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar), NoRedirect
        )

    # helpers
    def open(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            response = self.opener.open(
                urllib.request.Request(self.url + path, data=body)
            )
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.read().decode(), response.headers

    def memberPage(self, key, tab="dates"):
        return self.open(f"/admin/member.php?id={UUIDS[key]}&tab={tab}")[1]

    def saveDates(self, key, start, status, since=None):
        page = self.memberPage(key)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        if since is None:  # keep what the form shows, as a browser would
            shown = re.search(r'name="memberSinceDate" value="([^"]*)"', page)
            since = shown[1] if shown else ""
        return self.open(
            "/admin/memberMembership.php",
            {
                "csrf": csrf,
                "id": UUIDS[key],
                "memberSinceDate": since,
                "membershipStartDate": start or "",
                "status": status,
            },
        )

    def row(self, key):
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            db.row_factory = sqlite3.Row
            return dict(
                db.execute(
                    "SELECT * FROM membership_applications WHERE application_uuid = ?",
                    (UUIDS[key],),
                ).fetchone()
            )

    def events(self, event, key=None):
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            sql = (
                "SELECT details FROM membership_audit WHERE event_type = ?"
                + (" AND application_uuid = ?" if key else "")
                + " ORDER BY id"
            )
            return [
                json.loads(d) if d else None
                for (d,) in db.execute(sql, (event, UUIDS[key]) if key else (event,))
            ]

    def remove(self, *args):
        return subprocess.run(
            [PHP, str(ROOT / "scripts/removeFinancialData.php"), *args],
            env=self.env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )

    def assertNoFinancialPages(self, history=True):
        """History still lists old payment entries until the removal command cleans them."""
        tabs = [
            "details",
            "dates",
            "notes",
            "dataProtection",
            "payments",
            "sessions",
        ] + (["history"] if history else [])
        for key in ["current", "noexpiry"]:
            for tab in tabs:
                with self.subTest(member=key, tab=tab):
                    status, page, _ = self.open(
                        f"/admin/member.php?id={UUIDS[key]}&tab={tab}"
                    )
                    self.assertEqual(200, status)
                    for text in [
                        "Payment Details",
                        "Payment Plan",
                        "Paid Through",
                        "Next Payment Due",
                        "Record Payment",
                        "Session Details",
                        "£",
                    ]:
                        self.assertNotIn(text, page)
        self.assertFalse((ROOT / "admin/sessionTakings.php").exists())
        self.assertFalse((ROOT / "admin/memberPayment.php").exists())
        self.assertEqual(404, self.open("/admin/sessionTakings.php")[0])
        self.assertEqual(404, self.open("/admin/memberPayment.php")[0])
        _, dashboard, _ = self.open("/admin/")
        self.assertNotIn("Session Takings", dashboard)
        kitWording = [
            "track kit orders through payment",
            "processing kit orders from payment",
        ]
        self.assertNotIn("payment", re.sub("|".join(kitWording), "", dashboard.lower()))
        _, members, _ = self.open("/admin/members.php")
        self.assertNotIn("record payments", members)

    # criteria 1, 4 and 7: no financial data shown, before the command runs
    def testAdminPagesShowNoFinancialDataBeforeRemoval(self):
        self.assertNoFinancialPages(history=False)
        page = self.memberPage("current")
        self.assertIn("Change Membership Dates Or Status", page)
        for label in [
            "Membership Status",
            "Member Since",
            "Membership Start",
            "Expiry Date",
        ]:
            self.assertIn(f"<dt>{label}</dt>", page)
        self.assertNotIn("Renewal Date", page)
        self.assertNotIn(
            'name="membershipExpiryDate"', page, "expiry is derived, not entered"
        )
        self.assertIn(
            f'name="memberSinceDate" value="{CURRENT_START}"',
            page,
            "existing start dates become Member Since",
        )

    # criterion 9
    def testMembersLapseAutomaticallyWhenExpiryPasses(self):
        self.open("/admin/members.php")
        self.assertEqual("Lapsed", self.row("expired")["status"])
        self.assertEqual(
            ("Active", "Active", "Pending"),
            (
                self.row("current")["status"],
                self.row("noexpiry")["status"],
                self.row("pending")["status"],
            ),
        )
        [event] = self.events("membership_lapsed", "expired")
        self.assertEqual(
            ("automatic (expiry date passed)", PAST),
            (event["actor"], event["expiryDate"]),
        )
        self.open("/admin/")
        self.assertEqual(1, len(self.events("membership_lapsed")))
        self.assertIn("Send Renewal Reminder", self.memberPage("expired"))
        _, reminder, _ = self.open(
            f'/admin/memberRenewalReminder.php?id={UUIDS["expired"]}'
        )
        pastText = datetime.strptime(PAST, "%Y-%m-%d").strftime("%-d %B %Y")
        self.assertIn(f"membership expired on {pastText}.", reminder)

    # criteria 10 and 11
    def testDatesAndStatusCanBeChangedByHand(self):
        self.open("/admin/")  # 'expired' lapses
        status, _, headers = self.saveDates("expired", EXPIRED_START, "Active")
        self.assertEqual(302, status)
        self.assertIn("expiry date today or later", self.memberPage("expired"))
        self.assertEqual("Lapsed", self.row("expired")["status"])

        renewal = TODAY.isoformat()
        self.saveDates("expired", renewal, "Lapsed")
        self.assertEqual(
            ("Active", renewal, expiryCalculate(renewal)),
            tuple(
                self.row("expired")[k]
                for k in ["status", "membership_start_date", "membership_expiry_date"]
            ),
        )
        self.assertIn("Active again", self.memberPage("expired"))
        self.assertEqual(
            "local-development-admin",
            self.events("membership_reactivated", "expired")[0]["actor"],
        )
        dates = self.events("membership_details_updated", "expired")[-1]
        self.assertEqual(
            (PAST, expiryCalculate(renewal)),
            (dates["fromExpiryDate"], dates["expiryDate"]),
        )
        self.assertNotIn("paymentFrequency", dates)

        self.saveDates("current", CURRENT_START, "Lapsed")
        self.assertEqual("Lapsed", self.row("current")["status"])
        self.assertEqual(
            ("Active", "Lapsed"),
            tuple(
                self.events("membership_lapsed", "current")[0][k]
                for k in ["fromStatus", "toStatus"]
            ),
        )
        self.saveDates("current", CURRENT_START, "Lapsed")
        self.assertEqual(
            "Lapsed",
            self.row("current")["status"],
            "an unchanged start date must not undo a manual Lapsed",
        )
        _, members, _ = self.open("/admin/members.php")
        self.assertRegex(
            members,
            r'(?s)Ben Current</a></td>(?:(?!<tr).)*?<span class="adminStatus">Lapsed</span>',
        )
        self.saveDates("current", CURRENT_START, "Active")
        self.assertEqual("Active", self.row("current")["status"])

        self.saveDates("noexpiry", "2026-03-01", "Active")
        self.assertEqual("2027-02-28", self.row("noexpiry")["membership_expiry_date"])
        self.assertEqual(
            200, self.open(f'/admin/member.php?id={UUIDS["pending"]}&tab=dates')[0]
        )
        self.assertNotIn(
            "Change Membership Dates Or Status", self.memberPage("pending")
        )

    # criterion 12
    def testMemberSinceIsSeparateAndStartAlwaysSetsExpiry(self):
        self.saveDates("current", CURRENT_START, "Active", since="2019-05-01")
        self.assertEqual(
            ("2019-05-01", CURRENT_START, FUTURE),
            tuple(
                self.row("current")[k]
                for k in [
                    "member_since_date",
                    "membership_start_date",
                    "membership_expiry_date",
                ]
            ),
        )
        self.assertRegex(
            self.memberPage("current"), r"<dt>Member Since</dt>\s*<dd>01 May 2019</dd>"
        )
        dates = self.events("membership_details_updated", "current")[-1]
        self.assertEqual(
            (CURRENT_START, "2019-05-01"),
            (dates["fromMemberSince"], dates["memberSince"]),
        )

        # Renewing: a new start date sets the expiry; Member Since stays.
        renewal = TODAY.isoformat()
        self.saveDates("current", renewal, "Active")
        self.assertEqual(
            ("2019-05-01", renewal, expiryCalculate(renewal)),
            tuple(
                self.row("current")[k]
                for k in [
                    "member_since_date",
                    "membership_start_date",
                    "membership_expiry_date",
                ]
            ),
        )
        # A posted expiry date is ignored.
        page = self.memberPage("current")
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        self.open(
            "/admin/memberMembership.php",
            {
                "csrf": csrf,
                "id": UUIDS["current"],
                "memberSinceDate": "2019-05-01",
                "membershipStartDate": renewal,
                "membershipExpiryDate": "2099-01-01",
                "status": "Active",
            },
        )
        self.assertEqual(
            expiryCalculate(renewal), self.row("current")["membership_expiry_date"]
        )

        self.saveDates(
            "current", renewal, "Active", since=(TODAY + timedelta(days=1)).isoformat()
        )
        self.assertIn(
            "Member Since cannot be after the membership start date",
            self.memberPage("current"),
        )
        self.assertEqual("2019-05-01", self.row("current")["member_since_date"])
        self.saveDates("noexpiry", "2026-03-01", "Active", since="")
        self.assertEqual(
            "2026-03-01",
            self.row("noexpiry")["member_since_date"],
            "blank Member Since defaults to the start date",
        )

    def addApplication(self, key, first, last, dob, email):
        UUIDS[key] = "eeeeeeeeee" + hashlib.md5(key.encode()).hexdigest()[:22]
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                """INSERT INTO membership_applications (application_uuid, first_name, last_name, date_of_birth, address, postcode,
                email, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone, privacy_version,
                submitted_at, updated_at, status, health_relevant, health_details)
                VALUES (?, ?, ?, ?, '9 New Road', 'NE9 9WW', ?, '07700 900999', 'phone', 'New Contact', 'Sister', '07700 900998',
                '2026-10-27', '2026-12-01T10:00:00+00:00', '2026-12-01T10:00:00+00:00', 'Pending', 1, 'Rejoiner health note')""",
                (UUIDS[key], first, last, dob, email),
            )
            db.execute(
                "INSERT INTO membership_audit (application_uuid, event_type, event_at, details) VALUES (?, 'application_submitted', '2026-12-01T10:00:00+00:00', '{}')",
                (UUIDS[key],),
            )

    # criteria 13 and 14
    def testReturningMemberRejoinsExistingRecord(self):
        self.open("/admin/")  # Ann lapses
        self.saveDates("expired", EXPIRED_START, "Lapsed", since="2018-04-01")
        self.addApplication(
            "again", " ann ", "EXPIRED", "1955-01-01", "ann.new@example.test"
        )
        self.addApplication(
            "placeholder", "Cat", "Noexpiry", "1970-01-01", "someone.else@example.test"
        )

        page = self.memberPage("again", "details")
        self.assertIn("Possible Returning Member", page)
        self.assertIn("Rejoin As HWFC-000001", page)
        self.assertIn("matched by name and date of birth", page)
        self.assertNotIn(
            "Possible Returning Member",
            self.memberPage("placeholder", "details"),
            "a placeholder date of birth is not a match",
        )
        self.assertNotIn(
            "Possible Returning Member", self.memberPage("pending", "details")
        )

        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        status, _, _ = self.open(
            "/admin/memberRejoin.php",
            {
                "csrf": csrf,
                "id": UUIDS["again"],
                "member": UUIDS["current"],
                "membershipStartDate": TODAY.isoformat(),
            },
        )
        self.assertIn("no longer matches", self.memberPage("again", "details"))
        self.assertEqual("Pending", self.row("again")["status"])

        rejoin = TODAY.isoformat()
        status, _, headers = self.open(
            "/admin/memberRejoin.php",
            {
                "csrf": csrf,
                "id": UUIDS["again"],
                "member": UUIDS["expired"],
                "membershipStartDate": rejoin,
            },
        )
        self.assertEqual(
            (302, f'/admin/memberAcceptanceEmail.php?id={UUIDS["expired"]}'),
            (status, headers["Location"]),
        )
        _, emailPage, _ = self.open(headers["Location"])
        self.assertIn("Rejoined as HWFC-000001", emailPage)
        self.assertIn("Please pay by bank transfer", emailPage)

        member = self.row("expired")
        self.assertEqual(
            ("HWFC-000001", "Active", "2018-04-01", rejoin, expiryCalculate(rejoin)),
            tuple(
                member[k]
                for k in [
                    "membership_id",
                    "status",
                    "member_since_date",
                    "membership_start_date",
                    "membership_expiry_date",
                ]
            ),
        )
        self.assertEqual(
            (
                " ann ",
                "EXPIRED",
                "9 New Road",
                "ann.new@example.test",
                "Rejoiner health note",
            ),
            tuple(
                member[k]
                for k in [
                    "first_name",
                    "last_name",
                    "address",
                    "email",
                    "health_details",
                ]
            ),
        )
        rejoinDisplay = datetime.strptime(rejoin, "%Y-%m-%d").strftime("%d/%m/%Y")
        self.assertIn(
            f"Rejoined {rejoinDisplay} from application EEEEEEEEEE",
            member["admin_notes"],
        )
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            self.assertEqual(
                0,
                db.execute(
                    "SELECT COUNT(*) FROM membership_applications WHERE application_uuid = ?",
                    (UUIDS["again"],),
                ).fetchone()[0],
            )
            self.assertEqual(
                0,
                db.execute(
                    "SELECT COUNT(*) FROM membership_audit WHERE application_uuid = ?",
                    (UUIDS["again"],),
                ).fetchone()[0],
            )
        self.assertEqual(
            1,
            len(self.events("application_submitted", "expired")),
            "the application history moves to the member",
        )
        [event] = self.events("member_rejoined", "expired")
        self.assertEqual(
            ("Lapsed", "Active", "local-development-admin", "EEEEEEEEEE"),
            (
                event["fromStatus"],
                event["toStatus"],
                event["actor"],
                event["applicationReference"][:10],
            ),
        )
        self.assertIn("Home address", event["changedFields"])
        self.assertNotIn("9 New Road", json.dumps(event))
        _, members, _ = self.open("/admin/members.php")
        # Count the displayed Membership ID cells; the cell's sort value repeats the ID.
        self.assertEqual(
            1, members.count(">HWFC-000001</td>"), "one record for the person"
        )

    def testEmailMatchAlsoOffersRejoin(self):
        self.addApplication(
            "byemail", "Benjamin", "Different", "1960-06-06", "CURRENT@example.test"
        )
        page = self.memberPage("byemail", "details")
        self.assertIn("Rejoin As HWFC-000002", page)
        self.assertIn("matched by email address", page)

    # criterion 2
    def acceptWithDates(self, since, start):
        page = self.memberPage("pending", "details")
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        return self.open(
            "/admin/applicationStatus.php",
            {
                "csrf": csrf,
                "id": UUIDS["pending"],
                "action": "accept",
                "memberSinceDate": since,
                "membershipStartDate": start,
                "membershipExpiryDate": "2099-12-31",
            },
        )

    def testAcceptanceSavesDatesAndDerivedExpiry(self):
        page = self.memberPage("pending", "details")
        for field in ("memberSinceDate", "membershipStartDate"):
            self.assertIn(f'name="{field}" value="{TODAY.isoformat()}"', page)
        since = (TODAY - timedelta(days=730)).isoformat()
        status, _, headers = self.acceptWithDates(since, CURRENT_START)
        self.assertEqual(302, status)
        self.assertIn("/admin/memberAcceptanceEmail.php", headers["Location"])
        row = self.row("pending")
        self.assertEqual("Active", row["status"])
        self.assertEqual(since, row["member_since_date"])
        self.assertEqual(CURRENT_START, row["membership_start_date"])
        self.assertEqual(FUTURE, row["membership_expiry_date"])
        self.assertTrue(row["membership_id"])
        [event] = self.events("application_accepted", "pending")
        self.assertEqual(since, event["memberSince"])
        self.assertEqual(FUTURE, event["expiryDate"])

    def testDeclarationAcceptanceKeepsUnknownDates(self):
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "INSERT INTO membership_audit (application_uuid, event_type, event_at, details) VALUES (?, ?, ?, ?)",
                (UUIDS["pending"], "conduct_pending_member_created", "now", "{}"),
            )
        page = self.memberPage("pending", "details")
        for field in ("memberSinceDate", "membershipStartDate"):
            self.assertIn(f'name="{field}" value=""', page)
        status, _, headers = self.acceptWithDates("", "")
        self.assertEqual(302, status)
        self.assertNotIn("memberAcceptanceEmail.php", headers["Location"])
        row = self.row("pending")
        self.assertEqual("Active", row["status"])
        for column in (
            "member_since_date",
            "membership_start_date",
            "membership_expiry_date",
        ):
            self.assertIsNone(row[column])

    def testImportedAcceptancePreservesDates(self):
        since = (TODAY - timedelta(days=730)).isoformat()
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET member_since_date = ?, membership_start_date = ?, membership_expiry_date = ? WHERE application_uuid = ?",
                (since, CURRENT_START, FUTURE, UUIDS["pending"]),
            )
            db.execute(
                "INSERT INTO membership_audit (application_uuid, event_type, event_at, details) VALUES (?, ?, ?, ?)",
                (UUIDS["pending"], "member_imported", "now", "{}"),
            )
        page = self.memberPage("pending", "details")
        self.assertIn(f'name="memberSinceDate" value="{since}"', page)
        self.assertIn(f'name="membershipStartDate" value="{CURRENT_START}"', page)
        _, _, headers = self.acceptWithDates(since, CURRENT_START)
        self.assertNotIn("memberAcceptanceEmail.php", headers["Location"])
        self.assertEqual(FUTURE, self.row("pending")["membership_expiry_date"])

    def testAcceptanceRejectsInvalidDates(self):
        for since, start in (
            ("2026-02-30", CURRENT_START),
            (TODAY.isoformat(), CURRENT_START),
            ((TODAY + timedelta(days=1)).isoformat(), ""),
        ):
            with self.subTest(since=since, start=start):
                self.acceptWithDates(since, start)
                self.assertEqual("Pending", self.row("pending")["status"])
                self.assertIsNone(self.row("pending")["membership_id"])
        self.assertFalse(self.events("application_accepted", "pending"))

    def testAcceptanceWithExpiredMembershipIsLapsed(self):
        self.acceptWithDates("", EXPIRED_START)
        row = self.row("pending")
        self.assertEqual("Lapsed", row["status"])
        self.assertEqual(EXPIRED_START, row["member_since_date"])
        self.assertEqual(PAST, row["membership_expiry_date"])

    def testAcceptanceEmailKeepsBankDetailsWithoutPaymentTracking(self):
        page = self.memberPage("pending", "details")
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        self.open(
            "/admin/applicationStatus.php",
            {"csrf": csrf, "id": UUIDS["pending"], "action": "accept"},
        )
        self.assertEqual("Active", self.row("pending")["status"])
        status, _, headers = self.saveDates("pending", TODAY.isoformat(), "Active")
        self.assertEqual(
            (302, f'/admin/memberAcceptanceEmail.php?id={UUIDS["pending"]}'),
            (status, headers["Location"]),
        )
        _, email, _ = self.open(headers["Location"])
        for text in [
            "Your application to join Hillsborough Walking Football Club is complete.",
            "Membership ID: HWFC-",
            "Membership period: " + TODAY.strftime("%-d %B %Y") + " to ",
            "HWFC Membership Complete",
            "Membership costs £60 per year",
            "Please pay by bank transfer",
            "Account name:",
            "Sort code:",
            "Account number:",
            "Payment reference: HWFC-",
        ]:
            self.assertIn(text, email)
        for text in ["Payment plan", "Payment Plan", "payment status will be updated"]:
            self.assertNotIn(text, email)
        status, _, headers = self.saveDates("pending", TODAY.isoformat(), "Active")
        self.assertTrue(
            headers["Location"].endswith("tab=dates"),
            "only the first completion goes to the acceptance email",
        )

    # criterion 6 (and 7 after the command)
    def testRemovalCommandBacksUpThenRemovesFinancialData(self):
        for oldFlag in ["--yes", "--dry-run"]:
            self.assertEqual(1, self.remove(oldFlag).returncode)

        dry = self.remove()
        self.assertEqual(0, dry.returncode, dry.stderr)
        for text in [
            "membership_payments (1 row)",
            "session_takings (1 row)",
            "payment_frequency",
            "(4 members with values)",
            '1 "membership payment recorded"',
            "payment fields in 2 other history entries",
            "Dry run: nothing was changed",
        ]:
            self.assertIn(text, dry.stdout)
        self.assertEqual(1, len(self.events("membership_payment_recorded")))
        self.assertFalse(
            list(self.private.glob("membersBackupBeforeFinancialRemoval-*"))
        )

        run = self.remove("--confirm")
        self.assertEqual(0, run.returncode, run.stderr + run.stdout)
        [backup] = self.private.glob("membersBackupBeforeFinancialRemoval-*.sqlite")
        self.assertIn(f"Backup written: {backup}", run.stdout)
        self.assertEqual(0o600, stat.S_IMODE(backup.stat().st_mode))
        with closing(sqlite3.connect(str(backup))) as db:
            self.assertEqual(
                1, db.execute("SELECT COUNT(*) FROM membership_payments").fetchone()[0]
            )

        with closing(sqlite3.connect(str(self.dbPath))) as db:
            tables = {
                r[0]
                for r in db.execute(
                    "SELECT name FROM sqlite_master WHERE type = 'table'"
                )
            }
            columns = {
                r[1] for r in db.execute("PRAGMA table_info(membership_applications)")
            }
            details = " ".join(
                r[0] or "" for r in db.execute("SELECT details FROM membership_audit")
            )
        self.assertFalse({"membership_payments", "session_takings"} & tables)
        financialColumns = {
            "payment_frequency",
            "payment_status",
            "last_payment_date",
            "paid_through_date",
            "next_payment_due_date",
        }
        # PHP and Python may link different SQLite versions. Assert the actual
        # production branch based on the PHP runtime, not Python's SQLite.
        phpVersion = subprocess.check_output(
            [
                PHP,
                "-r",
                'echo (new PDO("sqlite::memory:"))->query("SELECT sqlite_version()")->fetchColumn();',
            ],
            universal_newlines=True,
        ).strip()
        canDrop = tuple(map(int, phpVersion.split("."))) >= (3, 35, 0)
        if canDrop:
            self.assertFalse(financialColumns & columns)
        else:
            self.assertTrue(financialColumns <= columns)
            with closing(sqlite3.connect(str(self.dbPath))) as db:
                rows = db.execute(
                    "SELECT payment_frequency, payment_status, last_payment_date, "
                    "paid_through_date, next_payment_due_date FROM membership_applications"
                ).fetchall()
            self.assertTrue(rows)
            self.assertTrue(
                all(
                    row == ("Not Set", "Not Recorded", None, None, None) for row in rows
                )
            )
        self.assertTrue(
            {"membership_start_date", "membership_expiry_date", "status"} <= columns
        )
        self.assertEqual([], self.events("membership_payment_recorded"))
        for text in [
            "paymentFrequency",
            "Paid In Full",
            "amountPence",
            "Payment plan",
            "Paid through date",
        ]:
            self.assertNotIn(text, details)
        self.assertEqual(
            ["Home address"], self.events("member_import_updated")[0]["changedFields"]
        )
        self.assertEqual({"actor": "old.admin"}, self.events("admin_notes_updated")[0])
        [removed] = self.events("financial_data_removed")
        expectedColumns = (
            "dropped"
            if canDrop
            else "emptied (SQLite " + phpVersion + " cannot drop columns)"
        )
        self.assertEqual(
            (
                {"membership_payments": 1, "session_takings": 1},
                1,
                2,
                expectedColumns,
                backup.name,
            ),
            (
                removed["tablesRemoved"],
                removed["paymentEntriesDeleted"],
                removed["historyEntriesCleaned"],
                removed["columns"],
                removed["backup"],
            ),
        )
        self.assertTrue(removed["actor"].startswith("command line ("))
        self.assertEqual(
            (FUTURE, "Active"),
            (
                self.row("current")["membership_expiry_date"],
                self.row("current")["status"],
            ),
        )

        again = self.remove("-y")
        self.assertEqual(0, again.returncode)
        self.assertIn("Nothing to remove", again.stdout)
        self.assertEqual(
            1, len(list(self.private.glob("membersBackupBeforeFinancialRemoval-*")))
        )

        self.assertNoFinancialPages()
        self.saveDates("current", CURRENT_START, "Lapsed")
        self.assertEqual("Lapsed", self.row("current")["status"])
        _, audit, _ = self.open("/admin/adminAudit.php?tab=members")
        self.assertIn("Financial data removed", audit)


if __name__ == "__main__":
    unittest.main(verbosity=2)
