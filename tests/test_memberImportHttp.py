"""Real PHP HTTP pipeline for the admin member import (REQ-004 import, REQ-006 admin page).
Run: HWFC_TEST_PHP=php python3 tests/test_memberImportHttp.py
Uses synthetic member data only.
"""

import csv
import html
import http.cookiejar
import io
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
import uuid
import zipfile
import zlib
from xml.sax.saxutils import escape
from httpTestCompat import legacyMemberColumnRemove

ROOT = Path(__file__).resolve().parents[1]

HEADERS = [
    "Timestamp",
    "Full name",
    "Preferred name (if different)",
    "Date of birth",
    "Home address",
    "Postcode",
    "Telephone number",
    "Email address",
    "Preferred method of contact",
    "Emergency contact full name",
    "Relationship to you",
    "Emergency contact telephone number",
    "Second emergency contact name",
    "Second emergency contact telephone number",
    "Do you have a medical condition that may affect your participation or require assistance?",
    "If yes, what would you like us to know?",
    "Do you have any allergies that may require emergency assistance?",
    "If yes, please provide relevant allergy details.",
    "Do you carry emergency medication that we should know about?",
    "If yes, what is it and where is it kept during sessions?",
    "Do you have any mobility, balance, hearing or sight requirements we should accommodate?",
    "Is there anything else that would help us support you safely?",
    "Membership type",
    "Would you like to receive club news and updates?",
    "Are you happy to be added to the club WhatsApp group?",
    "Can we use photographs or videos featuring you on our social media or website?",
    "Would you be interested in helping with club activities or events?",
    "I confirm that the information I have provided is accurate.",
    "I will inform the club if my emergency contacts or relevant health information change.",
    "I understand that walking football is a physical activity and that I should seek medical advice if I am unsure whether I can participate safely.",
    "I acknowledge that I have been provided with the club privacy notice.",
    "Email Address",
]


EXPORT_EXTRA = [
    "Member since",
    "Membership start date",
    "Membership ID",
    "Status",
    "Membership expiry date",
    "Second emergency contact relationship",
    "Application reference",
]


def member(full_name, email, dob_serial, **overrides):
    row = {
        "Timestamp": 46322.5,
        "Full name": full_name,
        "Date of birth": dob_serial,
        "Home address": "1 Test Street, Testtown",
        "Postcode": "bt00 1aa",
        # A different fictional number per person, so rows are not flagged as sharing one.
        "Telephone number": "07000 %06d" % (zlib.crc32(email.encode()) % 1000000),
        "Email address": email,
        "Preferred method of contact": "WhatsApp",
        "Emergency contact full name": "Test Contact",
        "Relationship to you": "Friend",
        "Emergency contact telephone number": "07000 000001",
        HEADERS[14]: "No",
        HEADERS[16]: "No",
        HEADERS[18]: "No",
        HEADERS[20]: "No",
        HEADERS[21]: "N/A",
        "Membership type": "Playing member",
        HEADERS[23]: "Yes",
        HEADERS[24]: "Yes",
        HEADERS[25]: "Yes",
        HEADERS[26]: "Maybe",
        HEADERS[27]: "I confirm",
        HEADERS[28]: "I confirm",
        HEADERS[29]: "I confirm",
        HEADERS[30]: "I confirm",
    }
    row.update(overrides)
    return [row.get(heading, "") for heading in HEADERS]


ROWS = [
    member(
        "Alex Example",
        "Alex@Example.TEST",
        20000,
        **{
            HEADERS[14]: "Yes",
            HEADERS[15]: "Test condition <b>\nSecond line",
            HEADERS[18]: "Yes",
            HEADERS[19]: "Test inhaler\nIn kit bag",
            "Preferred method of contact": "Text message",
            "Can we use photographs or videos featuring you on our social media or website?": "Please ask me first",
        },
    ),
    member(
        "Sam Van OHara",
        "sam@example.test",
        21000,
        **{
            "Second emergency contact name": "Second Contact",
            "Second emergency contact telephone number": "07000 000002",
        },
    ),
    member("Alex Example", "alex@example.test", 20000),
    member("Robin Missing", "robin@ example.test", ""),
]


def columnLetters(index):
    letters = ""
    index += 1
    while index:
        index, remainder = divmod(index - 1, 26)
        letters = chr(65 + remainder) + letters
    return letters


def buildXlsx(rows):
    strings = []

    def cell(ref, value):
        if value == "":
            return ""
        if isinstance(value, (int, float)):
            return f'<c r="{ref}"><v>{value}</v></c>'
        strings.append(value)
        return f'<c r="{ref}" t="s"><v>{len(strings) - 1}</v></c>'

    sheet_rows = []
    for row_index, row in enumerate([HEADERS] + rows, start=1):
        cells = "".join(
            cell(f"{columnLetters(i)}{row_index}", value) for i, value in enumerate(row)
        )
        sheet_rows.append(f'<row r="{row_index}">{cells}</row>')
    shared = "".join(
        f'<si><t xml:space="preserve">{escape(s)}</t></si>' for s in strings
    )
    main = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    rel = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", zipfile.ZIP_DEFLATED) as archive:
        archive.writestr(
            "[Content_Types].xml",
            '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
        )
        archive.writestr(
            "xl/workbook.xml",
            f'<?xml version="1.0"?><workbook xmlns="{main}" xmlns:r="{rel}"><sheets><sheet name="Form Responses 1" sheetId="1" r:id="rId7"/></sheets></workbook>',
        )
        archive.writestr(
            "xl/_rels/workbook.xml.rels",
            '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Target="worksheets/sheet1.xml" Id="rId7" Type="worksheet"/></Relationships>',
        )
        archive.writestr(
            "xl/sharedStrings.xml",
            f'<?xml version="1.0"?><sst xmlns="{main}">{shared}</sst>',
        )
        archive.writestr(
            "xl/worksheets/sheet1.xml",
            f'<?xml version="1.0"?><worksheet xmlns="{main}"><sheetData>{"".join(sheet_rows)}</sheetData></worksheet>',
        )
    return buffer.getvalue()


def buildCsv(rows, start_dates=None):
    out = io.StringIO()
    writer = csv.writer(out)
    writer.writerow(HEADERS + (["Membership start date"] if start_dates else []))
    for index, row in enumerate(rows):
        values = list(row) + ([start_dates[index]] if start_dates else [])
        values[0] = "27/10/2026 12:00:00"
        values[3] = "15/03/1955" if values[3] != "" else ""
        writer.writerow(values)
    return ("﻿" + out.getvalue()).encode("utf-8")


class MemberImportHttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory(prefix="hwfc-member-import-")
        cls.private = Path(cls.temp.name)
        cls.db_path = cls.private / "members.sqlite"
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        cls.url = f"http://127.0.0.1:{port}"
        env = dict(os.environ, HWFC_MEMBER_DB=str(cls.db_path), HWFC_ADMIN_DEV_MODE="1")
        cls.log = (cls.private / "server.log").open("w")
        cls.proc = subprocess.Popen(
            [
                os.environ.get("HWFC_TEST_PHP", "php"),
                "-d",
                f"session.save_path={cls.private}",
                "-S",
                f"127.0.0.1:{port}",
                "-t",
                str(ROOT),
            ],
            env=env,
            stdout=cls.log,
            stderr=cls.log,
        )
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.url + "/admin/memberImport.php")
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
        if self.db_path.exists():
            with sqlite3.connect(str(self.db_path)) as db:
                db.execute("DELETE FROM membership_audit")
                db.execute("DELETE FROM membership_applications")
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
        )

    def get(self, path="/admin/memberImport.php"):
        with self.opener.open(self.url + path) as response:
            return html.unescape(response.read().decode())

    def csrf(self):
        return re.search(r'name="csrf" value="([^"]+)"', self.get()).group(1)

    def post(self, fields, file_name=None, content=b""):
        boundary = uuid.uuid4().hex
        body = b""
        for name, value in fields.items() if isinstance(fields, dict) else fields:
            body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
        if file_name is not None:
            body += (
                f'--{boundary}\r\nContent-Disposition: form-data; name="memberSpreadsheet"; filename="{file_name}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()
                + content
                + b"\r\n"
            )
        body += f"--{boundary}--\r\n".encode()
        request = urllib.request.Request(
            self.url + "/admin/memberImport.php",
            data=body,
            headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
        )
        with self.opener.open(request) as response:
            return html.unescape(response.read().decode())

    def upload(
        self, content, file_name="Member Responses.xlsx", default_start="", update=False
    ):
        fields = {
            "csrf": self.csrf(),
            "action": "preview",
            "defaultStartDate": default_start,
        }
        if update:
            fields["updateExisting"] = "1"
        return self.post(fields, file_name, content)

    def commit(self, rows=None):
        page = self.get()
        if rows is None:
            rows = re.findall(r'name="rows\[\]" value="(\d+)"', page)
        csrf = re.search(r'name="csrf" value="([^"]+)"', page).group(1)
        return self.post(
            [("csrf", csrf), ("action", "commit")]
            + [("rows[]", str(row)) for row in rows]
        )

    def accept(self, email, membership_id):
        with sqlite3.connect(str(self.db_path)) as db:
            db.execute(
                "UPDATE membership_applications SET status = 'Active', membership_id = ? WHERE email = ?",
                (membership_id, email),
            )

    def audit(self, event):
        with sqlite3.connect(str(self.db_path)) as db:
            return [
                row[0]
                for row in db.execute(
                    "SELECT details FROM membership_audit WHERE event_type = ?",
                    (event,),
                )
            ]

    def members(self):
        if not self.db_path.exists():
            return {}
        with sqlite3.connect(str(self.db_path)) as db:
            db.row_factory = sqlite3.Row
            return {
                r["email"]: dict(r)
                for r in db.execute("SELECT * FROM membership_applications")
            }

    def testXlsxPreviewCommitAndReimportIsNonDestructive(self):
        page = self.upload(buildXlsx(ROWS), default_start="2026-11-01")
        self.assertIn("Apply <span data-selected-count>3</span> Selected Rows", page)
        self.assertIn("alex@example.test", page)
        self.assertNotIn("Alex@Example.TEST", page)
        self.assertIn("Repeats spreadsheet row 2.", page)
        self.assertIn(
            "Date of birth is missing; 01/01/1970 will be used until it is amended.",
            page,
        )
        self.assertNotIn("Test condition", page)
        self.assertEqual(self.members(), {})

        page = self.commit()
        self.assertIn(
            "3 new member records imported as Pending. 0 existing member records updated.",
            page,
        )
        members = self.members()
        self.assertEqual(
            set(members),
            {"alex@example.test", "sam@example.test", "robin@example.test"},
        )
        self.assertEqual(members["robin@example.test"]["date_of_birth"], "1970-01-01")
        self.assertIn(
            "01/01/1970 is a placeholder", members["robin@example.test"]["admin_notes"]
        )
        alex, sam = members["alex@example.test"], members["sam@example.test"]
        self.assertEqual(
            (alex["first_name"], alex["last_name"], alex["status"]),
            ("Alex", "Example", "Pending"),
        )
        self.assertEqual((sam["first_name"], sam["last_name"]), ("Sam Van", "O'Hara"))
        self.assertEqual(
            (alex["membership_start_date"], alex["membership_expiry_date"]),
            ("2026-11-01", "2027-10-31"),
        )
        self.assertEqual(alex["date_of_birth"], "1954-10-03")
        self.assertEqual(alex["postcode"], "BT00 1AA")
        self.assertEqual(alex["preferred_contact"], "text")
        self.assertEqual(alex["photo_consent"], 0)
        self.assertEqual(sam["photo_consent"], 1)
        self.assertEqual(alex["health_relevant"], 1)
        self.assertEqual(
            alex["health_details"],
            "Medical condition: Test condition <b>\nSecond line\nEmergency medication: Test inhaler\nIn kit bag",
        )
        self.assertEqual((sam["health_relevant"], sam["health_details"]), (0, None))
        self.assertEqual(
            alex["admin_notes"],
            "Imported from the Member Responses Google Form (spreadsheet row 2).",
        )
        self.assertEqual(
            alex["form_answers"],
            "\n".join(
                [
                    "Membership type: Playing member",
                    "Club news and updates: Yes",
                    "Club WhatsApp group: Yes",
                    "Photographs or videos: Please ask me first",
                    "Helping with club activities: Maybe",
                    "Information accurate: I confirm",
                    "Will report changes: I confirm",
                    "Physical activity understood: I confirm",
                    "Privacy notice acknowledged: I confirm",
                ]
            ),
        )
        page = self.get("/admin/member.php?id=" + alex["application_uuid"])
        self.assertIn("Form Answers", page)
        self.assertIn("Photographs or videos: Please ask me first", page)
        self.assertRegex(page, r"<dt>Preferred Contact</dt>\s*<dd>Text Message</dd>")
        page = self.get("/admin/member.php?id=" + sam["application_uuid"])
        self.assertRegex(page, r"<dt>Preferred Contact</dt>\s*<dd>WhatsApp</dd>")
        self.assertNotIn("Whatsapp", page)
        self.assertEqual(sam["second_emergency_name"], "Second Contact")
        self.assertIsNone(alex["membership_id"])
        with sqlite3.connect(str(self.db_path)) as db:
            self.assertEqual(
                db.execute(
                    "SELECT count(*) FROM membership_audit WHERE event_type = 'member_imported'"
                ).fetchone()[0],
                3,
            )

        with sqlite3.connect(str(self.db_path)) as db:
            db.execute(
                "UPDATE membership_applications SET phone = 'kept' WHERE email = 'alex@example.test'"
            )
        page = self.upload(buildXlsx(ROWS))
        self.assertNotIn("Selected Row", page)
        self.assertIn("Matches existing member", page)
        self.assertEqual(self.members()["alex@example.test"]["phone"], "kept")

    def testCsvDownloadIsAccepted(self):
        self.upload(
            buildCsv(ROWS[:2], ["01/12/2026", ""]),
            "Member Responses - Form Responses 1.csv",
            default_start="2026-11-01",
        )
        self.commit()
        members = self.members()
        self.assertEqual(len(members), 2)
        self.assertEqual(
            members["alex@example.test"]["membership_start_date"], "2026-12-01"
        )
        self.assertEqual(
            members["sam@example.test"]["membership_start_date"], "2026-11-01"
        )
        self.assertEqual(members["sam@example.test"]["date_of_birth"], "1955-03-15")

    def testWrongTemplateAndCancelChangeNothing(self):
        page = self.upload(b"Name,Email\nA Person,a@example.test\n", "other.csv")
        self.assertIn("does not match the member responses template", page)
        self.upload(buildXlsx(ROWS))
        page = self.post({"csrf": self.csrf(), "action": "cancel"})
        self.assertIn("No member records were changed.", page)
        self.assertEqual(self.members(), {})

    def export(self, file_name=None, with_disposition=False):
        fields = {"csrf": self.csrf(), "action": "export"}
        if file_name is not None:
            fields["exportFileName"] = file_name
        boundary = uuid.uuid4().hex
        body = (
            "".join(
                f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'
                for k, v in fields.items()
            )
            + f"--{boundary}--\r\n"
        )
        request = urllib.request.Request(
            self.url + "/admin/memberImport.php",
            data=body.encode(),
            headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
        )
        with self.opener.open(request) as response:
            self.assertEqual(response.headers.get_content_type(), "text/csv")
            self.assertIn("attachment;", response.headers["Content-Disposition"])
            content = response.read()
            return (
                (content, response.headers["Content-Disposition"])
                if with_disposition
                else content
            )

    @staticmethod
    def rowsOf(content):
        rows = list(csv.reader(io.StringIO(content.decode("utf-8-sig"))))
        return rows[0], [dict(zip(rows[0], row)) for row in rows[1:]]

    @staticmethod
    def toCsv(heading, records):
        out = io.StringIO()
        writer = csv.writer(out)
        writer.writerow(heading)
        for record in records:
            writer.writerow([record[h] for h in heading])
        return out.getvalue().encode()

    def testExportMatchesFormLayoutAndRoundTrips(self):
        self.upload(buildXlsx(ROWS), default_start="2026-11-01")
        self.commit()
        with sqlite3.connect(str(self.db_path)) as db:
            db.execute(
                "UPDATE membership_applications SET address = '=HYPERLINK(\"x\")' WHERE email = 'sam@example.test'"
            )
            db.execute(
                "INSERT INTO membership_applications (application_uuid, first_name, last_name, date_of_birth, address, postcode, email, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone, health_relevant, health_details, privacy_version, submitted_at, updated_at, status) VALUES ('a'||hex(randomblob(15)), 'Web', 'Applicant', '1950-01-02', 'Addr', 'BT1', 'web@example.test', '+44 7000 000003', 'email', 'C', 'R', '1', 1, 'Free text from the website form', 'v', '2026-10-28T10:00:00+00:00', '2026-10-28T10:00:00+00:00', 'Active')"
            )
            db.execute(
                "INSERT INTO membership_applications (application_uuid, first_name, last_name, date_of_birth, address, postcode, email, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone, privacy_version, submitted_at, updated_at, status) VALUES ('b'||hex(randomblob(15)), 'Rejected', 'Person', '1950-01-02', 'Addr', 'BT1', 'rejected@example.test', '1', 'email', 'C', 'R', '1', 'v', '2026-10-28T10:00:00+00:00', '2026-10-28T10:00:00+00:00', 'Rejected')"
            )
        content = self.export()
        rows = list(csv.reader(io.StringIO(content.decode("utf-8-sig"))))
        self.assertEqual(rows[0], HEADERS + EXPORT_EXTRA)
        by_email = {row[7]: dict(zip(rows[0], row)) for row in rows[1:]}
        self.assertEqual(
            set(by_email),
            {
                "alex@example.test",
                "sam@example.test",
                "robin@example.test",
                "web@example.test",
            },
        )
        alex = by_email["alex@example.test"]
        self.assertEqual(alex["Full name"], "Alex Example")
        self.assertEqual(alex["Membership start date"], "01/11/2026")
        self.assertEqual(by_email["web@example.test"]["Membership start date"], "")
        self.assertEqual(alex["Date of birth"], "03/10/1954")
        self.assertEqual(alex["Preferred method of contact"], "Text message")
        self.assertEqual(
            (alex[HEADERS[14]], alex[HEADERS[15]]),
            ("Yes", "Test condition <b>\nSecond line"),
        )
        self.assertEqual(
            (alex[HEADERS[18]], alex[HEADERS[19]]), ("Yes", "Test inhaler\nIn kit bag")
        )
        self.assertEqual(alex[HEADERS[25]], "Please ask me first")
        self.assertEqual(
            (alex["Membership type"], alex[HEADERS[26]]), ("Playing member", "Maybe")
        )
        self.assertEqual(alex[HEADERS[30]], "I confirm")
        self.assertEqual(by_email["web@example.test"]["Membership type"], "")
        self.assertEqual(
            by_email["sam@example.test"]["Home address"], '\'=HYPERLINK("x")'
        )
        web = by_email["web@example.test"]
        self.assertEqual(web["Telephone number"], "+44 7000 000003")
        self.assertEqual(
            (web[HEADERS[14]], web[HEADERS[15]]),
            ("Yes", "Free text from the website form"),
        )

        page = self.upload(content, "export.csv")
        self.assertIn("New Members", page)
        self.assertNotIn("Selected Row", page)

        before = self.members()
        with sqlite3.connect(str(self.db_path)) as db:
            db.execute("DELETE FROM membership_applications")
        self.upload(content, "export.csv")
        self.commit()
        after = self.members()
        compared = [
            "first_name",
            "last_name",
            "preferred_name",
            "date_of_birth",
            "address",
            "postcode",
            "phone",
            "preferred_contact",
            "emergency_name",
            "emergency_relationship",
            "emergency_phone",
            "second_emergency_name",
            "second_emergency_phone",
            "health_relevant",
            "health_details",
            "photo_consent",
            "submitted_at",
            "membership_start_date",
            "membership_expiry_date",
        ]
        for email in ("alex@example.test", "sam@example.test"):
            self.assertEqual(
                {k: after[email][k] for k in compared},
                {k: before[email][k] for k in compared},
                email,
            )
        self.assertEqual(
            after["web@example.test"]["health_details"],
            "Medical condition: Free text from the website form",
        )

    def importAndAccept(self):
        self.upload(buildXlsx(ROWS), default_start="2026-11-01")
        self.commit()
        self.accept("alex@example.test", "HWFC-000001")
        self.accept("sam@example.test", "HWFC-000002")

    def testUneditedExportHasNoUpdates(self):
        self.importAndAccept()
        page = self.upload(self.export(), "export.csv", update=True)
        self.assertEqual(
            re.findall(r'<span class="adminStatus">(\w+)</span>', page).count(
                "Unchanged"
            ),
            2,
        )
        self.assertNotIn("Selected Row", page)

    def testBlankDateOfBirthAndEmailExportAsNotSuppliedAndReimportUnchanged(self):
        """REQ-015 criterion 7: the export says "Not supplied" and the importer reads it as blank."""
        self.importAndAccept()
        with sqlite3.connect(str(self.db_path)) as db:
            db.execute(
                "UPDATE membership_applications SET email = '', date_of_birth = '' WHERE membership_id = 'HWFC-000002'"
            )
        content = self.export()
        heading, records = self.rowsOf(content)
        sam = {r["Membership ID"]: r for r in records}["HWFC-000002"]
        self.assertEqual("Not supplied", sam["Email address"])
        self.assertEqual("Not supplied", sam["Date of birth"])
        before = self.members()
        page = self.upload(content, "export.csv", update=True)
        self.assertEqual(
            re.findall(r'<span class="adminStatus">(\w+)</span>', page).count(
                "Unchanged"
            ),
            2,
        )
        self.assertEqual(before, self.members())

    def testNotSuppliedCellsImportAsBlank(self):
        self.importAndAccept()
        heading, records = self.rowsOf(self.export())
        with sqlite3.connect(str(self.db_path)) as db:
            db.execute("DELETE FROM membership_applications")
        record = dict(records[0], **{"Membership ID": ""})
        missingEmail = dict(record, **{"Email address": "not supplied"})
        missingDob = dict(record, **{"Date of birth": "Not supplied"})
        page = self.upload(
            self.toCsv(heading, [missingEmail, missingDob]), "export.csv"
        )
        # Read as blank: the usual missing-value messages, not "invalid email" or "invalid date".
        self.assertIn("Email address is missing.", page)
        self.assertIn("Date of birth is missing; 01/01/1970 will be used", page)
        self.assertNotIn("Email address is invalid", page)
        self.commit()
        self.assertEqual(
            ["1970-01-01"], [m["date_of_birth"] for m in self.members().values()]
        )

    def testUpdateModePreviewsChangesAndAppliesSelectedRows(self):
        self.importAndAccept()
        heading, records = self.rowsOf(self.export())
        by_id = {r["Membership ID"]: r for r in records}
        alex, sam = by_id["HWFC-000001"], by_id["HWFC-000002"]
        alex.update(
            {
                "Home address": "2 New Road",
                "Email address": "Alex.New@Example.test",
                "Postcode": "",
                "Second emergency contact relationship": "Sister",
                "Status": "Lapsed",
                HEADERS[18]: "No",
                HEADERS[19]: "",
            }
        )
        sam["Home address"] = "3 Other Road"
        content = self.toCsv(heading, records)

        page = self.upload(content, "edited.csv")
        self.assertIn("Matches existing member HWFC-000001", page)
        self.assertNotIn("Selected Row", page)

        page = self.upload(content, "edited.csv", update=True)
        self.assertIn(
            "Home address:</strong> 1 Test Street, Testtown → 2 New Road", page
        )
        self.assertIn(
            "Email address:</strong> alex@example.test → alex.new@example.test", page
        )
        self.assertIn("Health information:</strong> Previous → Changed", page)
        self.assertIn("Status is not changed by import", page)
        self.assertNotIn("Test inhaler", page)
        self.assertNotIn("Postcode:", page)
        self.assertIn("Check All", page)
        self.assertIn("Uncheck All", page)

        alex_row = re.search(
            r'name="rows\[\]" value="(\d+)"[^>]*>\s*</td>\s*<td>\d+</td>\s*<td>Alex',
            page,
        ).group(1)
        page = self.commit([alex_row])
        self.assertIn(
            "0 new member records imported as Pending. 1 existing member record updated.",
            page,
        )
        members = self.members()
        updated = members["alex.new@example.test"]
        self.assertEqual(
            (updated["address"], updated["postcode"], updated["status"]),
            ("2 New Road", "BT00 1AA", "Active"),
        )
        self.assertEqual(updated["second_emergency_relationship"], "Sister")
        self.assertEqual(
            updated["health_details"],
            "Medical condition: Test condition <b>\nSecond line",
        )
        self.assertEqual(
            members["sam@example.test"]["address"], "1 Test Street, Testtown"
        )
        details = self.audit("member_import_updated")
        self.assertEqual(len(details), 1)
        self.assertIn('"Home address"', details[0])
        self.assertNotIn("New Road", details[0])

    def testUpdateModeChangesFormAnswers(self):
        self.importAndAccept()
        heading, records = self.rowsOf(self.export())
        alex = next(r for r in records if r["Membership ID"] == "HWFC-000001")
        alex.update(
            {
                "Membership type": "Non-playing member",
                HEADERS[25]: "Yes",
                "Would you like to receive club news and updates?": "",
            }
        )
        page = self.upload(self.toCsv(heading, records), "edited.csv", update=True)
        self.assertIn(
            "Membership type:</strong> Playing member → Non-playing member", page
        )
        self.assertIn("Photographs or videos:</strong> Please ask me first → Yes", page)
        self.commit()
        updated = self.members()["alex@example.test"]
        self.assertEqual(updated["photo_consent"], 1)
        self.assertIn("Membership type: Non-playing member", updated["form_answers"])
        self.assertIn("Photographs or videos: Yes", updated["form_answers"])
        self.assertIn("Club news and updates: Yes", updated["form_answers"])
        self.assertEqual(
            updated["admin_notes"],
            "Imported from the Member Responses Google Form (spreadsheet row 2).",
        )
        self.assertIn('"Membership type"', self.audit("member_import_updated")[0])

    def testAnswersInNotesMoveToFormAnswers(self):
        db_path = self.private / "legacy.sqlite"
        php = os.environ.get("HWFC_TEST_PHP", "php")
        open_db = f"require '{ROOT}/members/lib/memberDb.php'; hwfcMemberDb();"
        subprocess.run(
            [php, "-r", open_db],
            env=dict(os.environ, HWFC_MEMBER_DB=str(db_path)),
            check=True,
        )
        with sqlite3.connect(str(db_path)) as db:
            legacyMemberColumnRemove(db, "form_answers")
            db.execute(
                "INSERT INTO membership_applications (application_uuid, first_name, last_name, date_of_birth, address, postcode, email, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone, privacy_version, submitted_at, updated_at, admin_notes) VALUES ('c'||hex(randomblob(15)), 'Old', 'Import', '1950-01-02', 'A', 'B', 'old@example.test', '1', 'email', 'C', 'R', '1', 'v', 't', 't', ?)",
                (
                    "Imported from the Member Responses Google Form (spreadsheet row 4).\nMembership type: Playing member\nClub WhatsApp group: Yes\nPhotographs or videos answer: Please ask me first\nCommittee to call back",
                ),
            )
        subprocess.run(
            [php, "-r", open_db],
            env=dict(os.environ, HWFC_MEMBER_DB=str(db_path)),
            check=True,
        )
        with sqlite3.connect(str(db_path)) as db:
            notes, answers = db.execute(
                "SELECT admin_notes, form_answers FROM membership_applications"
            ).fetchone()
            events = db.execute(
                "SELECT count(*) FROM membership_audit WHERE event_type = 'form_answers_moved_from_notes'"
            ).fetchone()[0]
        self.assertEqual(
            notes,
            "Imported from the Member Responses Google Form (spreadsheet row 4).\nCommittee to call back",
        )
        self.assertEqual(
            answers,
            "Membership type: Playing member\nClub WhatsApp group: Yes\nPhotographs or videos: Please ask me first",
        )
        self.assertEqual(events, 1)

    def testUpdateModeRejectsBadRowsAndStalePreviews(self):
        self.importAndAccept()
        heading, records = self.rowsOf(self.export())
        by_id = {r["Membership ID"]: r for r in records}
        by_id["HWFC-000001"]["Home address"] = "2 New Road"
        by_id["HWFC-000002"]["Membership start date"] = "not a date"
        robin = next(r for r in records if r["Email address"] == "robin@example.test")
        robin.update({"Membership ID": "HWFC-999999"})
        page = self.upload(self.toCsv(heading, records), "edited.csv", update=True)
        self.assertIn("Membership start date is invalid.", page)
        self.assertIn("Membership ID HWFC-999999 was not found.", page)

        with sqlite3.connect(str(self.db_path)) as db:
            db.execute(
                "UPDATE membership_applications SET updated_at = 'later', phone = 'edited on website' WHERE membership_id = 'HWFC-000001'"
            )
        page = self.commit()
        self.assertIn(
            "1 row was skipped because the register changed after the preview", page
        )
        self.assertEqual(
            self.members()["alex@example.test"]["address"], "1 Test Street, Testtown"
        )

        self.upload(buildXlsx(ROWS))
        page = self.commit([])
        self.assertIn("Select at least one row to import or update.", page)

    def testOldExportsWithPaymentColumnsAreIgnored(self):
        """REQ-010: exports made before payments were removed still import; their payment columns are ignored."""
        self.importAndAccept()
        heading, records = self.rowsOf(self.export())
        self.assertFalse([h for h in heading if "ayment" in h or "Paid" in h])
        oldColumns = {
            "Payment plan": "Annual",
            "Payment status": "Paid In Full",
            "Last payment date": "01/11/2026",
            "Paid through date": "31/10/2027",
            "Next payment due date": "01/11/2027",
        }
        oldHeading = heading[:-2] + list(oldColumns) + heading[-2:]
        for record in records:
            record.update(oldColumns)
        records[0]["Home address"] = "9 Changed Road"
        for update in (False, True):
            with self.subTest(update=update):
                page = self.upload(
                    self.toCsv(oldHeading, records), "old-export.csv", update=update
                )
                self.assertNotIn("Payment", page.split("Import Preview", 1)[-1])
                self.assertNotIn(
                    "Invalid",
                    re.findall(r'<span class="adminStatus">(\w+)</span>', page),
                )
        self.commit()
        changed = self.members()[records[0]["Email address"].lower()]
        self.assertEqual("9 Changed Road", changed["address"])
        self.assertNotIn("payment_frequency", changed)

    def testExpiryIsAlwaysWorkedOutFromTheStartDate(self):
        self.importAndAccept()
        heading, records = self.rowsOf(self.export())
        byId = {r["Membership ID"]: r for r in records}
        byId["HWFC-000001"]["Membership expiry date"] = "31/12/2099"
        byId["HWFC-000002"].update(
            {
                "Membership start date": "01/03/2026",
                "Membership expiry date": "31/12/2099",
                "Member since": "01/05/2019",
            }
        )
        page = self.upload(self.toCsv(heading, records), "edited.csv", update=True)
        self.assertIn("Membership expiry date is worked out from the start date", page)
        self.assertIn("Membership expiry date:</strong>", page)
        self.assertNotIn(
            "2099", page.split("Import Preview", 1)[-1].replace("31/12/2099", "")
        )
        self.commit()
        members = {m["membership_id"]: m for m in self.members().values()}
        self.assertEqual(
            ("2019-05-01", "2026-03-01", "2027-02-28"),
            tuple(
                members["HWFC-000002"][k]
                for k in [
                    "member_since_date",
                    "membership_start_date",
                    "membership_expiry_date",
                ]
            ),
        )
        self.assertNotEqual(
            "2099-12-31", members["HWFC-000001"]["membership_expiry_date"]
        )

    def testAddressPartsAndPostcodesAreTidied(self):
        """Address columns in parts are joined with commas; typed lines become commas; UK postcodes are standardised."""

        def record(name, email, **values):
            row = dict(zip(HEADERS, member(name, email, 20000)))
            row["Timestamp"], row["Date of birth"] = "27/10/2026 12:00:00", "15/03/1955"
            row.update(values)
            return row

        partsHeading = [h for h in HEADERS if h != "Home address"] + [
            "Address line 1",
            "Address line 2",
            "Town or city",
            "County",
        ]
        records = [
            record(
                "Pat Parts",
                "parts@example.test",
                **{
                    "Address line 1": " 7  The Close ",
                    "Address line 2": "",
                    "Town or city": "Lisburn",
                    "County": "Co Antrim",
                    "Postcode": "bt275eu",
                },
            ),
            record(
                "Pat Eircode",
                "eircode@example.test",
                **{
                    "Address line 1": "1 Main Street",
                    "Address line 2": "",
                    "Town or city": "Dublin",
                    "County": "",
                    "Postcode": "d02 x285",
                },
            ),
        ]
        page = self.upload(self.toCsv(partsHeading, records), "parts.csv")
        self.assertIn(
            "Postcode D02 X285 is not a UK postcode; it will be kept as typed.", page
        )
        self.commit()
        members = self.members()
        self.assertEqual(
            ("7 The Close, Lisburn, Co Antrim", "BT27 5EU"),
            (
                members["parts@example.test"]["address"],
                members["parts@example.test"]["postcode"],
            ),
        )
        self.assertEqual(
            ("1 Main Street, Dublin", "D02 X285"),
            (
                members["eircode@example.test"]["address"],
                members["eircode@example.test"]["postcode"],
            ),
        )

        typed = [
            record(
                "Pat Typed",
                "typed@example.test",
                **{
                    "Home address": "7 The Close\nLisburn\nBT27 5EU",
                    "Postcode": "BT275EU",
                },
            ),
            record(
                "Pat Oneline",
                "oneline@example.test",
                **{"Home address": "7, The Close Lisburn", "Postcode": "bt27 5eu"},
            ),
        ]
        self.upload(self.toCsv(HEADERS, typed), "typed.csv")
        self.commit()
        members = self.members()
        self.assertEqual(
            ("7 The Close, Lisburn", "BT27 5EU"),
            (
                members["typed@example.test"]["address"],
                members["typed@example.test"]["postcode"],
            ),
        )
        self.assertEqual(
            "7, The Close Lisburn", members["oneline@example.test"]["address"]
        )

    def testWebsiteFormJoinsAddressPartsAndFormatsPostcode(self):
        form = self.get("/members/")
        for field in ["addressLine1", "addressLine2", "town", "county"]:
            self.assertIn(f'name="{field}"', form)
        self.assertNotIn('<textarea id="address"', form)
        csrf = re.search(r'name="csrf" value="([^"]+)"', form).group(1)
        fields = {
            "csrf": csrf,
            "website": "",
            "first_name": "Web",
            "last_name": "Applicant",
            "date_of_birth": "1955-03-15",
            "addressLine1": "7 The Close",
            "addressLine2": "",
            "town": " Lisburn ",
            "county": "Co Antrim",
            "postcode": "bt275eu",
            "email": "web.applicant@example.test",
            "phone": "07000 000000",
            "preferred_contact": "email",
            "emergency_name": "Contact",
            "emergency_relationship": "Friend",
            "emergency_phone": "07000 000001",
            "health_relevant": "no",
            "photo_consent": "no",
            "accuracy_confirmed": "yes",
            "codeOfConductAccepted": "yes",
        }
        missingAgreement = dict(fields)
        del missingAgreement["codeOfConductAccepted"]
        request = urllib.request.Request(
            self.url + "/members/submit.php",
            data=urllib.parse.urlencode(missingAgreement).encode(),
        )
        with self.opener.open(request) as response:
            self.assertIn(
                "You must read and agree to the Code of Conduct.",
                html.unescape(response.read().decode()),
            )
        self.assertNotIn(fields["email"], self.members())
        request = urllib.request.Request(
            self.url + "/members/submit.php",
            data=urllib.parse.urlencode(fields).encode(),
        )
        with self.opener.open(request) as response:
            self.assertTrue(response.geturl().endswith("/members/thanks.php"))
        applicant = self.members()["web.applicant@example.test"]
        self.assertEqual("1", applicant["code_of_conduct_version"])
        self.assertEqual(
            applicant["submitted_at"], applicant["code_of_conduct_accepted_at"]
        )
        self.assertEqual(
            ("7 The Close, Lisburn, Co Antrim", "BT27 5EU"),
            (applicant["address"], applicant["postcode"]),
        )

        missingTown = dict(
            fields,
            csrf=re.search(r'name="csrf" value="([^"]+)"', self.get("/members/")).group(
                1
            ),
            town="",
            email="second@example.test",
        )
        request = urllib.request.Request(
            self.url + "/members/submit.php",
            data=urllib.parse.urlencode(missingTown).encode(),
        )
        with self.opener.open(request) as response:
            self.assertIn(
                "Town or city is required.", html.unescape(response.read().decode())
            )
        self.assertNotIn("second@example.test", self.members())

    def testTidyCommandFixesExistingAddressesOnce(self):
        with sqlite3.connect(str(self.db_path)) as db:
            db.execute(
                """INSERT INTO membership_applications (application_uuid, first_name, last_name, date_of_birth, address, postcode,
                email, phone, preferred_contact, emergency_name, emergency_relationship, emergency_phone,
                privacy_version, status, submitted_at, updated_at)
                VALUES ('e' || hex(randomblob(15)), 'Old', 'Record', '1955-03-15', ?, 'bt275eu', 'old@example.test', '07000 000000',
                'phone', 'Contact', 'Friend', '07000 000001', 'v1', 'Pending', '2026-11-01T10:00:00+00:00',
                '2026-11-01T10:00:00+00:00')""",
                ("7 The Close\nLisburn\nBT27 5EU",),
            )
        command = [
            os.environ.get("HWFC_TEST_PHP", "php"),
            str(ROOT / "scripts" / "tidyMemberAddresses.php"),
        ]
        env = dict(os.environ, HWFC_MEMBER_DB=str(self.db_path))
        dryRun = subprocess.run(
            command,
            env=env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
            check=True,
        ).stdout
        self.assertIn("Postcode: bt275eu  ->  BT27 5EU", dryRun)
        self.assertEqual("bt275eu", self.members()["old@example.test"]["postcode"])
        subprocess.run(
            command + ["--confirm"],
            env=env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
            check=True,
        )
        old = self.members()["old@example.test"]
        self.assertEqual(
            ("7 The Close, Lisburn", "BT27 5EU"), (old["address"], old["postcode"])
        )
        self.assertEqual(1, len(self.audit("member_address_tidied")))
        self.assertIn('"Postcode"', self.audit("member_address_tidied")[0])
        self.assertNotIn("Lisburn", self.audit("member_address_tidied")[0])
        again = subprocess.run(
            command + ["-y"],
            env=env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            universal_newlines=True,
            check=True,
        ).stdout
        self.assertIn("Nothing to tidy.", again)
        for backup in self.db_path.parent.glob(
            "membersBackupBeforeAddressTidy-*.sqlite"
        ):
            backup.unlink()

    def testExportFileName(self):
        _, disposition = self.export(with_disposition=True)
        self.assertRegex(disposition, r'filename="\d{8} HWFC Member Export\.csv"')
        _, disposition = self.export(
            'Committee copy "v2"/../x.csv', with_disposition=True
        )
        self.assertIn('filename="Committee copy v2..x.csv"', disposition)

    def testInvalidCsrfIsRejected(self):
        self.csrf()
        page = self.post(
            {"csrf": "wrong", "action": "preview"},
            "Member Responses.xlsx",
            buildXlsx(ROWS),
        )
        self.assertIn("Invalid admin form session.", page)
        self.assertEqual(self.members(), {})


if __name__ == "__main__":
    unittest.main()
