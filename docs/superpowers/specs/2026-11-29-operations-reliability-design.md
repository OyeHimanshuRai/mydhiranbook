# Operations reliability design

Owner authorization: fix all findings in the operations readiness audit while preserving working business logic. Existing audit recommendations and the owner's instruction provide authorization to implement; no additional design approval is needed.

Use native Laravel events, private disk files, PostgreSQL, systemd and nginx rather than adding monitoring dependencies. Application errors and task failures write small redacted alert records to private storage independently of the queue/database. A root-owned monitor outside PHP checks uptime, services, heartbeats, queue backlog, disk and backups, deduplicates alerts and retries delivery using existing SMTP credentials. Recipients require the owner's answer. Full-host outages require an external monitor; no external monitoring account is currently configured.

Individual interest errors must continue processing remaining loans but cause a failed batch result and scheduled command exit. Test this without changing financial calculations. Track scheduler and worker heartbeats and daily task success; test exception, failure, recovery, redaction and retry paths.

Use two independent PHP-FPM web environments on the existing host, each pinned to a complete immutable release, with shared private storage and unchanged production environment/session keys. Candidate checks run over loopback before nginx switches traffic. Keep both environments available for rollback; change worker/current release after the traffic switch, with error recovery for every mutation. Only explicitly reviewed backward-compatible migrations are permitted; never automatically restore a production database or discard accepted writes. Serialize deployments and maintenance tasks. Keep old hashed assets available to existing browser tabs.

Create encrypted database/private-file backups on a timer, verify archives and restore a dump into an isolated temporary database before marking it healthy. Record backup health and failures. Preserve existing apps on this shared host. No arbitrary dependency upgrade, customer data changes or external message delivery until a recipient is supplied.

Add canonical links, public sitemap and crawl rules excluding private/authentication routes. Preserve admin noindex. Verify actual production database indexes rather than adding redundant indexes. Implement trigram search indexes only if query coverage justifies them.
