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

    def testMemberIsNotToldAboutOtherRecordsSharingTheirNumber(self):
        # REQ-015 criterion 4 is for administrators: a member never sees other records' names.
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET phone = '+44 7000 000111' WHERE application_uuid = 'member-two'"
            )
        browser = self.signIn("one@example.invalid")
        status, _, headers = self.save(browser)
        self.assertEqual(303, status)
        self.assertEqual("07000 000111", self.record()["phone"])

    def testConductAgreementUsesSignedInRecord(self):
        browser = self.signIn("one@example.invalid")
        path = "/my-membership/conduct.php"
        before = self.record()
        other = self.record("member-two")
        data = {
            "csrf": browser.csrf("/my-membership/account.php"),
            "version": "1",
            "agreed": "yes",
            "uuid": "member-two",
        }
        self.assertEqual(405, browser.open(path)[0])
        self.assertEqual(403, browser.open(path, dict(data, csrf="bad"))[0])
        self.assertEqual(422, browser.open(path, dict(data, agreed=""))[0])
        self.assertEqual(422, browser.open(path, dict(data, version="0"))[0])
        self.assertEqual(before, self.record())
        self.assertEqual(303, browser.open(path, data)[0])
        row = self.record()
        self.assertEqual("1", row["code_of_conduct_version"])
        self.assertTrue(row["code_of_conduct_accepted_at"])
        for column in ("status", "membership_id"):
            self.assertEqual(before[column], row[column])
        self.assertEqual(other, self.record("member-two"))
        self.assertEqual(303, browser.open(path, data)[0])
        self.assertEqual(row, self.record())
        self.assertEqual(1, len(self.audit()))
        uuid, event, details = self.audit()[0]
        self.assertEqual(("member-one", "code_of_conduct_accepted"), (uuid, event))
        self.assertEqual("My Membership", json.loads(details)["method"])
        self.assertIn(
            "Current Code of Conduct accepted",
            browser.open("/my-membership/account.php")[1],
        )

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

    def testPendingApplicantCanCompleteDetailsWithoutApproval(self):
        browser = self.signIn("pending@example.invalid")
        page, _, _ = self.openForm(browser)
        for field in ("health_relevant", "photo_consent"):
            self.assertNotRegex(page, r'name="%s"[^>]*checked' % field)
        before = self.record("pending-one")
        other = self.record("member-two")
        self.assertEqual(
            422, self.save(browser, {"health_relevant": "", "photo_consent": ""})[0]
        )
        self.assertEqual(before, self.record("pending-one"))
        self.assertEqual(
            303,
            self.save(
                browser,
                {
                    "status": "Active",
                    "membership_id": "HWFC-999999",
                    "uuid": "member-two",
                },
            )[0],
        )
        after = self.record("pending-one")
        self.assertEqual("Pending", after["status"])
        self.assertIsNone(after["membership_id"])
        self.assertEqual("07000 000111", after["phone"])
        self.assertEqual(other, self.record("member-two"))
        self.assertEqual(["pending-one"], [row[0] for row in self.audit()])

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


ADMIN_UUID = "a" * 32
ADMIN_EDIT = "/admin/memberEdit.php?id=" + ADMIN_UUID
ADMIN_VALID = dict(
    VALID,
    first_name="Ann",
    last_name="Example",
    date_of_birth="1960-05-04",
    email="ann@example.invalid",
)


class AdminMemberEditHttpTest(MemberHttpBase):
    """The administrator's Edit Details form, through the local development admin bypass."""

    extraEnv = {"HWFC_ADMIN_DEV_MODE": "1"}

    def setUp(self):
        super().setUp()
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute("DELETE FROM membership_audit")
            db.execute(
                "UPDATE membership_applications SET application_uuid = ? WHERE application_uuid = 'member-one'",
                (ADMIN_UUID,),
            )
            db.execute(
                "UPDATE membership_applications SET date_of_birth = '1970-01-01', email = 'One@Example.invalid', status = 'Active' WHERE application_uuid = ?",
                (ADMIN_UUID,),
            )

    record = MemberSelfServiceHttpTest.record
    audit = MemberSelfServiceHttpTest.audit

    def openForm(self, browser):
        status, page, _ = browser.open(ADMIN_EDIT)
        self.assertEqual(200, status)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page).group(1)
        version = re.search(r'name="version" value="([^"]+)"', page).group(1)
        return page, csrf, version

    def save(self, browser, changes=None, version=None):
        _, csrf, formVersion = self.openForm(browser)
        data = dict(
            ADMIN_VALID, id=ADMIN_UUID, csrf=csrf, version=version or formVersion
        )
        data.update(changes or {})
        return browser.open("/admin/memberEdit.php", data)

    def browser(self):
        from test_adminAuthHttp import Browser

        return Browser(self.url)

    def testPaperConductDeclarationRequiresEvidenceAndPreservesMembership(self):
        browser = self.browser()
        path = "/admin/memberConduct.php"
        pagePath = "/admin/member.php?id=" + ADMIN_UUID + "&tab=dataProtection"
        before = self.record(ADMIN_UUID)
        data = {
            "csrf": browser.csrf(pagePath),
            "id": ADMIN_UUID,
            "version": "1",
            "paperSignedDate": "2025-01-01",
            "evidence": "yes",
        }
        self.assertEqual(405, browser.open(path)[0])
        self.assertEqual(400, browser.open(path, dict(data, csrf="bad"))[0])
        self.assertEqual(422, browser.open(path, dict(data, evidence=""))[0])
        self.assertEqual(
            422, browser.open(path, dict(data, paperSignedDate="2025-02-30"))[0]
        )
        self.assertEqual(422, browser.open(path, dict(data, version="0"))[0])
        self.assertEqual(before, self.record(ADMIN_UUID))
        self.assertEqual(303, browser.open(path, data)[0])
        row = self.record(ADMIN_UUID)
        self.assertEqual("1", row["code_of_conduct_version"])
        self.assertTrue(row["code_of_conduct_accepted_at"])
        for column in ("status", "membership_id"):
            self.assertEqual(before[column], row[column])
        self.assertEqual(303, browser.open(path, data)[0])
        self.assertEqual(row, self.record(ADMIN_UUID))
        self.assertEqual(1, len(self.audit()))
        uuid, event, details = self.audit()[0]
        self.assertEqual((ADMIN_UUID, "code_of_conduct_accepted"), (uuid, event))
        self.assertEqual("paper declaration", json.loads(details)["method"])
        self.assertEqual("2025-01-01", json.loads(details)["paperSignedDate"])
        self.assertEqual("local-development-admin", json.loads(details)["actor"])

    def testAdminFormHasSaveAndCancelAtTopAndBottom(self):
        page = self.browser().open(ADMIN_EDIT)[1]
        form = re.search(
            r'<form class="memberDetailsForm".*?</form>', page, re.S
        ).group(0)
        cancel = (
            '<a class="button buttonSecondary" href="/admin/member.php?id='
            + ADMIN_UUID
            + '&amp;tab=details">Cancel</a>'
        )
        self.assertEqual(
            2,
            form.count(
                '<button class="button buttonPrimary" type="submit">Save Changes</button>'
            ),
        )
        self.assertEqual(2, form.count(cancel), form[:2000])
        # The first pair comes before the first field.
        self.assertLess(form.index("Save Changes"), form.index("Personal Details"))

    def testAdminEditsIdentityAndContactDetailsWithValuesInHistory(self):
        browser = self.browser()
        page = browser.open("/admin/member.php?id=" + ADMIN_UUID)[1]
        self.assertIn('href="/admin/memberEdit.php?id=' + ADMIN_UUID + '"', page)
        status, _, headers = self.save(browser)
        self.assertEqual(303, status)
        row = self.record(ADMIN_UUID)
        self.assertEqual(("Ann", "Example"), (row["first_name"], row["last_name"]))
        self.assertEqual("1960-05-04", row["date_of_birth"])
        self.assertEqual("ann@example.invalid", row["email"])
        self.assertEqual("BT27 5EU", row["postcode"])
        self.assertEqual("HWFC-000001", row["membership_id"])
        self.assertEqual("Active", row["status"])

        details = json.loads(self.audit()[-1][2])
        self.assertEqual("local-development-admin", details["actor"])
        self.assertEqual("Synthetic", details["fromFirstName"])
        self.assertEqual("Ann", details["toFirstName"])
        self.assertEqual("1970-01-01", details["fromDateOfBirth"])
        self.assertEqual("Text message", details["toPreferredContactMethod"])
        self.assertEqual(True, details["toHealthInformation"])
        self.assertEqual("Changed", details["healthDetails"])
        self.assertNotIn("secret-health-detail", self.audit()[-1][2])

        page = browser.open(headers["Location"])[1]
        self.assertIn("Member details saved:", page)
        history = browser.open("/admin/member.php?id=" + ADMIN_UUID + "&tab=history")[1]
        self.assertRegex(history, r"<dt>First Name</dt>\s*<dd>Synthetic</dd>")
        self.assertRegex(history, r"<dt>First Name</dt>\s*<dd>Ann</dd>")

    def testAdminValidationAndStaleEdits(self):
        browser = self.browser()
        before = self.record(ADMIN_UUID)
        for changes, message in [
            ({"first_name": ""}, "First name is required."),
            ({"email": "not-an-email"}, "Enter a valid email address."),
            ({"date_of_birth": "2999-01-01"}, "Enter a real date of birth"),
            ({"date_of_birth": "1960-02-30"}, "Enter a real date of birth"),
        ]:
            status, page, _ = self.save(browser, changes)
            self.assertEqual(422, status, changes)
            self.assertIn(message, page)
        self.assertEqual(before, self.record(ADMIN_UUID))

        _, _, version = self.openForm(browser)
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET phone = 'member-changed' WHERE application_uuid = ?",
                (ADMIN_UUID,),
            )
        status, page, _ = self.save(browser, version=version)
        self.assertEqual(409, status)
        self.assertIn('value="member-changed"', page)
        self.assertEqual("member-changed", self.record(ADMIN_UUID)["phone"])
        self.assertEqual([], self.audit())

    def testEmailCaseOnlyIsKeptAndSharedEmailNeedsConfirmation(self):
        browser = self.browser()
        status, _, headers = self.save(browser, {"email": " one@example.invalid "})
        self.assertEqual(303, status)
        self.assertEqual("One@Example.invalid", self.record(ADMIN_UUID)["email"])
        self.assertNotIn("Email", self.audit()[-1][2])

        before = self.record(ADMIN_UUID)
        count = len(self.audit())
        status, page, _ = self.save(browser, {"email": "shared@example.invalid"})
        self.assertEqual(409, status)
        self.assertIn("This email address is already held by 2 other records", page)
        self.assertIn("neither member can sign in to My Membership", page)
        self.assertIn('value="shared@example.invalid"', page)
        self.assertEqual(before, self.record(ADMIN_UUID))
        self.assertEqual(count, len(self.audit()))

        status, _, headers = self.save(
            browser,
            {
                "email": "shared@example.invalid",
                "confirmSharedEmail": "shared@example.invalid",
            },
        )
        self.assertEqual(303, status)
        self.assertEqual("shared@example.invalid", self.record(ADMIN_UUID)["email"])
        self.assertNotIn("same email address", browser.open(headers["Location"])[1])

        # Saving again without changing the address does not ask again.
        status, _, _ = self.save(
            browser, {"email": "shared@example.invalid", "preferred_name": "Annie C"}
        )
        self.assertEqual(303, status)

    def testSharedTelephoneNeedsConfirmation(self):
        # REQ-015 criterion 4: member-two already holds the number, written differently.
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "UPDATE membership_applications SET phone = '+44 7000 000111', first_name = 'Lee', last_name = 'Other' WHERE application_uuid = 'member-two'"
            )
        browser = self.browser()
        before = self.record(ADMIN_UUID)
        status, page, _ = self.save(browser)
        self.assertEqual(409, status)
        self.assertIn("This telephone number is already held by another record", page)
        self.assertIn("Lee Other (HWFC-000002, Lapsed)", page)
        self.assertIn('name="confirmSharedPhone" value="07000000111"', page)
        self.assertIn('value="07000 000111"', page)
        self.assertEqual(before, self.record(ADMIN_UUID))
        self.assertEqual([], self.audit())

        status, _, _ = self.save(browser, {"confirmSharedPhone": "07000000111"})
        self.assertEqual(303, status)
        self.assertEqual("07000 000111", self.record(ADMIN_UUID)["phone"])

        # Saving again without changing the number does not ask again.
        status, _, _ = self.save(browser, {"preferred_name": "Annie B"})
        self.assertEqual(303, status)

    def testProtectedColumnsAreNotChangedByAdminForm(self):
        browser = self.browser()
        before = self.record(ADMIN_UUID)
        self.save(
            browser,
            {
                "status": "Lapsed",
                "membership_id": "HWFC-999999",
                "membership_expiry_date": "2099-01-01",
                "admin_notes": "x",
            },
        )
        after = self.record(ADMIN_UUID)
        for column in (
            "status",
            "membership_id",
            "membership_expiry_date",
            "admin_notes",
            "member_since_date",
        ):
            self.assertEqual(before[column], after[column], column)


if __name__ == "__main__":
    unittest.main()
