"""HTTP regression tests for REQ-012 My Membership self-service details (0.7a5)."""

import json
import re
import sqlite3
import unittest
from contextlib import closing

from test_memberAuthHttp import MemberHttpBase

DETAILS = "/my-membership/details.php"

VALID = {
    "preferred_name": "Annie",
    "address": "1 Test Street\n  Testtown ,County Down",
    "postcode": "bt275eu",
    "phone": "07000 000111",
    "preferred_contact": "text",
    "emergency_name": "Bob Example",
    "emergency_relationship": "Partner",
    "emergency_phone": "07000 000222",
    "second_emergency_name": "",
    "second_emergency_relationship": "",
    "second_emergency_phone": "",
    "health_relevant": "yes",
    "health_details": "secret-health-detail",
    "photo_consent": "yes",
}

PROTECTED = (
    "first_name",
    "last_name",
    "date_of_birth",
    "email",
    "membership_id",
    "status",
    "member_since_date",
    "membership_start_date",
    "membership_expiry_date",
    "admin_notes",
    "privacy_version",
    "code_of_conduct_version",
)


class MemberSelfServiceHttpTest(MemberHttpBase):
    def setUp(self):
        super().setUp()
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "CREATE TABLE IF NOT EXISTS membership_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, application_uuid TEXT NOT NULL, event_type TEXT NOT NULL, event_at TEXT NOT NULL, details TEXT)"
            )
            db.execute("DELETE FROM membership_audit")
            db.execute(
                "UPDATE membership_applications SET admin_notes = 'secret-admin-note', status = status"
            )

    def record(self, uuid="member-one"):
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            db.row_factory = sqlite3.Row
            return dict(
                db.execute(
                    "SELECT * FROM membership_applications WHERE application_uuid = ?",
                    (uuid,),
                ).fetchone()
            )

    def audit(self):
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            return db.execute(
                "SELECT application_uuid, event_type, details FROM membership_audit ORDER BY id"
            ).fetchall()

    def openForm(self, browser):
        status, page, _ = browser.open(DETAILS)
        self.assertEqual(200, status)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page).group(1)
        version = re.search(r'name="version" value="([^"]+)"', page).group(1)
        return page, csrf, version

    def save(self, browser, changes=None, csrf=None, version=None):
        _, formCsrf, formVersion = self.openForm(browser)
        data = dict(VALID, csrf=csrf or formCsrf, version=version or formVersion)
        data.update(changes or {})
        return browser.open(DETAILS, data)

    def testMemberUpdatesOwnDetailsWithHistory(self):
        browser = self.signIn("one@example.invalid")
        status, _, headers = self.save(browser)
        self.assertEqual(303, status)
        self.assertEqual("/my-membership/account.php", headers["Location"])
        row = self.record()
        self.assertEqual("1 Test Street, Testtown, County Down", row["address"])
        self.assertEqual("BT27 5EU", row["postcode"])
        self.assertEqual("07000 000111", row["phone"])
        self.assertEqual("text", row["preferred_contact"])
        self.assertEqual("Annie", row["preferred_name"])
        self.assertEqual(1, row["health_relevant"])
        self.assertEqual("secret-health-detail", row["health_details"])
        self.assertEqual(1, row["photo_consent"])
        self.assertIsNone(row["second_emergency_name"])
        self.assertNotEqual("test", row["updated_at"])

        events = self.audit()
        self.assertEqual(1, len(events))
        uuid, event, details = events[0]
        self.assertEqual(("member-one", "member_details_updated"), (uuid, event))
        details = json.loads(details)
        self.assertEqual("member (My Membership)", details["actor"])
        self.assertEqual("HWFC-000001", details["membershipId"])
        self.assertIn("Telephone number", details["changedFields"])
        self.assertIn("Health information", details["changedFields"])
        self.assertEqual(False, details["fromPhotoConsent"])
        self.assertEqual(True, details["toPhotoConsent"])
        for value in ("secret-health-detail", "07000 000111", "Test Street"):
            self.assertNotIn(value, events[0][2])

        page = browser.open(headers["Location"])[1]
        self.assertIn("Your details have been saved.", page)
        page = browser.open(headers["Location"])[1]
        self.assertNotIn("Your details have been saved.", page)

    def testFormShowsOwnDetailsEscapedWithCancel(self):
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET phone = '<script>x</script>', health_details = 'own-health' WHERE application_uuid = 'member-one'"
            )
            db.execute(
                "UPDATE membership_applications SET phone = 'other-member-phone' WHERE application_uuid = 'member-two'"
            )
        page = self.openForm(self.signIn("one@example.invalid"))[0]
        self.assertIn("&lt;script&gt;x&lt;/script&gt;", page)
        self.assertNotIn("<script>x", page)
        self.assertIn("own-health", page)
        self.assertNotIn("other-member-phone", page)
        self.assertNotIn("secret-admin-note", page)
        self.assertRegex(
            page,
            r'<a class="button buttonSecondary" href="/my-membership/account.php">\s*Cancel',
        )

    def testProtectedFieldsAndOtherRecordsCannotBeChanged(self):
        before = self.record()
        other = self.record("member-two")
        browser = self.signIn("one@example.invalid")
        tampered = {
            "first_name": "Mallory",
            "last_name": "Changed",
            "date_of_birth": "2000-01-01",
            "email": "mallory@example.invalid",
            "membership_id": "HWFC-999999",
            "status": "Active",
            "member_since_date": "2000-01-01",
            "membership_start_date": "2000-01-01",
            "membership_expiry_date": "2099-12-31",
            "admin_notes": "changed",
            "privacy_version": "changed",
            "code_of_conduct_version": "changed",
            "application_uuid": "member-two",
            "id": "member-two",
            "uuid": "member-two",
        }
        self.assertEqual(303, self.save(browser, tampered)[0])
        after = self.record()
        for column in PROTECTED:
            self.assertEqual(before[column], after[column], column)
        self.assertEqual("07000 000111", after["phone"])
        self.assertEqual(other, self.record("member-two"))
        self.assertEqual(["member-one"], [row[0] for row in self.audit()])

    def testInvalidEditChangesNothing(self):
        browser = self.signIn("one@example.invalid")
        before = self.record()
        cases = [
            ({"phone": "  "}, "Telephone number is required."),
            ({"address": ""}, "Home address is required."),
            ({"preferred_contact": "pigeon"}, "Choose a preferred contact method."),
            (
                {"second_emergency_name": "Carol"},
                "or leave the whole second contact blank",
            ),
            ({"health_details": ""}, "Please provide the relevant health"),
            (
                {"health_relevant": "maybe"},
                "whether you have relevant health information",
            ),
            ({"photo_consent": ""}, "Please choose Yes or No"),
            ({"phone": "0700\x00"}, "characters that cannot be saved"),
            ({"phone": "1" * 41}, "Use 40 characters or fewer."),
        ]
        for changes, message in cases:
            status, page, _ = self.save(browser, changes)
            self.assertEqual(422, status, changes)
            self.assertIn(message, page)
            self.assertIn("Nothing has been saved yet.", page)
        self.assertEqual(before, self.record())
        self.assertEqual([], self.audit())

        status, page, _ = self.save(browser, {"phone": "", "preferred_name": "<i>x"})
        self.assertIn('value="&lt;i&gt;x"', page)
        self.assertNotIn("<i>x", page)

    def testStaleEditIsRefusedAndShowsCurrentDetails(self):
        browser = self.signIn("one@example.invalid")
        _, csrf, version = self.openForm(browser)
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET phone = 'changed-by-admin' WHERE application_uuid = 'member-one'"
            )
        status, page, _ = self.save(browser, csrf=csrf, version=version)
        self.assertEqual(409, status)
        self.assertIn("changed by someone else", page)
        self.assertIn('value="changed-by-admin"', page)
        self.assertEqual("changed-by-admin", self.record()["phone"])
        self.assertEqual([], self.audit())
        # Saving again from the refreshed form works.
        self.assertEqual(303, self.save(browser)[0])

    def testUnchangedSaveRecordsNothing(self):
        browser = self.signIn("one@example.invalid")
        self.assertEqual(303, self.save(browser)[0])
        status, _, headers = self.save(browser)
        self.assertEqual(303, status)
        self.assertIn("No changes were made", browser.open(headers["Location"])[1])
        self.assertEqual(1, len(self.audit()))

    def testHealthNoRemovesDetailsAndWithdrawsPhotoConsent(self):
        browser = self.signIn("one@example.invalid")
        self.save(browser)
        self.save(browser, {"health_relevant": "no", "photo_consent": "no"})
        row = self.record()
        self.assertEqual(0, row["health_relevant"])
        self.assertIsNone(row["health_details"])
        self.assertEqual(0, row["photo_consent"])
        details = json.loads(self.audit()[-1][2])
        self.assertEqual(True, details["fromPhotoConsent"])
        self.assertEqual(False, details["toPhotoConsent"])

    def testFormTokenAndSignInAreRequired(self):
        browser = self.signIn("one@example.invalid")
        before = self.record()
        status, _, _ = self.save(browser, csrf="0" * 64)
        self.assertEqual(403, status)
        self.assertEqual(before, self.record())

        signedOut = type(browser)(self.url)
        status, _, headers = signedOut.open(DETAILS)
        self.assertEqual(303, status)
        self.assertEqual("/my-membership/", headers["Location"])
        status, _, _ = signedOut.open(DETAILS, dict(VALID, csrf="x", version="x"))
        self.assertEqual(403, status)
        self.assertEqual(before, self.record())
        self.assertEqual([], self.audit())

    def testMissingDetailsAreListed(self):
        browser = self.signIn("one@example.invalid")
        page = browser.open("/my-membership/account.php")[1]
        self.assertIn("Your record is missing some details:", page)
        self.assertIn("Telephone number", page)
        self.assertIn('href="/my-membership/details.php"', page)
        form = self.openForm(browser)[0]
        self.assertIn("Your record is missing some details:", form)
        self.assertIn("The club does not have your date of birth yet.", form)

        self.save(browser)
        page = browser.open("/my-membership/account.php")[1]
        self.assertNotIn("Your record is missing some details:", page)


if __name__ == "__main__":
    unittest.main()
