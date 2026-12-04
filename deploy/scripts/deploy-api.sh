#!/usr/bin/env bash
# QBazaar — API deploy (WHM/cPanel VPS, cPanel user `qbazaar`)
#
# Invoked by .github/workflows/deploy-api.yml over SSH as the deploy user.
# Hosts, paths and the PHP binary come from common.sh (env, then
# ~/.qbazaar-deploy.env, then defaults). Assumes:
#  - Repo clone at $REPO_DIR (tracks origin/production), shared with the web
#    deploy: this script brings HEAD and every path but qbazaar-web/ to the
#    release (common.sh, deploy/README.md "One clone, two trees")
#  - The API_HOST docroot points at qbazaar-api/public (cPanel)
#  - PHP 8.4 CLI + Composer; MySQL, Redis and Meilisearch running
#  - systemd units qbazaar-horizon / qbazaar-reverb exist, and the deploy user
#    has a sudoers drop-in allowing `systemctl restart` of them and
#    `systemctl reload` of PHP-FPM (deploy/sudoers/qbazaar-deploy).

set -euo pipefail
shopt -s inherit_errexit

# shellcheck source=deploy/scripts/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

API_DIR="$REPO_DIR/qbazaar-api"
HEALTH_HOST="${HEALTH_HOST:-$API_HOST}"

RELEASE_SHA="$(release_sha)"
log "API release $RELEASE_SHA"
sync_api_tree "$RELEASE_SHA"

cd "$API_DIR"

if [[ -f artisan ]]; then
    log "Maintenance mode on"
    php artisan down --render="errors::503" --retry=15 --secret="deploy-$(date +%s)" || true
fi
cleanup() { [[ -f "$API_DIR/artisan" ]] && ( cd "$API_DIR" && php artisan up || true ); }
trap cleanup EXIT

# PHP-FPM keeps the compiled code in OPcache. With
# opcache.validate_timestamps=0 (deploy/php/zz-qbazaar-opcache.ini) the new
# release only runs after a reload, so a failed reload must fail the deploy.
# Until that ini is installed a failed reload is only a warning. `sudo -n`
# never prompts: without the sudoers entry it fails at once.
reload_php_fpm() {
    local validate
    if sudo -n systemctl reload "$FPM_SERVICE"; then
        return 0
    fi
    validate=$(php -r '$v = ini_get("opcache.validate_timestamps"); echo $v === false ? "unknown" : (int) $v;')
    if [[ "$validate" == "0" ]]; then
        echo "PHP-FPM reload failed while opcache.validate_timestamps=0: the previous release would keep running."
        echo "Fix the sudoers entry (deploy/sudoers/qbazaar-deploy), then as root: systemctl reload $FPM_SERVICE"
        return 1
    fi
    echo "WARN: PHP-FPM was not reloaded (validate_timestamps=$validate, so PHP still picks up the new files)."
}

log "composer install --no-dev --optimize-autoloader"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# Build the Vite bundle for the server-rendered surfaces (the custom /manage
# admin panel + welcome page). Assets are gitignored, so they must be compiled
# on the box. Node/npm are already present on this VPS (the web deploy uses them).
# `npm install` (not `ci`): the API has no committed package-lock.json, and this
# dependency set only feeds the Vite/Tailwind build for server-rendered views.
log "npm install + vite build"
npm install --no-audit --no-fund
NODE_OPTIONS="--max-old-space-size=1536" npm run build

log "Migrations"
php artisan migrate --force --no-interaction

log "Rebuilding caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache || true

log "Reloading PHP-FPM ($FPM_SERVICE)"
reload_php_fpm

# Best effort: a Meilisearch hiccup must not fail a release whose database is
# already migrated (the API answers an empty search page, never a 500, until the
# settings are synced). These run AFTER config:cache on purpose: the artisan
# commands read the cached config, which until now was the previous release's,
# and would push its old index settings.
log "Meilisearch index settings"
php artisan scout:sync-index-settings --no-interaction || echo "WARN: scout:sync-index-settings failed; run it by hand (deploy/DEPLOY-CHECKLIST.md section 5)"

# One-off, left by the migration that added ads.seller_type; removed once it ran.
if [[ -f storage/app/.sync-seller-types ]]; then
    log "Ad seller types (one-off)"
    if php artisan ads:sync-seller-types --no-interaction; then
        rm -f storage/app/.sync-seller-types
    else
        echo "WARN: ads:sync-seller-types failed; the marker stays, the next deploy retries (or run it by hand, it is idempotent)"
    fi
fi

if [[ ! -L public/storage ]]; then
    log "Linking storage"
    php artisan storage:link
fi

log "Restarting workers (horizon + reverb)"
sudo systemctl restart qbazaar-horizon
sudo systemctl restart qbazaar-reverb

# One-off: a release that changes what ads put in the search index leaves
# storage/app/.reindex-ads (a migration creates it). The import is queued, so it
# runs after the workers above are back; the marker goes only when it was queued.
if [[ -f storage/app/.reindex-ads ]]; then
    log "Re-importing ads into the search index (one-off)"
    if php artisan scout:import "App\Models\Ad" --no-interaction; then
        rm -f storage/app/.reindex-ads
    else
        echo "WARN: scout:import failed; the marker stays, the next deploy retries (or run it by hand)"
    fi
fi

# Leave maintenance mode BEFORE probing (the trap also runs `up`, but the probe
# must hit a live app, not the 503 maintenance page).
log "Bringing application up"
php artisan up || true

# Probe Apache on the box's own primary IPv4 with the vhost Host header. We
# avoid the public FQDN because the server resolves its own domains to ::1
# (a self-signed default vhost), which would false-fail the probe.
log "Health probe (Host: $HEALTH_HOST)"
sleep 1
SERVER_IP=$(hostname -I | tr ' ' '\n' | grep -m1 -E '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$')
HEALTH=$(curl -fsS -m 5 -o /dev/null -w "%{http_code}" -H "Host: $HEALTH_HOST" "http://${SERVER_IP}/api/v1/health" || echo "000")
echo "  health => $HEALTH"
if [[ "$HEALTH" != "200" ]]; then
    echo "Health probe failed (expected 200, got $HEALTH). Check storage/logs/laravel.log + Apache error logs."
    exit 1
fi

mark_deployed api "$RELEASE_SHA"
log "API deploy complete."
