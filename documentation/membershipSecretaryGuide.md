# Membership secretary guide

How the membership secretary looks after member records in the website administration area: new applications, membership dates, member details, notes, consent and privacy requests. Written for the membership secretary; it can be sent to them as it is. Membership payments and subscriptions are handled outside the website and are not covered here. Technical setup is in [membership operations](membershipOperations.md).

## Signing in

See [using the admin area](adminUserGuide.md) for signing in, choosing your password and signing out. Your username is your first and last name, like `jane.smith`. Everything you change is recorded under your username.

## Finding members

Click **Members** on the dashboard. The cards at the top count members by status, and the list shows every member with their status and Membership ID.

Type in the search box to find someone by name, email, telephone number or Membership ID. Click any column heading to sort the list; click the same heading again to reverse the order. The arrow indicates the active direction. The search and Code of Conduct filter continue to apply.

| Status | Meaning |
|---|---|
| **Pending** | A new application, or an imported member, waiting to be accepted. |
| **Active** | An accepted member with a Membership ID. |
| **Lapsed** | A former member whose membership has run out. |
| **Rejected** | An application that was not accepted. |

Click a name to open the member's record. It has tabs; the ones for member maintenance are:

- **Member Details** — name, preferred name, Membership ID, date of birth, address, email, telephone, preferred contact method and their original form answers. Application actions appear here too.
- **Date Details** — membership status, Member Since, start date and expiry date.
- **Notes** — internal notes for club administrators.
- **History** — every recorded change to the record, when, and who made it.
- **Data Protection** — photography consent and privacy requests.

## Code of Conduct (0.6.1)

Once the update has been tested and deployed, direct existing members to Members → Code of Conduct → Confirm your agreement. They provide their name, email address, optional Membership ID and agreement, then click the emailed link within 30 minutes. No further confirmation button is required; the website shows a receipt rather than another empty form.

On the Members list, use the Code of Conduct filter to find Accepted or Outstanding records. Open Data Protection on an individual member record to see the accepted version and date.

- A verified declaration matching an existing record does not change that person's membership status.
- A declaration from someone not found in the register can create a Pending record containing their name and email. Check that the person is genuinely a member before approval and arrange to collect the missing details. Do not treat blank details or default health/photography flags as answers.
- Open Review Code of Conduct declarations for uncertain matches. Verify the person's identity before selecting the correct record and recording agreement, or dismiss a declaration that should not be attached. This does not approve membership.

Direct editing of member details is available in 0.7a5. Explicit unknown consent/health states and paper declaration recording are still being developed. Member self-service is available in **My Membership** for eligible Active and Lapsed members and Pending applicants without a Membership ID. Visiting Player access remains subject to its separate classification workflow.

## My Membership (members signing in)

**My Membership** is the part of the public website where members sign in to see their own membership. It is being built in stages:

- **Now (0.7a5):** eligible members can sign in, see their membership details and virtual card if current, and update permitted personal and safety information.
- **Now also:** members can submit identity-change requests for administrator approval.
- **Pending applicants:** can sign in with a unique registered email, complete their details and request membership details corrections without gaining membership rights. The dashboard shows Pending, not a membership card or membership dates. Health and photography choices must be confirmed explicitly when saving; the legacy database still cannot distinguish unknown from No.

It stays switched off until the website administrator has finished the security checks. While it is off, the **My Membership** link does not appear in the website menu and members cannot use it. Don't direct members to it until you are told it is live.

My Membership is completely separate from the admin area. Members never see the admin area, and your administrator account does not sign you in to My Membership.

### How members sign in

There are no member passwords. A member:

1. Opens **My Membership** in the website menu and enters their email address.
2. Receives an email titled **"HWFC My Membership sign-in"** with a link. It works once, for 30 minutes.
3. Opens the link and selects **Confirm Sign-In**. JavaScript must be switched on in their browser.

The website always says "If your email address is eligible, we will send you a sign-in link", whether or not the address is on the register, so it never reveals who is a member. It tells them to contact the membership secretary if they can't sign in.

They are signed out after 30 minutes without activity, after 8 hours in any case, or when they select **Sign Out**.

### What members see

After signing in, a member sees only their own record:

- **Membership Details:** Membership ID, status, Member Since, Membership Start Date and Expiry Date, with a line explaining where their membership stands. A date that hasn't been recorded shows as "Not recorded"; nothing is guessed.
- **Virtual Membership Card:** a club card with their first and last name, Membership ID, status and the date it is valid until. The card only appears while the member is **Active** and their expiry date is today or later. It doesn't show their section or a photograph yet.

They never see notes, History or anyone else's record. Looking at My Membership never changes a record: it doesn't lapse, renew or activate anyone.

### Members updating their own details

From the dashboard, **Update My Details** opens a form with the member's own:

- preferred name;
- home address and postcode;
- telephone number and preferred contact method;
- first and second emergency contacts;
- health and participation answer and details;
- photography and publicity consent.

They select **Save Changes** or **Cancel**. The same rules as the application form apply: the address, postcode, telephone number, contact method and first emergency contact are required, a second emergency contact needs all three of its details or none, and health details are required when they answer Yes. Answering No removes the health details the club held. Nothing is saved if anything is wrong.

Members **can't** change their name, date of birth, registered email address, Membership ID, status, membership dates, notes or History. The form shows name, date of birth and email read-only. Members can select **Request Membership Details Change** to submit corrections for your approval. You can still use **Edit Details** for independently verified corrections.

Each save adds a **Member Details Updated** entry to the member's History, with the actor "member (My Membership)" and the names of the fields that changed, but not the old or new values. A change to photography consent also shows Yes or No before and after.

If a record is missing required details (for example after an import), the dashboard and the form list them and ask the member to add them. A missing date of birth (or the import's 01/01/1970 placeholder) is shown as "Not recorded"; set it with **Edit Details**.

If you change a member's contact details while they have the form open, their save is refused with a message, and the form reloads showing your change so they can check it and save again. Nothing you entered is overwritten.

| What the record shows | What the member sees |
|---|---|
| Active, expiry date today or later | Status **Active**, "Your membership is active until …" and the card. |
| Active, expiry date passed (not yet lapsed automatically) | Status **Expired**, "Your membership expired on …", no card. |
| Active, no expiry date | Status **Active**, a note that the expiry date hasn't been recorded, no card. |
| Lapsed | Status **Lapsed**, "Your membership lapsed on …", no card. |

Members who see an expired or lapsed membership are asked to contact you to renew; renew them as described under **Membership dates and Lapsed members**. If a member says their details are wrong, the page directs them to the contact page; correct the record as described under **Correcting member details**.

### Who can sign in

A member can sign in only when all of these are true:

- their status is **Active** or **Lapsed**;
- they have a Membership ID;
- the email address they type matches the one on their record (capitals and spaces at either end don't matter);
- no other record on the register, of any status, has the same email address.

Pending applicants without a Membership ID may sign in; Rejected records and Pending records unexpectedly holding an ID cannot. Pending access does not approve an application. Once approved and allocated an ID, the applicant must sign in again.

### When a member can't sign in

Work through these in order:

1. **Check their record.** Make sure they are Active or Lapsed with a Membership ID, or Pending without an ID, and that the email on **Member Details** is the one they are using.
2. **Search the Members list for their email address.** If more than one record has it (for example a couple sharing an address, or an old Pending or Rejected application), nobody with that address can sign in. Each person needs their own email address on their own record, or the duplicate record needs correcting.
3. **Correct a wrong email** using **Correcting member details** below. Changing the email on a record signs the member out and cancels any sign-in links already sent.
4. **Ask them to check their junk folder**, and to use the newest email if they asked more than once. Only the three most recent links work, and each only for 30 minutes and only once.
5. **Too many requests:** after five requests in an hour from the same place, no more emails are sent for that hour. Ask them to wait an hour and try once more.

If none of these explain it, pass it to the website administrator.

## New applications

People apply on the website's Members page, and their application arrives in the list as **Pending**. Members imported from the Google Form also start as Pending (see below).

1. Open the member and check their details on **Member Details**.
2. Check **Member Since** and **Membership Start Date** before selecting **Accept Application**. New website applications default to today; imports and Code of Conduct records retain known dates or leave unknown dates blank. Blank Member Since defaults to the start date if supplied. Expiry is calculated as start plus one year less a day. Acceptance assigns the next available Membership ID and sets Active, or Lapsed if the calculated expiry has passed. New applications with complete current dates continue to the acceptance email preview; no email is sent automatically.
3. Or choose **Reject Application** if they should not become a member. Add a note on the **Notes** tab saying why.

### Returning members

If someone who used to be a member applies again, their new application shows a **Possible Returning Member** panel on Member Details. It appears when the application has the same name and date of birth, or the same email address, as an existing Active or Lapsed member. A missing email address or date of birth never counts as the same, so records with only a name and phone number aren't matched with each other.

1. Open the existing member from the link in the panel and check it is the same person.
2. Back on the new application, set **New Membership Start Date** to the start of their new membership year (normally the date they paid).
3. Choose **Rejoin As HWFC-…**.

They keep their existing record and Membership ID. The details from the new application (address, contacts, health information, consent) replace the old ones, the new membership year starts, they become **Active**, and Member Since stays as it was. The new application is merged into their record, so there is one record per person; its history moves across and a note is added. The welcome email page then opens, as for a new member. Rejoining cannot be undone, so check carefully first.

If it is not the same person, accept or reject the application as usual and ignore the panel.

If you accept or reject someone by mistake, open their record and choose **Undo Acceptance** or **Undo Rejection** on Member Details. They go back to Pending. Undoing an acceptance releases the Membership ID so it can be reused, as long as you haven't told the member their ID yet.

## Membership dates and Lapsed members

Each accepted member has three dates, shown on **Date Details**:

- **Member Since** — when they first joined the club. It stays the same when they renew.
- **Membership Start Date** — the start of their current membership year.
- **Expiry Date** — the last day of their current membership. It is always one year after the start date, less a day, so you never enter it.

To change Member Since or the start date, edit them and choose **Save Membership Dates**; the expiry date is worked out again. If you leave Member Since blank, it is set to the start date.

- **Lapsing happens automatically.** When an Active member's expiry date has passed, they become **Lapsed** the next time the admin pages are opened. History shows this as an automatic change.
- **Renewing:** when a member renews, set their **Membership Start Date** to the start of their new membership year and save; the expiry date follows. Leave Member Since as it is. A Lapsed member becomes **Active** again. (If a lapsed member sends in a new application instead, see Returning members above.)
- **Changing the status yourself:** the **Membership Status** choice on the same form lets you mark someone Lapsed, for example if they tell you they are leaving, or Active again. A member can only be made Active if their expiry date is today or later; otherwise set a new start date first.

Every change is recorded in History with your username.

## Notes

Use the **Notes** tab for things other administrators need to know, for example "Prefers a phone call in the evening" or "Date of birth to be confirmed". Save with **Save Notes**; earlier versions are kept in History.

Keep notes factual and brief. Don't record health or other sensitive details here that the club doesn't need.

## Photography consent

On the **Data Protection** tab, set **Photography / Publicity Consent** to Yes or No and choose **Update Consent** when a member tells you they have changed their mind. Only record Yes if they clearly agreed. Members can also change it themselves under **Update My Details** in My Membership; their change appears in History.

## Membership Details Change Requests

Open **Membership Details Change Requests** on the administration dashboard; the tile shows the number awaiting review. Members submit proposed first name, last name, date of birth and registered email from My Membership. Nothing changes until approval. Compare the original and requested values and confirm the person's identity through a trusted contact route. For an email change, independently verify control of the new mailbox before ticking the verification checkbox; the website does not send an automated verification email. Do not rely solely on the proposed address or the member's request. Select **Approve** or **Reject**. Duplicate email addresses and stale records cannot be approved; resolve the conflict or reject and request a fresh submission. Members can see recent request statuses. Approval of a new email invalidates outstanding sign-in links and the old session at its next check. Decisions appear in History. No automatic decision notification is sent.

## Correcting member details

Members can correct their own contact, emergency-contact, health and photography details in My Membership (see **Members updating their own details**), so you can point them there. Their name, date of birth and email address need you.

### Edit Details

On the member's **Member Details** tab, select **Edit Details**. The form has:

- first name, last name, preferred name and date of birth;
- home address, postcode, email address, telephone number and preferred contact method;
- both emergency contacts;
- health and participation answer and details;
- photography and publicity consent.

Change what you need and select **Save Changes**, or **Cancel** to leave the record as it was. The same checks as the application form apply, and nothing is saved if anything is wrong. Status, Membership ID and dates aren't on this form: use the Member Details actions and the **Date Details** tab.

- **History:** each save adds a **Member Details Updated** entry under your name, showing each changed field's old and new value. Health details are shown only as "Changed", never what they say.
- **Email address:** changing it changes where My Membership sign-in links go, and signs the member out if they are signed in. If another record already has the address, nothing is saved until you confirm it (see Shared telephone numbers and email addresses below), because neither member can sign in to My Membership while they share one. Changing only capitals or spaces in an address keeps the stored address as it is.
- **Changes made at the same time:** if the member, an import or another administrator changes the record while you have the form open, your save is refused. The form reloads with the current details so you can make your changes again.

### Edit Contact Details

Some Pending records hold little more than a name and a telephone number, for example people added from the club's WhatsApp groups. **Edit Details** needs every answer before it will save, so for these records the Member Details tab also shows **Edit Contact Details**.

It changes only the first name, last name, preferred name, email address and telephone number. Only the first name is required. Everything else on the record stays as it is; use **Edit Details** once you have the address, emergency contact, health and photography answers.

- The button only appears on Pending records that are still missing details. Accepted members and complete applications use **Edit Details**.
- **History** adds a **Member Details Updated** entry under your name showing each changed field's old and new value, as Edit Details does.
- You can accept these records before every detail is in while the register is being built. New applications through the website form always arrive complete.
- As with Edit Details, a save is refused if the record changed while you had the form open, and a telephone number or email address another record already holds needs your confirmation first.

### Adding someone known only by name and telephone number

Use **Add Contact** on the **Members** page for someone the club knows only from a WhatsApp group or a phone contact.

- Enter the first name, telephone number and where the details came from (for example "Club WhatsApp group"). Last name, preferred name and email address are optional.
- The record is saved as **Pending** with everything else blank and the Code of Conduct not accepted. **No email is sent.**
- **History** shows **Member Contact Created** under your name, with where the details came from. The telephone number is not written into History.
- Fill in more later with **Edit Contact Details**. Once the record has an email address that no other record uses, the member can sign in to My Membership and complete it themselves.
- If someone else on the register already has that telephone number, nothing is saved yet: see **Shared telephone numbers** below.

### Shared telephone numbers and email addresses

When you add a contact, or change a telephone number or email address with **Edit Contact Details** or **Edit Details**, the website checks whether any other record already has it. For numbers, spaces don't matter, and +44 7700 900001 counts as the same as 07700 900001. For email addresses, capitals and spaces don't matter. While two records share an email address, neither member can sign in to My Membership.

- If one does, **nothing is saved yet**. The page names the other record (or records); each name opens in a new tab so you can check it.
- If it is the same person, cancel and update their existing record instead.
- If it really is shared, for example by a couple, tick **I have checked: save this telephone number (or email address) even though another record holds it** and save again. If both are shared, there is a box for each.
- In the import preview, rows with a number already on the register (or earlier in the spreadsheet) say so and start unticked. **Check All** leaves them unticked; tick each one you have checked.

### Many corrections at once

For corrections to many records, use the import:

1. On **Member Import/Export**, use **Export Member Responses** to download the register as a CSV file.
2. Correct the details in the file, keeping the **Membership ID** column as it is.
3. Upload the edited file under **Upload Member Responses** with **update mode** ticked.
4. The preview lists each change. Tick only the rows you mean to change and confirm.

Blank cells leave the existing value unchanged. A blank date of birth or email address is exported as "Not supplied"; the import reads that as blank, so leaving it changes nothing. Replace it with the real value to fill it in. Status and Membership ID can't be changed this way. Export a fresh file just before you edit it. If a member has changed their details in My Membership since your export, the preview shows their newer details being changed back; untick those rows.

## Adding members from the Google Form

New responses to the club's member responses Google Form can be brought in without retyping them:

1. In Google Sheets, open "Hillsborough Walking Football Club – Member Responses" and download it as Microsoft Excel (.xlsx), or as CSV for the Form Responses sheet.
2. On **Member Import/Export**, upload it under **Upload Member Responses** (leave update mode unticked).
3. Check the preview. Rows already in the register are shown as **Duplicate** and skipped. Rows marked **Invalid** give the reason; correct them in the sheet and import again.
4. Tick the **New** rows to add and confirm. They arrive as **Pending**; accept each one as above.

If a date of birth is missing, the member is given 01/01/1970 with a note on their record so it can be corrected.

Addresses are saved on one line with commas between the parts, and postcodes in the usual form, such as BT27 5EU. If the Google Form asks for the address in separate questions (**Address line 1**, **Address line 2**, **Town or city** and **County**, with those exact headings), the parts are joined for you. An address typed on several lines is joined with commas too, but one typed on a single line, such as "7, The Close Lisburn", is kept as typed; correct it as described under **Correcting member details**. The preview warns about any postcode that isn't a UK postcode.

## Phone contacts

**Export Contacts** on **Member Import/Export** downloads a contacts file (.vcf) to import into the phone used for the club WhatsApp groups, so WhatsApp shows the names held on the website.

- It includes everyone **Pending** or **Active** who has a telephone number, with their full name, number, email address if held, and **HWFC** as the organisation. Their emergency contacts (name, relationship and number) are in the contact's notes, so they are on the phone at sessions. **Lapsed** and **Rejected** records are left out.
- The page shows how many contacts will be exported and how many are left out because they have no telephone number. Add the missing numbers on the member records to include them.
- The file holds emergency contacts as well as members' own details. Move it to the phone by cable, AirDrop or Nearby Share rather than email, then delete it from the computer and the phone's downloads.

## Looking after member data

- **The export file contains health and emergency-contact details.** Keep it on a club device only, don't email it, and delete it when you have finished.
- **Requests from members** to see, correct or delete the information the club holds about them are handled by the website administrator. Note the request on the member's **Notes** tab with the date, and pass it on straight away; the club normally has one month to respond. The member's **Data Protection** tab explains each type of request, and the [club privacy notice](https://hillsboroughwalkingfootball.com/privacy/) is what members have been told.
- **Contacting members** — use the details in their record for club business only, and their preferred contact method where you can.
- **Sign out** when you have finished, especially on a shared computer.

Any problems, contact the website administrator.
