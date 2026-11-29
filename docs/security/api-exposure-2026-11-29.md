# API exposure check — 29 November 2026

## Result

No anonymous access to private application data or actions was confirmed in this focused check. The deployed site is internet-reachable, as expected for the shop application, but the tested private endpoints require authentication. This is an access-control check, not a complete penetration test.

The local development server listens on `127.0.0.1:8787`, not all network interfaces. No active application tunnel or Apache proxy to port 8787 was observed in the inspected process list and configuration. External router/firewall rules were not audited.

## Evidence

### Local anonymous reads

Checked all 59 registered GET routes guarded by `auth`, `shop` or `admin.session`, using fresh requests without a signed-in session and without following redirects. Nine returned HTTP 401; fifty redirected to sign-in with HTTP 302. None returned a successful private-data response or server error. Dynamic object IDs were substituted with `1`; form and sample-document parameters used valid names.

### Local anonymous writes and CSRF

Tested loan previews, draft updates, interest payments and admin shop updates. Requests without a CSRF token returned HTTP 419. Supplying a valid token from an anonymous shop session still redirected shop requests to sign-in. Supplying a token from the separate anonymous admin session still redirected admin shop/account writes to admin sign-in. A CSRF token alone does not authorize access.

### Live site: unauthenticated, read-only requests

| URL on `https://mydhiranbook.shop` | Result |
| --- | --- |
| `/dhiran/loans` | 302 to `/login` |
| `/dhiran/borrowers/search?q=Test` | 302 to `/login` |
| `/dhiran/drafts/new-loan` | 404; new local draft endpoint is not available here |
| `/admin/shops` | 302 to `/admin/login` |
| `/subscription/status` | 401 |
| `/.env` | 403 |

The observed production session cookie is Secure, HttpOnly and SameSite=Lax. No wildcard Access-Control-Allow-Origin header was observed on the tested responses. No live accounts were signed into or live write requests submitted for this check.

### Server-side controls

- [UseShop.php](/home/himanshu/Desktop/Dhiran%20ERP/app/Http/Middleware/UseShop.php:13) refuses missing sessions, checks account/shop/access status, and establishes the current shop context.
- [AdminSession.php](/home/himanshu/Desktop/Dhiran%20ERP/app/Http/Middleware/AdminSession.php:13) checks the separate admin session; lines 15–22 enforce password/session age, active status and MFA for protected admin routes.
- [BelongsToShop.php](/home/himanshu/Desktop/Dhiran%20ERP/app/Models/Concerns/BelongsToShop.php:13) restricts tenant models to the current shop and returns no rows when the context is missing.
- [routes/dhiran.php](/home/himanshu/Desktop/Dhiran%20ERP/routes/dhiran.php:5) applies the shop gate and per-action permissions to business endpoints, including previews and drafts. Sensitive operations also retain their existing throttles and submit-once protection.
- [ShopManagementController.php](/home/himanshu/Desktop/Dhiran%20ERP/app/Http/Controllers/Admin/ShopManagementController.php:18) checks admin permissions inside the controller in addition to the admin-session route gate.
- [filesystems.php](/home/himanshu/Desktop/Dhiran%20ERP/config/filesystems.php:3) stores uploaded evidence privately, with no public storage link configured.

## Verification

Targeted cross-shop, preview, draft, admin-security and staff-write-permission tests passed: **18 tests, 257 assertions**. The command used was `bash scripts/test --filter 'CrossShopAccessTest|ServerDraftTest|ServerPreviewTest|AdminSecurityTest|test_dhiran_view_only_staff_gets_403_on_every_write_route_of_the_shop_app'`.

No application behavior, permissions or deployment configuration was changed during this check.

## Scope and remaining uncertainty

Login, registration, password recovery, public marketing pages and the health endpoint are intentionally public. Their existence does not imply public access to borrower or financial records. Endpoint URLs remain observable to anyone using the application; access must continue to be enforced by the server.

Authenticated cross-shop attempts and restricted-role writes were exercised in the isolated test database, not against production. Production MFA/role enforcement was inspected in local source, not re-proven through a full authenticated live audit. Hosting, firewall, denial-of-service resistance, dependency vulnerabilities and unrelated application security were outside this focused check.

The bundled security skill has no PHP/Laravel backend reference. Backend checks therefore used the installed code and [Laravel's official authentication guidance](https://laravel.com/framework/docs/12.x/authentication.). Frontend guidance was consulted for session storage and cross-origin concerns.
