#!/usr/bin/env bash
# QBazaar — keep the "origin answers only Cloudflare" lock current (OPS-18.9).
# Run as root; cron runs it daily (deploy/cron/qbazaar-ops):
#   cloudflare-origin-lock.sh [--check]
#
# Fills deploy/apache/cloudflare-only.conf with this server's own address and
# Cloudflare's published ranges and installs it as zz-cloudflare-only.conf in
# both tiers (std, ssl) of the API and web vhosts. Apache is reloaded only when
# a file changed, after configtest and a local smoke test; any failure puts the
# old files back. --check only reports whether a change is due.
# Ports 22, 2083, 2087 and the firewall are not touched; this is Apache only.
# Rollback: restore the files from $BACKUP_ROOT/<timestamp>, reload httpd.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# install-ops.sh puts the template next to the script, so cron never reads the deploy checkout.
TEMPLATE="${TEMPLATE:-$SCRIPT_DIR/cloudflare-only.conf}"
USERDATA="${USERDATA:-/etc/apache2/conf.d/userdata}"
DEPLOY_ENV="${DEPLOY_ENV:-/home/qbazaar/.qbazaar-deploy.env}"
IPS_URL="${IPS_URL:-https://api.cloudflare.com/client/v4/ips}"
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/qbazaar/cloudflare-lock}"
LOCK_FILE="${LOCK_FILE:-/run/lock/qbazaar-cloudflare-lock.lock}"
CHECK_ONLY=0
[[ "${1:-}" == "--check" ]] && CHECK_ONLY=1

log() { printf '%s %s\n' "$(date -u +%FT%TZ)" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "run as root"
[[ -r "$TEMPLATE" ]] || die "template missing: $TEMPLATE"
[[ -r "$DEPLOY_ENV" ]] || die "settings missing: $DEPLOY_ENV"
# shellcheck disable=SC1090
. "$DEPLOY_ENV"
: "${API_HOST:?}" "${WEB_HOST:?}"

# One run at a time; a second one waits for the first.
exec {LOCK_FD}> "$LOCK_FILE"
flock -w 900 "$LOCK_FD" || die "could not get $LOCK_FILE"

# Cloudflare's ranges, one CIDR per line; refuses anything that is not one.
fetch_ranges() {
    local kind="$1" body
    body="$(curl -fsS -m 20 --retry 2 "$IPS_URL")" || die "cannot fetch Cloudflare ranges"
    printf '%s' "$body" | grep -oE "\"${kind}\":\[[^]]*\]" | grep -oE '[0-9a-fA-F.:]+/[0-9]+'
}

emit_requires() {
    local cidr
    while read -r cidr; do
        printf "        Require expr \"%%{CONN_REMOTE_ADDR} -ipmatch '%s'\"\n" "$cidr"
    done
}

# The vhosts listen on the public address, so tests must go there, not to loopback.
server_ipv4() { hostname -I | tr ' ' '\n' | grep -m1 -E '^[0-9.]+$' || die "no server IPv4"; }

render() {
    local v4 v6 server_ip
    v4="$(fetch_ranges ipv4_cidrs | emit_requires)"
    v6="$(fetch_ranges ipv6_cidrs | emit_requires)"
    # A truncated answer would lock Cloudflare out: demand a sane size.
    [[ "$(grep -c . <<< "$v4")" -ge 10 && "$(grep -c . <<< "$v6")" -ge 5 ]] || die "Cloudflare list looks wrong"
    server_ip="$(server_ipv4)"
    awk -v v4="$v4" -v v6="$v6" -v ip="$server_ip" '
        /# @CF_IPV4@/ { print v4; next }
        /# @CF_IPV6@/ { print v6; next }
        { gsub(/__SERVER_IPV4__/, ip); print }' "$TEMPLATE"
}

targets() {
    local tier host
    for host in "$API_HOST" "$WEB_HOST"; do
        for tier in std ssl; do
            echo "$USERDATA/$tier/2_4/qbazaar/$host"
        done
    done
}

smoke() {
    local code host path host_path
    for host_path in "$WEB_HOST/" "$API_HOST/api/v1/health"; do
        host="${host_path%%/*}"
        path="/${host_path#*/}"
        code="$(curl -sk -o /dev/null -m 15 -w '%{http_code}' --resolve "$host:443:$(server_ipv4)" "https://$host$path" 2> /dev/null || true)"
        [[ "$code" == 200 ]] || { log "smoke $host$path -> $code"; return 1; }
    done
}

# The rendered lock file; global so the EXIT trap can still remove it.
new=
main() {
    local dir changed=() dirs=()
    new="$(mktemp)"
    trap 'rm -f "$new"' EXIT
    render > "$new"
    while read -r dir; do
        [[ -d "$dir" ]] || die "vhost include dir missing: $dir"
        cmp -s "$new" "$dir/zz-cloudflare-only.conf" || changed+=("$dir")
        dirs+=("$dir")
    done < <(targets)
    [[ ${#changed[@]} -gt 0 ]] || { log "lock is current (${#dirs[@]} files)"; exit 0; }
    log "${#changed[@]} of ${#dirs[@]} lock files need an update"
    [[ $CHECK_ONLY -eq 0 ]] || exit 0
    apply "${changed[@]}"
}

# Backs up, installs, tests, reloads, smoke-tests; undoes everything on failure.
apply() {
    local dir stamp backup
    stamp="$(date -u +%Y%m%dT%H%M%SZ)"
    backup="$BACKUP_ROOT/$stamp"
    install -d -m 700 "$backup"
    for dir in "$@"; do
        if [[ -f "$dir/zz-cloudflare-only.conf" ]]; then
            cp -p "$dir/zz-cloudflare-only.conf" "$backup/$(echo "$dir" | tr / _)"
        else
            : > "$backup/$(echo "$dir" | tr / _).absent"
        fi
        install -m 644 -o root -g root "$new" "$dir/zz-cloudflare-only.conf"
    done
    if apachectl configtest > /dev/null 2>&1 && systemctl reload httpd && sleep 2 && smoke; then
        log "lock updated in $# files; backup $backup"
        return 0
    fi
    log "ERROR: new lock failed, putting the old files back" >&2
    undo "$backup" "$@"
    exit 1
}

undo() {
    local backup="$1" dir saved; shift
    for dir in "$@"; do
        saved="$backup/$(echo "$dir" | tr / _)"
        if [[ -f "$saved" ]]; then cp -p "$saved" "$dir/zz-cloudflare-only.conf"; else rm -f "$dir/zz-cloudflare-only.conf"; fi
    done
    apachectl configtest > /dev/null 2>&1 && systemctl reload httpd || log "ERROR: reload after undo failed" >&2
}

main
