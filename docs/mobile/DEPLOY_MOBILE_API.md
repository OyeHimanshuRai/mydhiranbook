# Deploying the mobile API to live

Checklist for shipping `/api/mobile/v1` to https://mydhiranbook.shop with the existing blue/green flow (`scripts/operations/release.sh`, see `docs/operations-runbook.md` and `docs/deployment.md` section 9). Written from the repo; nothing here has been run on the server.

## What needs the owner's approval

Every step that touches the live server needs an explicit yes from the owner before it is run. Do not run them from an automated session by default:

1. The deploy itself (`release.sh deploy`), which switches public traffic.
2. Editing the live `.env` (new `MOBILE_*` keys).
3. Writing the migration approval file (`backward-compatible-migrations.sha256`) that lets two new tables be created in the live database.
4. Any nginx change (rate limit, timeouts).
5. Raising `MOBILE_MIN_APP_VERSION` later (it locks out old apps).
6. Publishing the privacy policy page and store listings (owner's accounts).

## What changes in this release

- New composer dependency: `laravel/sanctum ^4.5` (`composer.lock` changed, so `vendor/` must be built, not copied from the running release).
- New config: `config/mobile.php`, `config/sanctum.php`, `config/cors.php`.
- New routes: `routes/mobile_v1.php` and `routes/mobile/*.php`, mounted at `/api/mobile/v1` in `bootstrap/app.php`.
- Two new migrations, both additive (they only create tables; the old release never reads them, so they are safe for blue/green):
  - `2026_12_10_000000_create_personal_access_tokens_table.php`
  - `2026_12_10_000100_create_mobile_device_sessions.php`
- Anything else pending in `database/migrations` on the live DB (check, see step 3) must be approved too, or the deploy refuses.
- Scheduler: `dhiran:push-notices` is already in `routes/console.php` (daily 08:30). No new cron line is needed.

## Checklist

### 0. Before staging (local, safe)

- [ ] `git status` clean on the branch to ship; the mobile test suite passes: `scripts/test` (local only) or `php artisan test --filter=Mobile` in the local runtime.
- [ ] Note the commit sha to ship: `SHA=$(git rev-parse --short HEAD)`; `ID=release-$(date +%Y%m%d)-$SHA`.

### 1. Environment (owner approval)

On the server edit the shared `/var/www/mydhiranbook/.env` (back it up to `/root/mydhiranbook-backups/` first, per `live-server-facts`). Add:

```
APP_URL=https://mydhiranbook.shop      # already set; must stay https
MOBILE_TOKEN_DAYS=30                    # sign-in lifetime of a phone token
MOBILE_MIN_APP_VERSION=0.0.0            # keep 0.0.0 until the store app is live; then raise to the first good version
MOBILE_CORS_ORIGINS=                    # leave EMPTY in production: native apps do not need CORS
```

The old (running) release ignores these keys, so adding them before the deploy is harmless. `TRUSTED_PROXIES=127.0.0.1` is already set and matters here: the mobile rate limits key on the client IP. `release.sh` runs `optimize` for the new release, so config is cached from the edited `.env` at deploy time. Do NOT run `config:cache` in the running release.

### 2. Stage the release on the server (owner approval)

Same procedure that worked before (`live-server-facts`): `git archive` the sha into `/root/mydhiranbook-releases/$ID`.

```bash
git archive $SHA | ssh root@147.93.96.166 "mkdir -p /root/mydhiranbook-releases/$ID && tar -x -C /root/mydhiranbook-releases/$ID"
```

Then on the server, in that directory, install dependencies. `composer.lock` changed (Sanctum), so do NOT rsync `vendor` from the running release:

```bash
cd /root/mydhiranbook-releases/$ID
/usr/bin/php8.4 /usr/bin/composer install --no-dev --optimize-autoloader --no-interaction
ls vendor/laravel/sanctum >/dev/null && echo sanctum ok
```

`public/build/` is committed, so no Node step. The default `php` CLI is too old for `vendor`: always use `/usr/bin/php8.4`.

Composer runs `package:discover`, which boots the app: the live `.env` must be reachable from the staged directory, or run it after `release.sh` links `.env` (release.sh does `package:discover` itself). If composer fails on the boot guard, retry with `--no-scripts`; release.sh will discover packages.

### 3. Migration approval (owner approval)

`release.sh` refuses to run pending migrations unless the release contains `backward-compatible-migrations.sha256`. Each line is `SHA256<two spaces>filename.php`, and it must list EVERY pending migration, exactly as the helper prints it.

1. List what is pending on live (read-only; runs against the live DB, so it needs the owner's OK):

   ```bash
   sudo -u www-data /usr/bin/php8.4 /usr/local/lib/mydhiranbook/release-check.php /root/mydhiranbook-releases/$ID pending
   ```

   Expected: the two mobile migrations, plus anything newer than the live release that has not run (for example `2026_12_09_000000_add_pledge_receipt_photo_options.php` if the live release predates it).
2. Review each listed file: all must be additive/compatible with BOTH the old and new code (the two mobile migrations only `create table`). Anything destructive stops the deploy and needs an expand/contract plan.
3. Write the approval from the helper's own output so the hashes match exactly:

   ```bash
   sudo -u www-data /usr/bin/php8.4 /usr/local/lib/mydhiranbook/release-check.php /root/mydhiranbook-releases/$ID pending \
     > /root/mydhiranbook-releases/$ID/backward-compatible-migrations.sha256
   ```

   Equivalent for just the two mobile files: `cd database/migrations && sha256sum 2026_12_10_000000_create_personal_access_tokens_table.php 2026_12_10_000100_create_mobile_device_sessions.php`.
4. Do not commit this file (it is per-release and per-database).

### 4. nginx and rate limits (owner approval, only if changing anything)

- The mobile API lives under the existing server block; no new `location` is needed. Photo uploads (new loan, customer photos) are already covered by `client_max_body_size 32m` and PHP `post_max_size`/`upload_max_filesize` >= 32M: confirm those values.
- App-level limits already exist (`throttle:20,1` on login, per-account+IP sign-in limit, `throttle:120,1` on authenticated routes, stricter ones on money and account deletion). They use the `file` cache store and the real client IP (needs `TRUSTED_PROXIES=127.0.0.1`).
- Optional extra: an nginx `limit_req_zone` for `location = /api/mobile/v1/auth/login` as a second layer. Keep any change inside the mydhiranbook.shop server block of `/etc/nginx/sites-available/mydhiranbook.shop` (shared host with JewelFlow), back it up first, `nginx -t && systemctl reload nginx`. Not required for launch.
- Mobile responses are JSON and must not be cached: the app sends no cache headers to rely on, and nginx caching is not configured for `/api/`. Keep it that way.
- No CORS or CDN is involved (nginx to PHP-FPM direct).

### 5. Scheduler and push

- [ ] The cron entry for `schedule:run` already exists (docs/deployment.md "Cron") and points at `/var/www/mydhiranbook-current`, which `release.sh` switches. Nothing to add.
- [ ] After the deploy: `sudo -u www-data /usr/bin/php8.4 /var/www/mydhiranbook-current/artisan schedule:list` shows `dhiran:push-notices` at 08:30.
- [ ] The server must reach `https://exp.host` (outbound HTTPS) to send pushes. Until a phone registers a push token the command sends nothing. Push on Android also needs an FCM credential added to the EAS project (owner, in `eas credentials`); that is not a server task.

### 6. Deploy (owner approval)

```bash
bash /opt/mydhiranbook-operations/release.sh deploy $ID
```

It takes an encrypted backup with an isolated restore check, runs the approved migrations on the inactive environment, caches config and routes, checks loopback, switches nginx and the worker, then checks the public site. On any failure it restores the previous traffic and worker release by itself. Allow 120 seconds between deploys. A failed run leaves `/var/lib/mydhiranbook-operations/deployment-failed` (monitor alert); remove it after verifying recovery.

### 7. Smoke tests (read-only, from any machine)

All answers are JSON in the app's envelope (`X-Request-Id` header, error list with a stable `code`). No real credentials are needed:

```bash
H='https://mydhiranbook.shop/api/mobile/v1'

# bad login: expect HTTP 422 with an error whose code is "validation_failed"
curl -s -i -X POST "$H/auth/login" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"identity":"nobody@example.com","password":"wrong-password","device_id":"smoke-test-0001","platform":"android"}'

# no token: expect HTTP 401, code "unauthenticated"
curl -s -i "$H/me" -H 'Accept: application/json'
curl -s -i "$H/ping" -H 'Accept: application/json'    # /ping is behind auth, so also 401 without a token

# old app version gate (only once MOBILE_MIN_APP_VERSION is raised): X-App-Version: 0.0.1 on a signed-in call gives 426 app_update_required

# web site still healthy
curl -s -o /dev/null -w '%{http_code}\n' https://mydhiranbook.shop/up        # 200
curl -s -o /dev/null -w '%{http_code}\n' https://mydhiranbook.shop/login     # 200
```

Pass criteria: 422 / 401 / 401 / 200 / 200, no HTML or stack trace in any API body, no `Access-Control-Allow-Origin` header on these responses (CORS list is empty). The failed login also counts one attempt against the throttle for that identity+IP; use a made-up identity as above, never a real shop user's.

A signed-in check (`/me`, `/ping`, `/loans`) needs a real or demo login and a device id. Do it with the demo review shop from `STORE_LISTING.md`, from the phone app or curl, with the owner's OK. Check afterwards that `mobile_device_sessions` and `personal_access_tokens` have the new rows (`php8.4 artisan tinker` on the server, owner's OK), and that logging out ends the session.

### 8. After deploy

- [ ] Check the monitor email/state is green (`mydhiranbook-monitor`), `storage/logs/dhiran-YYYY-MM-DD.log` has no new errors, queue worker is on the new release.
- [ ] Only now point store builds at the live API (EAS `preview`/`production` profiles already use https://mydhiranbook.shop).
- [ ] Update `live-server-facts` memory: live release id, blue/green colour, mobile API live.

### 9. Rollback

```bash
bash /opt/mydhiranbook-operations/release.sh rollback
```

This returns traffic and the worker to the previous release (kept running). The two new tables stay in the database: they are additive and the old code ignores them, so no schema rollback is needed or wanted. Phone sign-ins already issued remain in those tables and simply stop working until the API is back. Never restore the old database as a rollback: it would discard accepted writes. If a phone API bug is found but the web is fine, a fixed release forward is usually better than a rollback. If the new `.env` keys cause a problem, remove them (backup first) and redeploy or run `release.sh rollback`.

## Open items for the owner

- Approvals listed at the top, each time.
- Public URL for the privacy policy (publish `PRIVACY_POLICY.md` as a page on the site) and for account deletion.
- Demo review login for the store reviewers.
- Accounts and keys for the app itself are in the phone repo README ("Build & release"): Expo account, Google Play Console, Apple Developer Program, FCM credential.
