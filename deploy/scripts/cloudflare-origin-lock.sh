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

# One CIDR per line from one API answer; refuses anything that is not a sane
# range, so a bad answer can never lock Cloudflare out.
valid_v4() {
    local cidr="$1" a b c d p
    [[ "$cidr" =~ ^([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})/([0-9]{1,2})$ ]] || return 1
    a="${BASH_REMATCH[1]}" b="${BASH_REMATCH[2]}" c="${BASH_REMATCH[3]}" d="${BASH_REMATCH[4]}" p="${BASH_REMATCH[5]}"
    (( 10#$a <= 255 && 10#$b <= 255 && 10#$c <= 255 && 10#$d <= 255 && 10#$p >= 8 && 10#$p <= 32 ))
}

valid_v6() {
    local cidr="$1" p
    [[ "$cidr" =~ ^([0-9a-fA-F]{0,4}:){2,7}[0-9a-fA-F]{0,4}/([0-9]{1,3})$ ]] || return 1
    p="${BASH_REMATCH[2]}"
    (( 10#$p >= 16 && 10#$p <= 128 ))
}

# parse_family <body> <json key> <validator> <minimum count>
parse_family() {
    local body="$1" key="$2" check="$3" min="$4" cidr list=()
    while read -r cidr; do
        "$check" "$cidr" || die "Cloudflare answer holds an invalid range in $key"
        list+=("$cidr")
    done < <(printf '%s' "$body" | grep -oE "\"$key\":\[[^]]*\]" | grep -oE '[0-9a-fA-F.:]+/[0-9]+' || true)
    [[ ${#list[@]} -ge $min ]] || die "Cloudflare answer has ${#list[@]} $key ranges, expected at least $min"
    printf '%s\n' "${list[@]}"
}

emit_requires() {
    local cidr
    while read -r cidr; do
        printf "        Require expr \"%%{CONN_REMOTE_ADDR} -ipmatch '%s'\"\n" "$cidr"
    done
}

# Every non-loopback address of this box (the health probe and the Next.js
# server-side calls reach the vhosts through them).
emit_local_addresses() {
    local addr
    for addr in $(hostname -I); do
        [[ "$addr" =~ ^[0-9a-fA-F.:]+$ ]] || continue
        printf "        Require expr \"%%{CONN_REMOTE_ADDR} == '%s'\"\n" "$addr"
    done
}

# The vhosts listen on the public address, so tests must go there, not to loopback.
server_ipv4() { hostname -I | tr ' ' '\n' | grep -m1 -E '^[0-9.]+$' || die "no server IPv4"; }

render() {
    local body v4 v6 local_addrs
    body="$(curl -fsS -m 20 --retry 2 "$IPS_URL")" || die "cannot fetch Cloudflare ranges"
    grep -q '"success":true' <<< "$body" || die "Cloudflare answer is not a success"
    v4="$(parse_family "$body" ipv4_cidrs valid_v4 13 | emit_requires)" || exit 1
    v6="$(parse_family "$body" ipv6_cidrs valid_v6 6 | emit_requires)" || exit 1
    local_addrs="$(emit_local_addresses)"
    [[ -n "$local_addrs" ]] || die "no local address found"
    awk -v v4="$v4" -v v6="$v6" -v addrs="$local_addrs" '
        /# @CF_IPV4@/ { print v4; next }
        /# @CF_IPV6@/ { print v6; next }
        /# @LOCAL_ADDRS@/ { print addrs; next }
        { print }' "$TEMPLATE"
}

# Refuses a list that loses more than 3 ranges against what is installed:
# Cloudflare adds ranges rarely and removes almost never.
check_not_shrinking() {
    local old="$1" new_file="$2" lost
    [[ -f "$old" ]] || return 0
    lost="$(comm -23 <(cidrs_of "$old") <(cidrs_of "$new_file") | grep -c . || true)"
    [[ "$lost" -le 3 ]] || die "new list drops $lost ranges against the installed one; refusing"
}

cidrs_of() { grep -oE "ipmatch '[^']+'" "$1" | grep -vE "'(127\.0\.0\.0/8|::1/128)'" | sort -u; }

targets() {
    local tier host
    for host in "$API_HOST" "$WEB_HOST"; do
        for tier in std ssl; do
            echo "$USERDATA/$tier/2_4/qbazaar/$host"
        done
    done
}

# Only a refused (403) or unreachable (000) answer counts as broken; any other
# status says Apache is serving, so an app problem never undoes a good list.
smoke_once() {
    local code host path host_path ip
    ip="$(server_ipv4)"
    for host_path in "$WEB_HOST/" "$API_HOST/api/v1/health"; do
        host="${host_path%%/*}"
        path="/${host_path#*/}"
        code="$(curl -sk -o /dev/null -m 15 -w '%{http_code}' --resolve "$host:443:$ip" "https://$host$path" 2> /dev/null || true)"
        [[ "$code" != 000 && "$code" != 403 ]] || { log "smoke $host$path -> $code"; return 1; }
    done
}

smoke() {
    local try
    for try in 1 2 3; do
        sleep 3
        smoke_once && return 0
    done
    return 1
}

# The rendered lock file; global so the EXIT trap can still remove it.
new=
main() {
    local dir changed=() dirs=()
    new="$(mktemp)"
    trap 'rm -f "$new"' EXIT
    render > "$new" || exit 1
    while read -r dir; do
        [[ -d "$dir" ]] || die "vhost include dir missing: $dir"
        [[ ${#dirs[@]} -gt 0 ]] || check_not_shrinking "$dir/zz-cloudflare-only.conf" "$new"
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
    if apachectl configtest > /dev/null 2>&1 && systemctl reload httpd && smoke; then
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
