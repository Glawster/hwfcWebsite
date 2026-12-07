# 002: Kit order tracking — implementation prompt

Requirement: [002: Kit order tracking](../features/002-kitOrderTracking.md)

## Role

Implement and test the kit order tracking pages in the private administration area.

## Assigned acceptance criteria

All criteria 1–7 of REQ-002.

## Constraints

- Follow [ADR-002](../../adr/002-kitOrderTrackingInOrderRecords.md): tracking and email copies live in the existing private order JSON records; do not add a second store.
- Use the REQ-006 admin access gate (`hwfcRequireAdminDevelopmentAccess`), session CSRF token and the existing admin layout and styles.
- Do not email the member on status change, resend email from the browser, edit order contents or delete orders.
- Keep history append-only and keep reading older records without migration.

## Allowed files

- `kit/lib/kitOrder.php`, `kit/lib/kitTracking.php`, `kit/retryNotifications.php`
- `admin/kitOrders.php`, `admin/kitOrder.php`, `admin/kitOrderStatus.php`, `admin/lib/kitAdmin.php`, `admin/index.php`, `admin/admin.css`
- `tests/test_kitAdminHttp.py`
- `documentation/kitOrderOperations.md` and the project records for REQ-002

## Verification

```sh
for f in admin/*.php admin/lib/*.php kit/*.php kit/lib/*.php; do php -l "$f"; done
HWFC_TEST_PHP=php python3 tests/test_kitAdminHttp.py
HWFC_TEST_PHP=php python3 tests/test_memberImportHttp.py
```

## Handoff evidence

Test output, any acceptance criterion not yet verified on staging, and screenshots or notes from the browser retest.
