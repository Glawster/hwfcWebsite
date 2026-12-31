# Membership secretary guide

How the membership secretary looks after member records in the website administration area: new applications, membership dates, member details, notes, consent and privacy requests. Written for the membership secretary; it can be sent to them as it is. Membership payments and subscriptions are handled outside the website and are not covered here. Technical setup is in [membership operations](membershipOperations.md).

## Signing in

See [using the admin area](adminUserGuide.md) for signing in, choosing your password and signing out. Your username is your first and last name, like `jane.smith`. Everything you change is recorded under your username.

## Finding members

Click **Members** on the dashboard. The cards at the top count members by status, and the list shows every member with their status and Membership ID.

Type in the search box to find someone by name, email, telephone number or Membership ID.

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

Direct editing of member details, explicit unknown consent/health states and paper declaration recording are still being developed. Until these are available, follow the existing protected correction process below. Member self-service is planned for 0.7.

## New applications

People apply on the website's Members page, and their application arrives in the list as **Pending**. Members imported from the Google Form also start as Pending (see below).

1. Open the member and check their details on **Member Details**.
2. Check **Member Since** and **Membership Start Date** before selecting **Accept Application**. New website applications default to today; imports and Code of Conduct records retain known dates or leave unknown dates blank. Blank Member Since defaults to the start date if supplied. Expiry is calculated as start plus one year less a day. Acceptance assigns the next available Membership ID and sets Active, or Lapsed if the calculated expiry has passed. New applications with complete current dates continue to the acceptance email preview; no email is sent automatically.
3. Or choose **Reject Application** if they should not become a member. Add a note on the **Notes** tab saying why.

### Returning members

If someone who used to be a member applies again, their new application shows a **Possible Returning Member** panel on Member Details. It appears when the application has the same name and date of birth, or the same email address, as an existing Active or Lapsed member.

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

On the **Data Protection** tab, set **Photography / Publicity Consent** to Yes or No and choose **Update Consent** when a member tells you they have changed their mind. Only record Yes if they clearly agreed.

## Correcting member details

Member details can't be typed straight into the record. To correct them:

1. On **Member Import/Export**, use **Export Member Responses** to download the register as a CSV file.
2. Correct the details in the file, keeping the **Membership ID** column as it is.
3. Upload the edited file under **Upload Member Responses** with **update mode** ticked.
4. The preview lists each change. Tick only the rows you mean to change and confirm.

Blank cells leave the existing value unchanged. Status and Membership ID can't be changed this way. For a single small correction, you can instead ask the website administrator to make it.

## Adding members from the Google Form

New responses to the club's member responses Google Form can be brought in without retyping them:

1. In Google Sheets, open "Hillsborough Walking Football Club – Member Responses" and download it as Microsoft Excel (.xlsx), or as CSV for the Form Responses sheet.
2. On **Member Import/Export**, upload it under **Upload Member Responses** (leave update mode unticked).
3. Check the preview. Rows already in the register are shown as **Duplicate** and skipped. Rows marked **Invalid** give the reason; correct them in the sheet and import again.
4. Tick the **New** rows to add and confirm. They arrive as **Pending**; accept each one as above.

If a date of birth is missing, the member is given 01/01/1970 with a note on their record so it can be corrected.

Addresses are saved on one line with commas between the parts, and postcodes in the usual form, such as BT27 5EU. If the Google Form asks for the address in separate questions (**Address line 1**, **Address line 2**, **Town or city** and **County**, with those exact headings), the parts are joined for you. An address typed on several lines is joined with commas too, but one typed on a single line, such as "7, The Close Lisburn", is kept as typed; correct it as described under **Correcting member details**. The preview warns about any postcode that isn't a UK postcode.

## Looking after member data

- **The export file contains health and emergency-contact details.** Keep it on a club device only, don't email it, and delete it when you have finished.
- **Requests from members** to see, correct or delete the information the club holds about them are handled by the website administrator. Note the request on the member's **Notes** tab with the date, and pass it on straight away; the club normally has one month to respond. The member's **Data Protection** tab explains each type of request, and the [club privacy notice](https://hillsboroughwalkingfootball.com/privacy/) is what members have been told.
- **Contacting members** — use the details in their record for club business only, and their preferred contact method where you can.
- **Sign out** when you have finished, especially on a shared computer.

Any problems, contact the website administrator.
