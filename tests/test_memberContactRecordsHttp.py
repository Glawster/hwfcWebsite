"""HTTP regression tests for REQ-015 member contact records (0.7a9).

Covers acceptance criterion 1 (blank email addresses never match) and criterion 3 (the
administrator's identity-only Edit Contact Details form for incomplete Pending records).
All people and contact details are fictional.
"""

import json
import os
import re
import sqlite3
import subprocess
import unittest
from contextlib import closing

from test_adminAuthHttp import Browser, PHP, ROOT
from test_memberAuthHttp import MemberHttpBase

CONTACT_UUID = "c" * 32
ACTIVE_UUID = "d" * 32
CONTACT_EDIT = "/admin/memberContactEdit.php?id=" + CONTACT_UUID
MEMBER_PAGE = "/admin/member.php?id="

INSERT = """INSERT INTO membership_applications
    (application_uuid, membership_id, first_name, last_name, email, status, date_of_birth,
    address, postcode, phone, preferred_contact, emergency_name, emergency_relationship,
    emergency_phone, privacy_version, submitted_at, updated_at, admin_notes)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', ?, '', '', '', '', '', 'test', 'test', ?)"""


class MemberContactRecordsHttpTest(MemberHttpBase):
    """Through the local development admin bypass, as in the Edit Details suite."""

    extraEnv = {"HWFC_ADMIN_DEV_MODE": "1"}

    def setUp(self):
        super().setUp()
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(
                "CREATE TABLE IF NOT EXISTS membership_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, application_uuid TEXT NOT NULL, event_type TEXT NOT NULL, event_at TEXT NOT NULL, details TEXT)"
            )
            db.execute("DELETE FROM membership_audit")
            # A contact-only Pending record: a first name and a telephone number, nothing else.
            db.execute(
                INSERT,
                (
                    CONTACT_UUID,
                    None,
                    "Robin",
                    "",
                    "",
                    "Pending",
                    "",
                    "",
                    "07700 900001",
                    "contact note",
                ),
            )

    ## helpers

    def browser(self):
        return Browser(self.url)

    def record(self, uuid=CONTACT_UUID):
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

    def sql(self, statement, parameters=()):
        with closing(sqlite3.connect(str(self.dbPath))) as db, db:
            db.execute(statement, parameters)

    def openForm(self, browser):
        status, page, _ = browser.open(CONTACT_EDIT)
        self.assertEqual(200, status)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page).group(1)
        version = re.search(r'name="version" value="([^"]+)"', page).group(1)
        return page, csrf, version

    def save(self, browser, changes=None, version=None):
        page, csrf, formVersion = self.openForm(browser)
        data = {
            "id": CONTACT_UUID,
            "csrf": csrf,
            "version": version or formVersion,
            "first_name": "Robin",
            "last_name": "",
            "preferred_name": "",
            "email": "",
            "phone": "07700 900001",
        }
        data.update(changes or {})
        return browser.open("/admin/memberContactEdit.php", data)

    def php(self, code):
        """Run PHP against the test database and return what it prints."""
        env = dict(os.environ, HWFC_MEMBER_DB=str(self.dbPath))
        result = subprocess.run(
            [PHP, "-r", code],
            cwd=ROOT,
            env=env,
            capture_output=True,
            text=True,
            check=True,
        )
        return result.stdout.strip()

    ## criterion 1: blank email addresses never match

    def testBlankEmailAndDateOfBirthAreNotReturningMemberMatches(self):
        # An accepted member with no email or date of birth, and the same first name only.
        self.sql(
            INSERT,
            (
                ACTIVE_UUID,
                "HWFC-000009",
                "Robin",
                "",
                "",
                "Active",
                "",
                "",
                "07700 900002",
                "",
            ),
        )
        page = self.browser().open(MEMBER_PAGE + CONTACT_UUID)[1]
        self.assertNotIn("Possible Returning Member", page)

        # The same pair with a real shared email address is still offered.
        self.sql(
            "UPDATE membership_applications SET email = 'robin@example.invalid' WHERE application_uuid IN (?, ?)",
            (CONTACT_UUID, ACTIVE_UUID),
        )
        page = self.browser().open(MEMBER_PAGE + CONTACT_UUID)[1]
        self.assertIn("Possible Returning Member", page)

    def testBlankEmailIdentifiesNoMemberForSignIn(self):
        # Only one record has a blank email, so a plain lookup would find exactly one.
        self.sql(
            "DELETE FROM membership_applications WHERE application_uuid <> ?",
            (CONTACT_UUID,),
        )
        printed = self.php(
            "require 'members/lib/memberAuth.php'; var_export(memberAuthIdentity(hwfcMemberDb(), ''));"
        )
        self.assertEqual("NULL", printed)

    def testImportDuplicateCheckIgnoresBlankEmailAndDateOfBirth(self):
        self.sql(
            "UPDATE membership_applications SET last_name = 'Example' WHERE application_uuid = ?",
            (CONTACT_UUID,),
        )
        record = "['first_name' => 'Robin', 'last_name' => 'Example', 'date_of_birth' => '', 'email' => '']"
        printed = self.php(
            "require 'members/lib/memberImport.php'; "
            f"var_export(hwfcMemberImportExistingMatch(hwfcMemberDb(), {record}));"
        )
        self.assertEqual("NULL", printed)
        record = "['first_name' => 'Robin', 'last_name' => 'Example', 'date_of_birth' => '1960-01-01', 'email' => 'robin@example.invalid']"
        self.sql(
            "UPDATE membership_applications SET email = 'robin@example.invalid' WHERE application_uuid = ?",
            (CONTACT_UUID,),
        )
        printed = self.php(
            "require 'members/lib/memberImport.php'; "
            f"var_export(hwfcMemberImportExistingMatch(hwfcMemberDb(), {record}));"
        )
        self.assertEqual("'CCCCCCCCCC'", printed)

    ## criterion 3: identity-only edit

    def testContactEditSavesNameAndEmailWithValuesInHistory(self):
        browser = self.browser()
        page = browser.open(MEMBER_PAGE + CONTACT_UUID)[1]
        self.assertIn(
            'href="/admin/memberContactEdit.php?id=' + CONTACT_UUID + '"', page
        )
        before = self.record()

        status, _, headers = self.save(
            browser, {"last_name": "Example", "email": " Robin@Example.invalid "}
        )
        self.assertEqual(303, status)
        self.assertEqual(
            MEMBER_PAGE + CONTACT_UUID + "&tab=details", headers["Location"]
        )
        row = self.record()
        self.assertEqual(("Robin", "Example"), (row["first_name"], row["last_name"]))
        self.assertEqual("robin@example.invalid", row["email"])
        for column in (
            "phone",
            "address",
            "status",
            "date_of_birth",
            "admin_notes",
            "membership_id",
        ):
            self.assertEqual(before[column], row[column], column)
        self.assertNotEqual("test", row["updated_at"])

        events = self.audit()
        self.assertEqual(1, len(events))
        uuid, event, details = events[0]
        self.assertEqual((CONTACT_UUID, "member_details_updated"), (uuid, event))
        # The same History entry as Edit Details: old and new value per changed field.
        parsed = json.loads(details)
        self.assertEqual("local-development-admin", parsed["actor"])
        self.assertEqual("", parsed["membershipId"])
        self.assertIsNone(parsed["fromLastName"])
        self.assertEqual("Example", parsed["toLastName"])
        self.assertIsNone(parsed["fromEmailAddress"])
        self.assertEqual("robin@example.invalid", parsed["toEmailAddress"])
        self.assertNotIn("toFirstName", parsed, "unchanged fields are not recorded")
        self.assertNotIn("toTelephoneNumber", parsed)

        page = browser.open(headers["Location"])[1]
        self.assertIn("Contact details saved: Last name, Email address.", page)
        history = browser.open(MEMBER_PAGE + CONTACT_UUID + "&tab=history")[1]
        self.assertRegex(history, r"<dt>Last Name</dt>\s*<dd>Example</dd>")
        self.assertRegex(
            history, r"<dt>Email Address</dt>\s*<dd>robin@example.invalid</dd>"
        )

    def testContactEditValidationAndStaleSaves(self):
        browser = self.browser()
        before = self.record()
        for changes, message in [
            ({"first_name": ""}, "First name is required."),
            ({"email": "not-an-email"}, "Enter a valid email address."),
            ({"last_name": "x" * 101}, "Use 100 characters or fewer."),
        ]:
            status, page, _ = self.save(browser, changes)
            self.assertEqual(422, status, changes)
            self.assertIn(message, page)
        self.assertEqual(before, self.record())

        _, _, version = self.openForm(browser)
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900003' WHERE application_uuid = ?",
            (CONTACT_UUID,),
        )
        status, page, _ = self.save(browser, {"last_name": "Example"}, version=version)
        self.assertEqual(409, status)
        self.assertIn('value="07700 900003"', page)
        self.assertEqual("", self.record()["last_name"])
        self.assertEqual([], self.audit())

    def testContactEditNotOfferedForCompleteOrAcceptedRecords(self):
        self.sql(
            "UPDATE membership_applications SET status = 'Active', membership_id = 'HWFC-000010', last_name = 'Example', email = 'robin@example.invalid' WHERE application_uuid = ?",
            (CONTACT_UUID,),
        )
        browser = self.browser()
        page = browser.open(MEMBER_PAGE + CONTACT_UUID)[1]
        self.assertNotIn("memberContactEdit.php", page)
        status, _, headers = browser.open(CONTACT_EDIT)
        self.assertEqual(303, status)
        self.assertEqual(
            MEMBER_PAGE + CONTACT_UUID + "&tab=details", headers["Location"]
        )
        self.assertIn("only for Pending records", browser.open(headers["Location"])[1])

    def testContactEditRefusedWhenAcceptedAfterFormOpened(self):
        browser = self.browser()
        _, csrf, version = self.openForm(browser)
        # Accepted elsewhere after the form was opened: the save must not go through.
        self.sql(
            "UPDATE membership_applications SET status = 'Active', membership_id = 'HWFC-000011' WHERE application_uuid = ?",
            (CONTACT_UUID,),
        )
        status, _, headers = browser.open(
            "/admin/memberContactEdit.php",
            {
                "id": CONTACT_UUID,
                "csrf": csrf,
                "version": version,
                "first_name": "Robin",
                "last_name": "Example",
                "preferred_name": "",
                "email": "",
                "phone": "07700 900001",
            },
        )
        self.assertEqual(303, status)
        self.assertIn("only for Pending records", browser.open(headers["Location"])[1])
        self.assertEqual("", self.record()["last_name"])
        self.assertEqual([], self.audit())

    def testSharedEmailIsFlaggedButBlankEmailIsNot(self):
        browser = self.browser()
        status, _, headers = self.save(browser, {"last_name": "Example"})
        self.assertEqual(303, status)
        page = browser.open(headers["Location"])[1]
        self.assertNotIn("Another record has the same email address", page)

        status, _, headers = self.save(browser, {"email": "one@example.invalid"})
        self.assertEqual(303, status)
        self.assertIn(
            "Another record has the same email address",
            browser.open(headers["Location"])[1],
        )

    def testProtectedColumnsAreNotChangedByContactEdit(self):
        browser = self.browser()
        before = self.record()
        self.save(
            browser,
            {
                "last_name": "Example",
                "status": "Active",
                "membership_id": "HWFC-999999",
                "address": "changed",
                "date_of_birth": "1960-01-01",
                "admin_notes": "changed",
                "health_relevant": "yes",
            },
        )
        after = self.record()
        for column in (
            "status",
            "membership_id",
            "address",
            "date_of_birth",
            "admin_notes",
            "health_relevant",
        ):
            self.assertEqual(before[column], after[column], column)


if __name__ == "__main__":
    unittest.main()
