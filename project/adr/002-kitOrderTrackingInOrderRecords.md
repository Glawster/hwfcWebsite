# 002: Kit order tracking in the private order records

Date: 2026-12-07
Status: Accepted
Requirement: [002: Kit order tracking](../requirements/features/002-kitOrderTracking.md)

## Context

REQ-002 needs status tracking and copies of the emails sent for each kit order, shown in the REQ-006 administration area. Kit orders are private JSON records ([ADR-001](001-privateKitOrderRecords.md)); membership administration uses the SQLite member database. REQ-006 requires administration to use each feature's authoritative store rather than a duplicate.

## Decision

Keep tracking in each order's existing JSON record:

- `status` remains the current status; `statusHistory` is an append-only list of `{status, from, date, recordedAt, note, actor}` entries, starting with `Payment Pending` when the order is accepted.
- `emails` is an append-only list of every notification attempt with recipient, address, subject, headers, body, time and result, written at send time inside `kitNotify`.
- Admin status changes take the same per-order lock as notification retries and use the existing atomic replacement, so a retry and an admin update cannot overwrite each other.
- Records from before this decision are read without migration: history starts from the acceptance time and email text is reconstructed and labelled as such.

## Consequences

Order references remain the only link and there is no synchronisation between stores. Listing scans every order file, which is acceptable for the club's order volumes but would need an index if volumes grew substantially. Reporting across orders needs code rather than SQL. Order records grow with each email attempt, including copies of the bank-transfer instructions, so they must keep the protections and backups ADR-001 requires. Reconstructed emails for older orders use the current configuration and may differ from what was sent.
