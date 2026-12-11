"""REQ-003 administrator sign-in through the real PHP pages, without the development bypass.
Run: HWFC_TEST_PHP=php python3 tests/test_adminAuthHttp.py
"""

from contextlib import closing
import http.cookiejar
import os
from pathlib import Path
import re
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("HWFC_TEST_PHP", "php")
PASSWORD = "correct horse battery staple"
UUID = "a" * 32
TEMP = r"(?:[A-HJ-NP-Za-km-z2-9]{4}-){2}[A-HJ-NP-Za-km-z2-9]{4}"
PUBLIC_ADMIN_PAGES = {"login.php", "logout.php"}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirectRefuse(self, *args, **kwargs):
        return None

    # urllib dispatches on this exact name, so it stays as an alias.
    redirect_request = redirectRefuse


class Browser:
    def __init__(self, url):
        self.url = url
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar), NoRedirect
        )

    def open(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            response = self.opener.open(
                urllib.request.Request(self.url + path, data=body)
            )
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.read().decode(), response.headers

    def csrf(self, path="/admin/login.php"):
        _, page, _ = self.open(path)
        return re.search(r'name="csrf" value="([^"]+)"', page)[1]

    def login(self, username="club.admin", password=PASSWORD, next_path=None):
        data = {"csrf": self.csrf(), "username": username, "password": password}
        if next_path is not None:
            data["next"] = next_path
        return self.open("/admin/login.php", data)

    def sessionId(self):
        return next((c.value for c in self.jar if c.name == "hwfc_admin"), None)


class AdminAuthHttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory(prefix="hwfc-admin-auth-")
        cls.private = Path(cls.temp.name)
        cls.db_path = cls.private / "members.sqlite"
        cls.mail_log = cls.private / "mail.log"
        cls.env = dict(
            os.environ,
            HWFC_MEMBER_DB=str(cls.db_path),
            HWFC_MAIL_MODE="log",
            HWFC_MAIL_LOG=str(cls.mail_log),
            HWFC_SITE_URL="https://admin-test.example.org",
        )
        cls.env.pop("HWFC_ADMIN_DEV_MODE", None)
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
                str(ROOT),
            ],
            env=cls.env,
            stdout=cls.log,
            stderr=cls.log,
        )
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.url + "/admin/login.php")
                break
            except (OSError, urllib.error.URLError):
                if cls.proc.poll() is not None:
                    cls.log.flush()
                    raise RuntimeError((cls.private / "server.log").read_text())
                time.sleep(0.05)
        else:
            raise RuntimeError("PHP test server did not start")
        created = cls.adminCli("club.admin", password=PASSWORD)
        assert created.returncode == 0, created.stderr
        with closing(sqlite3.connect(str(cls.db_path))) as db, db:
            db.execute(
                """INSERT INTO membership_applications (application_uuid, first_name, last_name, date_of_birth, address, postcode, email, phone,
                preferred_contact, emergency_name, emergency_relationship, emergency_phone, privacy_version, submitted_at, updated_at)
                VALUES (?, 'Test', 'Member', '1955-01-01', '1 Test Street', 'TE1 1ST', 'member@example.invalid', '07700 900123', 'email',
                'Contact', 'Friend', '07700 900124', 'test', '2026-12-01T10:00:00+00:00', '2026-12-01T10:00:00+00:00')""",
                (UUID,),
            )

    @classmethod
    def tearDownClass(cls):
        cls.proc.terminate()
        cls.proc.wait(timeout=10)
        cls.log.close()
        cls.temp.cleanup()

    @classmethod
    def adminCli(cls, *args, password=None, confirm=True):
        return subprocess.run(
            [
                PHP,
                str(ROOT / "scripts/createAdmin.php"),
                *(["--confirm"] if confirm else []),
                *args,
            ],
            env=cls.env,
            input=(password + "\n") if password is not None else "",
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )

    def setUp(self):
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            db.execute("DELETE FROM admin_login_log")
            db.execute("UPDATE admins SET active = 1 WHERE username = 'club.admin'")

    def events(self, event):
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            return [
                row[0]
                for row in db.execute(
                    "SELECT username FROM admin_login_log WHERE event_type = ?",
                    (event,),
                )
            ]

    def adminPages(self):
        return sorted(
            p.name
            for p in (ROOT / "admin").glob("*.php")
            if p.name not in PUBLIC_ADMIN_PAGES
        )

    def testEveryAdminPageRequiresSignIn(self):
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            notes_before = db.execute(
                "SELECT admin_notes FROM membership_applications"
            ).fetchone()[0]
        browser = Browser(self.url)
        pages = self.adminPages()
        self.assertIn("kitOrders.php", pages)
        self.assertIn("memberNotes.php", pages)
        for page in pages:
            with self.subTest(page=page):
                status, body, headers = browser.open(f"/admin/{page}?id={UUID}")
                self.assertEqual(302, status, body[:200])
                self.assertEqual(
                    "/admin/login.php?next="
                    + urllib.parse.quote(f"/admin/{page}?id={UUID}", safe=""),
                    headers["Location"],
                )
                status, body, _ = browser.open(
                    f"/admin/{page}",
                    {"id": UUID, "adminNotes": "Changed without signing in"},
                )
                self.assertEqual(403, status)
                self.assertIn("Administrator login required", body)
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            self.assertEqual(
                notes_before,
                db.execute(
                    "SELECT admin_notes FROM membership_applications"
                ).fetchone()[0],
            )

    def testSignInOpensAdminAndRecordsUserAsActor(self):
        browser = Browser(self.url)
        before = browser.csrf() and browser.sessionId()
        status, _, headers = browser.login(
            next_path=f"/admin/member.php?id={UUID}&tab=notes"
        )
        self.assertEqual(302, status)
        self.assertEqual(f"/admin/member.php?id={UUID}&tab=notes", headers["Location"])
        self.assertNotEqual(before, browser.sessionId())
        cookie = next(c for c in browser.jar if c.name == "hwfc_admin")
        self.assertEqual("/admin/", cookie.path)
        self.assertTrue(cookie.has_nonstandard_attr("HttpOnly"))
        status, page, _ = browser.open("/admin/")
        self.assertEqual(200, status)
        self.assertIn("Signed in as club.admin", page)
        self.assertIn("Club Administration", page)
        csrf = browser.csrf(f"/admin/member.php?id={UUID}&tab=notes")
        self.assertEqual(
            302,
            browser.open(
                "/admin/memberNotes.php",
                {"csrf": csrf, "id": UUID, "adminNotes": "Signed-in note"},
            )[0],
        )
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            details = db.execute(
                "SELECT details FROM membership_audit WHERE event_type = 'admin_notes_updated'"
            ).fetchone()[0]
        self.assertIn('"actor":"club.admin"', details)
        self.assertEqual(["club.admin"], self.events("login_success"))

    def testFailedSignInIsGenericAndDoesNotSignIn(self):
        for username, password in [
            ("club.admin", "wrong password here"),
            ("nobody.here", PASSWORD),
            ("club.admin", ""),
        ]:
            with self.subTest(username=username):
                browser = Browser(self.url)
                status, page, _ = browser.login(username, password)
                self.assertEqual(401, status)
                self.assertIn("Invalid username or password.", page)
                self.assertEqual(302, browser.open("/admin/")[0])
        self.assertEqual(
            ["club.admin", "nobody.here", "club.admin"], self.events("login_failed")
        )

    def testSignInNeedsTheFormTokenAndWaitsAfterAFailure(self):
        browser = Browser(self.url)
        browser.csrf()
        status, page, _ = browser.open(
            "/admin/login.php",
            {"csrf": "bad", "username": "club.admin", "password": PASSWORD},
        )
        self.assertIn("sign-in form expired", page)
        self.assertEqual(302, browser.open("/admin/")[0])
        browser.login("club.admin", "wrong password here")
        status, page, _ = browser.login()
        self.assertIn("Please wait a few seconds", page)
        time.sleep(3.1)
        self.assertEqual(302, browser.login()[0])
        self.assertEqual(200, browser.open("/admin/")[0])

    def testRepeatedFailuresLockTheUsername(self):
        for _ in range(5):
            Browser(self.url).login("club.admin", "wrong password here")
        status, page, _ = Browser(self.url).login()
        self.assertEqual(401, status)
        self.assertIn("Invalid username or password.", page)
        self.assertEqual(["club.admin"], self.events("login_blocked"))

    def testOnlyAdminPathsAreUsedAfterSignIn(self):
        for next_path in [
            "https://evil.example/",
            "//evil.example/admin/",
            "/kit/",
            "/admin/login.php",
            "/admin/\\\\evil.example",
        ]:
            with self.subTest(next_path=next_path):
                status, _, headers = Browser(self.url).login(next_path=next_path)
                self.assertEqual(302, status)
                self.assertEqual("/admin/", headers["Location"])

    def testSignOutEndsTheSession(self):
        browser = Browser(self.url)
        browser.login()
        self.assertEqual(405, browser.open("/admin/logout.php")[0])
        self.assertEqual(400, browser.open("/admin/logout.php", {"csrf": "bad"})[0])
        self.assertEqual(200, browser.open("/admin/")[0])
        csrf = browser.csrf("/admin/")
        status, _, headers = browser.open("/admin/logout.php", {"csrf": csrf})
        self.assertEqual(302, status)
        self.assertEqual("/admin/login.php", headers["Location"])
        self.assertIn("You have signed out.", browser.open("/admin/login.php")[1])
        self.assertEqual(302, browser.open("/admin/")[0])
        self.assertEqual(["club.admin"], self.events("logout"))

    def testIdleSessionRequiresSignInAgain(self):
        browser = Browser(self.url)
        browser.login()
        session_file = self.private / f"sess_{browser.sessionId()}"
        text = session_file.read_text()
        session_file.write_text(
            re.sub(r"last_seen\|i:\d+", f"last_seen|i:{int(time.time()) - 1801}", text)
        )
        status, _, headers = browser.open("/admin/")
        self.assertEqual(302, status)
        self.assertIn("/admin/login.php", headers["Location"])
        self.assertIn(
            "signed out after 30 minutes", browser.open("/admin/login.php")[1]
        )

    def testDisabledAccountIsSignedOutAndCannotSignIn(self):
        browser = Browser(self.url)
        browser.login()
        self.assertEqual(200, browser.open("/admin/")[0])
        result = self.adminCli("--disable", "club.admin")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(302, browser.open("/admin/")[0])
        status, page, _ = Browser(self.url).login()
        self.assertEqual(401, status)
        self.assertIn("Invalid username or password.", page)
        self.assertEqual(0, self.adminCli("--enable", "club.admin").returncode)
        self.assertEqual(302, Browser(self.url).login()[0])

    def testDashboardLinksToMembersPageInsteadOfListingMembers(self):
        browser = Browser(self.url)
        browser.login()
        _, dashboard, _ = browser.open("/admin/")
        self.assertIn("/admin/members.php", dashboard)
        self.assertIn("/admin/adminAudit.php", dashboard)
        self.assertNotIn("member@example.invalid", dashboard)
        self.assertNotIn("/admin/admins.php", dashboard)
        self.assertRegex(dashboard, r"\d+ member records? · \d+ pending")
        status, members, _ = browser.open("/admin/members.php")
        self.assertEqual(200, status)
        self.assertIn("member@example.invalid", members)
        self.assertIn(f"/admin/member.php?id={UUID}", members)
        self.assertIn(
            'href="/admin/members.php">← Back To Members',
            browser.open(f"/admin/member.php?id={UUID}")[1],
        )

    def testAuditShowsAccountsSignInsAndMemberChanges(self):
        self.assertEqual(
            401, Browser(self.url).login("club.admin", "wrong password here")[0]
        )
        browser = Browser(self.url)
        browser.login()
        csrf = browser.csrf(f"/admin/member.php?id={UUID}&tab=notes")
        browser.open(
            "/admin/memberNotes.php",
            {"csrf": csrf, "id": UUID, "adminNotes": "Audit check " + str(time.time())},
        )
        _, accounts, _ = browser.open("/admin/adminAudit.php")
        self.assertIn("club.admin", accounts)
        self.assertIn(
            "php scripts/createAdmin.php --confirm --disable firstname.lastname",
            accounts,
        )
        self.assertNotIn('<form method="post"', accounts.split("<main")[1])
        _, signins, _ = browser.open("/admin/adminAudit.php?tab=signins&who=club.admin")
        self.assertIn("Signed in", signins)
        self.assertIn("Sign-in failed", signins)
        _, other, _ = browser.open("/admin/adminAudit.php?tab=signins&who=nobody.here")
        self.assertIn("No records for this administrator yet.", other)
        _, changes, _ = browser.open("/admin/adminAudit.php?tab=members&who=club.admin")
        self.assertIn("Admin notes updated", changes)
        self.assertIn(f"/admin/member.php?id={UUID}&amp;tab=history", changes)
        self.assertIn("Test Member", changes)
        self.assertEqual(
            0,
            self.adminCli(
                "audit.admin", password="an audited long password"
            ).returncode,
        )
        _, script_events, _ = browser.open(
            "/admin/adminAudit.php?tab=signins&who=audit.admin"
        )
        self.assertIn("Server command line", script_events)
        self.assertIn("Account created", script_events)
        _, bad_tab, _ = browser.open("/admin/adminAudit.php?tab=<script>")
        self.assertNotIn("<script>", bad_tab.split("<main")[1].split("</main>")[0])

    def testGeneratedPasswordsAreShownOnceAndWork(self):
        pattern = r"Temporary password for gen\.admin: (" + TEMP + r")\n"
        created = self.adminCli("--generate", "gen.admin")
        self.assertEqual(0, created.returncode, created.stderr)
        first = re.search(pattern, created.stdout)[1]
        self.assertEqual(302, Browser(self.url).login("gen.admin", first)[0])
        reset = self.adminCli("--generate", "--reset", "gen.admin")
        self.assertEqual(0, reset.returncode, reset.stderr)
        second = re.search(pattern, reset.stdout)[1]
        self.assertNotEqual(first, second)
        self.assertEqual(401, Browser(self.url).login("gen.admin", first)[0])
        self.assertEqual(302, Browser(self.url).login("gen.admin", second)[0])
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            stored = " ".join(
                str(v) for row in db.execute("SELECT * FROM admins") for v in row
            )
            stored += " ".join(
                str(v)
                for row in db.execute("SELECT * FROM admin_login_log")
                for v in row
            )
        self.assertNotIn(second, stored)
        self.assertEqual(
            1, self.adminCli("--disable", "--generate", "gen.admin").returncode
        )
        self.assertEqual(
            1,
            self.adminCli(
                "--disable", "--email", "x@example.invalid", "gen.admin"
            ).returncode,
        )
        self.assertEqual(
            1, self.adminCli("--reset", "--enable", "gen.admin").returncode
        )

    def emails(self, to):
        """Logged admin emails to an address, oldest first, as (subject, body)."""
        text = self.mail_log.read_text() if self.mail_log.exists() else ""
        found = []
        for entry in re.split(r"^--- [^\n]+ ---\n", text, flags=re.M)[1:]:
            head, _, body = entry.partition("\n\n")
            if f"To: {to}\n" in head + "\n":
                found.append((re.search(r"^Subject: (.*)$", head, re.M)[1], body))
        return found

    def temporaryPassword(self, to):
        return re.search(
            r"Temporary password: (" + TEMP + r")\n", self.emails(to)[-1][1]
        )[1]

    def changePassword(self, browser, current, new, repeat=None):
        return browser.open(
            "/admin/password.php",
            {
                "csrf": browser.csrf("/admin/password.php"),
                "current": current,
                "password": new,
                "repeat": new if repeat is None else repeat,
            },
        )

    def account(self, username):
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            db.row_factory = sqlite3.Row
            return dict(
                db.execute(
                    "SELECT * FROM admins WHERE username = ?", (username,)
                ).fetchone()
            )

    def testNewAdminIsEmailedATemporaryPassword(self):
        created = self.adminCli("--email", "new.admin@example.invalid", "new.admin")
        self.assertEqual(0, created.returncode, created.stderr)
        self.assertIn(
            "Temporary password emailed to new.admin@example.invalid", created.stdout
        )
        [(subject, body)] = self.emails("new.admin@example.invalid")
        self.assertEqual("HWFC website: your administrator account", subject)
        self.assertIn(
            "Sign in at: https://admin-test.example.org/admin/login.php", body
        )
        self.assertIn("Username: new.admin", body)
        password = self.temporaryPassword("new.admin@example.invalid")
        self.assertNotIn(password, created.stdout + created.stderr)
        account = self.account("new.admin")
        self.assertEqual(
            ("new.admin@example.invalid", 1),
            (account["email"], account["must_change_password"]),
        )
        self.assertNotIn(password, " ".join(str(v) for v in account.values()))
        listing = self.adminCli("--list").stdout
        self.assertRegex(
            listing, r"new\.admin\s+new\.admin@example\.invalid\s+temporary"
        )
        self.assertEqual(
            1, self.adminCli("--email", "not-an-email", "other.admin").returncode
        )
        self.assertNotIn("firstname.lastname", created.stderr)
        odd = self.adminCli("--generate", "Odd_Name")
        self.assertEqual(0, odd.returncode, odd.stderr)
        self.assertIn("club usernames are firstname.lastname", odd.stderr)
        self.assertEqual(
            1, self.adminCli("--email", "again@example.invalid", "new.admin").returncode
        )

    def testTemporaryPasswordMustBeChangedBeforeUsingAdmin(self):
        self.assertEqual(
            0,
            self.adminCli("--email", "first@example.invalid", "first.login").returncode,
        )
        temporary = self.temporaryPassword("first@example.invalid")
        browser = Browser(self.url)
        self.assertEqual(
            302,
            browser.login("first.login", temporary, next_path="/admin/members.php")[0],
        )
        for page in [
            "/admin/",
            "/admin/members.php",
            f"/admin/member.php?id={UUID}",
            "/admin/adminAudit.php",
        ]:
            with self.subTest(page=page):
                status, _, headers = browser.open(page)
                self.assertEqual(
                    (302, "/admin/password.php"), (status, headers["Location"])
                )
        status, body, _ = browser.open(
            "/admin/memberNotes.php",
            {
                "csrf": browser.csrf("/admin/password.php"),
                "id": UUID,
                "adminNotes": "Before choosing a password",
            },
        )
        self.assertEqual(403, status)
        status, page, _ = browser.open("/admin/password.php")
        self.assertEqual(200, status)
        self.assertIn("Choose Your Password", page)
        self.assertIn("Temporary Password", page)
        long = "a brand new long password"
        for current, new, repeat, message in [
            ("wrong temporary pass", long, long, "current password is not correct"),
            (temporary, long, "something else entirely", "do not match"),
            (temporary, "too short", "too short", "14–200 characters"),
            (temporary, temporary, temporary, "different from your current one"),
            (
                temporary,
                "first.login is my name",
                "first.login is my name",
                "must not contain your username",
            ),
        ]:
            with self.subTest(message=message):
                status, page, _ = self.changePassword(browser, current, new, repeat)
                self.assertEqual(422, status)
                self.assertIn(message, page)
        self.assertEqual(1, self.account("first.login")["must_change_password"])
        status, _, headers = self.changePassword(browser, temporary, long)
        self.assertEqual(
            (302, "/admin/?password=changed"), (status, headers["Location"])
        )
        status, page, _ = browser.open("/admin/?password=changed")
        self.assertEqual(200, status)
        self.assertIn("Your password has been changed", page)
        account = self.account("first.login")
        self.assertEqual(
            (0, None),
            (account["must_change_password"], account["temporary_expires_at"]),
        )
        self.assertEqual(401, Browser(self.url).login("first.login", temporary)[0])
        self.assertEqual(302, Browser(self.url).login("first.login", long)[0])
        self.assertEqual(["first.login"], self.events("password_changed"))
        self.assertEqual(["first.login"], self.events("password_change_failed"))

    def testExpiredTemporaryPasswordCannotSignIn(self):
        self.assertEqual(
            0, self.adminCli("--email", "late@example.invalid", "late.admin").returncode
        )
        temporary = self.temporaryPassword("late@example.invalid")
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            db.execute(
                "UPDATE admins SET temporary_expires_at = '2026-01-01T00:00:00+00:00' WHERE username = 'late.admin'"
            )
        status, page, _ = Browser(self.url).login("late.admin", temporary)
        self.assertEqual(401, status)
        self.assertIn("temporary password has expired", page)
        status, page, _ = Browser(self.url).login(
            "late.admin", "not the right password"
        )
        self.assertIn("Invalid username or password", page)
        self.assertNotIn("expired", page)
        self.assertEqual(["late.admin"], self.events("login_expired"))
        self.assertRegex(self.adminCli("--list").stdout, r"late\.admin\s+\S+\s+expired")
        reset = self.adminCli("--reset", "late.admin")
        self.assertEqual(0, reset.returncode, reset.stderr)
        subject, _ = self.emails("late@example.invalid")[-1]
        self.assertEqual(
            "HWFC website: your administrator password has been reset", subject
        )
        self.assertEqual(
            302,
            Browser(self.url).login(
                "late.admin", self.temporaryPassword("late@example.invalid")
            )[0],
        )

    def testResetCanChangeTheEmailAddressFirst(self):
        self.assertEqual(
            0,
            self.adminCli("--email", "old@example.invalid", "moving.admin").returncode,
        )
        reset = self.adminCli(
            "--reset", "--email", "new@example.invalid", "moving.admin"
        )
        self.assertEqual(0, reset.returncode, reset.stderr)
        self.assertIn("Email address changed to new@example.invalid", reset.stdout)
        self.assertEqual(1, len(self.emails("old@example.invalid")))
        self.assertEqual(1, len(self.emails("new@example.invalid")))
        self.assertEqual("new@example.invalid", self.account("moving.admin")["email"])
        self.assertEqual(["moving.admin"], self.events("email_changed"))
        browser = Browser(self.url)
        browser.login()
        status, page, _ = browser.open("/admin/adminAudit.php?tab=accounts")
        self.assertIn("new@example.invalid", page)
        self.assertIn("Temporary password", page)
        self.assertIn("--email ADDRESS firstname.lastname", page)

    def testSignedInAdminCanChangeTheirOwnPassword(self):
        self.assertEqual(
            0, self.adminCli("own.change", password="my original password").returncode
        )
        self.assertEqual(0, self.account("own.change")["must_change_password"])
        browser = Browser(self.url)
        self.assertEqual(302, browser.login("own.change", "my original password")[0])
        status, page, _ = browser.open("/admin/")
        self.assertEqual(200, status)
        self.assertIn('href="/admin/password.php">Change Password</a>', page)
        status, _, headers = self.changePassword(
            browser, "my original password", "my replacement password"
        )
        self.assertEqual((302, "/admin/password.php"), (status, headers["Location"]))
        self.assertIn(
            "Your password has been changed", browser.open("/admin/password.php")[1]
        )
        self.assertEqual(200, browser.open("/admin/members.php")[0])
        self.assertEqual(
            302, Browser(self.url).login("own.change", "my replacement password")[0]
        )

    def testAdminGuidesAreListedAndRenderedForSignedInAdmins(self):
        status, _, headers = Browser(self.url).open(
            "/admin/guides.php?guide=kitManager"
        )
        self.assertEqual(302, status)
        self.assertTrue(headers["Location"].startswith("/admin/login.php"))
        browser = Browser(self.url)
        browser.login()
        _, dashboard, _ = browser.open("/admin/")
        self.assertIn("Admin Guides", dashboard)
        self.assertIn('<a class="adminSiteLink" href="/">← Club Website</a>', dashboard)
        self.assertIn(
            'href="/">← Club Website</a>', Browser(self.url).open("/admin/login.php")[1]
        )
        for key in ["adminUser", "membershipSecretary", "kitManager"]:
            self.assertIn(f"/admin/guides.php?guide={key}", dashboard)
        status, index, _ = browser.open("/admin/guides.php")
        self.assertEqual(200, status)
        keys = re.findall(r"/admin/guides\.php\?guide=(\w+)", index)
        self.assertEqual(6, len(keys))
        for key in keys:
            with self.subTest(guide=key):
                status, page, _ = browser.open(f"/admin/guides.php?guide={key}")
                self.assertEqual(200, status)
                body = page.split('<article class="adminDetailPanel adminGuide">', 1)[
                    1
                ].split("</article>", 1)[0]
                self.assertNotRegex(body, r"\*\*|^#|```|\]\(", "unrendered Markdown")
                self.assertNotIn("<script", body)
                self.assertNotIn('href="../', body)
        _, secretary, _ = browser.open("/admin/guides.php?guide=membershipSecretary")
        self.assertIn("<h1>Membership secretary guide</h1>", secretary)
        self.assertIn('<table class="adminTable">', secretary)
        self.assertIn('href="/admin/guides.php?guide=adminUser"', secretary)
        self.assertIn("<strong>Accept Application</strong>", secretary)
        for word in [
            "payment plan",
            "subscription fee",
            "Record Payment",
            "renewal reminder",
        ]:
            self.assertNotIn(word.lower(), secretary.lower())
        _, access, _ = browser.open("/admin/guides.php?guide=adminAccess")
        self.assertIn('<pre class="adminGuideCode"><code>', access)
        self.assertIn("&lt;?php echo getenv", access)
        self.assertEqual(
            404, browser.open("/admin/guides.php?guide=../../config/kitConfig")[0]
        )
        self.assertEqual(404, browser.open("/admin/guides.php?guide=nothing")[0])

    def testAccountCommandsAreDryRunsWithoutConfirm(self):
        dry = self.adminCli("--email", "dry.run@example.test", "dry.run", confirm=False)
        self.assertEqual(0, dry.returncode, dry.stderr)
        self.assertIn(
            "Dry run: would create administrator dry.run with email dry.run@example.test",
            dry.stdout,
        )
        with closing(sqlite3.connect(str(self.db_path))) as db:
            self.assertEqual(
                0,
                db.execute(
                    "SELECT COUNT(*) FROM admins WHERE username = 'dry.run'"
                ).fetchone()[0],
            )
        disable = self.adminCli("--disable", "club.admin", confirm=False)
        self.assertIn("Dry run: would disable administrator club.admin", disable.stdout)
        self.assertEqual(1, self.account("club.admin")["active"])
        self.assertEqual(
            1, self.adminCli("--disable", "nobody.here", confirm=False).returncode
        )
        self.assertEqual(
            1,
            self.adminCli("--yes", "--disable", "club.admin", confirm=False).returncode,
        )
        self.assertIn("club.admin", self.adminCli("--list", confirm=False).stdout)

    def testSeedCommandIsDryRunWithoutConfirm(self):
        env = dict(self.env, HWFC_ALLOW_TEST_DATA="1")
        seed = [PHP, str(ROOT / "scripts/seedTestData.php")]
        dry = subprocess.run(
            seed,
            env=env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
        )
        self.assertEqual(0, dry.returncode, dry.stderr)
        self.assertIn(
            "would remove 0 existing test member(s) and seed 6 test members", dry.stdout
        )
        with closing(sqlite3.connect(str(self.db_path))) as db:
            self.assertEqual(
                0,
                db.execute(
                    "SELECT COUNT(*) FROM membership_applications WHERE admin_notes = 'TEST DATA - safe to delete'"
                ).fetchone()[0],
            )
        self.assertEqual(
            0,
            subprocess.run(
                seed + ["-y"], env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE
            ).returncode,
        )
        self.assertEqual(
            0,
            subprocess.run(
                seed + ["--reset", "--confirm"],
                env=env,
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
            ).returncode,
        )
        self.assertEqual(
            1,
            subprocess.run(
                seed + ["--dry-run"],
                env=env,
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
            ).returncode,
        )

    def testAccountScriptManagesAccountsWithoutExposingPasswords(self):
        short = self.adminCli("short.pass", password="too short")
        self.assertEqual(1, short.returncode)
        self.assertIn("14–200 characters", short.stderr)
        self.assertEqual(1, self.adminCli("club.admin", password=PASSWORD).returncode)
        self.assertEqual(1, self.adminCli("bad name!", password=PASSWORD).returncode)
        self.assertEqual(
            1, self.adminCli("--reset", "nobody.here", password=PASSWORD).returncode
        )
        self.assertEqual(
            0,
            self.adminCli("second.admin", password="another long password").returncode,
        )
        self.assertEqual(
            302, Browser(self.url).login("SECOND.ADMIN", "another long password")[0]
        )
        self.assertEqual(
            0,
            self.adminCli(
                "--reset", "second.admin", password="a replacement password"
            ).returncode,
        )
        self.assertEqual(
            401, Browser(self.url).login("second.admin", "another long password")[0]
        )
        self.assertEqual(
            302, Browser(self.url).login("second.admin", "a replacement password")[0]
        )
        listing = self.adminCli("--list").stdout
        self.assertIn("club.admin", listing)
        self.assertIn("second.admin", listing)
        with closing(sqlite3.connect(str(self.db_path))) as db, db:
            hashes = " ".join(
                row[0] for row in db.execute("SELECT password_hash FROM admins")
            )
        self.assertNotIn("replacement", hashes)
        self.assertTrue(all(h.startswith("$2y$") for h in hashes.split()))
        self.assertEqual(404, Browser(self.url).open("/scripts/createAdmin.php")[0])


if __name__ == "__main__":
    unittest.main(verbosity=2)
