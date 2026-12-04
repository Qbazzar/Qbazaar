#!/usr/bin/env bash
# Ops CI (ops-ci.yml): the API and web deploys share one clone, and each must
# move only its own tree (deploy/README.md "One clone, two trees"). Builds a
# throwaway origin and server clone, then runs the deploy workflows' first
# lines and the real sync functions of deploy/scripts/common.sh against them.
# Needs git, flock and yq (all on the GitHub runner).

set -euo pipefail
shopt -s inherit_errexit

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

export GIT_AUTHOR_NAME=ci GIT_AUTHOR_EMAIL=ci@example.invalid
export GIT_COMMITTER_NAME=ci GIT_COMMITTER_EMAIL=ci@example.invalid
export REPO_DIR="$WORK/home/qbazaar"
export DEPLOY_ENV_FILE="$WORK/no-settings.env"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

pass() { echo "ok    $*"; }

content() { cat "$REPO_DIR/$1" 2> /dev/null || echo "<missing>"; }

expect_file() {
    [[ "$(content "$1")" == "$2" ]] || fail "$1 is '$(content "$1")', expected '$2'"
}

expect_absent() { [[ ! -e "$REPO_DIR/$1" ]] || fail "$1 should be gone"; }

expect_head() { [[ "$(git -C "$REPO_DIR" rev-parse HEAD)" == "$1" ]] || fail "HEAD should be $1"; }

# Paths of the clone that differ from HEAD or the index, limited to a pathspec.
changed() { git -C "$REPO_DIR" status --porcelain -- "$@"; }

# Commits path=content pairs to production (content `-` deletes the path),
# pushes, and prints the new commit.
release() {
    local pair path value
    for pair in "$@"; do
        path="${pair%%=*}"
        value="${pair#*=}"
        if [[ "$value" == - ]]; then
            git -C "$WORK/dev" rm -q "$path"
        else
            mkdir -p "$(dirname "$WORK/dev/$path")"
            printf '%s\n' "$value" > "$WORK/dev/$path"
            git -C "$WORK/dev" add "$path"
        fi
    done
    git -C "$WORK/dev" commit -qm release
    git -C "$WORK/dev" push -q origin production
    git -C "$WORK/dev" rev-parse HEAD
}

# The deploy workflow's SSH script without its last line (the deploy script,
# which builds), run as the deploy user would, ending with the commit it chose.
workflow_bootstrap() {
    local workflow="$ROOT/.github/workflows/deploy-$1.yml" script
    script="$(yq -r '.jobs.deploy.steps[] | select(.with.script != null) | .with.script' "$workflow")"
    grep -q "^DEPLOY_SHA=\"\$DEPLOY_SHA\" bash deploy/scripts/deploy-$1.sh\$" <<< "$script" \
        || fail "$workflow does not end by running deploy-$1.sh with DEPLOY_SHA"
    script="$(grep -v "bash deploy/scripts/deploy-$1.sh" <<< "$script")"
    HOME="$WORK/home" bash -c "$script"$'\n''echo "$DEPLOY_SHA"'
}

command -v yq > /dev/null || fail "yq is missing"
command -v flock > /dev/null || fail "flock is missing"

git init -q --bare "$WORK/origin.git"
git init -q -b production "$WORK/dev"
git -C "$WORK/dev" remote add origin "$WORK/origin.git"
A="$(release '.gitignore=.env*' qbazaar-api/app.php=a1 qbazaar-api/old.php=a1 \
    qbazaar-web/page.tsx=w1 qbazaar-web/old.tsx=w1 deploy/tool.sh=d1)"
mkdir -p "$WORK/home"
git clone -q -b production "$WORK/origin.git" "$REPO_DIR"
printf 'APP_KEY=kept\n' > "$REPO_DIR/qbazaar-api/.env"
printf 'NEXT_PUBLIC_X=kept\n' > "$REPO_DIR/qbazaar-web/.env.production"

# shellcheck source=deploy/scripts/common.sh
source "$ROOT/deploy/scripts/common.sh"

# --- the workflows bring deploy/ only --------------------------------------------
B="$(release qbazaar-api/app.php=a2 qbazaar-api/old.php=- qbazaar-api/new.php=a2 \
    qbazaar-web/page.tsx=w2 qbazaar-web/old.tsx=- qbazaar-web/new.tsx=w2 deploy/tool.sh=d2)"
for side in web api; do
    chosen="$(workflow_bootstrap "$side" | tail -n 1)"
    [[ "$chosen" == "$B" ]] || fail "deploy-$side.yml chose '$chosen', expected the tip of production"
done
expect_file deploy/tool.sh d2
expect_file qbazaar-api/app.php a1
expect_file qbazaar-web/page.tsx w1
expect_head "$A"
[[ -z "$(changed . ':(exclude)deploy')" ]] || fail "a workflow changed a path outside deploy/"
pass "the deploy workflows move deploy/ and nothing else"

# --- a web deploy moves qbazaar-web/ only ----------------------------------------
sha="$(release_sha)"
[[ "$sha" == "$B" ]] || fail "release_sha gave $sha, expected $B"
sync_web_tree "$sha"
expect_file qbazaar-web/page.tsx w2
expect_absent qbazaar-web/old.tsx
expect_file qbazaar-web/new.tsx w2
expect_file qbazaar-api/app.php a1
expect_file qbazaar-api/old.php a1
expect_absent qbazaar-api/new.php
expect_head "$A"
[[ -z "$(changed . ':(exclude)qbazaar-web' ':(exclude)deploy')" ]] || fail "a web deploy changed a path outside qbazaar-web/"
pass "a web deploy changes qbazaar-web/ only, deleted files included"

# --- an API deploy moves HEAD and everything but qbazaar-web/ ---------------------
C="$(release qbazaar-api/app.php=a3 qbazaar-web/page.tsx=w3)"
git_locked fetch -q origin --prune
printf 'hand edit\n' > "$REPO_DIR/qbazaar-api/app.php"
printf 'hand edit\n' > "$REPO_DIR/qbazaar-web/new.tsx"
sha="$(DEPLOY_SHA="$C" release_sha)"
# Counts the lock acquisitions: reset --soft and restore must share one, so a
# web deploy cannot slip in between them.
flock_calls=0
flock() {
    flock_calls=$((flock_calls + 1))
    command flock "$@"
}
sync_api_tree "$sha"
unset -f flock
((flock_calls == 1)) || fail "an API deploy took the deploy lock $flock_calls times, expected once for both git steps"
expect_file qbazaar-api/app.php a3
expect_absent qbazaar-api/old.php
expect_file qbazaar-api/new.php a2
expect_file deploy/tool.sh d2
expect_file qbazaar-web/page.tsx w2
expect_file qbazaar-web/new.tsx 'hand edit'
expect_head "$C"
[[ -z "$(changed . ':(exclude)qbazaar-web')" ]] || fail "after an API deploy, paths outside qbazaar-web/ should match HEAD"
[[ -n "$(changed qbazaar-web)" ]] || fail "git status should show the web tree behind HEAD"
pass "an API deploy changes HEAD and everything but qbazaar-web/ in one hold of the lock, hand edits in its tree included"

sync_web_tree "$C"
expect_file qbazaar-web/page.tsx w3
expect_file qbazaar-web/new.tsx w2
[[ -z "$(changed .)" ]] || fail "with both sides on one release the clone should be clean"
expect_file qbazaar-api/.env APP_KEY=kept
expect_file qbazaar-web/.env.production NEXT_PUBLIC_X=kept
pass "both sides on one release leave a clean clone; the env files stay"

# --- what is deployed --------------------------------------------------------------
mark_deployed api "$B"
mark_deployed api "$C"
mark_deployed web "$C"
git_locked fetch -q origin --prune
[[ "$(git -C "$REPO_DIR" rev-parse refs/deployed/api)" == "$C" ]] || fail "refs/deployed/api should be $C"
[[ "$(git -C "$REPO_DIR" rev-parse refs/deployed/web)" == "$C" ]] || fail "refs/deployed/web should be $C"
[[ "$(git -C "$REPO_DIR" reflog show --format=%H refs/deployed/api | paste -sd' ' -)" == "$C $B" ]] \
    || fail "the reflog of refs/deployed/api should list $C then $B"
pass "refs/deployed/<side> and their reflogs survive a fetch --prune"

# --- DEPLOY_SHA is checked ---------------------------------------------------------
if DEPLOY_SHA=production release_sha > /dev/null 2>&1; then fail "DEPLOY_SHA=production was accepted"; fi
if DEPLOY_SHA=0123456789012345678901234567890123456789 release_sha > /dev/null 2>&1; then
    fail "an unknown DEPLOY_SHA was accepted"
fi
pass "release_sha refuses a branch name or an unknown commit"

# --- one git user at a time --------------------------------------------------------
# Another deploy holds the lock until the file it created is removed.
flock "$DEPLOY_LOCK" bash -c 'touch "$1"; while [[ -e "$1" ]]; do sleep 0.1; done' _ "$WORK/locked" &
holder=$!
for _ in $(seq 100); do
    [[ -e "$WORK/locked" ]] && break
    sleep 0.1
done
[[ -e "$WORK/locked" ]] || fail "the lock holder did not start"
status=0
DEPLOY_LOCK_WAIT=1 git_locked status > /dev/null 2> "$WORK/lock.err" || status=$?
rm -f "$WORK/locked"
wait "$holder"
((status == LOCK_TIMEOUT_STATUS)) || fail "git ran while another deploy held the lock (exit $status)"
grep -q 'Another deploy held' "$WORK/lock.err" || fail "no message on a lock timeout"
git_locked status > /dev/null || fail "git should run once the lock is free"
pass "git waits for the deploy lock and gives up with a message"

echo "tree split: all checks passed"
