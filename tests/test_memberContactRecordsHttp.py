"""HTTP regression tests for REQ-015 member contact records (0.7a9).

Covers acceptance criterion 1 (blank email addresses never match), criterion 2 (Add Contact),
criterion 3 (the administrator's identity-only Edit Contact Details form for incomplete Pending
records), criterion 4 (shared telephone number warnings), criterion 5 (the phone contacts
vCard export), criterion 6 (the memberData.php data-protection command by name) and criterion 7
("Not supplied" for blank values).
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

    def testSharedEmailNeedsConfirmationButBlankEmailDoesNot(self):
        browser = self.browser()
        status, _, headers = self.save(browser, {"last_name": "Example"})
        self.assertEqual(303, status)
        page = browser.open(headers["Location"])[1]
        self.assertNotIn("email address is already held", page)

        before = self.record()
        status, page, _ = self.save(browser, {"email": " One@Example.invalid"})
        self.assertEqual(409, status)
        self.assertIn("This email address is already held by another record", page)
        self.assertIn("Synthetic Member (HWFC-000001, Active)", page)
        self.assertIn("neither member can sign in to My Membership", page)
        self.assertIn('name="confirmSharedEmail" value="one@example.invalid"', page)
        self.assertNotIn("confirmSharedPhone", page)
        self.assertEqual(before, self.record())

        status, _, headers = self.save(
            browser,
            {
                "email": "one@example.invalid",
                "confirmSharedEmail": "one@example.invalid",
            },
        )
        self.assertEqual(303, status)
        self.assertEqual("one@example.invalid", self.record()["email"])
        self.assertNotIn("same email address", browser.open(headers["Location"])[1])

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

    ## criterion 2: Add Contact

    def addContact(self, browser, changes=None):
        csrf = browser.csrf("/admin/memberContactAdd.php")
        data = {
            "csrf": csrf,
            "first_name": "Morgan",
            "last_name": "",
            "preferred_name": "",
            "email": "",
            "phone": "07700 900050",
            "source": "Club WhatsApp group",
        }
        data.update(changes or {})
        return browser.open("/admin/memberContactAdd.php", data)

    def mailLogs(self):
        return sorted(p.name for p in self.dbPath.parent.iterdir() if "mail" in p.name)

    def testAddContactCreatesPendingRecordWithHistory(self):
        browser = self.browser()
        self.assertIn(
            "/admin/memberContactAdd.php", browser.open("/admin/members.php")[1]
        )
        mailBefore = self.mailLogs()
        status, _, headers = self.addContact(browser)
        self.assertEqual(303, status)
        uuid = re.search(r"id=([a-f0-9]{32})&tab=details$", headers["Location"]).group(
            1
        )
        record = self.record(uuid)
        self.assertEqual("Pending", record["status"])
        self.assertEqual(
            ("Morgan", "", "", "07700 900050"),
            (
                record["first_name"],
                record["last_name"],
                record["email"],
                record["phone"],
            ),
        )
        self.assertIsNone(record["preferred_name"])
        self.assertIsNone(record["membership_id"])
        for column in (
            "date_of_birth",
            "address",
            "postcode",
            "emergency_name",
            "emergency_phone",
            "privacy_version",
        ):
            self.assertEqual("", record[column], column)
        self.assertIsNone(record["code_of_conduct_version"])
        self.assertIsNone(record["code_of_conduct_accepted_at"])
        self.assertNotIn("07700", record["admin_notes"])

        history = [row for row in self.audit() if row[0] == uuid]
        self.assertEqual(1, len(history))
        self.assertEqual("member_contact_created", history[0][1])
        details = json.loads(history[0][2])
        self.assertEqual("Club WhatsApp group", details["source"])
        self.assertIn("actor", details)
        self.assertNotIn("07700", history[0][2])
        self.assertNotIn("900050", history[0][2])

        # No email is sent, and the record opens with Edit Contact Details on offer.
        self.assertEqual(mailBefore, self.mailLogs())
        self.assertFalse(self.mail.exists())
        status, page, _ = browser.open(headers["Location"])
        self.assertEqual(200, status)
        self.assertIn("Contact added as a Pending record", page)
        self.assertIn("memberContactEdit.php?id=" + uuid, page)
        status, history, _ = browser.open(MEMBER_PAGE + uuid + "&tab=history")
        self.assertEqual(200, status)
        self.assertIn("Member Contact Created", history)
        self.assertIn("Club WhatsApp group", history)
        self.assertNotIn("900050", history)
        # Accepting it later is treated like an imported member: no new-member payment prompt.
        self.assertEqual(
            "1",
            self.php(
                "require 'members/lib/memberContacts.php'; echo (int) memberRecordFromOtherSource(hwfcMemberDb(), '"
                + uuid
                + "');"
            ),
        )

    def testAddContactKeepsOptionalDetails(self):
        browser = self.browser()
        status, _, headers = self.addContact(
            browser,
            {
                "last_name": "Example",
                "preferred_name": "Mo",
                "email": " Morgan@Example.INVALID ",
            },
        )
        self.assertEqual(303, status)
        record = self.record(
            re.search(r"id=([a-f0-9]{32})", headers["Location"]).group(1)
        )
        self.assertEqual(
            ("Example", "Mo", "morgan@example.invalid"),
            (record["last_name"], record["preferred_name"], record["email"]),
        )

    def testAddContactValidation(self):
        browser = self.browser()
        before = len(self.audit())
        for changes, message in (
            ({"first_name": " "}, "First name is required."),
            ({"phone": ""}, "Telephone number is required."),
            ({"source": ""}, "Say where these details came from."),
            ({"email": "not-an-email"}, "Enter a valid email address."),
            ({"last_name": "x" * 101}, "Use 100 characters or fewer."),
        ):
            status, page, _ = self.addContact(browser, changes)
            self.assertEqual(422, status, changes)
            self.assertIn(message, page)
            self.assertIn(
                'value="07700 900050"' if "phone" not in changes else 'value=""', page
            )
        self.assertEqual(before, len(self.audit()))
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            self.assertEqual(
                0,
                db.execute(
                    "SELECT COUNT(*) FROM membership_applications WHERE first_name = 'Morgan'"
                ).fetchone()[0],
            )

    def testAddContactRejectsMissingCsrf(self):
        browser = self.browser()
        browser.csrf("/admin/memberContactAdd.php")
        status, _, _ = browser.open(
            "/admin/memberContactAdd.php",
            {
                "csrf": "wrong",
                "first_name": "Morgan",
                "phone": "07700 900050",
                "source": "x",
            },
        )
        self.assertEqual(400, status)

    ## criterion 4: shared telephone numbers

    def testPhoneNumbersCompareIgnoringSpacesAndUkPrefix(self):
        keys = self.php(
            "require 'members/lib/memberDb.php'; foreach (['07700 900001', '+44 7700 900001', '+447700900001', '0044 7700 900001', '+44 (0) 7700 900001', '07700-900-001', ' ', '028 9000 0000'] as $p) { echo hwfcMemberPhoneKey($p), '|'; }"
        )
        self.assertEqual(
            "07700900001|07700900001|07700900001|07700900001|07700900001|07700900001||02890000000|",
            keys,
        )

    def testAddContactWarnsAboutSharedTelephone(self):
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900050', last_name = 'Holder' WHERE application_uuid = 'member-one'"
        )
        browser = self.browser()
        status, page, _ = self.addContact(browser, {"phone": "+44 7700 900050"})
        self.assertEqual(409, status)
        self.assertIn("Nothing has been saved yet.", page)
        self.assertIn("Synthetic Holder (HWFC-000001, Active)", page)
        self.assertIn(MEMBER_PAGE + "member-one&amp;tab=details", page)
        self.assertIn('value="+44 7700 900050"', page)
        self.assertNotIn("Morgan", [r["first_name"] for r in self.allRecords()])

        # A confirmation given for one number does not carry over to another shared number.
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900051' WHERE application_uuid = 'member-two'"
        )
        status, page, _ = self.addContact(
            browser, {"phone": "07700 900051", "confirmSharedPhone": "07700900050"}
        )
        self.assertEqual(409, status)
        self.assertIn("(HWFC-000002, Lapsed)", page)

        status, _, headers = self.addContact(
            browser, {"phone": "+44 7700 900050", "confirmSharedPhone": "07700900050"}
        )
        self.assertEqual(303, status)
        uuid = re.search(r"id=([a-f0-9]{32})", headers["Location"]).group(1)
        self.assertEqual("+44 7700 900050", self.record(uuid)["phone"])

    def testAddContactWarnsAboutSharedEmailAndTelephoneTogether(self):
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900050' WHERE application_uuid = 'member-one'"
        )
        browser = self.browser()
        shared = {"email": "shared@example.invalid"}
        status, page, _ = self.addContact(browser, shared)
        self.assertEqual(409, status)
        self.assertIn("This telephone number is already held by another record", page)
        self.assertIn("This email address is already held by 2 other records", page)
        self.assertIn('name="confirmSharedPhone" value="07700900050"', page)
        self.assertIn('name="confirmSharedEmail" value="shared@example.invalid"', page)

        # Confirming one still asks about the other; a confirmation for another address does not count.
        status, page, _ = self.addContact(
            browser,
            dict(
                shared,
                confirmSharedPhone="07700900050",
                confirmSharedEmail="other@example.invalid",
            ),
        )
        self.assertEqual(409, status)
        self.assertNotIn("This telephone number is already held", page)
        self.assertIn("This email address is already held", page)
        self.assertNotIn("Morgan", [r["first_name"] for r in self.allRecords()])

        status, _, headers = self.addContact(
            browser,
            dict(
                shared,
                confirmSharedPhone="07700900050",
                confirmSharedEmail="shared@example.invalid",
            ),
        )
        self.assertEqual(303, status)
        page = browser.open(headers["Location"])[1]
        self.assertIn(
            "Contact added as a Pending record. No email has been sent.", page
        )
        self.assertNotIn("same email address", page)

    def testContactEditWarnsWhenTelephoneChangesToAShared(self):
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900060' WHERE application_uuid = 'member-one'"
        )
        browser = self.browser()
        status, page, _ = self.save(
            browser, {"phone": "07700900060", "last_name": "Example"}
        )
        self.assertEqual(409, status)
        self.assertIn("Synthetic Member (HWFC-000001, Active)", page)
        self.assertIn('value="Example"', page)
        self.assertEqual(
            ("", "07700 900001"), (self.record()["last_name"], self.record()["phone"])
        )
        self.assertEqual([], self.audit())

        status, _, _ = self.save(
            browser, {"phone": "07700900060", "confirmSharedPhone": "07700900060"}
        )
        self.assertEqual(303, status)
        self.assertEqual("07700900060", self.record()["phone"])

        # Only a change of number is checked: re-spacing it or editing other fields is not.
        status, _, _ = self.save(
            browser, {"phone": "07700 900 060", "last_name": "Example"}
        )
        self.assertEqual(303, status)
        self.assertEqual("Example", self.record()["last_name"])

    def testImportPreviewFlagsSharedTelephone(self):
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900070' WHERE application_uuid = 'member-one'"
        )
        result = self.php(
            "require 'members/lib/memberImport.php';"
            "$c = [['rowNumber' => 2, 'result' => 'New', 'messages' => [], 'record' => ['phone' => '+44 7700 900070']],"
            " ['rowNumber' => 3, 'result' => 'New', 'messages' => [], 'record' => ['phone' => '07700 900071']],"
            " ['rowNumber' => 4, 'result' => 'New', 'messages' => [], 'record' => ['phone' => '07700900071']],"
            " ['rowNumber' => 5, 'result' => 'Duplicate', 'messages' => [], 'record' => ['phone' => '07700 900070']],"
            " ['rowNumber' => 6, 'result' => 'Update', 'messages' => [], 'update' => ['uuid' => 'member-one', 'set' => ['phone' => '07700 900072']]],"
            " ['rowNumber' => 7, 'result' => 'Update', 'messages' => [], 'update' => ['uuid' => 'member-two', 'set' => ['phone' => '07700 900070']]]];"
            "echo json_encode(hwfcMemberImportMarkSharedPhones(hwfcMemberDb(), $c));"
        )
        rows = {row["rowNumber"]: row for row in json.loads(result)}
        self.assertTrue(rows[2]["sharedPhone"])
        self.assertIn("Synthetic Member (HWFC-000001, Active)", rows[2]["messages"][0])
        self.assertNotIn("sharedPhone", rows[3])
        self.assertTrue(rows[4]["sharedPhone"])
        self.assertIn("spreadsheet row 3", rows[4]["messages"][0])
        self.assertNotIn("sharedPhone", rows[5], "skipped rows are not checked")
        self.assertNotIn("sharedPhone", rows[6], "a new number of its own")
        self.assertTrue(rows[7]["sharedPhone"])
        self.assertIn("HWFC-000001", rows[7]["messages"][0])

    def allRecords(self):
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            db.row_factory = sqlite3.Row
            return [
                dict(r) for r in db.execute("SELECT * FROM membership_applications")
            ]

    ## criterion 5: phone contacts export

    def exportContacts(self, browser):
        csrf = browser.csrf("/admin/memberImport.php")
        return browser.open(
            "/admin/memberImport.php", {"csrf": csrf, "action": "contacts"}
        )

    def testContactsExportIncludesPendingAndActiveWithTelephone(self):
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900011', last_name = 'Active; One' WHERE application_uuid = 'member-one'"
        )
        self.sql(
            "UPDATE membership_applications SET phone = '07700 900012' WHERE application_uuid = 'member-two'"
        )
        self.sql(
            INSERT,
            (
                ACTIVE_UUID,
                None,
                "Rory",
                "Rejected",
                "rory@example.invalid",
                "Rejected",
                "",
                "",
                "07700 900013",
                None,
            ),
        )
        browser = self.browser()
        status, body, headers = self.exportContacts(browser)
        self.assertEqual(200, status)
        self.assertTrue(headers["Content-Type"].startswith("text/vcard"))
        self.assertRegex(
            headers["Content-Disposition"],
            r'attachment; filename="\d{8} HWFC Contacts\.vcf"',
        )
        cards = re.findall(r"BEGIN:VCARD\r\n.*?END:VCARD\r\n", body, re.S)
        self.assertEqual(2, len(cards))
        self.assertEqual("".join(cards), body)

        robin = next(card for card in cards if "FN:Robin" in card)
        self.assertIn("VERSION:3.0\r\n", robin)
        self.assertIn("N:;Robin;;;\r\n", robin)
        self.assertIn("FN:Robin\r\n", robin)
        self.assertIn("ORG:HWFC\r\n", robin)
        self.assertIn("TEL;TYPE=CELL:07700 900001\r\n", robin)
        self.assertNotIn("EMAIL", robin)
        self.assertIn("UID:urn:uuid:cccccccc-cccc-cccc-cccc-cccccccccccc\r\n", robin)

        active = next(card for card in cards if "900011" in card)
        self.assertIn("N:Active\\; One;Synthetic;;;\r\n", active)
        self.assertIn("FN:Synthetic Active\\; One\r\n", active)
        self.assertIn("EMAIL;TYPE=INTERNET:one@example.invalid\r\n", active)
        self.assertIn("ORG:HWFC\r\n", active)

        # No emergency contacts recorded: no note.
        self.assertNotIn("NOTE", robin)

        # Lapsed and Rejected records are left out.
        self.assertNotIn("900012", body)
        self.assertNotIn("900013", body)

    def testContactsExportPutsEmergencyContactsInTheNote(self):
        self.sql(
            """UPDATE membership_applications SET phone = '07700 900011',
            emergency_name = 'Jo Example', emergency_relationship = 'Wife, carer',
            emergency_phone = '07700 900002', second_emergency_name = 'Sam Example',
            second_emergency_relationship = '', second_emergency_phone = '07700 900003'
            WHERE application_uuid = 'member-one'"""
        )
        self.sql(
            "UPDATE membership_applications SET emergency_phone = '07700 900004' WHERE application_uuid = ?",
            (CONTACT_UUID,),
        )
        body = self.exportContacts(self.browser())[1]
        unfolded = body.replace("\r\n ", "")
        self.assertIn(
            "NOTE:Emergency contact: Jo Example (Wife\\, carer) 07700 900002"
            "\\nSecond emergency contact: Sam Example 07700 900003\r\n",
            unfolded,
        )
        self.assertIn(
            "NOTE:Emergency contact: Name not supplied 07700 900004\r\n", unfolded
        )
        for line in body.encode("utf-8").split(b"\r\n"):
            self.assertLessEqual(len(line), 75)

    def testContactsExportSummaryCountsRecordsWithoutTelephone(self):
        page = self.browser().open("/admin/memberImport.php")[1]
        self.assertIn("Export Phone Contacts", page)
        # Robin has a number; the four Pending and Active base records have none.
        # Lapsed (member-two) is not counted at all.
        self.assertRegex(page, r"Contacts To Export</span><strong>1</strong>")
        self.assertRegex(
            page, r"Left Out: No Telephone Number</span><strong>4</strong>"
        )
        self.assertIn("4 Pending or Active records have no telephone number", page)

    def testContactsExportFoldsLongLines(self):
        self.sql(
            "UPDATE membership_applications SET last_name = ? WHERE application_uuid = ?",
            ("Ó" * 60, CONTACT_UUID),
        )
        body = self.exportContacts(self.browser())[1]
        raw = body.encode("utf-8")
        for line in raw.split(b"\r\n"):
            self.assertLessEqual(len(line), 75)
            line.decode("utf-8")  # no character split across a fold
        unfolded = body.replace("\r\n ", "")
        self.assertIn("FN:Robin " + "Ó" * 60 + "\r\n", unfolded)

    ## criterion 6: the data-protection command finds one record by name

    def memberData(self, *args):
        env = dict(os.environ, HWFC_MEMBER_DB=str(self.dbPath))
        return subprocess.run(
            [PHP, str(ROOT / "members/bin/memberData.php"), *args],
            cwd=ROOT,
            env=env,
            capture_output=True,
            text=True,
        )

    def addPerson(self, uuid, first, last, preferred=None, email=""):
        self.sql(
            INSERT.replace("admin_notes)", "admin_notes, preferred_name)").replace(
                "?)", "?, ?)"
            ),
            (uuid, None, first, last, email, "Pending", "", "", "", "", preferred),
        )

    def testMemberDataExportsRecordWithoutEmailByName(self):
        result = self.memberData("export", "--name=  robin ")
        self.assertEqual(0, result.returncode, result.stderr)
        records = json.loads(result.stdout)["records"]
        self.assertEqual([CONTACT_UUID], [r["application_uuid"] for r in records])
        self.assertEqual("", records[0]["email"])
        self.assertIn("audit", records[0])

    def testMemberDataMatchesPreferredNameAndIgnoresCaseAndSpaces(self):
        self.addPerson("e" * 32, "Roberta", "Quill", preferred="Bobbie")
        for name in ("Roberta Quill", "BOBBIE   quill"):
            result = self.memberData("export", "--name", name)
            self.assertEqual(0, result.returncode, result.stderr)
            self.assertEqual(
                "e" * 32, json.loads(result.stdout)["records"][0]["application_uuid"]
            )
        self.assertEqual(1, self.memberData("export", "--name=Roberta").returncode)

    def testMemberDataRefusesWhenSeveralRecordsMatch(self):
        before = self.allRecords()
        for args in (
            ("export", "--name=Synthetic Member"),
            ("delete", "--name=Synthetic Member", "--confirm"),
            (
                "correct",
                "--email=shared@example.invalid",
                "--field=phone",
                "--value=07700 900999",
                "--confirm",
            ),
        ):
            result = self.memberData(*args)
            self.assertEqual(1, result.returncode)
            self.assertEqual("", result.stdout)
            self.assertIn("records match, so nothing has been done", result.stderr)
        self.assertIn("--uuid=shared-one", result.stderr)
        self.assertIn("--uuid=shared-two", result.stderr)
        self.assertEqual(before, self.allRecords())
        self.assertEqual([], self.audit())

    def testMemberDataByUuidWhenNamesRepeat(self):
        result = self.memberData("export", "--uuid=member-two")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(
            "member-two", json.loads(result.stdout)["records"][0]["application_uuid"]
        )

    def testMemberDataCorrectIsDryRunUntilConfirmed(self):
        args = ("correct", "--name=Robin", "--field=phone", "--value=07700 900555")
        result = self.memberData(*args)
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn("Dry run: would correct phone for Robin", result.stdout)
        self.assertEqual("07700 900001", self.record()["phone"])
        result = self.memberData(*args, "--confirm")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual("07700 900555", self.record()["phone"])
        self.assertEqual(
            [(CONTACT_UUID, "data_corrected", '{"field":"phone"}')], self.audit()
        )

    def testMemberDataCorrectableFieldsAreRealColumns(self):
        result = self.memberData(
            "correct",
            "--name=Robin",
            "--field=membership_section",
            "--value=x",
            "--confirm",
        )
        self.assertEqual(2, result.returncode)
        self.assertIn("not permitted", result.stderr)
        for field in ("status", "membership_id", "application_uuid"):
            self.assertEqual(
                2,
                self.memberData(
                    "correct", "--name=Robin", f"--field={field}", "--value=x"
                ).returncode,
            )
        listed = (
            re.search(r"Correctable fields: (.*)", self.memberData().stderr)
            .group(1)
            .split(", ")
        )
        with closing(sqlite3.connect(str(self.dbPath))) as db:
            columns = {
                row[1]
                for row in db.execute("PRAGMA table_info(membership_applications)")
            }
        self.assertTrue(listed)
        self.assertEqual([], [f for f in listed if f not in columns])
        result = self.memberData(
            "correct",
            "--name=Robin",
            "--field=second_emergency_relationship",
            "--value=Friend",
            "--confirm",
        )
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual("Friend", self.record()["second_emergency_relationship"])

    def testMemberDataDeleteIsDryRunUntilConfirmed(self):
        result = self.memberData("delete", "--name=Robin")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn("Dry run: would delete", result.stdout)
        self.assertEqual("Robin", self.record()["first_name"])
        result = self.memberData("delete", "--name=Robin", "--confirm")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertNotIn(
            CONTACT_UUID, [r["application_uuid"] for r in self.allRecords()]
        )
        self.assertEqual(
            [(CONTACT_UUID, "personal_data_deleted")], [a[:2] for a in self.audit()]
        )

    def testMemberDataNeedsExactlyOneSearch(self):
        for args in (
            ("export",),
            ("export", "--name=Robin", "--email=one@example.invalid"),
            ("export", "--name="),
            ("export", "--surname=Robin"),
            ("purge", "--name=Robin"),
        ):
            self.assertEqual(2, self.memberData(*args).returncode, args)
        result = self.memberData("export", "--name=Nobody Here")
        self.assertEqual(1, result.returncode)
        self.assertIn("No membership record matches", result.stderr)

    ## criterion 7: blank values show "Not supplied"

    def testMemberPageShowsNotSuppliedForBlankValues(self):
        browser = self.browser()
        status, page, _ = browser.open(MEMBER_PAGE + CONTACT_UUID + "&tab=details")
        self.assertEqual(200, status)
        for label in (
            "Last Name",
            "Date Of Birth",
            "Home Address",
            "Postcode",
            "Email",
            "Preferred Contact",
        ):
            self.assertRegex(page, r"<dt>" + label + r"</dt>\s*<dd>Not supplied</dd>")
        self.assertRegex(page, r"<dt>Telephone</dt>\s*<dd>07700 900001</dd>")
        status, page, _ = browser.open(
            MEMBER_PAGE + CONTACT_UUID + "&tab=dataProtection"
        )
        self.assertEqual(200, status)
        self.assertRegex(
            page, r"<dt>Privacy Notice Version</dt>\s*<dd>Not supplied</dd>"
        )

    def testMemberListShowsNotSuppliedAndSortsBlanksLast(self):
        status, page, _ = self.browser().open("/admin/members.php")
        self.assertEqual(200, status)
        row = re.search(
            r"<tr[^>]*member\.php\?id=" + CONTACT_UUID + r".*?</tr>", page, re.S
        ).group(0)
        self.assertIn('<td data-sort-value="">Not supplied</td>', row)
        self.assertIn('<td data-sort-value="07700 900001">07700 900001</td>', row)

    def testHistoryEventWithoutDetailsShowsNotSupplied(self):
        self.sql(
            "INSERT INTO membership_audit (application_uuid, event_type, event_at, details) VALUES (?, 'application_submitted', '2026-01-01T10:00:00Z', NULL), (?, 'data_corrected', '2026-01-02T10:00:00Z', '')",
            (CONTACT_UUID, CONTACT_UUID),
        )
        status, page, _ = self.browser().open(
            MEMBER_PAGE + CONTACT_UUID + "&tab=history"
        )
        self.assertEqual(200, status)
        self.assertEqual(2, page.count('<td colspan="2">Not supplied</td>'))


if __name__ == "__main__":
    unittest.main()
