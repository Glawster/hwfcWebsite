"""HTTP regression tests for the REQ-012 read-only My Membership dashboard and card (0.7a4)."""

import sqlite3
import subprocess
import unittest
from contextlib import closing

from test_adminAuthHttp import PHP, Browser
from test_memberAuthHttp import MemberHttpBase

CARD = 'aria-label="Virtual membership card"'


def londonDate(modify="today"):
    """A Y-m-d date in Europe/London, as the site computes it."""
    code = (
        "echo (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->modify('%s')->format('Y-m-d');"
        % modify
    )
    return subprocess.check_output([PHP, "-r", code], universal_newlines=True)


class MemberPortalHttpTest(MemberHttpBase):
    def updateMember(self, uuid, **fields):
        names = ", ".join("%s = ?" % name for name in fields)
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET %s WHERE application_uuid = ?"
                % names,
                list(fields.values()) + [uuid],
            )

    def memberStatus(self, uuid):
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            return db.execute(
                "SELECT status FROM membership_applications WHERE application_uuid = ?",
                (uuid,),
            ).fetchone()[0]

    def dashboard(self, email, path="/my-membership/account.php"):
        status, page, _ = self.signIn(email).open(path)
        self.assertEqual(200, status)
        return page

    def testActiveMemberSeesOwnDetailsAndCard(self):
        self.updateMember(
            "member-one",
            first_name="Ann <b>",
            preferred_name="Annie",
            last_name="Example",
            member_since_date="2020-03-01",
            membership_start_date=londonDate("-30 days"),
            membership_expiry_date=londonDate("+335 days"),
            health_details="secret-health-detail",
            admin_notes="secret-admin-note",
            phone="07000 000999",
        )
        page = self.dashboard("one@example.invalid")
        self.assertIn("Hello Annie.", page)
        self.assertIn(CARD, page)
        self.assertIn("Ann &lt;b&gt; Example", page)
        self.assertNotIn("<b>", page)
        self.assertIn("HWFC-000001", page)
        self.assertIn("1 March 2020", page)
        self.assertIn("Your membership is active until", page)
        for private in (
            "secret-health-detail",
            "secret-admin-note",
            "07000 000999",
            "HWFC-000002",
            "HWFC-000003",
        ):
            self.assertNotIn(private, page)

    def testExpiryTodayIsStillValid(self):
        self.updateMember("member-one", membership_expiry_date=londonDate())
        self.assertIn(CARD, self.dashboard("one@example.invalid"))

    def testExpiredActiveMemberHasNoCardAndIsNotChanged(self):
        self.updateMember(
            "member-one",
            membership_start_date=londonDate("-1 year"),
            membership_expiry_date=londonDate("-1 day"),
        )
        page = self.dashboard("one@example.invalid")
        self.assertNotIn(CARD, page)
        self.assertRegex(page, r"<dd>\s*Expired\s*</dd>")
        self.assertIn("Your membership expired on", page)
        # Viewing the portal never lapses, activates or renews a record.
        self.assertEqual("Active", self.memberStatus("member-one"))

    def testMissingOrInvalidExpiryNeverShowsCard(self):
        for expiry in (None, "", "2099-02-30", "not a date"):
            with self.subTest(expiry=expiry):
                self.updateMember(
                    "member-one",
                    membership_expiry_date=expiry,
                    membership_start_date=None,
                    member_since_date=None,
                )
                page = self.dashboard("one@example.invalid")
                self.assertNotIn(CARD, page)
                self.assertIn("expiry date has not been recorded", page)
                self.assertEqual(3, page.count("Not recorded"))

    def testPendingApplicationHasNoMembershipEntitlements(self):
        page = self.dashboard("pending@example.invalid")
        self.assertRegex(page, r"<dd>\s*Pending\s*</dd>")
        self.assertIn("Your application is awaiting approval", page)
        self.assertIn("Request a membership details change", page)
        self.assertIn("Request Membership Details Change", page)
        self.assertIn("Update My Details", page)
        self.assertNotIn(CARD, page)
        self.assertNotIn("Membership ID</dt>", page)
        self.assertNotIn("Membership Start Date</dt>", page)
        self.assertEqual("Pending", self.memberStatus("pending-one"))

    def testMembershipDetailsChangePageUsesNewName(self):
        browser = self.signIn("one@example.invalid")
        status, page, _ = browser.open("/my-membership/identity.php")
        self.assertEqual(200, status)
        self.assertRegex(page, r"<h1>\s*Request Membership Details Change\s*</h1>")
        self.assertNotIn("Request Identity Change", page)

    def testLapsedMemberHasNoCard(self):
        self.updateMember("member-two", membership_expiry_date="2025-06-30")
        page = self.dashboard("two@example.invalid")
        self.assertNotIn(CARD, page)
        self.assertRegex(page, r"<dd>\s*Lapsed\s*</dd>")
        self.assertIn("Your membership lapsed on 30 June 2025.", page)
        self.assertIn("HWFC-000002", page)
        self.assertNotIn("HWFC-000001", page)

    def testRequestValuesCannotSelectAnotherRecord(self):
        self.updateMember("member-two", first_name="Other", preferred_name=None)
        page = self.dashboard(
            "one@example.invalid",
            "/my-membership/account.php?uuid=member-two&membershipId=HWFC-000002",
        )
        self.assertIn("HWFC-000001", page)
        self.assertNotIn("HWFC-000002", page)
        self.assertNotIn("Hello Other", page)

    def testSignedOutVisitorIsRedirected(self):
        status, _, headers = Browser(self.url).open("/my-membership/account.php")
        self.assertEqual(303, status)
        self.assertTrue(headers["Location"].endswith("/my-membership/"))


if __name__ == "__main__":
    unittest.main()
