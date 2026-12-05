#!/usr/bin/env bash
# QBazaar — server batch B, one step at a time (OPS-18.12, OPS-18.13 restart,
# OPS-18.14, OPS-18.15). Root, on the production box, only after the owner has
# approved batch B, in the announced window of DOCS/M5-LAUNCH-RUNBOOK.md
# "Batch B".
#
#   batch-b.sh preflight                          read-only state of everything below
#   batch-b.sh b1|b2|b3|b4prep|b4|b5 [--apply]    one step; without --apply it only prints
#   batch-b.sh verify b1|b2|b3|b4prep|b4|b5       the step's checks (read-only)
#   batch-b.sh rollback b1|b2|b3|b4prep|b4|b5 [--apply] [--from DIR]
#
#   b1  MariaDB restart for bind-address=127.0.0.1, the aria/key buffers and the
#       128M redo log (deploy/mariadb/zz-qbazaar.cnf); API in maintenance ~1 min
#   b2  Meilisearch indexing limits, daily snapshot and unit limits
#       (deploy/meilisearch/limits.toml, deploy/systemd/meilisearch.service)
#   b3  Redis cache instance on 6380 (deploy/redis/, redis-cache.service) and
#       Laravel's cache store moved to it; --skip-reverb when b4 follows
#   b4prep  a day before b4, no restart: POSIX ACLs let Apache's own user
#       (nobody) read the docroots, and nothing else, so b4 can drop mod_ruid2
#   b4  Reverb unit (LimitNOFILE, Nice), Apache prefork -> event through
#       EasyApache 4 (deploy/apache/ea4-mpm-event.json) and the event worker
#       numbers in cPanel's pre-VirtualHost include
#   b5  a day later: empty the old cache (db 1 of the queue Redis) and run the
#       first Meilisearch snapshot restore test
#
# Every command a step runs is printed; nothing changes without --apply. An
# --apply run copies each file it touches, with its full path, owner and mode,
# to $BATCH_B_BACKUP_ROOT/<step>-<UTC time>/ (root, 700) and logs there; a
# rollback restores from the newest run of its step (or --from DIR). A step
# refuses to start when not run as root or when its target file already sets
# a key the step adds. Secrets stay in /root/qbazaar-secrets: they are read
# inside the commands that need them, never printed or put on a command line.

set -Eeuo pipefail
shopt -s inherit_errexit

# shellcheck source=deploy/scripts/ops-common.sh
source "$(dirname "${BASH_SOURCE[0]}")/ops-common.sh"

DEPLOY_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY_USER="${DEPLOY_USER:-qbazaar}"
SECRETS_DIR="${SECRETS_DIR:-/root/qbazaar-secrets}"
BACKUP_ROOT="${BATCH_B_BACKUP_ROOT:-/root/qbazaar-ops-backup-batchb}"
PHP_BIN="${PHP_BIN:-/opt/cpanel/ea-php84/root/usr/bin/php}"
FPM_SERVICE="${FPM_SERVICE:-ea-php84-php-fpm}"
OPS_LIB_DIR="${OPS_LIB_DIR:-/usr/local/lib/qbazaar-ops}"
API_DIR="$REPO_DIR/qbazaar-api"
API_ENV="$API_DIR/.env"
WEB_ENV="$REPO_DIR/qbazaar-web/.env.production"

MARIADB_CNF=/etc/my.cnf.d/zz-qbazaar.cnf
CPANEL_MY_CNF=/etc/my.cnf
MEILI_CONFIG=/etc/meilisearch.toml
MEILI_UNIT=/etc/systemd/system/meilisearch.service
MEILI_URL=http://127.0.0.1:7700
MEILI_SNAPSHOT="$(meili_snapshot_path "$MEILI_CONFIG")"
CACHE_PORT=6380
CACHE_CONF=/etc/redis/qbazaar-cache.conf
CACHE_AUTH_CONF=/etc/redis/qbazaar-cache-auth.conf
CACHE_UNIT=/etc/systemd/system/redis-cache.service
CACHE_PASSWORD_FILE="$SECRETS_DIR/redis_cache_password"
REVERB_UNIT=/etc/systemd/system/qbazaar-reverb.service
# The cPanel paths can be moved for deploy/tests/batch-b-b4prep.sh.
HTTPD_CONF="${HTTPD_CONF:-/etc/apache2/conf/httpd.conf}"
APACHE_INCLUDES_DIR="${APACHE_INCLUDES_DIR:-/etc/apache2/conf.d/includes}"
CPANEL_USERDATA_DIR="${CPANEL_USERDATA_DIR:-/var/cpanel/userdata}"
# WHM > Include Editor > "Pre VirtualHost Include", all versions.
MPM_INCLUDE="$APACHE_INCLUDES_DIR/pre_virtualhost_global.conf"
MPM_DIRECTIVES='ServerLimit|ThreadsPerChild|ThreadLimit|MaxRequestWorkers|MaxClients'
MPM_BEGIN='# BEGIN QBazaar OPS-18.14: event MPM workers (deploy/scripts/batch-b.sh b4)'
MPM_END='# END QBazaar OPS-18.14'
EA4_DELTA="$DEPLOY_DIR/apache/ea4-mpm-event.json"
EA_CURRENT_TO_PROFILE="${EA_CURRENT_TO_PROFILE:-/usr/local/bin/ea_current_to_profile}"
EA_INSTALL_PROFILE="${EA_INSTALL_PROFILE:-/usr/local/bin/ea_install_profile}"

APPLY=0
SKIP_REVERB=0
FROM_DIR=""
RUN_DIR=""
CURRENT_STEP=""
FAILED=0
IN_MAINTENANCE=0
DEPLOY_ENV_FILE="${DEPLOY_ENV_FILE:-}"
API_HOST=""
WEB_HOST=""
HEALTH_HOST=""

usage() { sed -n '2,/^$/ s/^# \{0,1\}//p' "${BASH_SOURCE[0]}"; }

on_error() {
    local status=$? line="$1"
    log "ERROR: exit $status at line $line: $BASH_COMMAND"
    if ((IN_MAINTENANCE)); then
        log "The API is still in maintenance mode. Once MariaDB answers: cd $API_DIR && runuser -u $DEPLOY_USER -- $PHP_BIN artisan up"
    fi
    if [[ -n "$CURRENT_STEP" ]]; then
        log "Stop the window here. Check: batch-b.sh verify $CURRENT_STEP; undo: batch-b.sh rollback $CURRENT_STEP --apply"
    fi
}
trap 'on_error $LINENO' ERR

# --- printing, running, checking ---------------------------------------------

quote_command() {
    local quoted
    printf -v quoted '%q ' "$@"
    printf '%s' "${quoted% }"
}

# Prints the command; runs it only with --apply.
run() {
    if ((APPLY)); then
        printf '+ %s\n' "$(quote_command "$@")"
        "$@"
    else
        printf '[dry-run] %s\n' "$(quote_command "$@")"
    fi
}

check() {
    local description="$1"
    shift
    if "$@" > /dev/null 2>&1; then
        printf '  ok    %s\n' "$description"
    else
        printf '  FAIL  %s\n' "$description"
        FAILED=$((FAILED + 1))
    fi
}

equals() { [[ "$1" == "$2" ]]; }

finish_checks() {
    if ((FAILED)); then
        die "$1: $FAILED check(s) failed. Stop the window here; undo with: batch-b.sh rollback $1 --apply"
    fi
    log "$1: every check passed"
}

wait_for() {
    local seconds="$1" i
    shift
    for ((i = 0; i < seconds; i++)); do
        if "$@" > /dev/null 2>&1; then
            return 0
        fi
        sleep 1
    done
    log "timed out after ${seconds}s waiting for: $(quote_command "$@")"
    return 1
}

# Refuses to go on when FILE already sets one of KEYS (an uncommented `key=`
# or `key =` line): the step would add it a second time.
refuse_if_key() {
    local file="$1" keys="$2" hint="$3" found
    [[ -f "$file" ]] || return 0
    found="$(grep -Eo "^[[:space:]]*($keys)[[:space:]]*=" "$file" | tr -d ' \t=' | sort -u | paste -sd, - || true)"
    [[ -z "$found" ]] || die "$file already sets $found: $hint"
}

# How the installed file differs from the repo copy (never used on a file
# that holds a secret).
show_changes() {
    local live="$1" repo="$2"
    if [[ ! -e "$live" ]]; then
        log "$live does not exist yet; the step installs $repo"
    elif diff -q "$live" "$repo" > /dev/null; then
        log "$live already equals $repo"
    else
        log "$live -> $repo:"
        diff -u "$live" "$repo" || true
    fi
}

# --- backups -------------------------------------------------------------------

start_run() {
    local stamp
    stamp="$(date -u +%Y%m%dT%H%M%SZ)"
    # One run per second, so the names tell which run came first.
    while ((APPLY)) && compgen -G "$BACKUP_ROOT/*-$stamp" > /dev/null; do
        sleep 1
        stamp="$(date -u +%Y%m%dT%H%M%SZ)"
    done
    RUN_DIR="$BACKUP_ROOT/$1-$stamp"
    if ((APPLY)); then
        install -d -m 700 -o root -g root "$BACKUP_ROOT" "$RUN_DIR"
        exec > >(tee -a "$RUN_DIR/run.log") 2>&1
        log "$1: APPLY; backups and log in $RUN_DIR"
    else
        log "$1: DRY-RUN, nothing changes (add --apply); backups would go to $RUN_DIR"
    fi
}

# Copies FILE into the run directory, or notes that it did not exist so that
# the rollback deletes it.
backup_file() {
    if [[ -e "$1" ]]; then
        run cp -p --parents "$1" "$RUN_DIR"
    else
        run note_absent "$1"
    fi
}

note_absent() { printf '%s\n' "$1" >> "$RUN_DIR/absent.list"; }

restore_file() {
    local file="$1" from="$2"
    if [[ -e "$from$file" ]]; then
        run cp -p "$from$file" "$file"
    elif grep -qxF "$file" "$from/absent.list" 2> /dev/null; then
        run rm -f "$file"
    else
        die "$from holds no copy of $file"
    fi
}

step_backup_dir() {
    local dir="$FROM_DIR"
    if [[ -z "$dir" ]]; then
        dir="$(find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -name "$1-*" 2> /dev/null | sort | tail -n 1 || true)"
    fi
    [[ -n "$dir" && -d "$dir" ]] || die "no backup of $1 under $BACKUP_ROOT: only an --apply run of $1 makes one (or pass --from DIR)"
    printf '%s\n' "$dir"
}

# Adds lines to a KEY=VALUE file in place, so its owner and mode stay.
append_lines() {
    local file="$1"
    shift
    [[ -z "$(tail -c 1 "$file")" ]] || printf '\n' >> "$file"
    printf '%s\n' "$@" >> "$file"
}

# --- the server ----------------------------------------------------------------

settings_value() {
    awk -v key="$1" 'index($0, key "=") == 1 { value = substr($0, length(key) + 2) } END { print value }' "$DEPLOY_ENV_FILE"
}

load_deploy_settings() {
    local home
    home="$(getent passwd "$DEPLOY_USER" | cut -d: -f6)" || die "no user $DEPLOY_USER"
    DEPLOY_ENV_FILE="${DEPLOY_ENV_FILE:-$home/.qbazaar-deploy.env}"
    [[ -f "$DEPLOY_ENV_FILE" ]] || die "missing $DEPLOY_ENV_FILE"
    API_HOST="$(settings_value API_HOST)"
    WEB_HOST="$(settings_value WEB_HOST)"
    HEALTH_HOST="$(settings_value HEALTH_HOST)"
    HEALTH_HOST="${HEALTH_HOST:-$API_HOST}"
    [[ -n "$API_HOST" ]] || die "API_HOST missing in $DEPLOY_ENV_FILE"
}

require_secret() { [[ -s "$SECRETS_DIR/$1" ]] || die "missing secret $SECRETS_DIR/$1"; }
secret() { tr -d '\n' < "$SECRETS_DIR/$1"; }

artisan() { (cd "$API_DIR" && runuser -u "$DEPLOY_USER" -- "$PHP_BIN" artisan "$@"); }

# One config value as the running app sees it (config:show prints the value
# last on its line). Never call it for a password.
config_value() { artisan config:show "$1" 2> /dev/null | awk 'NF { value = $NF } END { print value }' || true; }

# Visitors get a 503 with Retry-After while MariaDB restarts.
maintenance_on() {
    run artisan down --retry=60
    if ((APPLY)); then IN_MAINTENANCE=1; fi
}

maintenance_off() {
    run artisan up
    IN_MAINTENANCE=0
}

server_ipv4() { hostname -I | tr ' ' '\n' | grep -m1 -E '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' || true; }

# The readiness probe through Apache on the box's own address, as the deploy
# probes it. The body holds status words only.
readiness() { curl -sS -m 10 -H "Host: $HEALTH_HOST" "http://$(server_ipv4)/api/v1/health/ready" 2> /dev/null || true; }

# `ready` is true when the overall status is ok; `ready NAME` when that check is.
ready() {
    local body
    body="$(readiness)"
    if [[ -n "${1:-}" ]]; then
        [[ "$(jq -r --arg name "$1" '.checks[$name] // empty' <<< "$body" 2> /dev/null || true)" == ok ]]
    else
        [[ "$(jq -r '.status // empty' <<< "$body" 2> /dev/null || true)" == ok ]]
    fi
}

show_readiness() { printf '  readiness: %s\n' "$(readiness)"; }

unit_property() { systemctl show "$1" -p "$2" --value 2> /dev/null || true; }

# --- MariaDB -------------------------------------------------------------------

sql() { "$(mysql_client)" "${MYSQL_OPTS[@]}" -NBe "$1"; }
sql_value() { sql "$1" 2> /dev/null || true; }
mariadb_answers() { sql 'SELECT 1' > /dev/null; }

# The value mysqld reads for an option: the last one in my_print_defaults wins.
effective_mysqld() {
    local pattern="${1//[-_]/[-_]}"
    my_print_defaults --mysqld 2> /dev/null | grep -E "^--($pattern)=" | tail -n 1 | cut -d= -f2- || true
}

mysqld_option_is() { [[ "$(effective_mysqld "$1")" == "$2" ]]; }

mariadb_listeners() { ss -ltnH '( sport = :3306 )' 2> /dev/null | awk '{ print $4 }' || true; }

mariadb_local_only() {
    local listeners
    listeners="$(mariadb_listeners)"
    [[ -n "$listeners" ]] && ! grep -qv '^127\.0\.0\.1:3306$' <<< "$listeners"
}

restart_mariadb() {
    if [[ -x /scripts/restartsrv_mysql ]]; then
        run /scripts/restartsrv_mysql
    else
        run systemctl restart mariadb
    fi
}

save_mariadb_state() {
    {
        sql 'SELECT @@bind_address, @@innodb_buffer_pool_size, @@innodb_log_file_size, @@aria_pagecache_buffer_size, @@key_buffer_size'
        mariadb_listeners
    } > "$1"
}

step_b1() {
    local where
    require_commands my_print_defaults ss jq curl runuser
    where="$(grep -lE '^[[:space:]]*bind[-_]address[[:space:]]*=' "$CPANEL_MY_CNF" /etc/my.cnf.d/*.cnf 2> /dev/null | paste -sd' ' - || true)"
    [[ -z "$where" ]] || die "bind-address is already set in $where; b1 would add it again (done already? batch-b.sh verify b1)"
    refuse_if_key "$CPANEL_MY_CNF" 'innodb_buffer_pool_size' \
        "cPanel's /etc/my.cnf is read after /etc/my.cnf.d and would override $MARIADB_CNF; comment it out first (runbook step 6)"
    show_changes "$MARIADB_CNF" "$DEPLOY_DIR/mariadb/zz-qbazaar.cnf"

    start_run b1
    backup_file "$MARIADB_CNF"
    backup_file "$CPANEL_MY_CNF"
    run save_mariadb_state "$RUN_DIR/mariadb-before.txt"
    run install -m 644 -o root -g root "$DEPLOY_DIR/mariadb/zz-qbazaar.cnf" "$MARIADB_CNF"
    run mysqld_option_is bind-address 127.0.0.1
    run mysqld_option_is innodb_buffer_pool_size 512M
    maintenance_on
    restart_mariadb
    run wait_for 90 mariadb_answers
    maintenance_off
    run wait_for 30 ready database
    if ((APPLY)); then verify_b1; fi
}

verify_b1() {
    log "verify b1 (MariaDB)"
    check "bind_address is 127.0.0.1" equals "$(sql_value 'SELECT @@bind_address')" 127.0.0.1
    check "port 3306 listens on 127.0.0.1 only" mariadb_local_only
    check "innodb_buffer_pool_size is 512M" equals "$(sql_value 'SELECT @@innodb_buffer_pool_size')" 536870912
    check "innodb_log_file_size is 128M" equals "$(sql_value 'SELECT @@innodb_log_file_size')" 134217728
    check "aria_pagecache_buffer_size is 64M" equals "$(sql_value 'SELECT @@aria_pagecache_buffer_size')" 67108864
    check "key_buffer_size is 16M" equals "$(sql_value 'SELECT @@key_buffer_size')" 16777216
    check "slow query log is on" equals "$(sql_value 'SELECT @@slow_query_log')" 1
    check "readiness: database ok" ready database
    show_readiness
    finish_checks b1
}

rollback_b1() {
    local from
    from="$(step_backup_dir b1)"
    start_run rollback-b1
    backup_file "$MARIADB_CNF"
    backup_file "$CPANEL_MY_CNF"
    restore_file "$MARIADB_CNF" "$from"
    restore_file "$CPANEL_MY_CNF" "$from"
    maintenance_on
    restart_mariadb
    run wait_for 90 mariadb_answers
    maintenance_off
    run wait_for 30 ready database
    log "values before b1: $from/mariadb-before.txt"
}

# --- Meilisearch ---------------------------------------------------------------

meili_available() { [[ "$(curl -fsS -m 5 "$MEILI_URL/health" 2> /dev/null | jq -r '.status' 2> /dev/null || true)" == available ]]; }
meili_key_count() { grep -Ec "^[[:space:]]*$1[[:space:]]*=" "$MEILI_CONFIG" 2> /dev/null || true; }

# Appends the limit lines (comments dropped) to the config, which holds the
# master key and so is only ever appended to, never printed.
append_meili_limits() {
    local config="$1" limits="$2"
    [[ -z "$(tail -c 1 "$config")" ]] || printf '\n' >> "$config"
    {
        printf '# QBazaar OPS-18.15, batch B %s (deploy/meilisearch/limits.toml)\n' "$(date -u +%F)"
        grep -Ev '^[[:space:]]*(#|$)' "$limits"
    } >> "$config"
}

step_b2() {
    require_commands curl jq
    [[ -f "$MEILI_CONFIG" ]] || die "missing $MEILI_CONFIG"
    refuse_if_key "$MEILI_CONFIG" 'max_indexing_memory|max_indexing_threads|schedule_snapshot' \
        "a key twice stops Meilisearch (done already? batch-b.sh verify b2)"
    if grep -Eq '^[[:space:]]*\[' "$MEILI_CONFIG"; then
        die "$MEILI_CONFIG has a [table]: appended keys would land in it; add the lines of deploy/meilisearch/limits.toml above it by hand"
    fi
    show_changes "$MEILI_UNIT" "$DEPLOY_DIR/systemd/meilisearch.service"

    start_run b2
    backup_file "$MEILI_CONFIG"
    backup_file "$MEILI_UNIT"
    run append_meili_limits "$MEILI_CONFIG" "$DEPLOY_DIR/meilisearch/limits.toml"
    run install -m 644 -o root -g root "$DEPLOY_DIR/systemd/meilisearch.service" "$MEILI_UNIT"
    run systemctl daemon-reload
    run systemctl restart meilisearch
    run wait_for 60 meili_available
    if ((APPLY)); then verify_b2; fi
}

verify_b2() {
    log "verify b2 (Meilisearch)"
    check "health is available" meili_available
    check "max_indexing_memory is set once" equals "$(meili_key_count max_indexing_memory)" 1
    check "max_indexing_threads is set once" equals "$(meili_key_count max_indexing_threads)" 1
    check "schedule_snapshot is set once" equals "$(meili_key_count schedule_snapshot)" 1
    check "Nice=5" equals "$(unit_property meilisearch Nice)" 5
    check "CPUWeight=50" equals "$(unit_property meilisearch CPUWeight)" 50
    check "IOWeight=50" equals "$(unit_property meilisearch IOWeight)" 50
    check "MemoryHigh=1024M" equals "$(unit_property meilisearch MemoryHigh)" 1073741824
    check "readiness: search ok" ready search
    show_readiness
    log "the first snapshot ($MEILI_SNAPSHOT) appears within 24 h; b5 tests it"
    finish_checks b2
}

rollback_b2() {
    local from
    from="$(step_backup_dir b2)"
    start_run rollback-b2
    backup_file "$MEILI_CONFIG"
    backup_file "$MEILI_UNIT"
    restore_file "$MEILI_CONFIG" "$from"
    restore_file "$MEILI_UNIT" "$from"
    run systemctl daemon-reload
    run systemctl restart meilisearch
    run wait_for 60 meili_available
}

# --- Redis ---------------------------------------------------------------------

redis_queue() { REDISCLI_AUTH="$(secret redis_password)" redis-cli -h 127.0.0.1 -p 6379 "$@"; }
redis_cache() { REDISCLI_AUTH="$(secret redis_cache_password)" redis-cli -h 127.0.0.1 -p "$CACHE_PORT" "$@"; }

# `redis_setting redis_queue|redis_cache NAME`: one CONFIG GET value.
redis_setting() { "$1" config get "$2" 2> /dev/null | tail -n 1 || true; }
redis_queue_policy_is() { [[ "$(redis_setting redis_queue maxmemory-policy)" == "$1" ]]; }
redis_cache_policy_is() { [[ "$(redis_setting redis_cache maxmemory-policy)" == "$1" ]]; }
cache_redis_answers() { [[ "$(redis_cache ping 2> /dev/null || true)" == PONG ]]; }
queue_aof_on() { redis_queue info persistence 2> /dev/null | tr -d '\r' | grep -x 'aof_enabled:1' > /dev/null; }
queue_db_size() { redis_queue -n "$1" dbsize 2> /dev/null || true; }

ensure_cache_password() {
    [[ -s "$1" ]] && return 0
    (umask 077 && openssl rand -hex 32 > "$1")
}

# Fills the requirepass include from its template. The password reaches awk
# through its environment only, never a command line or the output.
write_cache_auth_conf() {
    local target="$1" tmp
    tmp="$(mktemp "$target.XXXXXX")"
    CACHE_PASSWORD="$(secret redis_cache_password)" awk '
        BEGIN { marker = "__REDIS_CACHE_PASSWORD__" }
        {
            at = index($0, marker)
            if (at) $0 = substr($0, 1, at - 1) ENVIRON["CACHE_PASSWORD"] substr($0, at + length(marker))
            print
        }
    ' "$DEPLOY_DIR/redis/cache-auth.conf.example" > "$tmp"
    chown root:redis "$tmp"
    chmod 640 "$tmp"
    mv "$tmp" "$target"
}

# The three cache keys go into the API .env in place (owner and mode stay).
# render-env.sh writes the same keys from now on, because REDIS_CACHE_PORT is
# in the settings file, but it re-renders every other key as well, so it is
# not run for this change (runbook step 11).
append_cache_keys() {
    local file="$1"
    [[ -z "$(tail -c 1 "$file")" ]] || printf '\n' >> "$file"
    printf 'REDIS_CACHE_HOST=127.0.0.1\nREDIS_CACHE_PORT=%s\nREDIS_CACHE_PASSWORD=%s\n' \
        "$CACHE_PORT" "$(secret redis_cache_password)" >> "$file"
}

restart_app_workers() {
    run systemctl restart qbazaar-horizon qbazaar-scheduler
    if ((SKIP_REVERB)); then
        log "Reverb not restarted (--skip-reverb): b4 restarts it"
    else
        run systemctl restart qbazaar-reverb
    fi
}

step_b3() {
    require_commands redis-cli openssl ss jq curl runuser
    [[ "$(getenforce 2> /dev/null || echo Disabled)" != Enforcing ]] \
        || die "SELinux is enforcing: the redis-cache unit on port $CACHE_PORT needs a policy first"
    [[ -f "$API_ENV" ]] || die "missing $API_ENV"
    refuse_if_key "$API_ENV" 'REDIS_CACHE_HOST|REDIS_CACHE_PORT|REDIS_CACHE_PASSWORD' \
        "the cache keys are already there (done already? batch-b.sh verify b3)"
    refuse_if_key "$DEPLOY_ENV_FILE" 'REDIS_CACHE_PORT' "b3 would add it again"
    refuse_if_key "$SECRETS_DIR/api.overrides.env" 'REDIS_CACHE_HOST|REDIS_CACHE_PORT|REDIS_CACHE_PASSWORD' \
        "an override would replace what b3 writes at the next render-env.sh"
    if systemctl is-active --quiet redis-cache; then die "redis-cache is already running"; fi
    [[ -z "$(ss -ltnH "( sport = :$CACHE_PORT )" 2> /dev/null || true)" ]] || die "port $CACHE_PORT is already in use"
    grep -qx 'REDIS_CLIENT=phpredis' "$API_ENV" || die "$API_ENV does not set REDIS_CLIENT=phpredis"
    "$PHP_BIN" -m 2> /dev/null | grep -x redis > /dev/null || die "phpredis (the redis extension) is not loaded in $PHP_BIN"
    require_secret redis_password
    redis_queue_policy_is noeviction || die "the queue Redis (6379) is not noeviction: batch A step A3 comes first"

    start_run b3
    backup_file "$API_ENV"
    backup_file "$DEPLOY_ENV_FILE"
    backup_file "$CACHE_CONF"
    backup_file "$CACHE_AUTH_CONF"
    backup_file "$CACHE_UNIT"
    backup_file "$CACHE_PASSWORD_FILE"

    # The instance (runbook step 5b).
    run install -m 640 -o root -g redis "$DEPLOY_DIR/redis/cache.conf" "$CACHE_CONF"
    run ensure_cache_password "$CACHE_PASSWORD_FILE"
    run write_cache_auth_conf "$CACHE_AUTH_CONF"
    run install -m 644 -o root -g root "$DEPLOY_DIR/systemd/redis-cache.service" "$CACHE_UNIT"
    run systemctl daemon-reload
    run systemctl enable --now redis-cache
    run wait_for 30 cache_redis_answers
    run redis_cache_policy_is allkeys-lru

    # The cut-over (runbook step 5c). OPcache does not re-read files, so the
    # new config cache only runs after the FPM reload.
    run append_lines "$DEPLOY_ENV_FILE" "REDIS_CACHE_PORT=$CACHE_PORT"
    run append_cache_keys "$API_ENV"
    run artisan config:cache
    run systemctl reload "$FPM_SERVICE"
    restart_app_workers
    run wait_for 30 ready cache
    if ((APPLY)); then verify_b3; fi
}

verify_b3() {
    log "verify b3 (Redis cache instance)"
    check "redis-cache is active" systemctl is-active --quiet redis-cache
    check "the cache Redis answers on $CACHE_PORT" cache_redis_answers
    check "the cache Redis is allkeys-lru" redis_cache_policy_is allkeys-lru
    check "the cache Redis maxmemory is 384mb" equals "$(redis_setting redis_cache maxmemory)" 402653184
    check "the queue Redis stays noeviction" redis_queue_policy_is noeviction
    check "the queue Redis has AOF on" queue_aof_on
    check "vm.overcommit_memory is 1" equals "$(sysctl -n vm.overcommit_memory 2> /dev/null || true)" 1
    check "Laravel's cache connection uses port $CACHE_PORT" equals "$(config_value database.redis.cache.port)" "$CACHE_PORT"
    check "Laravel's default connection stays on 6379" equals "$(config_value database.redis.default.port)" 6379
    check "readiness: cache ok" ready cache
    check "readiness: redis ok" ready redis
    show_readiness
    log "keys in the cache Redis now: $(redis_cache dbsize 2> /dev/null || echo '?') (grows as pages are served)"
    finish_checks b3
}

rollback_b3() {
    local from
    from="$(step_backup_dir b3)"
    start_run rollback-b3
    backup_file "$API_ENV"
    backup_file "$DEPLOY_ENV_FILE"
    restore_file "$API_ENV" "$from"
    restore_file "$DEPLOY_ENV_FILE" "$from"
    run artisan config:cache
    run systemctl reload "$FPM_SERVICE"
    run systemctl restart qbazaar-horizon qbazaar-scheduler qbazaar-reverb
    run wait_for 30 ready cache
    if systemctl cat redis-cache > /dev/null 2>&1; then
        run systemctl disable --now redis-cache
    fi
    restore_file "$CACHE_UNIT" "$from"
    restore_file "$CACHE_CONF" "$from"
    restore_file "$CACHE_AUTH_CONF" "$from"
    run systemctl daemon-reload
    log "$CACHE_PASSWORD_FILE stays: a later b3 reuses it"
}

# --- Apache's own user and the docroots (b4prep) --------------------------------
#
# With mod_ruid2 Apache reads each site's files as the account; after b4 it
# reads them as its own user (User in httpd.conf, nobody). b4prep gives that
# user POSIX ACL entries of its own, so no "other" bit is widened:
#   trees      each vhost docroot and the uploads behind public/storage:
#              read (rX) on everything, and the same as default ACL, so files
#              a deploy recreates (git reset, a rebuilt public/build) or the
#              app writes (uploads) inherit it
#   enter-only every directory between the home and a tree: enter (x), never
#              list, and a default ACL that denies new entries
#   denied     every other entry of those directories (.env, .git, vendor,
#              storage/logs, qbazaar-web, ...): an explicit "---" entry, which
#              wins over the other bits
# Each vhost docroot also gets the group and mode cPanel FileProtect sets
# without mod_ruid2 (Apache's group, 0750), so a later FileProtect run changes
# nothing; one before b4 (group back to the account) leaves the ACLs.

PREP_USER=""
PREP_GROUP=""
PREP_DOCROOTS=()
PREP_TREES=()
PREP_TRAVERSE=()
PREP_DENIED=()

contains() {
    local item="$1" entry
    shift
    for entry in "$@"; do
        [[ "$entry" == "$item" ]] && return 0
    done
    return 1
}

add_unique() {
    local -n list="$1"
    contains "$2" "${list[@]}" || list+=("$2")
}

# The directories strictly between HOME and DIR, outermost first.
dirs_between() {
    local home="$1" dir
    local -a between=()
    dir="$(dirname "$2")"
    while [[ "$dir" != "$home" ]]; do
        [[ "$dir" == "$home"/* ]] || die "$2 is not inside $home"
        between=("$dir" "${between[@]}")
        dir="$(dirname "$dir")"
    done
    if ((${#between[@]})); then printf '%s\n' "${between[@]}"; fi
}

# b4prep only opens real directories of the deploy user inside its home.
require_own_dir() {
    [[ -d "$1" && ! -L "$1" ]] || die "$1 is not a directory"
    [[ "$1" == "$2"/* ]] || die "$1 is outside $2: b4prep only opens directories in the account's home"
    [[ "$(find "$1" -maxdepth 0 -printf '%u')" == "$DEPLOY_USER" ]] || die "$1 is not owned by $DEPLOY_USER"
}

plan_docroot_access() {
    local home host root link target dir child
    PREP_USER="$(apache_user)"
    [[ -n "$PREP_USER" ]] || die "no User line in $HTTPD_CONF"
    id -u "$PREP_USER" > /dev/null 2>&1 || die "Apache's user $PREP_USER does not exist"
    PREP_GROUP="$(apache_group)"
    PREP_GROUP="${PREP_GROUP:-$(id -gn "$PREP_USER")}"
    home="$(home_of "$DEPLOY_USER")"
    PREP_DOCROOTS=() PREP_TREES=() PREP_TRAVERSE=() PREP_DENIED=()
    for host in "$API_HOST" "$WEB_HOST"; do
        [[ -n "$host" ]] || continue
        root="$(docroot_of "$host")"
        [[ -n "$root" ]] || die "no documentroot for $host in $CPANEL_USERDATA_DIR/$DEPLOY_USER/"
        require_own_dir "$root" "$home"
        add_unique PREP_DOCROOTS "$root"
        add_unique PREP_TREES "$root"
        link="$root/storage"
        [[ -L "$link" ]] || continue
        target="$(readlink -f -- "$link")"
        [[ "$target" == "$root"/* ]] && continue
        require_own_dir "$target" "$home"
        add_unique PREP_TREES "$target"
    done
    ((${#PREP_DOCROOTS[@]})) || die "API_HOST and WEB_HOST are empty in $DEPLOY_ENV_FILE"
    for root in "${PREP_TREES[@]}"; do
        while IFS= read -r dir; do
            add_unique PREP_TRAVERSE "$dir"
        done < <(dirs_between "$home" "$root")
    done
    for dir in "${PREP_TRAVERSE[@]}"; do
        # AllowOverride is on from / down, so Apache opens a .htaccess in every
        # directory of the path; a denied one would turn into a 403.
        [[ ! -e "$dir/.htaccess" ]] || die "Apache reads $dir/.htaccess on every request and b4prep would deny it: move its rules into the docroot first"
        while IFS= read -r -d '' child; do
            contains "$child" "${PREP_TRAVERSE[@]}" "${PREP_TREES[@]}" && continue
            if [[ -L "$child" ]]; then
                log "skipped the link $child: a link has no ACL; its target keeps its own permissions"
                continue
            fi
            PREP_DENIED+=("$child")
        done < <(find "$dir" -mindepth 1 -maxdepth 1 -print0 | sort -z)
    done
}

show_docroot_plan() {
    log "Apache's user $PREP_USER, group $PREP_GROUP"
    log "read, also for new files: ${PREP_TREES[*]}"
    log "enter only: ${PREP_TRAVERSE[*]}"
    log "closed to $PREP_USER: ${PREP_DENIED[*]}"
    log "group $PREP_GROUP and mode 750, as cPanel FileProtect sets them: ${PREP_DOCROOTS[*]}"
    warn_unopened_docroots
}

# b4prep opens the API_HOST and WEB_HOST docroots only; Apache could not
# serve any other docroot of the account after b4.
warn_unopened_docroots() {
    local root tree others=""
    while IFS= read -r root; do
        for tree in "${PREP_TREES[@]}"; do
            [[ "$root" == "$tree" || "$root" == "$tree"/* ]] && continue 2
        done
        others+=" $root"
    done < <(awk -F': *' '$1 == "documentroot" { sub(/\/+$/, "", $2); print $2 }' "$CPANEL_USERDATA_DIR/$DEPLOY_USER"/* 2> /dev/null | sort -u)
    [[ -z "$others" ]] || log "WARN: other docroots of $DEPLOY_USER stay closed to $PREP_USER, so Apache cannot serve them after b4:$others"
}

# The rollback's source: owner, group, mode and ACLs of every path b4prep
# touches, in getfacl's format for setfacl --restore; a list to read.
save_docroot_access() {
    local dir="$1"
    local -a single=("${PREP_TRAVERSE[@]}" "${PREP_DENIED[@]}")
    {
        if ((${#single[@]})); then getfacl --absolute-names -- "${single[@]}"; fi
        getfacl --absolute-names -R -P -- "${PREP_TREES[@]}"
    } > "$dir/acl-before.txt"
    find "${PREP_DOCROOTS[@]}" "${PREP_TRAVERSE[@]}" -maxdepth 0 -printf '%m %u %g %p\n' > "$dir/stat-before.txt"
}

default_acl_has() {
    getfacl -d -p -- "$1" 2> /dev/null \
        | awk -v entry="$2" '{ sub(/[ \t].*/, ""); sub(/^default:/, "") } $0 == entry { found = 1 } END { exit !found }'
}

# Named ACL entries on the touched paths that b4prep did not write. setfacl -m
# recalculates the mask, and the mask caps every named entry, so adding
# Apache's entry would widen them to what they ask for.
foreign_acl_entries() {
    local -a single=("${PREP_TRAVERSE[@]}" "${PREP_DENIED[@]}")
    {
        if ((${#single[@]})); then getfacl --absolute-names --skip-base -- "${single[@]}"; fi
        getfacl --absolute-names --skip-base -R -P -- "${PREP_TREES[@]}"
    } 2> /dev/null | awk -v own="user:$PREP_USER:" '
        /^# file: / { file = substr($0, 9); next }
        /^#/ || NF == 0 { next }
        { entry = $1; sub(/^default:/, "", entry) }
        entry ~ /^(user|group|other|mask)::/ || index(entry, own) == 1 { next }
        { print file ": " $1 }'
}

# The files in the trees Apache's user cannot read, the first few by name
# (none, once b4prep ran). Default ACL entries reach only files made in place
# (open, mkdir): a file moved in from elsewhere keeps its own mode and gets no
# entry, and Apache answers 403 for it. One find, one setpriv and bash's own
# test (so ACL entries count) for every file, the uploads included.
UNREADABLE_SHOWN=5
unreadable_tree_files() {
    find "${PREP_TREES[@]}" -type f -print0 \
        | as_user "$PREP_USER" bash -c '
            count=0
            while IFS= read -r -d "" file; do
                [[ -r "$file" ]] && continue
                count=$((count + 1))
                ((count > $1)) || printf "%s\n" "$file"
            done
            ((count <= $1)) || printf "(and %d more)\n" "$((count - $1))"' unreadable-tree-files "$UNREADABLE_SHOWN" \
        || echo "(the walk as $PREP_USER failed)"
}

# The denied entries Apache's user can still open (none, once b4prep ran).
open_denied_entries() {
    local path
    for path in "${PREP_DENIED[@]}"; do
        if user_test "$PREP_USER" -r "$path" || user_test "$PREP_USER" -x "$path"; then
            printf '%s ' "$path"
        fi
    done
}

step_b4prep() {
    local home path foreign
    require_commands setfacl getfacl setpriv find sort
    plan_docroot_access
    home="$(home_of "$DEPLOY_USER")"
    user_test "$PREP_USER" -x "$home" \
        || die "Apache's user ($PREP_USER) cannot enter $home; cPanel FileProtect sets it to 0711 and b4prep leaves home directories alone"
    foreign="$(foreign_acl_entries | head -n 20 || true)"
    [[ -z "$foreign" ]] || die "b4prep would widen ACL entries it did not write (setfacl recalculates the mask that caps them); review and remove them first (setfacl -x), the first ones:"$'\n'"$foreign"
    show_docroot_plan

    start_run b4prep
    run save_docroot_access "$RUN_DIR"
    for path in "${PREP_DOCROOTS[@]}"; do
        run chgrp -- "$PREP_GROUP" "$path"
        run chmod 750 -- "$path"
    done
    # Read before enter: nothing outside the trees is reachable at any point.
    for path in "${PREP_TREES[@]}"; do
        run setfacl -R -P -m "u:$PREP_USER:rX,d:u:$PREP_USER:rX" -- "$path"
    done
    for path in "${PREP_DENIED[@]}"; do
        run setfacl -m "u:$PREP_USER:---" -- "$path"
    done
    for path in "${PREP_TRAVERSE[@]}"; do
        run setfacl -m "u:$PREP_USER:--x,d:u:$PREP_USER:---" -- "$path"
    done
    if ((APPLY)); then verify_b4prep; fi
}

verify_b4prep() {
    local home path open now unreadable
    plan_docroot_access
    home="$(home_of "$DEPLOY_USER")"
    log "verify b4prep (what Apache's user $PREP_USER can read)"
    check "$PREP_USER can enter $home" user_test "$PREP_USER" -x "$home"
    for path in "${PREP_TRAVERSE[@]}"; do
        check "$PREP_USER can enter $path" user_test "$PREP_USER" -x "$path"
        check "$PREP_USER cannot list $path" not_user_test "$PREP_USER" -r "$path"
        check "new entries of $path are closed to $PREP_USER (default ACL)" default_acl_has "$path" "user:$PREP_USER:---"
    done
    for path in "${PREP_TREES[@]}"; do
        check "$PREP_USER can list $path" user_test "$PREP_USER" -r "$path" -a -x "$path"
        check "new files in $path are readable by $PREP_USER (default ACL)" default_acl_has "$path" "user:$PREP_USER:r-x"
    done
    unreadable="$(unreadable_tree_files)"
    check "$PREP_USER can read every file in ${PREP_TREES[*]}" equals "$unreadable" ""
    if [[ -n "$unreadable" ]]; then
        log "  not readable by $PREP_USER (a file moved in keeps its own mode): setfacl -m u:$PREP_USER:rX <file>, or batch-b.sh b4prep --apply"
        sed 's/^/        /' <<< "$unreadable"
    fi
    for path in "${PREP_DOCROOTS[@]}"; do
        now="$(group_and_mode "$path")"
        check "$path is group $PREP_GROUP, mode 750 (cPanel FileProtect)" equals "$now" "$PREP_GROUP 750"
        if [[ "$now" != "$PREP_GROUP 750" ]]; then
            log "  $path is now: $now"
            getfacl -p -- "$path" 2>&1 | sed "s/^/        /"
        fi
    done
    for path in "$API_ENV" "$WEB_ENV" "$REPO_DIR/.git/config" "$API_DIR/storage/logs" "$API_DIR/vendor" "$API_DIR/bootstrap/cache"; do
        [[ -e "$path" ]] || continue
        check "$PREP_USER cannot read $path" not_user_test "$PREP_USER" -r "$path"
    done
    open="$(open_denied_entries)"
    check "the other ${#PREP_DENIED[@]} entries on the way are closed to $PREP_USER" equals "$open" ""
    [[ -z "$open" ]] || log "  open to $PREP_USER: $open"
    finish_checks b4prep
}

# The backup taken before the first b4prep run since the last rollback: a
# re-run is allowed, and its own backup already holds b4prep's entries.
b4prep_backup_dir() {
    local dir="$FROM_DIR" since
    if [[ -z "$dir" ]]; then
        since="$(find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -name 'rollback-b4prep-*' -printf '%f\n' 2> /dev/null | sed 's/^rollback-//' | sort | tail -n 1 || true)"
        dir="$(find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -name 'b4prep-*' -printf '%f\n' 2> /dev/null | sort | awk -v since="$since" '$0 > since' | head -n 1 || true)"
        [[ -z "$dir" ]] || dir="$BACKUP_ROOT/$dir"
    fi
    [[ -n "$dir" && -s "$dir/acl-before.txt" ]] \
        || die "no b4prep backup under $BACKUP_ROOT since the last rollback: only an --apply run of b4prep makes one (or pass --from DIR)"
    printf '%s\n' "$dir"
}

# setfacl --restore goes on past a path that no longer exists (one a deploy
# removed since) and exits 1 at the end; any other error fails the rollback.
restore_acls() {
    local errors status=0
    errors="$(LC_ALL=C setfacl --restore="$1" 2>&1 > /dev/null)" || status=$?
    ((status)) || return 0
    if grep -qv 'No such file or directory' <<< "$errors"; then
        printf '%s\n' "$errors" >&2
        return 1
    fi
    log "setfacl skipped $(grep -c . <<< "$errors") path(s) removed since b4prep"
}

rollback_b4prep() {
    local from path mode group
    require_commands setfacl getfacl
    apache_module_loaded ruid2_module \
        || die "mod_ruid2 is not loaded, so Apache reads the docroots through b4prep's ACLs: roll back b4 first (batch-b.sh rollback b4 --apply)"
    from="$(b4prep_backup_dir)"
    plan_docroot_access
    start_run rollback-b4prep
    run save_docroot_access "$RUN_DIR"
    # First the ACLs go (setfacl -b keeps what the owner and the group could
    # do), also from files made since b4prep, which inherited the default
    # ACLs; then every path that existed gets its saved state back exactly.
    for path in "${PREP_TRAVERSE[@]}"; do
        run setfacl -b -- "$path"
    done
    for path in "${PREP_DENIED[@]}"; do
        # b4prep gives no closed entry a default ACL: one that has it was made
        # since in an enter-only directory, and so was everything in it.
        if default_acl_has "$path" "user:$PREP_USER:---"; then
            run setfacl -R -P -b -- "$path"
        else
            run setfacl -b -- "$path"
        fi
    done
    for path in "${PREP_TREES[@]}"; do
        run setfacl -R -P -b -- "$path"
    done
    run restore_acls "$from/acl-before.txt"
    while read -r mode _ group path; do
        contains "$path" "${PREP_DOCROOTS[@]}" || continue
        run chgrp -- "$group" "$path"
        run chmod "$mode" -- "$path"
    done < "$from/stat-before.txt"
    log "b4 refuses again until b4prep runs: batch-b.sh verify b4prep now fails on purpose"
}

# --- Reverb and Apache ---------------------------------------------------------

reverb_pid() { systemctl show -p MainPID --value qbazaar-reverb 2> /dev/null || true; }
reverb_limit() { awk '/^Max open files/ { print $4 }' "/proc/$(reverb_pid)/limits" 2> /dev/null || true; }
reverb_nice() { ps -o ni= -p "$(reverb_pid)" 2> /dev/null | tr -d ' ' || true; }
reverb_listening() { [[ -n "$(ss -ltnH '( sport = :8080 )' 2> /dev/null || true)" ]]; }

current_mpm() { httpd -V 2> /dev/null | awk -F': *' '/Server MPM/ { print $2 }' || true; }
apache_modules() { httpd -M 2> /dev/null | awk '{ print $1 }' || true; }
apache_module_loaded() { grep -x "$1" <<< "$(apache_modules)" > /dev/null; }
apache_module_absent() { ! apache_module_loaded "$1"; }
apache_user() { awk '$1 == "User" { print $2; exit }' "$HTTPD_CONF" 2> /dev/null || true; }
apache_group() { awk '$1 == "Group" { print $2; exit }' "$HTTPD_CONF" 2> /dev/null || true; }
docroot_of() {
    local root
    root="$(awk -F': *' '$1 == "documentroot" { print $2; exit }' "$CPANEL_USERDATA_DIR/$DEPLOY_USER/$1" 2> /dev/null || true)"
    printf '%s\n' "${root%/}"
}
home_of() { getent passwd "$1" | cut -d: -f6; }
as_user() {
    local user="$1"
    shift
    (cd / && setpriv --reuid="$user" --regid="$(id -g "$user")" --init-groups -- "$@")
}
# `test` as USER. Bash's own test asks the kernel, so ACL entries count; a
# test binary may only compare the mode bits (uutils coreutils does).
user_test() {
    local user="$1"
    shift
    as_user "$user" bash -c 'test "$@"' test "$@"
}
not_user_test() { ! user_test "$@"; }
# "<group> <mode>", e.g. "nobody 750", the same whichever coreutils.
group_and_mode() { find "$1" -maxdepth 0 -printf '%g %m\n'; }

global_numbers() { jq -r '.global_configuration | to_entries | map("\(.key) \(.value)") | join(", ")' "$EA4_DELTA"; }
threads_per_child() { jq -r '.global_configuration.ThreadsPerChild' "$EA4_DELTA"; }

# The event worker numbers as a block for cPanel's pre-VirtualHost include.
# httpd.conf includes that file after the ServerLimit and MaxRequestWorkers
# lines cPanel writes from WHM's Global Configuration, and Apache keeps the
# last value it reads, so these win and survive /scripts/rebuildhttpdconf and
# EasyApache updates. <IfModule> keeps them away from prefork, where 1024
# workers would be 1024 processes.
mpm_block() {
    printf '%s\n' "$MPM_BEGIN" '<IfModule mpm_event_module>'
    jq -r '.global_configuration | to_entries[] | "    \(.key) \(.value)"' "$EA4_DELTA"
    printf '%s\n' '</IfModule>' "$MPM_END"
}

mpm_block_present() { grep -qxF "$MPM_BEGIN" "$MPM_INCLUDE" 2> /dev/null; }
httpd_includes_mpm_file() { grep -qF "Include \"$MPM_INCLUDE\"" "$HTTPD_CONF" 2> /dev/null; }
sets_mpm_numbers() { grep -Eqi "^[[:space:]]*($MPM_DIRECTIVES)[[:space:]]" "$1" 2> /dev/null; }

append_mpm_block() {
    [[ -e "$MPM_INCLUDE" ]] || install -D -m 644 -o root -g root /dev/null "$MPM_INCLUDE"
    [[ ! -s "$MPM_INCLUDE" || -z "$(tail -c 1 "$MPM_INCLUDE")" ]] || printf '\n' >> "$MPM_INCLUDE"
    mpm_block >> "$MPM_INCLUDE"
}

# The include must be the last word on the numbers: refuse when it already
# holds numbers of its own, or when a file Apache reads after it sets them.
refuse_mpm_overrides() {
    local file
    if ! mpm_block_present && sets_mpm_numbers "$MPM_INCLUDE"; then
        die "$MPM_INCLUDE already sets worker numbers: put $(global_numbers) there by hand (WHM > Include Editor)"
    fi
    for file in pre_virtualhost_2.conf post_virtualhost_global.conf post_virtualhost_2.conf; do
        if sets_mpm_numbers "$APACHE_INCLUDES_DIR/$file"; then
            die "$APACHE_INCLUDES_DIR/$file is read after $MPM_INCLUDE and sets worker numbers, which would win"
        fi
    done
}

apache_server_root() {
    local root
    root="$(awk '$1 == "ServerRoot" { gsub(/"/, "", $2); print $2; exit }' "$HTTPD_CONF" 2> /dev/null || true)"
    printf '%s\n' "${root:-/etc/apache2}"
}

# Every value of a directive in the order Apache reads it: httpd.conf and the
# files its Include lines pull in. <IfModule> is not evaluated; of the worker
# numbers only the block above sits in one.
apache_directive_values() {
    local name="${1,,}" file="${2:-$HTTPD_CONF}" depth="${3:-0}" line pattern included
    local -a words
    ((depth < 8)) || return 0
    while IFS= read -r line || [[ -n "$line" ]]; do
        read -r -a words <<< "$line"
        ((${#words[@]} >= 2)) || continue
        case "${words[0],,}" in
            include | includeoptional)
                pattern="${words[1]//\"/}"
                [[ "$pattern" == /* ]] || pattern="$(apache_server_root)/$pattern"
                while IFS= read -r included; do
                    if [[ -f "$included" ]]; then
                        apache_directive_values "$1" "$included" $((depth + 1))
                    fi
                done < <(compgen -G "$pattern" || true)
                ;;
            "$name") printf '%s\n' "${words[1]}" ;;
        esac
    done < "$file"
}

apache_effective() { apache_directive_values "$1" | tail -n 1; }

# An event child runs ThreadsPerChild workers plus its listener and main thread.
apache_child_threads() { ps -C httpd -o user=,nlwp= 2> /dev/null | awk '$1 != "root" && $2 > max { max = $2 } END { print max + 0 }' || true; }
apache_children_exceed() { (($(apache_child_threads) > $1)); }

# configtest prints a warning when the numbers do not fit together (Apache
# then lowers MaxRequestWorkers on its own).
mpm_numbers_fit() {
    local output
    output="$(apachectl -t 2>&1 || true)"
    ! grep -Eqi "($MPM_DIRECTIVES)" <<< "$output"
}

# mod_php, suPHP and mpm-itk need prefork: with one loaded, event breaks PHP.
refuse_prefork_only_modules() {
    local modules
    modules="$(apache_modules | grep -E '^(php[0-9]*_module|suphp_module|mpm_itk_module)$' | paste -sd' ' - || true)"
    [[ -z "$modules" ]] || die "Apache loads $modules, which need prefork: move those sites to PHP-FPM before b4"
}

# With mod_ruid2 Apache reads each site's files as the account; without it,
# as its own user (nobody). Every docroot must stay enterable and readable.
refuse_unreadable_docroots() {
    local user host root dir sample checked=0
    user="$(apache_user)"
    [[ -n "$user" ]] || die "no User line in $HTTPD_CONF"
    for host in "$API_HOST" "$WEB_HOST"; do
        [[ -n "$host" ]] || continue
        root="$(docroot_of "$host")"
        if [[ -z "$root" ]]; then
            log "WARN: no documentroot for $host in $CPANEL_USERDATA_DIR/$DEPLOY_USER/"
            continue
        fi
        checked=$((checked + 1))
        user_test "$user" -x "$root" \
            || die "Apache's user ($user) cannot enter $root; today only mod_ruid2 hides that. Run batch-b.sh b4prep --apply first"
        for dir in "$root" "$root/build" "$root/storage"; do
            [[ -d "$dir" ]] || continue
            sample="$(find -L "$dir" -maxdepth 3 -type f ! -name '.*' -print -quit 2> /dev/null || true)"
            [[ -n "$sample" ]] || continue
            user_test "$user" -r "$sample" \
                || die "Apache's user ($user) cannot read $sample; today only mod_ruid2 hides that. Run batch-b.sh b4prep --apply first"
            log "$user can read $sample"
        done
    done
    ((checked)) || die "found no docroot to check for API_HOST/WEB_HOST in $CPANEL_USERDATA_DIR/$DEPLOY_USER/; b4 does not swap the MPM unchecked"
}

# b4prep closes these to Apache's user; anything that opens one stops b4.
refuse_readable_secrets() {
    local user path
    user="$(apache_user)"
    for path in "$API_ENV" "$WEB_ENV" "$REPO_DIR/.git/config"; do
        [[ -e "$path" ]] || continue
        if user_test "$user" -r "$path"; then
            die "Apache's user ($user) can read $path; batch-b.sh b4prep --apply closes it. Run batch-b.sh verify b4prep"
        fi
    done
}

build_event_profile() {
    local current="$1" target="$2"
    jq -e '.pkgs | type == "array"' "$current" > /dev/null || die "$current has no pkgs list"
    jq --slurpfile delta "$EA4_DELTA" '
        .pkgs = ((.pkgs - $delta[0].remove) + $delta[0].add | unique)
        | .name = $delta[0].profile_name
        | .desc = "QBazaar OPS-18.14: the current profile with the event MPM"
    ' "$current" > "$target"
}

show_profile_change() {
    log "EasyApache 4 packages, current profile -> event profile:"
    diff <(jq -r '.pkgs[]' "$1" | sort) <(jq -r '.pkgs[]' "$2" | sort) || true
}

# A full stop and start: a graceful restart keeps the old ServerLimit.
restart_apache() { run /scripts/restartsrv_httpd --restart --hard; }

step_b4() {
    local swap_mpm=1 add_block=1 accounts
    require_commands httpd apachectl jq ss setpriv ps
    [[ -f "$EA4_DELTA" ]] || die "missing $EA4_DELTA"
    refuse_mpm_overrides
    if mpm_block_present; then
        add_block=0
        log "$MPM_INCLUDE already holds the worker block"
    fi
    if [[ "$(current_mpm)" == event ]]; then
        swap_mpm=0
        log "Apache already runs the event MPM: b4 installs the Reverb unit and the worker block only"
    else
        [[ -x "$EA_CURRENT_TO_PROFILE" && -x "$EA_INSTALL_PROFILE" ]] \
            || die "EasyApache 4 tools not found ($EA_CURRENT_TO_PROFILE, $EA_INSTALL_PROFILE)"
        refuse_prefork_only_modules
        refuse_unreadable_docroots
        refuse_readable_secrets
        accounts="$(find /var/cpanel/users -mindepth 1 -maxdepth 1 -printf '%f ' 2> /dev/null || true)"
        log "cPanel accounts on this box (none may rely on mod_ruid2 or mod_php): ${accounts:-none}"
    fi
    show_changes "$REVERB_UNIT" "$DEPLOY_DIR/systemd/qbazaar-reverb.service"
    if ((add_block)); then
        log "block for $MPM_INCLUDE (WHM > Include Editor > Pre VirtualHost Include):"
        mpm_block
    fi

    start_run b4
    backup_file "$REVERB_UNIT"
    backup_file "$HTTPD_CONF"
    backup_file "$MPM_INCLUDE"

    run install -m 644 -o root -g root "$DEPLOY_DIR/systemd/qbazaar-reverb.service" "$REVERB_UNIT"
    run systemctl daemon-reload
    run systemctl restart qbazaar-reverb
    run wait_for 30 reverb_listening

    # The block goes in first, so the event MPM starts with its numbers.
    # httpd.conf only includes the file if it existed at the last rebuild.
    if ((add_block)); then
        run append_mpm_block
        if ! httpd_includes_mpm_file; then
            run /scripts/rebuildhttpdconf
        fi
    fi
    if ((swap_mpm)); then
        # The exported profile is also the rollback target.
        run "$EA_CURRENT_TO_PROFILE" "--output=$RUN_DIR/ea4-before.json"
        run build_event_profile "$RUN_DIR/ea4-before.json" "$RUN_DIR/ea4-event.json"
        run show_profile_change "$RUN_DIR/ea4-before.json" "$RUN_DIR/ea4-event.json"
        run "$EA_INSTALL_PROFILE" --install "$RUN_DIR/ea4-event.json"
    fi
    if ((swap_mpm || add_block)); then
        run apachectl configtest
        restart_apache
        run wait_for 60 ready
    fi
    if ((APPLY)); then verify_b4; fi
}

verify_b4() {
    local name value threads
    threads="$(threads_per_child)"
    log "verify b4 (Reverb and Apache)"
    check "qbazaar-reverb is active" systemctl is-active --quiet qbazaar-reverb
    check "Reverb listens on 127.0.0.1:8080" reverb_listening
    check "Reverb open files limit is 65535" equals "$(reverb_limit)" 65535
    check "Reverb runs at nice -2" equals "$(reverb_nice)" -2
    check "Apache runs the event MPM" equals "$(current_mpm)" event
    check "mod_ruid2 is not loaded" apache_module_absent ruid2_module
    check "mod_cgi is not loaded" apache_module_absent cgi_module
    check "mod_cgid is loaded" apache_module_loaded cgid_module
    check "apachectl configtest passes" apachectl configtest
    check "$MPM_INCLUDE holds the worker block" mpm_block_present
    check "httpd.conf includes $MPM_INCLUDE" httpd_includes_mpm_file
    while read -r name value; do
        check "the last $name Apache reads is $value" equals "$(apache_effective "$name")" "$value"
    done < <(jq -r '.global_configuration | to_entries[] | "\(.key) \(.value)"' "$EA4_DELTA")
    check "configtest has no warning about the worker numbers" mpm_numbers_fit
    check "Apache children run $threads worker threads each" apache_children_exceed "$threads"
    check "readiness ok" ready
    show_readiness
    finish_checks b4
}

rollback_b4() {
    local from
    from="$(step_backup_dir b4)"
    start_run rollback-b4
    backup_file "$REVERB_UNIT"
    backup_file "$MPM_INCLUDE"
    restore_file "$REVERB_UNIT" "$from"
    run systemctl daemon-reload
    run systemctl restart qbazaar-reverb
    # The worker block only applies under event, so its order against the
    # profile does not matter; it goes first all the same.
    restore_file "$MPM_INCLUDE" "$from"
    run /scripts/rebuildhttpdconf
    if [[ -f "$from/ea4-before.json" ]]; then
        run "$EA_INSTALL_PROFILE" --install "$from/ea4-before.json"
    else
        log "$from has no EasyApache profile: that run did not change the MPM"
    fi
    run apachectl configtest
    restart_apache
    run wait_for 60 ready
}

# --- the day after -------------------------------------------------------------

save_queue_db1_size() { queue_db_size 1 > "$1"; }
queue_db0_holds_keys() {
    local size
    size="$(queue_db_size 0)"
    [[ "$size" =~ ^[0-9]+$ ]] && ((size > 0))
}

step_b5() {
    require_commands redis-cli runuser
    require_secret redis_password
    [[ "$(config_value database.redis.cache.port)" == "$CACHE_PORT" ]] \
        || die "Laravel's cache is not on $CACHE_PORT yet, so db 1 of the queue Redis is still the live cache: b3 first"
    [[ "$(config_value database.redis.default.database)" == 0 ]] \
        || die "the default Redis connection does not use db 0: emptying db 1 could hit live data"
    [[ -x "$OPS_LIB_DIR/meili-restore-test.sh" ]] || die "missing $OPS_LIB_DIR/meili-restore-test.sh (batch A step A6, install-ops.sh)"
    [[ -s "$MEILI_SNAPSHOT" ]] || die "no snapshot at $MEILI_SNAPSHOT yet: b2 schedules one a day, so run b5 once it exists"

    start_run b5
    run save_queue_db1_size "$RUN_DIR/queue-db1-keys-before.txt"
    run redis_queue -n 1 flushdb
    run "$OPS_LIB_DIR/meili-restore-test.sh" "$MEILI_SNAPSHOT"
    if ((APPLY)); then verify_b5; fi
}

verify_b5() {
    log "verify b5 (old cache emptied, snapshot restorable)"
    check "db 1 of the queue Redis is empty" equals "$(queue_db_size 1)" 0
    check "db 0 of the queue Redis still holds the queues" queue_db0_holds_keys
    check "a Meilisearch snapshot exists" test -s "$MEILI_SNAPSHOT"
    check "readiness ok" ready
    show_readiness
    finish_checks b5
}

rollback_b5() {
    log "b5 has nothing to undo: it emptied a cache database nothing reads any more and ran a read-only restore test"
}

# --- read-only overview --------------------------------------------------------

preflight() {
    local unit
    log "preflight (read-only)"
    df -h / | tail -n 1
    free -m | awk 'NR == 2 { print "  memory available (MB): " $7 }'
    for unit in httpd "$FPM_SERVICE" mariadb redis redis-cache qbazaar-horizon qbazaar-scheduler qbazaar-reverb meilisearch qbazaar-web; do
        printf '  %-22s %s\n' "$unit" "$(systemctl is-active "$unit" 2> /dev/null || true)"
    done
    show_readiness
    printf '  MariaDB bind-address read at the next start: %s; 3306 listens on: %s\n' \
        "$(effective_mysqld bind-address)" "$(mariadb_listeners | paste -sd' ' - || true)"
    printf '  Meilisearch limit keys in %s: %s of 3\n' "$MEILI_CONFIG" \
        "$(grep -Ec '^[[:space:]]*(max_indexing_memory|max_indexing_threads|schedule_snapshot)[[:space:]]*=' "$MEILI_CONFIG" 2> /dev/null || true)"
    printf '  Redis cache keys in the API .env: %s\n' \
        "$(grep -Eo '^REDIS_CACHE_(HOST|PORT|PASSWORD)=' "$API_ENV" 2> /dev/null | paste -sd' ' - || true)"
    printf '  Apache MPM: %s; Reverb open files %s, nice %s\n' "$(current_mpm)" "$(reverb_limit)" "$(reverb_nice)"
    printf '  Apache user %s can enter the API docroot (b4prep): %s; worker block in %s: %s\n' "$(apache_user)" \
        "$(yes_no user_test "$(apache_user)" -x "$(docroot_of "$API_HOST")")" "$MPM_INCLUDE" "$(yes_no mpm_block_present)"
}

yes_no() { if "$@" > /dev/null 2>&1; then echo yes; else echo no; fi; }

main() {
    local action="" step=""
    while (($#)); do
        case "$1" in
            --apply) APPLY=1 ;;
            --skip-reverb) SKIP_REVERB=1 ;;
            --from)
                FROM_DIR="${2:-}"
                [[ -n "$FROM_DIR" ]] || die "--from needs a directory"
                shift
                ;;
            -h | --help)
                usage
                return 0
                ;;
            -*) die "unknown option: $1" ;;
            *)
                if [[ -z "$action" ]]; then
                    action="$1"
                elif [[ -z "$step" ]]; then
                    step="$1"
                else
                    die "unexpected argument: $1"
                fi
                ;;
        esac
        shift
    done

    case "$action" in
        b[1-5] | b4prep)
            [[ -z "$step" ]] || die "unexpected argument: $step"
            step="$action"
            action=step
            ;;
        verify | rollback) [[ "$step" =~ ^(b[1-5]|b4prep)$ ]] || die "$action needs a step: b1, b2, b3, b4prep, b4 or b5" ;;
        preflight) [[ -z "$step" ]] || die "unexpected argument: $step" ;;
        "")
            usage
            return 1
            ;;
        *) die "unknown command: $action (see --help)" ;;
    esac
    if [[ "$action" == verify || "$action" == preflight ]] && ((APPLY)); then
        die "$action is read-only; it takes no --apply"
    fi

    require_root
    require_commands awk grep sed systemctl curl jq
    load_deploy_settings
    take_lock batch-b
    CURRENT_STEP="$step"

    case "$action" in
        preflight) preflight ;;
        step) "step_$step" ;;
        verify) "verify_$step" ;;
        rollback) "rollback_$step" ;;
    esac
}

# deploy/tests/batch-b-b4prep.sh sources the script to test single functions.
if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    main "$@"
fi
