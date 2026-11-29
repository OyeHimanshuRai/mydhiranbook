#!/usr/bin/env bash
# Root-only blue-green deployment. Database writes are never undone automatically.
set -euo pipefail
umask 077
ACTION=${1:?deploy or rollback required}
ID=${2:-}
ROOT=/var/www/mydhiranbook-releases
CURRENT=/var/www/mydhiranbook-current
STATE=/var/lib/mydhiranbook-operations
ACTIVE=/etc/nginx/mydhiranbook-active.conf
HELPER=/usr/local/lib/mydhiranbook/release-check.php
PUBLIC=https://mydhiranbook.shop
mkdir -p "$STATE" "$ROOT"
[[ "$ACTION" == deploy || "$ACTION" == rollback ]]
if [[ "$ACTION" == deploy ]]; then
 [[ "$ID" =~ ^[a-zA-Z0-9][a-zA-Z0-9_-]{5,80}$ && -f "/root/mydhiranbook-releases/$ID/vendor/autoload.php" ]]
 # Backups and deployments use the same lock; complete the backup before taking it here.
 /bin/bash /opt/mydhiranbook-operations/backup.sh
fi
exec 9>/var/lock/mydhiranbook-deploy.lock
flock -n 9
[[ -L "$CURRENT" && -s "$ACTIVE" ]]
PREVIOUS=$(readlink -f "$CURRENT")
PREVIOUS_COLOR=$(cat "$STATE/active-color")
[[ "$PREVIOUS_COLOR" == blue || "$PREVIOUS_COLOR" == green ]]
COLOR=blue; [[ "$PREVIOUS_COLOR" == blue ]] && COLOR=green
PORT=18081; [[ "$COLOR" == green ]] && PORT=18082
cp "$ACTIVE" "$ACTIVE.before-deployment"
cp "$STATE/previous-release" "$STATE/previous-release.before-deployment"
cp "$STATE/active-color" "$STATE/active-color.before-deployment"
HAD_SWITCHED_AT=0
if [[ -f "$STATE/switched-at" ]]; then cp "$STATE/switched-at" "$STATE/switched-at.before-deployment"; HAD_SWITCHED_AT=1; fi
INACTIVE_PREVIOUS=$(readlink -f "/var/www/mydhiranbook-$COLOR")
SWITCHED=0; CONFIG_CHANGED=0; WORKER_STOPPED=0; INACTIVE_STOPPED=0; INACTIVE_CHANGED=0
atomic_link(){ ln -sfn "$1" "$2.next" || return 1; mv -Tf "$2.next" "$2" || return 1; }
art(){ sudo -u www-data /usr/bin/php8.4 "$1/artisan" "${@:2}" || return 1; }
check(){ sudo -u www-data /usr/bin/php8.4 "$HELPER" "$1" "$2" || return 1; }
smoke(){
 local base=$1
 for path in /up /login /admin/login /pricing /contact; do
  [[ $(curl --silent --show-error --max-time 15 -H 'Host: mydhiranbook.shop' --output /dev/null --write-out '%{http_code}' "$base$path") == 200 ]] || return 1
 done
 [[ $(curl --silent --show-error --max-time 15 -H 'Host: mydhiranbook.shop' --output /dev/null --write-out '%{http_code}' "$base/dhiran/loans") == 302 ]] || return 1
}
recover(){
 local line=$1
 trap - ERR INT TERM
 date -u +%FT%TZ > "$STATE/deployment-failed" || true
 echo "Deployment failed at line $line; restoring the previous running release." >&2
 if (( CONFIG_CHANGED )); then
  mv -f "$ACTIVE.before-deployment" "$ACTIVE" || exit 2
  nginx -t && systemctl reload nginx || exit 2
 fi
 if (( WORKER_STOPPED )); then systemctl stop mydhiranbook-queue || exit 2; fi
 if (( SWITCHED )); then atomic_link "$PREVIOUS" "$CURRENT" || exit 2; fi
 if (( WORKER_STOPPED )); then systemctl start mydhiranbook-queue || exit 2; fi
 if (( INACTIVE_STOPPED || INACTIVE_CHANGED )); then
  systemctl stop "mydhiranbook-php84@$COLOR" || exit 2
  atomic_link "$INACTIVE_PREVIOUS" "/var/www/mydhiranbook-$COLOR" || exit 2
  systemctl start "mydhiranbook-php84@$COLOR" || exit 2
 fi
 mv -f "$STATE/previous-release.before-deployment" "$STATE/previous-release" || exit 2
 mv -f "$STATE/active-color.before-deployment" "$STATE/active-color" || exit 2
 if (( HAD_SWITCHED_AT )); then mv -f "$STATE/switched-at.before-deployment" "$STATE/switched-at" || exit 2
 else rm -f "$STATE/switched-at" || exit 2; fi
 if ! smoke "$PUBLIC"; then
  date -u +%FT%TZ > "$STATE/deployment-failed" || true
  echo 'Previous release did not pass recovery checks. Immediate operator intervention required.' >&2
  exit 2
 fi
 printf '%s\n' "$(date -u +%FT%TZ) failed deployment; previous release restored" > "$STATE/deployment-failed" || true
 echo 'Previous release restored and checked. Database and accepted writes preserved.' >&2
 exit 1
}
trap 'recover "$LINENO"' ERR
trap 'recover "$LINENO"' INT TERM
if [[ "$ACTION" == rollback ]]; then
 TARGET=$(cat "$STATE/previous-release")
 [[ "$TARGET" == "$ROOT/"* && -f "$TARGET/vendor/autoload.php" && $(readlink -f "/var/www/mydhiranbook-$COLOR") == "$TARGET" ]]
else
 TARGET="$ROOT/$ID"
 [[ ! -e "$TARGET" ]]
 # Do not reuse an environment until old nginx workers have drained.
 if [[ -f "$STATE/switched-at" ]]; then [[ $(( $(date +%s) - $(cat "$STATE/switched-at") )) -ge 120 ]]; fi
 install -d -o root -g www-data -m 755 "$TARGET"
 rsync -a --chown=root:www-data --exclude=.env --exclude=storage --exclude=.git --exclude=.runtime --exclude=bootstrap/cache "/root/mydhiranbook-releases/$ID/" "$TARGET/"
 chmod 755 "$TARGET"
 ln -s /var/www/mydhiranbook/storage "$TARGET/storage"
 ln -s /var/www/mydhiranbook/.env "$TARGET/.env"
 install -d -o www-data -g www-data -m 775 "$TARGET/bootstrap/cache"
 # Keep immutable hashed assets from the previous version for open customer tabs.
 rsync -a --ignore-existing "$PREVIOUS/public/build/assets/" "$TARGET/public/build/assets/"
 check "$PREVIOUS" identity > "$STATE/identity-before"
 check "$TARGET" identity > "$STATE/identity-after"
 cmp "$STATE/identity-before" "$STATE/identity-after"
 check "$TARGET" pending > "$STATE/pending-migrations"
 if [[ -s "$STATE/pending-migrations" ]]; then
  [[ -f "$TARGET/backward-compatible-migrations.sha256" ]]
  while IFS= read -r migration; do grep -Fxq -- "$migration" "$TARGET/backward-compatible-migrations.sha256"; done < "$STATE/pending-migrations"
  art "$TARGET" migrate --force
 fi
 art "$TARGET" package:discover
 art "$TARGET" optimize
 INACTIVE_STOPPED=1
 systemctl stop "mydhiranbook-php84@$COLOR"
 INACTIVE_CHANGED=1
 atomic_link "$TARGET" "/var/www/mydhiranbook-$COLOR"
 systemctl start "mydhiranbook-php84@$COLOR"
fi
ID=$(basename "$TARGET")
check "$TARGET" health
smoke "http://127.0.0.1:$PORT"
WORKER_STOPPED=1
systemctl stop mydhiranbook-queue
cat > "$ACTIVE.next" <<CONFIG
root /var/www/mydhiranbook-$COLOR/public;
set \$dhiran_fpm "unix:/run/mydhiranbook-php84-$COLOR/fpm.sock";
add_header X-Dhiran-Release "$ID" always;
CONFIG
CONFIG_CHANGED=1
mv "$ACTIVE.next" "$ACTIVE"
nginx -t
systemctl reload nginx
SWITCHED=1
atomic_link "$TARGET" "$CURRENT"
systemctl start mydhiranbook-queue
systemctl is-active --quiet mydhiranbook-queue "mydhiranbook-php84@$COLOR"
smoke "$PUBLIC"
# Ensure the public request reached this version, not a cached page or the old environment.
matched=0
for attempt in {1..5}; do
 if curl --silent --show-error --max-time 15 -I "$PUBLIC/up" | tr -d '\r' | grep -ixFq "x-dhiran-release: $ID"; then matched=1; break; fi
 sleep 1
done
[[ "$matched" == 1 ]]
printf '%s\n' "$PREVIOUS" > "$STATE/previous-release"
printf '%s\n' "$COLOR" > "$STATE/active-color"
date +%s > "$STATE/switched-at"
rm -f "$STATE/deployment-failed"
trap - ERR INT TERM
echo "Active $COLOR release: $TARGET; previous running environment retained."
