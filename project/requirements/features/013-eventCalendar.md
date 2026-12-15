# 013: HWFC event calendar and approval

## Status

ToDo

## Outcome

As a club member or administrator, I need a single authoritative calendar of HWFC events so players can find upcoming activities, propose events and review previous events without relying on a Facebook group.

## Context

Target release: 0.7. The NIWFF monthly calendar, Past Events and reviewed publication workflow are a functional reference only (Glawster/niwffWebsite, documentation/databaseWorkflows.md). HWFC will have an entirely independent event calendar, event records, submission and approval workflow and public pages. No shared data, synchronisation, automatic imports or cross-site publication. Reuse HWFC's existing PHP/SQLite architecture and administrator authentication. WhatsApp remains a communication channel for event links and session attendance polls.

## Scope

- Add a public Events navigation entry, navigable monthly calendar of approved forthcoming HWFC events, accessible chronological list and individual event detail pages with stable shareable URLs.
- Add Past Events, grouped by year with five recent year tabs and an Older archive. Completed approved events move to history automatically using Europe/London dates and event end date/time.
- Capture title, event category (tournament, friendly, club/social or other), description, start/end dates and optional times, venue/address, optional public organiser/contact information, external information link and optional poster URL. Allow section/age-group information where applicable without inference. Use guided date/time inputs and reusable venue choices with a new-venue option.
- Provide Create An Event submission. Collect submitter name/email privately, or use an eligible signed-in participant identity where available. Non-admin proposals are Pending with a receipt/reference and never publish automatically.
- Add an Events tile and pending count in the existing HWFC Admin dashboard. Use its authentication, CSRF protection and audit conventions. Support review, editing, explicit approval, rejection, changes requested, cancellation and withdrawal. Explicitly save/publish and audit administrative changes to approved events.
- Mark cancelled published events clearly; withdrawn events are removed from public view. Pending, rejected and withdrawn records must not appear on public calendar, details or feeds.
- Support secure amendment/resubmission after changes requested, with verified portal identity or expiring single-use credentials and deliberate confirmation. Resubmission returns to Pending. Optional notification emails must not expose secret-bearing links to BCC or ordinary logs; admin queue is authoritative.
- Keep records and review history in protected HWFC storage with additive migrations and backups. Keep private submitter information and review notes out of all public responses. Apply validation, rate limits, safe output escaping, privacy and retention controls.
- Use HWFC red/black styling, full-width responsive panels, accessible keyboard controls and a copyable URL for WhatsApp sharing.

## Out of scope

- NIWFF event feed, synchronisation, shared database, shared administrator accounts, automated imports or cross-site publication.
- Facebook event creation, automated WhatsApp posting, calendar synchronisation, online payments, attendance tracking, recurring-event automation, secure media uploads and replication of the weekly session timetable.

## Acceptance criteria

1. Approved upcoming events appear in the correct month with stable detail links; month navigation works across years and on mobile.
2. Completed approved events move automatically to the correct Past Events year using UK time. Pending, rejected and withdrawn records are never public.
3. Valid proposals create Pending records and references; explicit HWFC administrator approval is required before publication.
4. Invalid required fields, date ordering, links, abusive requests and invalid CSRF are rejected safely.
5. Authenticated HWFC administrators can review, edit, approve, reject, request changes, cancel and withdraw. Material changes record actor, time and decision; unauthorised operations fail.
6. Authorised amendments return to Pending with history preserved; invalid, expired and replayed credentials fail.
7. All public event routes expose only allowed published fields, not private contacts, notes or administrator data.
8. Cancellation and withdrawal behave consistently across calendar, archive and detail routes.
9. Calendar, list and forms are usable on desktop/mobile and via keyboard.
10. HWFC events and decisions are independent of NIWFF; changes on either website have no automatic effect on the other.

## Dependencies and decisions

- REQ-003 and REQ-006 for HWFC admin authentication and dashboard; REQ-005 for privacy; REQ-012 only where portal identity is used.
- Implement after the current My Membership work; allocate an alpha version during implementation.
- NIWFF is a design reference, not an integration.

## Verification

- PHP syntax, OMP checks, formatting hooks, HTTP regression tests with synthetic data.
- Check month/year boundaries, end dates, UK timezone, archive grouping, approval/amendment, cancellation/withdrawal, direct URL protection, auth, CSRF, rate limits, escaping and public-field allowlists.
- Verify independent data, migration/backup/restore and staging desktop/mobile usability before release.

## Change history

- 2026-12-15: add independent HWFC event calendar to 0.7 backlog; NIWFF pattern used only as a reference. Implementation pending.
