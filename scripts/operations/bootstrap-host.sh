#!/usr/bin/env bash
# One-time migration to two pinned environments. Run only after package checks pass.
set -euo pipefail
umask 077
[[ $(id -u) == 0 && -f /var/www/mydhiranbook/vendor/autoload.php ]]
OPS=/opt/mydhiranbook-operations
install -d -m 755 /usr/local/lib/mydhiranbook
install -m 644 "$OPS/release-check.php" /usr/local/lib/mydhiranbook/release-check.php
STATE=/var/lib/mydhiranbook-operations
SITE=/etc/nginx/sites-available/mydhiranbook.shop
[[ ! -e /etc/nginx/mydhiranbook-active.conf && ! -e /var/www/mydhiranbook-current ]]
BASE="/var/www/mydhiranbook-releases/baseline-$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$STATE"
install -d -o root -g www-data -m 755 /var/www/mydhiranbook-releases "$BASE"
exec 9>/var/lock/mydhiranbook-deploy.lock
flock -n 9
cp -p "$SITE" "$STATE/nginx-before-bootstrap"
cp -p /etc/systemd/system/mydhiranbook-queue.service "$STATE/queue-before-bootstrap"
cp -p /etc/cron.d/mydhiranbook-scheduler "$STATE/cron-before-bootstrap"
recover(){
 trap - ERR INT TERM
 cp "$STATE/nginx-before-bootstrap" "$SITE"
 cp "$STATE/queue-before-bootstrap" /etc/systemd/system/mydhiranbook-queue.service
 cp "$STATE/cron-before-bootstrap" /etc/cron.d/mydhiranbook-scheduler
 systemctl daemon-reload
 systemctl enable --now mydhiranbook-php84-fpm
 rm -f /etc/nginx/mydhiranbook-active.conf /etc/nginx/conf.d/mydhiranbook-candidates.conf
 rm -f /var/www/mydhiranbook-current /var/www/mydhiranbook-blue /var/www/mydhiranbook-green
 nginx -t && systemctl reload nginx
 systemctl restart mydhiranbook-queue
 echo 'Bootstrap failed; original installation restored.' >&2
 exit 1
}
trap recover ERR INT TERM
rsync -a --chown=root:www-data --exclude=.env --exclude=storage --exclude=.git --exclude=.runtime --exclude=bootstrap/cache /var/www/mydhiranbook/ "$BASE/"
ln -s /var/www/mydhiranbook/.env "$BASE/.env"
ln -s /var/www/mydhiranbook/storage "$BASE/storage"
install -d -o www-data -g www-data -m 775 "$BASE/bootstrap/cache"
sudo -u www-data /usr/bin/php8.4 "$BASE/artisan" package:discover
sudo -u www-data /usr/bin/php8.4 "$BASE/artisan" optimize
for name in blue green current; do ln -s "$BASE" "/var/www/mydhiranbook-$name"; done
install -m 644 "$OPS/mydhiranbook-php84@.service" /etc/systemd/system/
for color in blue green; do
 cat > "/etc/php/8.4/mydhiranbook-$color.conf" <<CONFIG
[global]
pid = /run/mydhiranbook-php84-$color/fpm.pid
error_log = /var/log/mydhiranbook-fpm-$color/master.log
daemonize = no
[mydhiranbook-$color]
user = www-data
group = www-data
listen = /run/mydhiranbook-php84-$color/fpm.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 8
pm.start_servers = 1
pm.min_spare_servers = 1
pm.max_spare_servers = 2
pm.max_requests = 500
chdir = /var/www/mydhiranbook-$color
catch_workers_output = yes
clear_env = yes
security.limit_extensions = .php
php_admin_value[upload_max_filesize] = 32M
php_admin_value[post_max_size] = 32M
php_admin_value[max_file_uploads] = 100
php_admin_value[memory_limit] = 256M
CONFIG
 install -d -m 750 "/var/log/mydhiranbook-fpm-$color"
 /usr/sbin/php-fpm8.4 -t --fpm-config "/etc/php/8.4/mydhiranbook-$color.conf"
done
cat > /etc/nginx/mydhiranbook-active.conf <<'CONFIG'
root /var/www/mydhiranbook-blue/public;
set $dhiran_fpm "unix:/run/mydhiranbook-php84-blue/fpm.sock";
add_header X-Dhiran-Release "baseline" always;
CONFIG
python3 - "$SITE" <<'PY'
import sys
from pathlib import Path
path = Path(sys.argv[1])
source = path.read_text()
for old, new in [
    ('root /var/www/mydhiranbook/public;', 'include /etc/nginx/mydhiranbook-active.conf;'),
    ('include snippets/fastcgi-php.conf;', 'try_files $uri =404;\n        include fastcgi_params;\n        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;'),
    ('fastcgi_pass unix:/run/mydhiranbook-php84-fpm/fpm.sock;', 'fastcgi_pass $dhiran_fpm;'),
]:
    assert source.count(old) == 1, 'Unexpected production nginx configuration.'
    source = source.replace(old, new)
path.write_text(source)
PY
: > /etc/nginx/conf.d/mydhiranbook-candidates.conf
for color in blue green; do
 port=18081; [[ "$color" == green ]] && port=18082
 cat >> /etc/nginx/conf.d/mydhiranbook-candidates.conf <<CONFIG
server {
 listen 127.0.0.1:$port;
 server_name mydhiranbook.shop;
 root /var/www/mydhiranbook-$color/public;
 index index.php;
 client_max_body_size 32M;
 location / { try_files \$uri \$uri/ /index.php?\$query_string; }
 location = /index.php {
  include fastcgi_params;
  fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
  fastcgi_param HTTPS on;
  fastcgi_pass unix:/run/mydhiranbook-php84-$color/fpm.sock;
 }
 location ~ /\.(?!well-known).* { deny all; }
 location ~ \.php$ { return 404; }
}
CONFIG
done
systemctl daemon-reload
systemctl enable --now mydhiranbook-php84@blue mydhiranbook-php84@green
nginx -t
systemctl reload nginx
for base in http://127.0.0.1:18081 http://127.0.0.1:18082 https://mydhiranbook.shop; do
 ready=0
 for attempt in {1..10}; do
  if curl --fail --silent --max-time 10 -H 'Host: mydhiranbook.shop' -o /dev/null "$base/up"; then ready=1; break; fi
  sleep 1
 done
 [[ "$ready" == 1 ]]
done
# Worker always follows the selected complete release; web environments remain independently pinned.
sed -i 's|/var/www/mydhiranbook|/var/www/mydhiranbook-current|g; s/--timeout=90/--timeout=60/' /etc/systemd/system/mydhiranbook-queue.service
cat > /etc/cron.d/mydhiranbook-scheduler <<'CRON'
* * * * * www-data /usr/bin/flock -n /var/www/mydhiranbook/storage/framework/scheduler.lock /usr/bin/php8.4 /var/www/mydhiranbook-current/artisan schedule:run >> /var/www/mydhiranbook/storage/logs/scheduler.log 2>&1
CRON
chmod 644 /etc/cron.d/mydhiranbook-scheduler
cat > /etc/logrotate.d/mydhiranbook-scheduler <<'ROTATE'
/var/www/mydhiranbook/storage/logs/scheduler.log {
 daily
 rotate 14
 compress
 missingok
 notifempty
 copytruncate
 su www-data www-data
}
ROTATE
systemctl daemon-reload
systemctl restart mydhiranbook-queue
systemctl is-active --quiet mydhiranbook-queue
printf '%s\n' blue > "$STATE/active-color"
printf '%s\n' "$BASE" > "$STATE/previous-release"
systemctl disable --now mydhiranbook-php84-fpm
trap - ERR INT TERM
echo 'Two independent web environments are running the existing release; worker and scheduler follow current.'
