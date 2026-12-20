#!/usr/bin/env bash
# Writes qbazaar-api/.env for the capacity stack: production's shape (redis
# queue, cache and sessions, Meilisearch, Reverb, local media disk), the
# request limits lifted so the server answers rather than the limiter, and
# secrets made for this run only (issue #191).
#
# Needs REPO and MEILI_KEY. Prints names only, never a value.
set -euo pipefail

: "${REPO:?}" "${MEILI_KEY:?}"
cd "$REPO/qbazaar-api"
cp .env.example .env

set_env() {
  sed -i "/^$1=/d" .env
  printf '%s=%s\n' "$1" "$2" >> .env
}

set_env APP_ENV production
set_env APP_DEBUG false
set_env APP_URL http://127.0.0.1
set_env LOG_CHANNEL stack
set_env LOG_STACK single
set_env LOG_LEVEL warning
set_env DB_CONNECTION mysql
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE qbazaar_app
set_env DB_USERNAME root
set_env DB_PASSWORD ''
set_env SESSION_DRIVER redis
set_env CACHE_STORE redis
set_env QUEUE_CONNECTION redis
set_env REDIS_CLIENT phpredis
set_env REDIS_HOST 127.0.0.1
set_env REDIS_PORT 6379
set_env REDIS_CACHE_HOST 127.0.0.1
set_env REDIS_CACHE_PORT 6380
set_env REDIS_CACHE_PASSWORD ''
set_env AD_VIEWS_BUFFER redis
set_env SCOUT_DRIVER meilisearch
set_env SCOUT_QUEUE true
set_env MEILISEARCH_HOST http://127.0.0.1:7700
set_env MEILISEARCH_KEY "$MEILI_KEY"
set_env MAIL_MAILER log
set_env BROADCAST_CONNECTION reverb
set_env REVERB_APP_ID qbazaar
set_env REVERB_APP_KEY "$(openssl rand -hex 16)"
set_env REVERB_APP_SECRET "$(openssl rand -hex 32)"
set_env REVERB_HOST 127.0.0.1
set_env REVERB_PORT 8080
set_env REVERB_SCHEME http
set_env REVERB_ALLOWED_ORIGINS '*'
set_env MEDIA_DISK public
set_env MEDIA_PUBLIC_DISK public
set_env MEDIA_QUEUE media
set_env PULSE_ENABLED false
set_env TELESCOPE_ENABLED false
set_env NIGHTWATCH_ENABLED false
set_env TURNSTILE_ENABLED false
set_env AUTH_NEW_DEVICE_CHECK_ENABLED false
set_env API_REQUESTS_PER_MINUTE 1000000
set_env API_GUEST_REQUESTS_PER_MINUTE 1000000
set_env SEARCH_REQUESTS_PER_MINUTE 1000000
set_env UPLOAD_REQUESTS_PER_MINUTE 1000000

php artisan key:generate --force --no-interaction > /dev/null
echo "Wrote .env ($(wc -l < .env) lines)"
