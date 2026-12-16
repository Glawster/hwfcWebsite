"""HTTP regression tests for REQ-012 authentication using synthetic members."""

import hashlib
import os
import re
import sqlite3
import unittest
from contextlib import closing
from pathlib import Path
import socket
import subprocess
import tempfile
import time
import urllib.request

from test_adminAuthHttp import Browser, PHP, ROOT


class MemberHttpBase(unittest.TestCase):
    """PHP server, temporary member database and sign-in helpers shared by the member suites."""

    extraEnv = {}

    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory(prefix="hwfc-member-auth-")
        cls.private = Path(cls.temp.name)
        cls.dbPath = cls.private / "members.sqlite"
        cls.mail = cls.private / "secret-mail.txt"
        env = dict(
            os.environ,
            HWFC_MEMBER_DB=str(cls.dbPath),
            HWFC_MAIL_MODE="log",
            HWFC_MEMBER_AUTH_ENABLED="1",
            HWFC_MEMBER_AUTH_TEST="1",
            HWFC_MEMBER_AUTH_TEST_MAIL=str(cls.mail),
            HWFC_SITE_URL="https://example.invalid",
        )
        env.pop("HWFC_ADMIN_DEV_MODE", None)
        env.update(cls.extraEnv)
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
                str(ROOT / "router.php"),
            ],
            cwd=ROOT,
            env=env,
            stdout=cls.log,
            stderr=cls.log,
        )
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.url + "/my-membership/")
                break
            except OSError:
                time.sleep(0.05)
        else:
            raise RuntimeError("PHP server failed to start")

    @classmethod
    def tearDownClass(cls):
        cls.proc.terminate()
        cls.proc.wait(timeout=10)
        cls.log.close()
        cls.temp.cleanup()

    def setUp(self):
        try:
            self.mail.unlink()
        except FileNotFoundError:
            pass
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "CREATE TABLE IF NOT EXISTS member_auth_requests (id INTEGER PRIMARY KEY, email_hash TEXT NOT NULL, ip_hash TEXT NOT NULL, requested_at INTEGER NOT NULL)"
            )
            db.execute(
                "CREATE TABLE IF NOT EXISTS member_auth_tokens (token_hash TEXT PRIMARY KEY, member_uuid TEXT NOT NULL REFERENCES membership_applications(application_uuid) ON DELETE CASCADE, email_hash TEXT NOT NULL, issued_at INTEGER NOT NULL, expires_at INTEGER NOT NULL)"
            )
            db.execute("DELETE FROM member_auth_requests")
            db.execute("DELETE FROM member_auth_tokens")
            db.execute("DELETE FROM membership_applications")
            for uuid, email, status, mid in [
                ("member-one", "one@example.invalid", "Active", "HWFC-000001"),
                ("member-two", "two@example.invalid", "Lapsed", "HWFC-000002"),
                ("shared-one", "shared@example.invalid", "Active", "HWFC-000003"),
                ("shared-two", "shared@example.invalid", "Pending", None),
                ("pending-one", "pending@example.invalid", "Pending", None),
            ]:
                db.execute(
                    """INSERT INTO membership_applications
                    (application_uuid, membership_id, first_name, last_name, email, status,
                    date_of_birth, address, postcode, phone, preferred_contact, emergency_name,
                    emergency_relationship, emergency_phone, privacy_version, submitted_at, updated_at)
                    VALUES (?, ?, 'Synthetic', 'Member', ?, ?, '', '', '', '', '', '', '', '', 'test', 'test', 'test')""",
                    (uuid, mid, email, status),
                )

    def requestLink(self, email, browser=None):
        browser = browser or Browser(self.url)
        status, _, headers = browser.open(
            "/my-membership/", {"csrf": browser.csrf("/my-membership/"), "email": email}
        )
        self.assertEqual(303, status)
        return browser.open(headers["Location"])[1]

    def token(self):
        return re.findall(r"confirm\.php#([a-f0-9]{64})", self.mail.read_text())[-1]

    def confirm(self, browser, token):
        return browser.open(
            "/my-membership/confirm.php",
            {"csrf": browser.csrf("/my-membership/confirm.php"), "token": token},
        )

    def signIn(self, email):
        self.requestLink(email)
        browser = Browser(self.url)
        self.assertEqual(303, self.confirm(browser, self.token())[0])
        return browser


class MemberAuthHttpTest(MemberHttpBase):
    def testGenericResponseAndAmbiguity(self):
        for email in (
            "unknown@example.invalid",
            "shared@example.invalid",
        ):
            body = self.requestLink(email)
            self.assertIn("If your email address is eligible", body)
            self.assertFalse(self.mail.exists())
        self.assertIn(
            "If your email address is eligible", self.requestLink("one@example.invalid")
        )

    def testPendingAccessRequiresUniqueEmailAndNoId(self):
        browser = self.signIn("pending@example.invalid")
        self.assertEqual(200, browser.open("/my-membership/account.php")[0])
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET status = 'Rejected' WHERE application_uuid = 'pending-one'"
            )
        self.assertEqual(303, browser.open("/my-membership/account.php")[0])
        self.mail.unlink()
        self.requestLink("pending@example.invalid")
        self.assertFalse(self.mail.exists())
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET status = 'Pending', membership_id = 'HWFC-999999' WHERE application_uuid = 'pending-one'"
            )
        self.requestLink("pending@example.invalid")
        self.assertFalse(self.mail.exists())

    def testPendingTokenAndSessionFailWhenEmailBecomesShared(self):
        browser = self.signIn("pending@example.invalid")
        self.requestLink("pending@example.invalid")
        token = self.token()
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET email = 'pending@example.invalid' WHERE application_uuid = 'member-two'"
            )
        self.assertEqual(303, browser.open("/my-membership/account.php")[0])
        self.assertIn(
            "invalid, expired or already used",
            self.confirm(Browser(self.url), token)[1],
        )

    def testApprovalRequiresFreshSignIn(self):
        browser = self.signIn("pending@example.invalid")
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET status = 'Active', membership_id = 'HWFC-999999' WHERE application_uuid = 'pending-one'"
            )
        self.assertEqual(303, browser.open("/my-membership/account.php")[0])
        self.assertEqual(
            200,
            self.signIn("pending@example.invalid").open("/my-membership/account.php")[
                0
            ],
        )

    def testHashOnlyAndExplicitConfirmation(self):
        self.requestLink("one@example.invalid")
        token = self.token()
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            self.assertEqual(
                hashlib.sha256(token.encode()).hexdigest(),
                db.execute("SELECT token_hash FROM member_auth_tokens").fetchone()[0],
            )
        browser = Browser(self.url)
        self.assertEqual(200, browser.open("/my-membership/confirm.php")[0])
        self.assertEqual(303, browser.open("/my-membership/account.php")[0])
        before = next(c.value for c in browser.jar if c.name == "hwfc_member")
        self.assertEqual(303, self.confirm(browser, token)[0])
        after = next(c.value for c in browser.jar if c.name == "hwfc_member")
        self.assertNotEqual(before, after)
        self.assertIn(
            "securely signed in", browser.open("/my-membership/account.php")[1]
        )
        self.assertIn(
            "invalid, expired or already used",
            self.confirm(Browser(self.url), token)[1],
        )
        self.assertEqual(302, browser.open("/admin/")[0])
        self.assertEqual(
            403, browser.open("/my-membership/logout.php", {"csrf": "wrong"})[0]
        )
        self.assertEqual(
            303,
            browser.open(
                "/my-membership/logout.php",
                {"csrf": browser.csrf("/my-membership/account.php")},
            )[0],
        )
        self.assertEqual(303, browser.open("/my-membership/account.php")[0])

    def testRevocationExpiryAndRateLimit(self):
        tokens = []
        for _ in range(4):
            self.requestLink("one@example.invalid")
            tokens.append(self.token())
        self.assertEqual(4, len(set(tokens)))
        # Only the three newest links stay live, so a new request cannot cancel a fresh link.
        self.assertIn(
            "invalid, expired or already used",
            self.confirm(Browser(self.url), tokens[0])[1],
        )
        self.assertEqual(303, self.confirm(Browser(self.url), tokens[1])[0])
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute("UPDATE member_auth_tokens SET expires_at = 0")
        self.assertIn(
            "invalid, expired or already used",
            self.confirm(Browser(self.url), tokens[3])[1],
        )
        for _ in range(2):
            self.requestLink("one@example.invalid")
        self.assertEqual(5, self.mail.read_text().count("Subject:"))

    def seedRequests(self, email, ipHashes):
        emailHash = hashlib.sha256(email.encode()).hexdigest()
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.executemany(
                "INSERT INTO member_auth_requests(email_hash, ip_hash, requested_at) VALUES (?, ?, ?)",
                [(emailHash, ipHash, int(time.time())) for ipHash in ipHashes],
            )

    def testOtherSourcesCannotUseUpMemberLimit(self):
        # Five requests for the address from another source do not block the member's own.
        self.seedRequests("one@example.invalid", ["elsewhere"] * 5)
        self.requestLink("one@example.invalid")
        self.assertEqual(1, self.mail.read_text().count("Subject:"))
        # The wider per-address cap still bounds mail caused from many sources.
        self.seedRequests("one@example.invalid", ["source-%d" % n for n in range(24)])
        self.requestLink("one@example.invalid")
        self.assertEqual(1, self.mail.read_text().count("Subject:"))

    def testIdentityChangeInvalidatesSession(self):
        self.requestLink("two@example.invalid")
        browser = Browser(self.url)
        self.assertEqual(303, self.confirm(browser, self.token())[0])
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET email = 'changed@example.invalid' WHERE application_uuid = 'member-two'"
            )
        self.assertEqual(303, browser.open("/my-membership/account.php")[0])


if __name__ == "__main__":
    unittest.main()
