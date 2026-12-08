# MyDhiranBook mobile API (v1)

Reference for the phone app, derived from `routes/mobile_v1.php`, `routes/mobile/*.php`, `app/Http/Controllers/Mobile/*`,
`app/Http/Middleware/Mobile/*`, `app/Support/MobileApi.php` and `bootstrap/app.php`. When code and this file disagree, the code wins: fix this file.

## Base URL and transport

- Base: `https://<host>/api/mobile/v1` (local: `http://127.0.0.1:8787/api/mobile/v1`). Every path below is relative to it.
- JSON in, JSON out. The `ForceJson` middleware sets `Accept: application/json` on every request, so an HTML error page is never returned.
  Exceptions: document endpoints return self-contained HTML, file endpoints stream bytes (see their rows).
- Every response carries `Cache-Control: no-store` (envelope responses) and an `X-Request-Id` header (same value as `meta.request_id`; quote it to support).
- Money is sent twice: an exact string (`"1234.50"`) and a formatted Indian-grouping string (`*_formatted`). The app never does money arithmetic.

## Authentication

- Sign in with `POST /auth/login` (the only unauthenticated route). It returns a Sanctum personal access token, prefixed `mdb_`.
- Send it as `Authorization: Bearer mdb_...` on every other call.
- Lifetime: 30 days (`MOBILE_TOKEN_DAYS`), sliding. `MobileSession` pushes `expires_at` forward to now + 30 days whenever less than 29 days remain, so about once a day of use.
- A token is bound to one device session (`device_id`). Signing in again from the same `device_id` ends the old session (reason `replaced`).
- A token stops working at once (`401 session_revoked`) when: the session was ended (logout, revoked from Account > devices, replaced), or the user's password changed.
- Access gates, in order, for every authenticated route: valid token (`unauthenticated`), app version (`app_update_required`), live session (`session_revoked`).
  Routes under the shop group also apply the shop state and the Pledge Loans module switch (`shop_*`, `access_expired`, `account_inactive`, `module_disabled`).
  Only `/me` and `/auth/logout` work while the shop is not open for business.
- Permissions are the web's `can:dhiran.*` gates. `/me` lists which of `dhiran.view create pay release renew reports settings forfeit audit` the user holds.

## Request headers

| Header | Required | Notes |
|---|---|---|
| `Accept: application/json` | recommended | forced server side anyway |
| `Content-Type: application/json` | for bodies | file uploads use `multipart/form-data` |
| `Authorization: Bearer mdb_...` | all but login | |
| `X-App-Version: 0.1.0` | recommended | compared with `MOBILE_MIN_APP_VERSION`; older answers `426 app_update_required`. Skipped when the header is absent. Also stored on the device session. |

### Idempotency (important: a body field, not a header)

There is no `Idempotency-Key` header. Money and record-creating writes need an **`idempotency_key` field in the request body**
(`MobileSubmitOnce`): 8 to 64 characters, `[A-Za-z0-9_-]`. Missing or malformed gives `422 validation_failed` on field `idempotency_key`.

- The first accepted request claims the key in the same DB transaction as the money it moves (scoped to shop and user, stored as `mobile:<key>`).
- Same key and same body again (retry, double tap): nothing is recorded, answer is `200` with `data.replayed: true` and the loan's **current** state.
- Same key with a different path or body: `409 idempotency_conflict`.
- A refused request (validation error, business rule, any non-2xx) rolls the claim back, so the corrected request can reuse the key.
- Generate a fresh key per user intent; reuse it only to retry the identical request. Keys are pruned after 30 days.

## Response envelope

Every `/api/mobile/*` response, success or failure:

```json
{
  "data": { },
  "meta": { "request_id": "uuid", "server_time": "2026-12-02T10:15:00+05:30", "api_version": "v1", "min_app_version": "0.0.0" },
  "errors": []
}
```

- Success: `data` holds the payload, `errors` is `[]`. Status 200, or 201 for creates (new loan, attachment upload).
- Failure: `data` is `null`, `errors` is a list of `{ "code": "...", "field": "name"|null, "message": "..." }`. `validation_failed` can list several entries (one per field message); every other code has exactly one.
- The app switches on `code`, never on `message`. Messages are fixed sentences, never SQL, paths or class names.
- Paginated lists return `data.page = { current, last, per_page, total }`; pass `?page=` and `?per_page=` (allowed: 10, 20, 50, 100; anything else becomes 20).

## Error codes

| Code | HTTP | When |
|---|---|---|
| `validation_failed` | 422 | Any validation failure (includes failed sign-in on field `identity`, sign-in lockout, wrong report password on `password`, missing `idempotency_key`) |
| `business_rule` | 422 | The loan engine refused (`App\Support\BusinessRule`): lock period, period lock, wrong loan status, amount above due... message is the engine's own sentence |
| `unauthenticated` | 401 | No or invalid bearer token |
| `session_revoked` | 401 | Device session ended, or password changed since sign-in. Sign the user out locally |
| `forbidden` | 403 | Missing `can:dhiran.*` permission, or other 403 |
| `shop_pending` | 403 | Shop awaiting approval |
| `shop_rejected` | 403 | Shop request not approved |
| `shop_suspended` | 403 | Shop suspended |
| `account_inactive` | 403 | User switched off |
| `access_expired` | 403 | Subscription/access ended |
| `module_disabled` | 403 | Pledge Loans not activated for the shop (activate on the website) |
| `not_found` | 404 | Unknown route, or record missing / belongs to another shop |
| `method_not_allowed` | 405 | Wrong HTTP verb |
| `idempotency_conflict` | 409 | `idempotency_key` reused with different content |
| `app_update_required` | 426 | `X-App-Version` below `min_app_version` |
| `report_locked` | 423 | Reports called before `POST /reports/unlock` (or after the 1 hour unlock lapsed) |
| `rate_limited` | 429 | A `throttle` limit was hit (see per-route limits below) |
| `request_failed` | other 4xx/5xx HTTP exceptions | Generic fallback for an HTTP exception other than 403/404/405 |
| `server_error` | 500 | Anything unexpected. Logged server side; the app only sees a fixed sentence |

Notes: the `/me` response's `access` field (`ok | pending | rejected | blocked | expired`) mirrors the shop-state codes so the app can show the right screen without a failing call.

## Throttles

`throttle:N,1,name` means N requests per minute, per user (per IP when unauthenticated), under that name. Beyond it: `429 rate_limited`.
Every authenticated route is also inside the group limit `120/min` (`mobile-work`). Limits per route are in the tables.
Sign-in additionally allows 5 attempts per account+IP per minute (then `validation_failed` on `identity`) and shares the web's failed-sign-in cap.

## Endpoints

Permission column: the `can:` gate (all are `dhiran.*`). "any" = any signed-in user of an open shop. "token" = signed in, shop need not be open.
"Idem" = needs `idempotency_key` in the body (replayable). Order of middleware on writes: permission, throttle, idempotency.

### Auth and session

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| POST `/auth/login` | none | Sign in. Body: `identity` (email or mobile), `password`, `device_id` (8-64), `platform` (`android`\|`ios`), optional `device_name`, `app_version`, `device_token` | Throttle 20/min plus 5 attempts per account+IP. Returns `token`, `expires_at`, `device_token` (keep in secure storage), `user`, `shop`, `access`, `permissions`. Wrong credentials: 422 on `identity` |
| GET `/me` | token | Profile: `user`, `shop`, `access`, `permissions` | Works while the shop is pending, suspended or expired |
| POST `/auth/logout` | token | End this device session, delete the token, clear push token and report unlock | Returns `{signed_out: true}` |
| GET `/ping` | shop open | Health check, `{pong: true}` | |

### Loans

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/loans` | view | Paged loan list. Query: `page`, `per_page`, `search`, `status`, `metal`, `period`, `from`, `to`, `amount_min`, `amount_max`, `overdue`, `maturing`, `installment`, `forfeit`, `maturity` | Same filters as the web list. Returns `loans[]`, `page`, `statuses` |
| GET `/loans/{loan}` | view | Full loan state: loan, money, customer, items, payments, installment, evidence status, allowed `actions`, activity | `{loan}` numeric. The server decides which actions are offered |
| GET `/loans/{loan}/pre-close-preview` | pay | What closing would collect now (`collect`, `allowed`, `reason`) | Throttle 60/min. Read only |
| POST `/loans/{loan}/pay-interest` | pay | Record an interest payment. Body: `amount` (1 to 999999999.99, max 2 decimals), `payment_method` (`cash`\|`upi`\|`card`\|`bank_transfer`, default cash) | Idem. Throttle 20/min. Money |
| POST `/loans/{loan}/repay` | pay | Repay principal. Body as pay-interest | Idem. Throttle 20/min. Money |
| POST `/loans/{loan}/pay-installment` | pay | Collect the next installment of an advance-interest loan. Body: `payment_method` | Idem. Throttle 20/min. Amount decided by the server |
| POST `/loans/{loan}/pre-close` | pay | Close the loan now. Body: `payment_method` | Idem. Throttle 20/min. Refused in the lock period (`business_rule`) |

Write responses (all loan-scoped writes): `{ replayed: false, payment: {id, type_label, amount_formatted, date}|null, loan: <full loan state> }`.
A replay returns `replayed: true` with the original `payment` and the loan as it is now.

### Loan actions

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/loans/{loan}/release-preview?item_id=` | release | Minimum payment to release one item | Throttle 60/min |
| POST `/loans/{loan}/release-item` | release | Release one pledged item. Body: `item_id`, `payment_amount`, optional `payment_method`, `condition_note` | Idem. Throttle 20/min. Money |
| GET `/loans/{loan}/renew-preview` | renew | What renewing collects now. Query: optional `interest_rate_monthly`, `tenure_months` | Throttle 60/min |
| POST `/loans/{loan}/renew` | renew | Renew into a new loan. Body: optional `tenure_months`, `interest_rate_monthly`, `payment_method` | Idem. Throttle 20/min. `payment` carries the new loan's id |
| POST `/loans/{loan}/cancel` | create | Cancel a pending-evidence loan. Body: optional `reason` | Idem. Throttle 20/min |
| POST `/loans/{loan}/activate` | create | Activate a pending-evidence loan once evidence is complete | Idem. Throttle 20/min |
| POST `/loans/{loan}/send-notice` | forfeit | Record the forfeiture notice | Idem. Throttle 20/min |
| POST `/loans/{loan}/forfeit` | forfeit | Forfeit the loan | Idem. Throttle 20/min. Irreversible |

### New loan

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/new-loan/options` | create | Purity choices (`purity.gold/silver[] {value,label}`), the shop's loan `defaults`, `advance {enabled, default_months}` | Throttle 60/min; 403 when Pledge Loans is off. `POST /loans` stores the borrower's PAN and masked Aadhaar server-side |
| POST `/loans/preview` | create | Live numbers for the form (nothing saved) | Throttle 120/min |
| GET `/borrowers/search?q=` | create | Borrower picker (2+ characters, 8 rows, active customers of the shop) | Returns `borrowers[]` of `id`, `name`, `mobile`, `code`, `has_photo`. Throttle 60/min |
| POST `/loans` | create | Create a loan in `pending_evidence`. Body: `customer_id`, `principal_amount`, `items[]` (1-100), optional rates, `tenure_months`, `interest_type`, `advance_interest_months`, `payment_method`, `notes` | Idem. Throttle 20/min. 201. Gold/silver rate required when such items exist |
| GET `/drafts/{form}` | create | Read the saved form draft. `{form}` = `new-loan` or `new-borrower` | Throttle 120/min (shared by the three draft routes) |
| PUT `/drafts/{form}` | create | Save the draft (only whitelisted raw form fields are kept; never customer, PAN or ID) | Throttle 120/min |
| DELETE `/drafts/{form}` | create | Discard the draft | Throttle 120/min |

### Evidence files

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/loans/{loan}/attachments` | view | List evidence files of the loan, its items and its borrower | |
| POST `/loans/{loan}/attachments` | create | Upload one file (multipart): `document_type` (`item_photo`, `id_proof_front`, `id_proof_back`, `pan_card`, `address_proof`, `borrower_photo`, `pledge_agreement`, `signed_terms`, `valuation_proof`, `loan_document`), `file` (jpg, jpeg, png, pdf, max 8 MB), optional `item_id` | Throttle 60/min. 201. Not idempotent (no key) |
| DELETE `/loans/{loan}/attachments/{attachment}` | create | Remove a wrongly added file, only while the loan is `pending_evidence` (rows marked `removable` in the list). Borrower documents only if uploaded for this loan and no loan of theirs was approved since | Throttle 30/min. 422 when not allowed, 404 when not on this loan or already removed |
| GET `/attachments/{attachment}/file` | view | Stream the private file (`?thumb=1` for the thumbnail) | Throttle 240/min. Binary. Other shop's file: 404 |

### Documents (receipts and certificates)

All behind `view` and throttle 60/min (`mobile-documents`). They return the web's printable page as self-contained HTML; the app turns it into a PDF. Each fetch writes the web's `document.printed` activity line.

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/loans/{loan}/documents` | view | What can be opened for this loan (key, label, available, reason) | JSON |
| GET `/loans/{loan}/documents/{key}` | view | `{key}` = `pledge_receipt`, `closure_certificate`, `forfeiture_notice`, `item_tag` (item tag takes `?w=58` or `80` mm) | HTML |
| GET `/loans/{loan}/documents/payment_receipt/{payment}` | view | Receipt for one payment | HTML |

### Customers

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/customers` | view | Paged list. Query: `search` (name, mobile, code), `page`, `per_page` | Never returns PAN or ID numbers |
| GET `/customers/{customer}` | view | Profile with loan counts and amounts owed | `customer.kyc` is masked and includes `has_id_proof` |
| GET `/customers/{customer}/edit` | create | Edit form data (first/last name, masked KYC) | Throttle 60/min |
| POST `/customers` | create | Add a customer | Idem. Throttle 20/min. A duplicate mobile in the shop answers with the existing customer and `duplicate: true` |
| PUT `/customers/{customer}` | create | Update a customer. A blank PAN or ID number keeps the stored one | Idem. Throttle 20/min |
| POST `/customers/{customer}/photo` | create | Upload the profile photo (multipart `customer_photo`, max 5 MB) | Throttle 20/min. Not idempotent |
| GET `/customers/{customer}/photo` | view | Stream the profile photo (webp, private, no-store) | Throttle 240/min. 404 when none |

### Old loans

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/old-loans` | create | Brought-forward loans. Query: `evidence` = `missing`\|`done` | The web gates this list with `create` too |
| POST `/old-loans` | create | Enter a paper-book loan | Idem. Throttle 20/min. Spreadsheet import stays on the website |

### Notices

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/notices` | view | Today's notice lines (`key`, `label`, `title` (short, no count), `count`, `severity`, `hint`, `loans_query`), `total`, `unseen`, `popup` | `loans_query` is the `/loans` filter to open; null = not a loan list |
| POST `/notices/seen` | view | Mark today's card as seen for this user | Throttle 30/min. Naturally repeatable, no key |

### Reports (read only, password gated)

Reports need `dhiran.reports` and a prior unlock on this device session (1 hour, cleared on logout). Locked: `423 report_locked`. No CSV export on the phone.

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| POST `/reports/unlock` | reports | Re-check the user's password. Body: `password` | Throttle 5/min; 5 wrong passwords then 15 minutes locked out (`rate_limited`). Returns `{unlocked, expires_in: 3600}` |
| GET `/reports` | reports (+ unlocked) | The six reports: `active`, `overdue`, `interest`, `forfeiture`, `cashbook`, `profitability` | `423` when locked |
| GET `/reports/{key}` | reports (+ unlocked) | One report with totals and paged rows. Query: same filters as `/loans` (`period`, `from`, `to`, ...), `page`, `per_page` | `interest`, `cashbook`, `profitability` default to `this_month`. Unknown key: 404 |

### Settings

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/settings` | settings | Loan and receipt settings (read only on the phone) and notification options | |
| PUT `/settings/notifications` | settings | Save notice options. Body: `popup` (bool), `days` (3 ascending ints 1-90), `forfeit_days` (1-90), optional `show[]` | Throttle 20/min. Naturally repeatable, no key |

### Account and devices

| Method path | Permission | Purpose | Notes |
|---|---|---|---|
| GET `/referral` | view | The shop's referral code and link, referred shops (name, status, date only) | |
| GET `/access` | view | Plan, state, from/until, days left, support contact. No payment data | |
| GET `/sessions` | any | The caller's own live devices (marks `current`) | Own devices only |
| DELETE `/sessions/{id}` | any | Sign one of the caller's own devices out (the current one too) | Throttle 20/min. Another person's id: 404 |
| POST `/devices/push-token` | any | Register this phone's Expo push token. Body: `token` (`ExponentPushToken[...]`) | Throttle 10/min. A token belongs to one session only |
| DELETE `/devices/push-token` | any | Clear this phone's push token | Throttle 10/min |

## Conventions for new endpoints

1. Put the route in `routes/mobile/<module>.php`; it inherits sanctum, `MobileSession`, `UseShopApi` and the 120/min group limit.
2. Add its own `can:dhiran.*` middleware first, then a named `throttle`, then `MobileSubmitOnce` for any money or record-creating write.
3. Scope every query to `$request->user()->shop_id` and answer 404 (not 403) for another shop's record.
4. Return through `MobileApi::ok()` / `MobileApi::error()`; throw `BusinessRule` for the loan engine's own rule sentences.
