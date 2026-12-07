# 003: Admin authentication — implementation prompt

Requirement: [003: Admin authentication](../features/003-adminAuthentication.md)

## Role

Implement and test username and password sign-in for every `/admin/` page.

## Assigned acceptance criteria

All criteria 1–10 of REQ-003.

## Constraints

- Follow [ADR-003](../../adr/003-adminPasswordSignIn.md) and the niwff website pattern: `admins` table, `scripts/createAdmin.php`, hardened named session, generic failures.
- Store accounts and the sign-in log in the member database; no new store.
- Every admin page calls `hwfcRequireAdmin()`; keep only the REQ-006 local development bypass.
- No second factor, roles or browser account management (REQ-009 and later work).
- Never accept passwords as command-line arguments or record them in logs.

## Allowed files

- `admin/lib/adminAuth.php`, `admin/login.php`, `admin/logout.php`, the gate, actor and header lines of existing `admin/*.php` pages, `admin/admin.css`
- `members/lib/memberDb.php` (tables only), `scripts/createAdmin.php`, `scripts/.htaccess`
- `tests/test_adminAuthHttp.py` and adjustments to existing admin tests
- `documentation/adminAccessOperations.md` and the project records for REQ-003, REQ-006 and REQ-009

## Verification

```sh
for f in admin/*.php admin/lib/*.php members/lib/*.php scripts/*.php; do php -l "$f"; done
HWFC_TEST_PHP=php python3 tests/test_adminAuthHttp.py
HWFC_TEST_PHP=php python3 tests/test_kitAdminHttp.py
HWFC_TEST_PHP=php python3 tests/test_memberImportHttp.py
```

## Handoff evidence

Test output and the staging [acceptance check](../../../documentation/adminAccessOperations.md#acceptance-check) results before merging to `main`.
