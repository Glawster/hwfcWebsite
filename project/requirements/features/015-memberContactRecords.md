# 015: Member contact records

## Status

InProgress

## Outcome

As a club administrator, I need to hold, complete and export records that
start with only a name and telephone number, so that the website is the single
protected source of the names, telephone numbers and email addresses used for
phone contacts and session attendance.

## Context

The club runs sessions through WhatsApp groups. The organiseMyFooty attendance
tool records attendance under the name WhatsApp shows for each person, which is
the name saved in the organiser's phone contacts. The club decided on
2026-12-17 that member data is held on the website, where it is protected, and
that the website provides the contacts file imported into the phone.

On 2026-12-17 the club compared its WhatsApp groups with the member register:

- 21 of 22 Code of Conduct signers had no telephone number. Reviewed WhatsApp
  numbers were added to the live database by direct SQL.
- 45 WhatsApp group members with no website record were added by direct SQL as
  Pending records holding only a name and telephone number, with Code of
  Conduct not accepted. Many have only a first name.
- Two of those turned out to be existing signers, and one was not a member.
  These records were merged or deleted by direct SQL.

Direct SQL was needed because the website has no supported way to create,
complete, check or remove records like these. Reviewing the code against these
records found:

- the administrator edit form requires every identity, contact, emergency,
  health and photography field, so a surname or email cannot be added on its
  own (`members/lib/memberSelfService.php`);
- the returning-member check treats two blank email addresses as a match
  (`members/lib/memberDb.php`, `hwfcMemberReturningMatchesFind`), so a
  blank-email application could be offered for Rejoin against an unrelated
  member, which copies details and deletes the application;
- nothing detects two records sharing a telephone number;
- the data-protection command `members/bin/memberData.php` finds records only
  by email, and lists a `membership_section` field that has no column; and
- the contacts export in REQ-004 acceptance criterion 21 is not implemented,
  and does not specify telephone number or email.

## Scope

- Ignore blank email addresses in every email-based match.
- An administrator action to add a contact-only Pending record.
- An administrator identity-only edit for incomplete records.
- Warnings for telephone numbers shared by more than one record.
- A contacts export for phones, with telephone number and email.
- Data-protection command lookup by record identifier.
- Display of incomplete records without errors.

## Out of scope

- Visiting Player classification and Home Club, which remain in
  [REQ-004](004-membershipApplicationAndManagement.md) acceptance criteria
  33-36. This requirement only makes the export ready to include them.
- Merging duplicate records automatically. Duplicates are reported for an
  administrator to resolve.
- Relaxing the validation for accepting a membership application, for the
  member self-service form or for spreadsheet import.
- Sending email or WhatsApp messages, or any WhatsApp integration.

## Acceptance criteria

1. Given two records that both have a blank email address, when returning
   members, import duplicates, Code of Conduct declarations or member sign-in
   are matched, then the blank email addresses do not count as a match.
2. Given an authorised administrator, when they add a contact-only record with
   a first name and a telephone number, then a Pending record is created with
   last name and email optional, all other details blank, and Code of Conduct
   not accepted. No email is sent. History records the creation with the
   administrator and source, without the telephone number.
3. Given a Pending record missing details, when an administrator edits only
   first name, last name, preferred name, email address or telephone number,
   then the change is saved without requiring the other details. The save is
   refused if the record changed since the form was opened. History records
   each changed field's old and new value, as Edit Details does. Such a record
   may be accepted with partial details while the register is being built;
   new applications submitted through the website form must still be
   complete.
4. Given a telephone number already held by another record, when an
   administrator adds a record, edits a telephone number or previews an import,
   then a warning names the other record before anything is saved, and saving
   needs an explicit confirmation. Numbers are compared ignoring spaces and
   treating `+44` and a leading `0` as the same.
5. Given an authorised administrator, when they request a contacts export,
   then a vCard file is produced with each person's full name, telephone
   number, email address where held, and `HWFC` as organisation. Pending and
   Active records are included; Lapsed and Rejected records are excluded. The
   administrator can choose to include Visiting Players once they exist.
   Records without a telephone number are left out and counted in the page's
   summary.
6. Given a person's first (or preferred) name and surname, when
   `members/bin/memberData.php` export, correct or delete is run with
   `--name`, then it acts on that one record whether or not it has an email
   address. When more than one record matches a name or email address, it
   changes nothing and lists the matches with the `--uuid` to use instead.
   Correct and delete are dry runs until `--confirm`. The correctable fields
   list contains only existing columns.
7. Given a record with a blank date of birth, email, privacy notice version or
   History details, when the member page, member list, History or export is
   viewed, then each missing value shows as "Not supplied" and no error occurs.

## Dependencies and decisions

- Refines [REQ-004](004-membershipApplicationAndManagement.md) acceptance
  criterion 21 (contacts export) and depends on its Visiting Player work for
  the optional visitor export. The organisation is `HWFC` for everyone rather
  than `HWFC` or `HWWFC`, because people can belong to both groups.
- Related to [REQ-012](012-myMembershipPortal.md): a Pending record with a
  unique email can sign in to My Membership and complete its own details.
- Decided 2026-12-17 by the club:
  - the website is the authority for member names, telephone numbers and
    email addresses;
  - ambiguous or conflicting identities are always reviewed by an
    administrator;
  - no HWFC or HWWFC section is stored, because people can belong to both
    groups; and
  - Lapsed members are left out of the contacts export.
- Decided 2026-12-18 by the club:
  - new applications through the website form need complete details, but
    records built from other sources may be accepted with partial details
    while the register is being built; and
  - administrator edits record old and new values in History, consistently
    with Edit Details.
- External: the organiseMyFooty attendance tool uses the contacts imported
  from this export (organiseMyFooty requirement 006).
- Architecture decision not required: the database schema does not change.

## Verification

- HTTP tests: blank-email matching for returning members, import, declarations
  and sign-in; contact-only creation; identity-only edit including stale
  refusal and History; shared-telephone warnings; contacts export content,
  inclusion of Pending and Active and exclusion of Lapsed and Rejected,
  and summary counts; incomplete-record display.
- Command tests: `memberData.php` export, correct and delete by `--name`,
  including a record without email; refusal when several records match;
  `--uuid` fallback; dry runs.
- Staging check: import the vCard file into a phone and confirm names,
  numbers, emails and the `HWFC` organisation.

## Change history

- 2026-12-17: created from the club's WhatsApp group reconciliation and the
  review of member management against records holding only a name and
  telephone number.
- 2026-12-17: refined before implementation. No HWFC or HWWFC section is
  stored, so the export uses `HWFC` for everyone; Lapsed members are excluded
  from the export. The club section criterion and its architecture decision
  were removed.
- 2026-12-18: delivery started in 0.7a9 with acceptance criteria 1 and 3.
- 2026-12-18: criteria 2 (Add Contact) and 5 (vCard contacts export) delivered in 0.7a9 on `feature/015-completeContactRecords`.
- 2026-12-18: criterion 4 (shared telephone warnings) delivered in 0.7a9. The admin Edit Details form is included; members using My Membership are not warned, so other records are never shown to them.
- 2026-12-18: criterion 6 changed to find records by name (`--name`),
  decided by the club: duplicate names are unlikely, and the command refuses
  and lists the matches if they occur, with `--uuid` as the fallback.
  Delivered in 0.7a9.
- 2026-12-18: criterion 7 delivered in 0.7a9. "Export" is the member
  responses CSV export; the import reads "Not supplied" back as blank so an
  unedited export still changes nothing. The `memberData.php` JSON export
  keeps blank values blank. The import's 01/01/1970 placeholder date of
  birth is still shown as a date.
- 2026-12-19: during the 0.7a9 staging retest the club asked for a shared
  email address to be warned about before saving, as for telephone numbers,
  instead of in the message after saving. Criterion 4's warning and
  confirmation now cover email addresses on Add Contact, Edit Contact
  Details and Edit Details. Saving is not blocked, because couples may
  share an address.
- 2026-12-18: refined during delivery. Criterion 3 now records old and new
  values in History, consistent with Edit Details, and allows records built
  from other sources to be accepted with partial details; new website
  applications must still be complete.
