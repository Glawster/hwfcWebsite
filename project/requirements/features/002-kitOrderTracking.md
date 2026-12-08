# 002: Kit order tracking

## Status

InProgress

## Outcome

As a `kit administrator`, I need to see every kit order received, track each one through payment, supplier fulfilment, receipt and handover, and view the emails sent to the member and kit manager, so that no member order is lost or left in an unclear state and questions about what was sent can be answered.

## Context

REQ-001 captures member kit ordering and emails the kit manager and member. Once an order has been accepted, the club also needs an internal workflow for following that order through to completion, delivered in the [REQ-006](006-adminPage.md) administration area.

Before this requirement, the email text was generated at send time and not kept, so the club could only see what was sent by searching an inbox.

## Scope

- List every received kit order on a Kit Orders admin page with its reference, member name, received date and time, batch, item count, total, current status, the date it reached that status and the kit-manager and member email states.
- Default the list to open orders (not `Complete` or `Cancelled`) and allow filtering by status or showing all orders.
- Provide an order detail page with Order Details, Status and Emails tabs.
- Track status using the REQ-001 lifecycle with an added supplier-receipt step: `Payment Pending`, `Paid`, `Ordered`, `Goods Received`, `Ready For Collection` (collection orders) or `Dispatched` (delivery orders), `Complete`, or `Cancelled`.
- Record each status change with the date it happened, an optional note, when it was recorded and who recorded it. Allow a note to be added without changing status. Allow any valid status to be chosen so mistakes can be corrected by a further entry; never edit or delete history.
- Store an exact copy of every notification attempt (recipient, address, subject, headers, body, time and accepted/failed result) in the order record at send time, including failed attempts and retries.
- Resend the kit manager email for named orders or all open orders from the command line, to the currently configured address, recording each resend and who made it; never resend member emails.
- For orders accepted before copies were stored, show a reconstruction from the order record that is clearly identified as not the exact text sent.
- Keep tracking state in the existing private order record so the order reference remains the link and no duplicate store exists ([ADR-002](../../adr/002-kitOrderTrackingInOrderRecords.md)).

## Out of scope

- Emailing the member when status changes.
- Authentication and administrator roles; sign-in is provided by [REQ-003](003-adminAuthentication.md) and there are no roles.
- Supplier integration or automated payment reconciliation.
- Editing order contents, resending emails from the browser or deleting orders.

## Acceptance criteria

1. Given received kit orders, when an administrator opens Kit Orders, then each open order is listed with its received date, current status, the date of that status and both email states, and orders can be filtered by status or shown in full.
2. Given an accepted kit order, when an administrator views it, then its payment, supplier-order, goods-received and member-handover state can be determined from its current status and status history.
3. Given an accepted kit order, when its fulfilment progresses, then an administrator can record the new status with a date and optional note, and the history shows it newest first with when and by whom it was recorded.
4. Given an invalid change (unknown status, a hand-over step for the other fulfilment method, a future date, a date before the order was received, an unchanged status with no note, an over-long note or an invalid CSRF token), when it is submitted, then it is refused and the order record is unchanged.
5. Given a newly accepted order, when its notifications are attempted, then the order record keeps exact copies of the kit-manager and member emails, including failed attempts and later retries, and the Emails tab displays them.
6. Given an order accepted before email copies were stored, when its Emails tab is opened, then a reconstruction is shown with a notice that it may differ from what was sent.
7. Given a tracked order, when it is viewed later, then the current state remains associated with the original kit order reference.
8. Given kit manager emails sent to a wrong address, when the address is corrected and they are resent for named or open orders, then only the kit manager receives them at the corrected address, finished orders are skipped, and each resend appears on the Emails tab alongside the original or its rebuilt copy.

## Dependencies and decisions

- Depends on REQ-001 Member kit ordering.
- Delivered within REQ-006 Administration page; access is protected by REQ-003 Admin authentication.
- [ADR-002: Kit order tracking in the private order records](../../adr/002-kitOrderTrackingInOrderRecords.md).

## Verification

- `tests/test_kitAdminHttp.py` places real orders through `/kit/` and covers the list and filters, exact email copies against the captured mail, status history, notes without status change, refused changes, delivery-only statuses, failed and retried email copies, reconstructed emails for older orders, unknown references and kit manager resends (dry run, open orders, older orders, failures and usage). `tests/test_adminAuthHttp.py` covers sign-in for the Kit Orders pages.
- Staging retest following [kit order tracking operations](../../../documentation/kitOrderOperations.md#kit-order-tracking).

## Change history

- 2026-12-08: updated — add a command-line kit manager resend after the configured address was found to be wrong.
- 2026-12-07: refined for implementation — added the Kit Orders admin list, detail tabs, status workflow with dated history, stored email copies and reconstruction for older orders; set to InProgress.
- 2026-10-08: created from initial requirement to track supplier placement, money received, goods received and member handover; detailed design to follow.
