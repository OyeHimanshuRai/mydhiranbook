# Operations remediation — 2026-11-29

The application and hosting changes below are deployed on `https://mydhiranbook.shop`. External uptime monitoring and off-site backup storage remain dependent on the owner's service details; those protections are not marked active.

## Verified on production

| Area | Result |
| --- | --- |
| Main-page database indexes | Confirmed in the actual production PostgreSQL catalog: shop-scoped loan creation/date/status/customer/maturity indexes, customer-name/mobile indexes, payment-date indexes and cash-entry shop/date/type indexes. No redundant indexes or financial query changes were added. |
| Logging and failure detection | Daily private application logs retain 14 days. Application error signals, failed queue jobs and scheduled-task failures are monitored. Partial interest-batch failures continue processing remaining loans, retain accurate processed counts and return failure. The previously invalid global Log facade calls were corrected. |
| Monitoring | Independent Python/systemd monitor runs every minute. Checks include public HTTPS health/login, database/cache/private storage, service state, queue backlog/failed jobs, worker/scheduler heartbeats, daily task success, disk space, deployment failure markers and backup results/freshness. Final checks reported no active issues. |
| Alerts | Failure, reminder and recovery emails target `jewelflows@gmail.com`. The real SMTP server accepted clearly labelled failure and recovery test emails. Inbox placement was not independently verified. Sensitive exception messages, credentials, SQL and customer details are excluded from alert payloads. Delivery failures remain retryable. |
| Deployment and rollback | Two independent PHP-FPM environments run complete pinned releases. Candidate checks precede nginx traffic changes. Every checked deployment phase has a recovery path, including helper/build failures. Post-switch recovery restores both web traffic and the worker's previous release. A real live rollback to green and return to blue passed dependency, public-route and release-header checks. |
| Database protection | Releases share the existing production database, sessions, environment and private uploads. Runtime key/session/database/queue identity matched across releases. Unreviewed migrations are blocked; approved migrations must work with both releases. Automatic code rollback does not overwrite production records with an older database snapshot. |
| Backups | Encrypted database, environment and private-file backups are installed on a nightly timer at approximately 03:15 Asia/Kolkata. Real isolated PostgreSQL restorations succeeded. Temporary restore databases were removed. Backup service failures and stale verification status trigger alerts. Local retention is 30 days. |
| Search-engine setup | Live sitemap and robots endpoints return 200, public pages have canonical links, login/admin pages use noindex, and private routes are excluded from crawl rules. Actual Google indexing/Search Console submission remains outside this verification. |

## Running layout

- Blue/current: `ops-20261129T141214Z-verified`.
- Green/previous: `ops-20261129T141214Z`.
- Both web environments remain running; candidate listeners bind only to `127.0.0.1` on ports 18081/18082.
- Public traffic switches through a validated nginx include. Queue/scheduler follow a separate current-release symlink.
- Active PHP pool capacity remains eight workers, matching the previous installation's maximum.
- The monitor and backup timers are enabled. The old single-instance PHP service was replaced by the two dedicated instances. Other applications on this shared host were not redeployed.

The latest pre-remediation deployment script already included dependency backups, an error trap and public smoke checks. The earlier audit inspected an older saved script and understated that existing recovery coverage. The new implementation replaces in-place copying with complete pinned releases and a running previous environment.

## Verification evidence

- Final full application suite after adversarial fixes: **1,534 tests / 15,316 assertions passed**. This includes financial lifecycle behavior, malformed inputs, tenant/permission boundaries, authentication, server previews/drafts, application health, scheduled failures, receipts and public pages.
- Targeted draft/preview regression run: **12 tests / 85 assertions passed** before the final full run.
- Independent monitor/backup/deployment suite: **27 tests passed**, executing the actual shell scripts against isolated filesystems and command adapters. Failure cases include SMTP delivery outages, corrupt state, export/encryption/restore/upload failure, candidate rejection, service failures, migration rejection, interrupts, post-switch recovery and failed recovery reporting.
- JavaScript suites: **33 tests passed**, including stale preview responses, failed connections, token-protected drafts, large-draft restoration and landing-page material behavior. Production assets built successfully. Vite still reports its existing large-bundle advisory.
- Syntax checks passed for 123 PHP files; operations shell syntax and changed-file whitespace checks passed. Production dependency audits reported no known advisories in the audited Composer/npm production dependency sets.
- Production: both environments passed dependency health, all 11 final route/status expectations passed, and an additional 20 read-only requests at concurrency four passed. Anonymous shop/admin routes still redirect to login; subscription status returns 401.
- Worker and scheduler heartbeat ages were within their 5-minute/3-minute limits. Monitoring reported no active issues after deployment and rollback/return.
- Real encrypted backup dumps were restored into isolated databases. A final catalog check found zero leftover restore-check databases. The installed backup service was also exercised directly.
- The local shop/admin server on port 8787 still returned healthy status.

Detailed transient evidence is retained under `.runtime/operations/` on the workstation: deployment/rollback logs, live verification JSON, timer/service evidence, alert acceptance and backup restoration results. Secrets and customer records are not included in this report.

## Adversarial follow-up

Eight reproduced failure modes were corrected:

| Failure | Correction |
| --- | --- |
| Rejected candidate replaced the standby environment required for rollback | Retain and restore the previous standby release on rejection. |
| Diagnostic-marker write failure prevented recovery | Recovery does not depend on a successful diagnostic write. |
| Final deployment-metadata failure replaced the previous rollback target | Snapshot and restore release pointers, environment selection and switch timestamp. |
| Termination immediately after moving the current-release pointer left it on the failed release | Arm pointer recovery before moving it; an injected SIGTERM now restores it. |
| Outage disappeared before SMTP recovered, losing the alert | Persist pending failure/recovery transitions even after delivery fails. |
| Corrupt monitoring state stopped future checks | Validate state contents, quarantine invalid state, continue checks and report the damaged state. |
| Delayed draft PUT recreated an already-submitted/discarded draft | Server-issued generation tokens and cache locks reject stale writes and stale discards. |
| Draft restoration silently truncated loans after item 26 | Restore all supported rows; the regression verifies preservation through item 30. |

The updated release and monitor scripts were installed atomically on the live server, with protected copies of the previous scripts retained. Installed SHA256 hashes match the tested local sources. The monitor completed successfully with no observed issues or pending alerts; both PHP environments, nginx, queue and monitoring/backup timers remained active. All 11 read-only production route checks passed after installation. This follow-up did not inject failures into production or run a new live rollback; interruption/recovery failures were exercised in isolated fixtures. The earlier real rollback/return rehearsal is recorded above.

Draft and restoration fixes are running in the local application; the broader local application changes have not been deployed as part of this follow-up. Browser checks covered rapid loan previews, draft restore/discard, loan detail, rejection of a negative repayment without recording a payment, renewal terms, pledge receipt/photos, admin shop search, old-loan forms and the report password gate. Test drafts were discarded. Sixteen concurrent local public-page requests passed, and the local shop/admin server remains on port 8787.

Passing tests establish the exercised cases; they do not verify every possible host failure. External host-outage detection and off-site recovery remain open below.

## External prerequisites still open

1. **External uptime account:** configure a service outside this host to check the public health URL and alert the owner on failure/recovery, including a verified whole-host outage test. The installed monitor cannot run when its own host is offline.
2. **Off-site backup destination and separate recovery key custody:** an encrypted rsync destination integration is ready, but no owner-approved destination/credentials have been supplied. Production verification explicitly records `offsite_copied: false`. Local encrypted backups alone do not protect against loss of this server.

The owner was asked for existing service details during implementation. No external subscription/account was created and no unapproved backup destination received production data.

Follow [the operations runbook](../operations-runbook.md) for deployment, rollback, alerts, backup verification, acknowledgement and disaster recovery.
