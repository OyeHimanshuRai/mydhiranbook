# Operations readiness audit — 2026-11-29

**Historical audit:** Remediation is recorded in [the operations completion report](operations-remediation-2026-11-29.md). Subsequent inspection also found a newer deployment script than the historical one reviewed below; the completion report corrects the earlier rollback assessment.

Scope: repository, local PostgreSQL index catalog, saved deployment script, and read-only public HTTP checks. Production database indexes, host services, backup files, external monitors and notification delivery were not inspected. No deployments, financial jobs, migrations or recovery operations were run.

## Findings

| Area | Observed state |
| --- | --- |
| Main list indexes | Defined and installed locally for loans, customers, payments and cash entries. Production installation remains unverified. |
| Error logging | Daily application logs with 14-day retention; failed queue jobs have database storage configured. |
| Monitoring | Public `/up` returned HTTP 200 during this audit. No custom database/cache/queue checks or scheduler heartbeat found. Continuous external monitoring is unverified. |
| Failure alerts | No application exception-monitor integration, failed-job alert hook or scheduled-task failure notification found. External host/provider alerts are unverified. |
| Rollback | Documentation describes manual rollback. A saved deployment script backs up code and database and automatically restores code on selected failures, but recovery is incomplete. |
| Blue-green deployment | The available procedure updates one live installation in maintenance mode. No second running environment or traffic switch found. |

## Index coverage

`database/migrations/2026_12_07_000000_list_and_search_indexes.php:15` adds shop-scoped indexes for newest-first loans, loan-date reports, customer-name lists and payment-date reports. The local `pg_indexes` catalog confirms these are installed. Existing indexes also cover loan status/customer/maturity and cash-entry shop/date/type.

Substring name/address searches use `ILIKE '%text%'`; ordinary B-tree indexes do not accelerate those searches. No trigram search index was found. Query plans and production-scale performance were not measured.

## Failure visibility

`config/logging.php:3` selects daily application logs with 14-day retention. `config/queue.php:3` configures database-backed failed jobs. Logging and storing failed jobs do not themselves send notifications.

`routes/console.php:3` schedules five daily tasks with overlap prevention, without failure-notification or heartbeat hooks. The documented scheduler example discards command output (`docs/deployment.md:161`). The launch checklist still contains unchecked log-review and health-monitoring items; that is a documentation gap, not proof that external monitoring is absent.

An important blind spot exists in `app/Services/DhiranService.php:2013`: `accrueInterestBatch()` catches individual loan failures, logs them and continues. Those failures do not propagate to the command's outer failure counter, so the scheduled command can report success despite failed loan calculations. An alert based only on process exit status would miss this case.

The Laravel `/up` route checks application boot. No `DiagnosingHealth` listener adding dependency checks was found. A successful response is not evidence that the database, worker, daily jobs or backups are healthy. See [Laravel health routing](https://laravel.com/docs/12.x/deployment#the-health-route).

## Deployment recovery

`docs/deployment.md:234` describes maintenance mode, updating the live code, migrations and service restart. Its rollback instructions include restoring the previous code/dependencies and a pre-upgrade database backup when required. Restoring an old database after accepting new writes can lose those writes; database recovery needs an explicit recovery point and reconciliation plan.

The historical `.runtime/live-deploy.sh` stages source, backs up the database and code, then copies into one live application directory. Its rollback handler is called for Composer, migration, cache and boot-command failures. However:

- The handler restores code only. The backup excludes `vendor`, and the handler does not reinstall previous dependencies or restore the database.
- Extracting the previous archive overlays files and does not remove newly introduced files.
- Copy/restart/reopen failures have no general rollback trap.
- There is no post-deployment HTTP or business-flow check that triggers recovery.
- Backup availability and a successful restore rehearsal were not verified.

This is partial automatic rollback, not a verified deployment recovery mechanism. A staged source directory is not blue-green deployment: the script stops the current application and queue while replacing the installation.

## Suggested order of work

1. Make partial financial-job failures observable; add exception/job/scheduler alerts and verify delivery to the owner.
2. Add external uptime checks, dependency health checks and scheduler/worker heartbeats; check backup freshness and rehearse restoration.
3. Use complete versioned releases, post-deployment checks and a tested switch back to the previous release. Keep schema changes compatible with both releases where possible.
4. If uninterrupted deployments are required, introduce two running environments and a controlled traffic switch. Database compatibility remains necessary even with blue-green deployment; see [AWS schema-change guidance](https://docs.aws.amazon.com/whitepapers/latest/blue-green-deployments/best-practices-for-managing-data-synchronization-and-schema-changes.html).

## Search-engine indexing

If “indexing” means Google visibility: public home/pricing/contact pages returned HTTP 200 without a `noindex` instruction. The admin login explicitly uses `noindex,nofollow`. `/sitemap.xml` and `/robots.txt` returned 404; the missing robots file does not itself block crawling. Actual search-engine indexing and Search Console status were not verified.
