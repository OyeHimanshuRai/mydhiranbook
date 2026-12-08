#!/usr/bin/env bash
# Run as root. A restore rehearsal never connects to the production database for writes.
set -Eeuo pipefail
umask 077
BASE=/root/mydhiranbook-backups/automatic
KEY=/root/.mydhiranbook-release-backup-pass
STATE=/var/lib/mydhiranbook-operations
STORAGE=/var/www/mydhiranbook/storage
mkdir -p "$BASE" "$STATE"
exec 9>/var/lock/mydhiranbook-deploy.lock
flock -w 300 9
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
DIR="$BASE/$STAMP"
RESTORE="dhiran_restorecheck_$$"
mkdir "$DIR"
cleanup(){
 local status=$?
 trap - EXIT
 sudo -u postgres dropdb --if-exists "$RESTORE" >/dev/null 2>&1 || true
 if (( status != 0 )); then date -u +%FT%TZ > "$STATE/backup-failed"; fi
 exit "$status"
}
trap cleanup EXIT
[[ -s "$KEY" && -d "$STORAGE/app/private" ]]
encrypt(){ gpg --batch --yes --pinentry-mode loopback --symmetric --cipher-algo AES256 --passphrase-file "$KEY" --output "$1"; }
decrypt(){ gpg --batch --quiet --pinentry-mode loopback --passphrase-file "$KEY" --decrypt "$1"; }
sudo -u postgres pg_dump -Fc dhiran_production | encrypt "$DIR/database.dump.gpg"
tar -czf - -C "$STORAGE" app/private | encrypt "$DIR/private-files.tgz.gpg"
encrypt "$DIR/environment.gpg" < /var/www/mydhiranbook/.env
decrypt "$DIR/environment.gpg" | cmp - /var/www/mydhiranbook/.env
decrypt "$DIR/private-files.tgz.gpg" | tar -tzf - >/dev/null
# Actually restore the dump, including data/indexes/constraints, into an isolated database.
sudo -u postgres createdb "$RESTORE"
decrypt "$DIR/database.dump.gpg" | sudo -u postgres pg_restore --exit-on-error --no-owner --no-privileges --dbname="$RESTORE"
sudo -u postgres psql -X -v ON_ERROR_STOP=1 -d "$RESTORE" -c 'SELECT count(*) FROM dhiran_loans; SELECT count(*) FROM customers; SELECT count(*) FROM jobs;' > "$DIR/restore-check.txt"
sudo -u postgres dropdb "$RESTORE"
(cd "$DIR" && sha256sum ./*.gpg > SHA256SUMS)
OFFSITE_COPIED=0
if [[ -n "${OFFSITE_TARGET:-}" ]]; then
 rsync -a --checksum -- "$DIR/" "${OFFSITE_TARGET%/}/$STAMP/"
 OFFSITE_COPIED=1
fi
python3 - "$STATE/backup.json" "$STAMP" "$OFFSITE_COPIED" <<'PY'
import json, os, sys, time
path = sys.argv[1]
with open(path + '.tmp', 'w') as stream:
    json.dump({'at': int(time.time()), 'backup': sys.argv[2], 'restore_verified': True, 'offsite_copied': sys.argv[3] == '1'}, stream)
os.replace(path + '.tmp', path)
PY
rm -f "$STATE/backup-failed"
# Retain only complete dated directories older than 30 days; never touch other backup locations.
find "$BASE" -mindepth 1 -maxdepth 1 -type d -name '20??????T??????Z' -mtime +30 -exec rm -rf -- {} +
echo "Encrypted backup and isolated restore verified: $STAMP"
