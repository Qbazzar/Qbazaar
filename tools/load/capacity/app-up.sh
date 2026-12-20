#!/usr/bin/env bash
# Starts the application as production runs it, on the server cores only
# (issue #191): Apache event MPM in front of a PHP-FPM pool with production's
# sizes and OPcache settings, Reverb with a raised file limit, and Horizon with
# production's supervisors. Config, routes, views and events are cached.
#
# Needs REPO, OUT and SERVER_CPUS.
set -euo pipefail

: "${REPO:?}" "${OUT:?}" "${SERVER_CPUS:?}"
api="$REPO/qbazaar-api"
mkdir -p "$OUT/logs"

cd "$api"
# Production installs without the dev packages; the data steps needed them (the seeders use factories).
composer install --no-dev --prefer-dist --optimize-autoloader --no-progress --no-interaction --quiet
php artisan storage:link --no-interaction > /dev/null || true
for command in config:cache route:cache view:cache event:cache; do
  php artisan "$command" --no-interaction > /dev/null
done

# PHP-FPM: the pool of deploy/php/api.php-fpm.yaml and the OPcache file of deploy/php/zz-qbazaar-opcache.ini.
sudo rm -f /etc/php/8.4/fpm/pool.d/www.conf
sudo install -m 644 "$REPO/tools/load/capacity/fpm-pool.conf" /etc/php/8.4/fpm/pool.d/qbazaar.conf
sudo install -m 644 "$REPO/deploy/php/zz-qbazaar-opcache.ini" /etc/php/8.4/fpm/conf.d/99-qbazaar-opcache.ini
sudo mkdir -p /run/php
sudo taskset -c "$SERVER_CPUS" php-fpm8.4 --fpm-config /etc/php/8.4/fpm/php-fpm.conf

# Apache: event MPM with production's limits, the API vhost, run as the runner user.
sudo sed -i 's/^export APACHE_RUN_USER=.*/export APACHE_RUN_USER=runner/; s/^export APACHE_RUN_GROUP=.*/export APACHE_RUN_GROUP=runner/' /etc/apache2/envvars
sudo a2dismod -q mpm_prefork mpm_worker 2> /dev/null || true
sudo a2enmod -q mpm_event proxy proxy_fcgi proxy_wstunnel rewrite headers deflate > /dev/null
sudo install -m 644 "$REPO/tools/load/capacity/mpm_event.conf" /etc/apache2/mods-available/mpm_event.conf
sed "s|@APP_ROOT@|$api|g" "$REPO/tools/load/capacity/vhost.conf" | sudo tee /etc/apache2/sites-available/qbazaar.conf > /dev/null
sudo a2dissite -q 000-default 2> /dev/null || true
sudo a2ensite -q qbazaar > /dev/null
sudo sed -i 's/^Listen 80$/Listen 127.0.0.1:80/' /etc/apache2/ports.conf
sudo apache2ctl configtest
sudo taskset -c "$SERVER_CPUS" apache2ctl start

# Reverb (LimitNOFILE=65535 in production) and Horizon, as the unit files of deploy/systemd start them.
nohup bash -c "ulimit -n 65535 2> /dev/null || ulimit -n \$(ulimit -Hn); exec taskset -c $SERVER_CPUS php8.4 artisan reverb:start --host=127.0.0.1 --port=8080" \
  > "$OUT/logs/reverb.log" 2>&1 &
nohup taskset -c "$SERVER_CPUS" php8.4 artisan horizon > "$OUT/logs/horizon.log" 2>&1 &

for _ in $(seq 1 60); do
  curl -fsS -o /dev/null http://127.0.0.1/api/v1/health && (echo > /dev/tcp/127.0.0.1/8080) 2> /dev/null && break
  sleep 2
done
curl -fsS http://127.0.0.1/api/v1/health
echo
(echo > /dev/tcp/127.0.0.1/8080) && echo 'Reverb is listening'

# A few requests per path, so the first measured step does not pay for a cold OPcache.
for path in /api/v1/home '/api/v1/ads?page=1&per_page=20' '/api/v1/search?q=toyota' '/api/v1/search/suggestions?q=toy'; do
  for _ in 1 2 3 4 5; do curl -sS -o /dev/null "http://127.0.0.1$path"; done
done
echo 'Stack is up'
