# 009: Admin second factor

## Status

ToDo

## Outcome

As a `club administrator`, I need a second sign-in step in addition to my password so that a stolen or guessed password alone cannot open the administration area containing members' personal and health information.

## Context

[REQ-003](003-adminAuthentication.md) was originally specified with a six-digit SMS PIN on every login. On 2026-12-07 the club chose to go live with username and password only and to add a second factor later. This requirement holds that later work.

The original SMS design needs a paid SMS provider. An authenticator app (time-based codes) or an emailed code are possible alternatives; the method is to be agreed before implementation.

## Scope

- Require a second factor after a correct password on every new sign-in, before an admin session is established.
- Enrol each existing administrator in the chosen method without locking them out.
- Make codes single-use, short-lived and limited to a few attempts, generated from a cryptographically secure source and stored only in a non-reversible form.
- Keep the delivery method behind a provider-neutral boundary.
- Keep second-factor secrets and provider credentials out of Git and public web content.
- Log second-factor successes and failures without recording codes.

## Out of scope

- Remember-this-device or skipping the second factor on trusted devices.
- Hardware security keys and recovery codes, unless chosen when the method is agreed.

## Acceptance criteria

To be finalised when the method is agreed. At minimum:

1. Given a correct password, when the second factor has not been completed, then no admin page is accessible.
2. Given a valid unused code, when it is entered in time, then the session is established and the code cannot be reused.
3. Given an expired, reused or repeatedly wrong code, when it is entered, then it is refused and a new sign-in is required after the attempt limit.

## Dependencies and decisions

- Builds on REQ-003 and [ADR-003](../../adr/003-adminPasswordSignIn.md).
- Second-factor method: Pending (SMS PIN, authenticator app or emailed code).

## Verification

- To be defined with the chosen method; extend `tests/test_adminAuthHttp.py`.

## Change history

- 2026-12-07: created — second factor moved out of REQ-003 when the club chose password-only sign-in for the first live release.
