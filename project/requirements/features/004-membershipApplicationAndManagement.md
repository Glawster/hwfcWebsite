# 004: Membership application and management

## Status

InProgress

## Outcome

As a `prospective member, member or club administrator`, I need a secure membership application and membership-management facility so that HWFC can receive applications, maintain an accurate member register, record membership expiry, issue membership identification and manage personal information in a GDPR-compliant way.

## Context

HWFC currently needs a consistent way for prospective members to submit membership information and for authorised club administrators to maintain the resulting member register.

Membership information includes personal and contact details, date of birth and emergency-contact information. This is more sensitive than a simple club enquiry or kit order and therefore must be stored and managed as membership data rather than relying on email messages or spreadsheets as the long-term system of record.

The website administration area is also expected to provide member-management functions, including import of existing members and export of membership/contact data. Membership records will additionally support a unique Membership ID, membership start and expiry dates. Member-facing access and virtual membership cards are governed by [REQ-012](012-myMembershipPortal.md).

Membership fees will be paid by bank transfer. The membership facility must reuse the club bank-transfer details already configured for the club shop rather than maintaining a second independent copy of the account name, sort code and account number.

The solution must support the club's data-protection obligations, including transparency, access, correction, retention and deletion or anonymisation where appropriate.

## Scope

- Provide a public membership application page separate from the kit-order form.
- Allow a prospective member to submit, at minimum:
  - first name;
  - last name;
  - date of birth;
  - postal address;
  - email address;
  - mobile or telephone number;
  - emergency-contact name;
  - emergency-contact telephone number; and
  - emergency-contact relationship to the applicant.
- Capture any membership section or category required by the club without attempting to infer it from the member's name.
- Validate required fields and reject clearly invalid submissions without creating a membership record.
- Present the current membership privacy information before submission.
- Publish the club Code of Conduct, link to it from the application and footer, and require explicit agreement before a public application can be submitted. Validate agreement server-side and store its document version and UTC acceptance timestamp. Display recorded agreement to authorised administrators. Existing and imported records without evidence remain Not recorded; preserve acceptance on rejoin.
- Record the privacy-notice version and the date/time associated with the submitted application so that the club can demonstrate what information was presented when the application was made.
- Avoid describing membership processing as a general requirement for the applicant to "consent to GDPR"; any genuinely optional consent must be presented separately from information required to administer membership.
- Store applications in the website's membership database rather than relying on email as the authoritative record.
- Assign each application a system identifier suitable for internal processing.
- Support membership states including at least `Pending`, `Active`, `Lapsed`, `Visiting Player` and `Rejected`.
- Allow an authorised administrator to review a pending application and accept, reject or otherwise update it.
- Create or activate a member record when an application is accepted.
- Assign each accepted member a unique, permanent Membership ID.
- Make the Membership ID human-readable; an initial format such as `HWFC-000123` is acceptable, with the exact presentation kept configurable.
- Never reuse a Membership ID that has previously been issued, including where the member subsequently lapses or leaves the club, except when the acceptance that allocated it is explicitly reversed.
- Allow an administrator to undo mistaken acceptance, returning the application to `Pending` and releasing its allocated Membership ID for reuse. Record the reversal and released ID in the audit history.
- Display Membership ID in the administrator member record and relevant exports.
- Provide a private Members function within the administration area for authorised administrators.
- Allow authorised administrators to view, add, edit and maintain member records directly in the website; Google Forms and spreadsheet round trips must not be required for routine corrections.
- Provide explicit Save and Cancel, field-level validation, duplicate checks, stale-edit protection and attributable timestamped audit entries for material changes. Ordinary personal, contact, emergency-contact, health, participation and preference fields are editable; permanent identifiers, membership state/dates and recorded declarations use their dedicated controlled workflows. Audit history is not directly editable.
- Support incomplete membership records originating from existing-member Code of Conduct declarations. After email verification, match by normalised name and verified email; use unique matching records without changing membership status, refer ambiguous or conflicting matches for administrator review, and create a Pending record only where no plausible match exists. Never invent missing details, imply health or photography consent, or overwrite existing data with blanks. Identify missing information and allow progressive completion by authorised administrators or verified members. Normal new-member application validation remains unchanged.
- Provide an existing-member Code of Conduct declaration and record the accepted policy version, time, method and review outcome; support administrator recording of evidenced paper declarations and acceptance-status filtering. Never treat a declaration as automatic membership approval or renewal.
- Support Visiting Players who participate in HWFC activities without joining HWFC. A verified Code of Conduct declaration may create a Pending record for review; an authorised administrator can classify it as Visiting Player without accepting a membership application. Never infer visitor status from another club affiliation.
- Record optional Home Club independently of membership status; HWFC members may also belong to other clubs. Retain first and last names, verified email, necessary contact, emergency-contact and relevant safety information, and version-specific declaration evidence. Do not require unrelated membership information from visitors or infer consent or missing health answers.
- Visiting Players use their existing internal record identifier but do not receive an HWFC Membership ID, membership period, expiry, automatic lapse, acceptance/payment email or virtual membership card. Preserve existing declarations and audit history. Do not reclassify current or former members in a way that discards their permanent Membership ID or historical periods.
- Provide an audited, explicit Visiting Player to Pending membership application transition using the same record, retaining contact details, Home Club and declaration evidence. Require normal membership information and administrator approval before assigning an ID and activating a membership period. Administrators confirm fee receipt outside the website; do not introduce payment tracking or bank reconciliation.
- Include visitor data in appropriate authorised subject-access, correction, retention and deletion workflows. Keep visitor counts and exports distinguishable from current HWFC membership; exclude visitors from member-only contact exports by default.
- Provide the authoritative membership records and controlled administrative identity resolution needed by [REQ-012](012-myMembershipPortal.md).
- Record the current membership period, including at least a membership start date and membership expiry date.
- Make membership expiry visible in the administrator member list and member record.
- Allow administrators to identify memberships that are current, approaching expiry and expired.
- Derive `Lapsed` or equivalent expired membership state from the applicable expiry policy rather than relying only on an administrator remembering to change the status manually.
- Support renewal by creating a new membership period while preserving previous periods for history.
- Do not collect or maintain membership payment records or banking secrets; REQ-010 governs financial exclusions. Retain fee and club bank-transfer instructions in acceptance emails using the shared protected club-shop configuration.
- Allow existing member data to be imported from a spreadsheet with a preview before committing changes.
- Allow the import to include current membership status, membership start dates where these are present in the source data.
- Validate imported rows and report duplicate or invalid entries rather than silently overwriting existing members.
- Keep spreadsheet import non-destructive by default.
- Allow the member register to be exported in a spreadsheet-friendly format such as CSV/XLSX.
- Include appropriate membership status, membership start and expiry dates in administrative membership exports.
- Allow contact information to be exported in a contacts-friendly format such as vCard for use on a phone or with contact-based messaging workflows.
- For contact export, use the member's first name and last name and set the organisation/company to `HWFC` or `HWWFC` according to the member's applicable club section.
- Restrict membership records, emergency contacts, date of birth, address and other private membership information to authorised administrators and other explicitly authorised functions.
- Record sufficient administrative audit information to identify when a membership application was submitted and when material membership data or membership status was changed.
- Support locating the data held for an individual so that the club can respond to a subject access request.
- Support correction of inaccurate member information.
- Support deletion or anonymisation of membership data where required, while retaining only information the club has a lawful need to retain.
- Support a configurable retention approach so that personal data for former or rejected members is not retained indefinitely without a defined reason.
- Treat emergency-contact information as personal information and expose it only where there is an operational need.
- Supply authoritative membership identity, section, status and expiry to the authenticated portal defined in REQ-012.

## Out of scope

- Online card payment or direct-debit processing in the initial implementation; membership fees are paid by bank transfer.
- Automatic reconciliation against the club's bank account or open-banking feed in the initial implementation.
- Apple Wallet, Google Wallet or other native wallet-pass integration in the initial implementation.
- A mandatory member photograph.
- Facial recognition or automated identification from member photographs.
- Inferring a member's sex, membership section or other personal attribute from their name or photograph.
- Public access to the member register.
- Public display of date of birth, postal address, telephone number or emergency-contact details.
- Using email messages as the permanent membership database.
- Replacing the separate kit-order workflow defined by REQ-001 and REQ-002.
- Membership payment tracking and session income (REQ-010); member-facing portal and virtual card (REQ-012).

## Acceptance criteria

1. Given a prospective member, when they open the membership application page, then they can enter the required identity, address, contact, date-of-birth and emergency-contact information.
2. Given a membership application with missing required information or invalid field formats, when it is submitted, then the application is rejected with usable validation feedback and no valid membership record is created.
3. Given a valid membership application, when it is submitted, then the application is stored in the membership database with `Pending` status, an internal application identifier, submission date/time and the applicable privacy-notice version.
4. Given the membership application page, when privacy information is presented, then information required for membership administration is distinguished from any optional consent.
5. Given an authorised administrator, when they review a pending membership application, then they can accept or reject it without exposing the application to unauthenticated users.
6. Given a pending application that is accepted, when membership is activated, then a unique permanent Membership ID is assigned and the member becomes available in the administrator Members function.
7. Given two different accepted members, when their records are inspected, then their Membership IDs are different.
8. Given a member whose membership has lapsed or ended, when another member is later accepted, then the former member's Membership ID is not reused.
   Exception: given an application accepted by mistake, when acceptance is explicitly undone, then the application returns to `Pending`, its Membership ID is cleared and available for reuse, and the reversal and released ID are retained in the audit history.
9. Given an authorised administrator, when they view the Members function, then they can view and maintain member records including membership status, Membership ID, current period and expiry.
10. Given an unauthorised visitor, when they attempt to access member, date-of-birth, address or emergency-contact data, then access is denied.
11. Given a member required to pay a membership fee, when bank-transfer instructions are shown, then the displayed account name, sort code and account number are sourced from the same protected configuration used by the club shop.
12. Given the membership facility and club shop, when their bank-transfer configuration is inspected, then membership does not maintain an independent duplicate copy of the club bank details.
13. Superseded by REQ-010 (financial tracking removed).
14. Superseded by REQ-010 (financial tracking removed).
15. Given a member who renews membership, when the new membership start date is recorded, then expiry is derived under REQ-010 and the material change is auditable.
16. Given an expired membership period with no current renewal, when membership status is evaluated, then the member is not represented as holding current active membership.
17. Given a membership expiry date, when an authorised administrator views the member list, then expired memberships and memberships approaching expiry can be identified.
18. Given a spreadsheet containing existing members, when an authorised administrator imports it, then the system previews the proposed import before committing it and identifies invalid or duplicate rows.
19. Given a spreadsheet import containing a duplicate or invalid row, when the import is committed, then existing member data is not silently overwritten by that row.
20. Given an authorised administrator, when they export the membership register, then a spreadsheet-friendly export is produced containing the permitted membership fields including Membership ID, membership dates.
21. Given an authorised administrator, when they request a contacts export, then a contacts-friendly export such as vCard is produced using first name, last name and `HWFC` or `HWWFC` as the organisation as applicable.
22. Given a request to identify information held about a member, when an authorised administrator searches the membership system, then the member's applicable stored membership data can be located and exported or otherwise assembled for review.
23. Given inaccurate member information, when an authorised administrator corrects it, then the corrected values are stored and the material change is auditable.
24. Superseded by REQ-010 (financial tracking removed).
25. Given membership data that no longer has a defined retention need, when an authorised administrator carries out the applicable deletion or anonymisation action, then unnecessary personal data is no longer retained as active personal information.
26. Superseded by REQ-012 (virtual membership card).
27. Superseded by REQ-012 (virtual membership card).
28. Superseded by REQ-012 (virtual membership card).
29. Superseded by REQ-012 (virtual membership card).
30. Superseded by REQ-012 (virtual membership card).
31. Superseded by REQ-012 (virtual membership card).
32. Superseded by REQ-010 (financial tracking removed).

33. Given a verified declaration from a non-member, an authorised administrator can classify their Pending record as Visiting Player without allocating a Membership ID or dates, sending membership acceptance/payment instructions or losing declaration history.
34. Given a Visiting Player, Home Club can be recorded or left unknown independently of status. Given an HWFC member who also belongs to another club, their Home Club information does not alter their membership status.
35. Given a Visiting Player who wishes to join HWFC, an authorised administrator can return the same record to Pending for completion and approval; only ordinary approved membership activation allocates a permanent ID and dates. Existing accepted members retain their IDs and dates.
36. Given visitor information, privacy and export workflows distinguish visitors from members, retain only necessary information, and preserve authorised access and audit controls.

## Dependencies and decisions

- Existing-member declarations are included in 0.6.1. Direct administrator editing, incomplete-record handling and paper declarations remain outstanding; member self-service is specified in [REQ-012](012-myMembershipPortal.md) and targeted for 0.7 pending security and privacy verification.
- REQ-010 supersedes historic payment-tracking provisions in this requirement; this extension does not reintroduce financial tracking.

- REQ-003 Admin Authentication is required before private member-management functions are made available in production.
- REQ-001 Member Kit Ordering and REQ-002 Kit Order Tracking may use the member register in future, but membership remains a separate source of truth from kit orders.
- Membership application and member records must use the database as the authoritative data store; spreadsheets are an import/export mechanism only.
- Membership ID is a permanent club identifier and is distinct from the internal database primary key and the application identifier. Explicitly reversing the acceptance that allocated an ID releases that allocation for reuse; lapsing or leaving the club does not.
- The exact Membership ID presentation should be configurable so the visible format can evolve without changing internal identity semantics.
- Membership dates and lapse behaviour follow REQ-010, including expiry derived from start plus one year minus one day.
- Membership payments use bank transfer. The membership feature must reuse the club account name, sort code and account number from the protected club-shop configuration currently loaded through `kit/lib/kitConfig.php` / `config/kitConfig.json` (or a later shared configuration abstraction) rather than creating another source of bank details.
- Membership period changes remain auditable; financial history is not retained by the website.
- Member photographs are optional and should not be collected unless the club has a defined operational purpose for them.
- The initial virtual card is a responsive web-based card; native wallet integration can be considered as a later requirement.
- Data-protection notices, retention periods and lawful bases must reflect the club's approved privacy policy and must not be hard-coded in a way that prevents policy updates.

## Verification

- Visiting Player tests: Pending classification, optional Home Club, existing member affiliation, no ID/dates/card/payment email, repeat declaration matching, transition to Pending and normal approval, protected identifiers, audit, exports and privacy/retention.

- Acceptance dates: present editable Member Since and Membership Start Date before accepting a Pending application; default new applications to today, preserve imported dates, leave unknown existing-member dates blank, derive expiry server-side and record the dates and status in the acceptance audit. Validate date ordering and future Member Since; expired periods become Lapsed. Code of Conduct acceptance alone never changes membership dates or implies payment.

- Direct-edit tests: save/cancel, permitted fields, missing fields, duplicate and concurrent edits, authentication, CSRF, audit attribution and unchanged values on failed validation.
- Declaration tests: unique verified match, unmatched Pending incomplete record, ambiguous/shared-email review, repeat submission, preservation of existing details and membership status, paper agreement, and version-specific acceptance.
- Member-facing portal verification is specified in REQ-012.
- Verify that incomplete records can be progressively completed without fabricated values or assumed consent, and that existing-member updates no longer require the Google Form after cutover.

- Form-validation tests covering every required membership application field.
- Integration test proving a valid submission creates a `Pending` application with privacy-notice version and submission timestamp.
- Tests for application acceptance, rejection and membership-status changes.
- Tests proving Membership IDs are unique and permanent, are not reused after a member lapses or leaves, and can be reused after the acceptance that allocated them is explicitly reversed with an audit record.
- Tests for membership-period creation, renewal, expiry and preservation of historical periods.
- Tests proving expired members are not presented as currently active without a valid renewal period.
- Configuration test proving membership bank-transfer instructions use the same protected bank configuration as the club shop and do not duplicate the bank details in membership configuration.
- Tests proving member banking credentials/account details are never requested or stored.
- Authorisation tests proving unauthenticated or unauthorised users cannot access membership or emergency-contact data.
- Import tests covering valid rows, invalid rows, duplicate members, membership dates, preview behaviour and non-destructive handling.
- Export tests for spreadsheet-friendly and vCard/contact output, including Membership ID, current membership dates and appropriate `HWFC`/`HWWFC` organisation value.
- Tests covering subject-access search/export support, correction and deletion/anonymisation workflows.
- Retention-policy review against the club's approved privacy notice before production release.
- Audit tests proving material membership changes are attributable and timestamped without logging unnecessary sensitive values.
- Security review covering storage, access control, CSRF protection, input validation and prevention of unintended public exposure of member data.

## Change history

- 2026-12-17: contacts export (acceptance criterion 21) refined by [REQ-015](015-memberContactRecords.md) to include telephone number and email, use `HWFC` as the organisation for everyone and exclude Lapsed members.

- 2026-12-14: add Visiting Players and independent Home Club affiliation to 0.7 scope; implementation and verification pending.

- 2026-12-11: reconcile active scope and verification with REQ-010; move member-facing self-service and virtual card to REQ-012, retaining superseded criterion numbers for traceability.
- 2026-12-11: included declaration implementation in 0.6.1; requirement remains InProgress pending remaining work and verification.

- 2026-12-10: clarify existing-member declaration mandatory first name, last name, email and agreement; Membership ID optional. Email verification, conservative matching, incomplete Pending creation and administrator review implemented in development on 0.6.1; verification, incomplete-field handling, direct editing and retention integration outstanding.

- 2026-12-08: updated — the application form asks for the address as Address line 1, Address line 2 (optional), Town or city and County (optional), stored as one comma-separated address; UK postcodes are stored in standard form (`BT27 5EU`), other postcodes as typed. Import accepts the same four columns in place of Home address, joins multi-line addresses with commas and warns about non-UK postcodes; `scripts/tidyMemberAddresses.php` tidies existing records once with a backup and History entries.
- 2026-12-08: updated by [REQ-010](010-removeFinancialTracking.md) — membership fee payment tracking (payment plans, payment status, recorded payments) is withdrawn; fee and bank-transfer details stay in the acceptance email. Membership periods, expiry, Lapsed and renewal reminders remain; Lapsed is now also set automatically when expiry passes and can be set by hand.
- 2026-10-29: clarified — explicitly reversed acceptance releases the allocated Membership ID for reuse; IDs remain reserved when membership lapses or ends.
- 2026-10-15: created — add online membership applications, member database administration, GDPR-supporting controls, permanent Membership IDs and a club-branded virtual membership card with optional photograph support.
- 2026-10-15: updated — add membership fee payment tracking, membership periods and expiry/renewal history, and require bank-transfer details to reuse the protected club-shop bank configuration.
- 2026-10-27: status ToDo -> InProgress — myBoard.
