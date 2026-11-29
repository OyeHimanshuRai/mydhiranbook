# Operations reliability implementation plan

**Goal:** Close operations audit findings with tested failure visibility, recovery, backups and blue-green releases.
**Architecture:** Laravel redacted outbox and heartbeats; independent host monitor; two pinned PHP-FPM releases behind nginx; unchanged shared database, sessions and uploads.
**Tech stack:** Laravel 12, PostgreSQL, PHP 8.4, Python standard library, Bash, systemd, nginx.

- [x] Inspect current production services, scheduler, index catalog and latest deployment evidence.
- [x] Add regression tests for partial financial-batch failure, health dependency failure, alert redaction/deduplication and scheduler/worker events; implement minimal application changes.
- [x] Add public sitemap/canonical/robots and meaningful response tests.
- [x] Add independent host monitor and encrypted backup/restore verification; test delivery retry, health transitions and backup failures with isolated fixtures.
- [x] Add two-color release management with immutable dependencies, candidate health checks, atomic nginx configuration switch, complete rollback and compatible-migration gate; rehearse failed candidate and post-switch rollback.
- [x] Run targeted PHP, Python and shell checks plus financial lifecycle coverage. Package only operations changes against the deployed release, preserving unrelated local edits.
- [x] Install on production with backups, verify both environments, traffic switch, recovery, indexes, heartbeats, backups and owner-approved alert delivery. Record external prerequisites honestly.
- [ ] Connect and verify an owner-approved external uptime account and off-site backup destination when service details are supplied.

Production web releases, rollback/return, monitoring timers, heartbeats, alert transport and encrypted restore rehearsals have been verified. External uptime account/off-site destination and separately secured recovery key remain dependent on the owner’s service details; these are not marked complete.
