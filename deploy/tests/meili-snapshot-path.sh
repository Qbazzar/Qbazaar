#!/usr/bin/env bash
# Ops CI (ops-ci.yml): meili_snapshot_path (ops-common.sh) names the file
# Meilisearch writes, which follows the last part of db_path in its config.
# Runs against throwaway config files; needs nothing but bash and sed.

set -euo pipefail
shopt -s inherit_errexit

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

export OPS_ENV_FILE="$WORK/no-settings.env"
# shellcheck source=deploy/scripts/ops-common.sh
source "$ROOT/deploy/scripts/ops-common.sh"

# expect NAME EXPECTED_PATH CONFIG_BODY
expect() {
    local name="$1" want="$2" config="$WORK/meilisearch.toml" got
    printf '%s\n' "$3" > "$config"
    got="$(meili_snapshot_path "$config")"
    if [[ "$got" != "$want" ]]; then
        echo "FAIL: $name: got '$got', want '$want'" >&2
        exit 1
    fi
    echo "ok    $name"
}

expect "our layout" /var/lib/meilisearch/snapshots/meilisearch.snapshot \
    'db_path = "/var/lib/meilisearch"
snapshot_dir = "/var/lib/meilisearch/snapshots"
schedule_snapshot = 86400'

expect "db_path missing gives data.ms" /var/lib/meilisearch/snapshots/data.ms.snapshot \
    'snapshot_dir = "/var/lib/meilisearch/snapshots"'

expect "commented keys are ignored" /var/lib/meilisearch/snapshots/meilisearch.snapshot \
    '# db_path = "/elsewhere/other"
#snapshot_dir = "/nowhere"
db_path = "/var/lib/meilisearch"
snapshot_dir = "/var/lib/meilisearch/snapshots"'

expect "snapshot_dir override is honoured" /srv/snaps/search.snapshot \
    'db_path = "/srv/search/"
snapshot_dir = "/srv/snaps"'

expect "last assignment wins" /b/y.snapshot \
    'db_path = "/a/x"
snapshot_dir = "/a"
db_path = "/a/y"
snapshot_dir = "/b"'

got="$(meili_snapshot_path "$WORK/missing.toml")"
[[ "$got" == /var/lib/meilisearch/snapshots/data.ms.snapshot ]] || { echo "FAIL: no config file: '$got'" >&2; exit 1; }
echo "ok    no config file"
