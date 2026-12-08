# MyDhiranBook production operations

## Layout and deployment

The two web environments are separate PHP 8.4 FPM services (`mydhiranbook-php84@blue` and `@green`), pinned to complete releases through `/var/www/mydhiranbook-blue` and `-green`. Only nginx selects public traffic. `/var/www/mydhiranbook-current` selects the queue worker and scheduler release. Production database, application key, environment, sessions and private files remain shared and unchanged.

Stage a complete, checked release including `vendor` and built assets under `/root/mydhiranbook-releases/RELEASE_ID`, then run:

```sh
bash /opt/mydhiranbook-operations/release.sh deploy RELEASE_ID
```

This performs an encrypted backup with isolated database restoration, checks runtime identity and migrations, prepares the inactive environment, tests dependencies and public/private-route responses over loopback, switches nginx, updates the worker release and checks the public TLS path. Failure restores the prior traffic and worker release. The inactive environment remains running for recovery. A rejected candidate restores its previous standby release as well as deployment metadata. Failure to write a diagnostic marker cannot prevent traffic recovery. Deployments are serialized; allow 120 seconds between new deployments so old nginx requests can drain. The candidate ports 18081/18082 bind only to localhost.

Pending migrations require a reviewed `backward-compatible-migrations.sha256` inside the release. Each approved line is the SHA256 and filename, separated by two spaces, matching the deployment helper's pending output. Only additive or otherwise explicitly verified migrations compatible with BOTH versions may be approved. Destructive schema changes need a separate expand/contract release sequence. Automatic rollback never restores an old production database or discards accepted writes.

Rollback to the previous running environment:

```sh
bash /opt/mydhiranbook-operations/release.sh rollback
```

A failed deployment leaves `/var/lib/mydhiranbook-operations/deployment-failed`, which triggers an alert. After verifying recovery, acknowledge by removing that marker. Successful deployment clears it. Never manually edit a release or move the active environment's symlink.

## Monitoring and alert delivery

`mydhiranbook-monitor.timer` runs the independent Python monitor every minute. It checks the public health/login endpoints, nginx, both PHP environments, queue worker, database, waiting/failed jobs, disk space, scheduler/worker heartbeats, daily-task results, deployment failures and backup freshness. Error events are collected from application logs without copying exception messages, SQL, passwords or customer records into email. Detailed diagnostics remain in private daily application logs (14-day retention).

Root-only `/etc/mydhiranbook-operations.json` contains the alert recipient and a copy of the existing SMTP transport settings. Refresh it with `configure-monitor.php EMAIL` after changing SMTP credentials. The monitor does not depend on Laravel, the queue or the application database to send mail. It sends changes and recoveries, reminds every 15 minutes while a failure persists and retries after failed SMTP delivery. Pending failure/recovery transitions are saved even when SMTP delivery fails, so an outage that recovers before email delivery is still reported. Invalid monitor state is quarantined and triggers an alert while health checks continue. A mail server accepting a message does not prove inbox placement. The delivery test sends clearly labelled synthetic failure and recovery emails. A failure of SMTP itself requires the independent external monitor/operator review.

```sh
systemctl list-timers 'mydhiranbook-*'
journalctl -u mydhiranbook-monitor -u mydhiranbook-queue --since '-30 minutes'
python3 /opt/mydhiranbook-operations/monitor.py --test-alert
```

The scheduler and worker should heartbeat within 3 and 5 minutes respectively. A daily task must succeed within 26 hours. Background jobs older than 5 minutes and any unreviewed failed job trigger alerts. Review failed jobs before retrying them: do not delete failures or blindly retry financial work. The scheduler now retains output in a daily-rotated private log. During a deployment, expected brief stops of the inactive PHP environment and queue are excluded from service-status alerts; public health and heartbeat checks remain active.

## Backups and restoration

`mydhiranbook-backup.timer` runs at approximately 03:15 Asia/Kolkata daily. Each run encrypts a PostgreSQL dump, private files and environment using the existing root-only backup key. It decrypts the files, restores the database into an isolated `dhiran_restorecheck_*` database, checks core tables, drops that temporary database and marks success only after verification. Production records are never modified by this rehearsal. Dated encrypted backups under `/root/mydhiranbook-backups/automatic` are retained for 30 days. Monitor alerts on failure or a verified backup older than 26 hours.

An optional root-only `/etc/mydhiranbook-backup.env` can set `OFFSITE_TARGET=user@backup-host:/encrypted-backups/mydhiranbook`. Configure and verify SSH host keys and restricted destination credentials first. The timer copies encrypted archives with rsync checksums and records `offsite_copied`. A local encrypted backup does not survive loss of the server; an off-site destination and separately secured recovery key are required for that protection.

For a real restore, put the application into maintenance mode, stop its queue and scheduler, retain a fresh copy of current data and configuration, decrypt the selected dump and restore into a NEW database. Reconcile writes since the recovery point, verify shop isolation, totals, attachments and credentials, then deliberately change the database target and reopen service. Do not overwrite the live database as an automatic deployment rollback.

## Independent outage detection and search indexing

An external service should check `https://mydhiranbook.shop/up` every minute, alert `jewelflows@gmail.com` after repeated failures, and send recovery notifications. This host's own monitor cannot detect complete host/network loss. Provider account setup and a test outage must be verified separately; no external monitor should be marked active merely because this URL returns 200.

Public pages have canonical links, `/sitemap.xml` and `/robots.txt`. Admin/private/authentication routes are excluded from crawl rules; existing admin noindex remains. Submit the sitemap through the owner's verified search-engine console; sitemap availability does not prove actual indexing. Database main-list indexes were independently verified on production during this work.
