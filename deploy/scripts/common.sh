# shellcheck shell=bash
# Variables set here are read by the scripts that source this file.
# shellcheck disable=SC2034
# Shared setup for deploy-api.sh and deploy-web.sh (sourced, not run).
#
# Settings come from, in order of precedence:
#   1. the environment of the caller (e.g. HEALTH_HOST=... bash deploy-api.sh)
#   2. DEPLOY_ENV_FILE (default ~/.qbazaar-deploy.env), plain KEY=VALUE lines
#   3. the defaults below, which match the current production server
#
# Keys: API_HOST, WEB_HOST, REPO_DIR, PHP_BIN_DIR, DEPLOY_BRANCH, HEALTH_HOST,
# HEALTH_URL, FPM_SERVICE, DEPLOY_LOCK_WAIT. See deploy/README.md "Server
# settings file". The workflows also pass DEPLOY_SHA, the commit to deploy.

load_deploy_env() {
    local file="${DEPLOY_ENV_FILE:-$HOME/.qbazaar-deploy.env}" key value
    [[ -f "$file" ]] || return 0
    while IFS='=' read -r key value; do
        [[ "$key" =~ ^[A-Z_][A-Z0-9_]*$ ]] || continue
        [[ -n "${!key:-}" ]] && continue
        export "$key=$value"
    done < "$file"
}

load_deploy_env

API_HOST="${API_HOST:-api.qbazaar.qa}"
WEB_HOST="${WEB_HOST:-qbazaar.qa}"
REPO_DIR="${REPO_DIR:-$HOME/qbazaar}"
PHP_BIN_DIR="${PHP_BIN_DIR:-/opt/cpanel/ea-php84/root/usr/bin}"
BRANCH="${DEPLOY_BRANCH:-production}"
FPM_SERVICE="${FPM_SERVICE:-ea-php84-php-fpm}"

# cPanel: put the ea-php84 CLI binary + composer first so bare `php`/`composer`
# resolve to the 8.4 CLI SAPI in the minimal non-login PATH that GitHub
# Actions's SSH shell provides (/usr/bin/php is a cgi-fcgi wrapper).
export PATH="$PHP_BIN_DIR:/usr/local/bin:$PATH"

log() { printf '\n\033[1;36m> %s\033[0m\n' "$*"; }

# --- one clone, two trees --------------------------------------------------------
# The API and web deploys share the clone at $REPO_DIR and may run at the same
# time. Each one brings only its own tree to the release (deploy/README.md "One
# clone, two trees"): a web deploy never writes under qbazaar-api/ and an API
# deploy never writes under qbazaar-web/, so a failed deploy of one side never
# leaves the other side's new code on disk without its build steps.

# Every git command that writes runs under this lock, so the two deploys never
# race on .git (index.lock); the workflows take the same file. It is held for
# git only, never for a build. `flock -o`: a `git gc --auto` that git leaves
# running in the background does not keep holding it.
DEPLOY_LOCK="$REPO_DIR/.git/qbazaar-deploy.lock"
DEPLOY_LOCK_WAIT="${DEPLOY_LOCK_WAIT:-300}"
LOCK_TIMEOUT_STATUS=75

# deploy_locked CMD...: runs CMD under one hold of the lock.
deploy_locked() {
    local status=0
    flock -o -E "$LOCK_TIMEOUT_STATUS" -w "$DEPLOY_LOCK_WAIT" "$DEPLOY_LOCK" "$@" || status=$?
    if ((status == LOCK_TIMEOUT_STATUS)); then
        echo "Another deploy held $DEPLOY_LOCK for ${DEPLOY_LOCK_WAIT}s; re-run this deploy." >&2
    fi
    return "$status"
}

git_locked() {
    deploy_locked git -C "$REPO_DIR" "$@"
}

# Prints the commit to deploy: DEPLOY_SHA when the workflow passes it (it has
# fetched and put deploy/ at that commit), otherwise the tip of origin/$BRANCH.
release_sha() {
    local ref="origin/$BRANCH"
    if [[ -n "${DEPLOY_SHA:-}" ]]; then
        [[ "$DEPLOY_SHA" =~ ^[0-9a-f]{40}$ ]] || { echo "DEPLOY_SHA must be a full commit id, got '$DEPLOY_SHA'" >&2; return 1; }
        ref="$DEPLOY_SHA"
    else
        git_locked fetch origin --prune >&2
    fi
    git -C "$REPO_DIR" rev-parse --verify --quiet "$ref^{commit}" || { echo "No commit $ref in $REPO_DIR" >&2; return 1; }
}

# The web tree only. HEAD stays on the API's release, so between a web and an
# API deploy `git status` lists qbazaar-web/ as the staged difference.
sync_web_tree() {
    log "qbazaar-web/ -> $1"
    git_locked restore --source="$1" --staged --worktree -- qbazaar-web
}

# HEAD and every path except qbazaar-web/ (deploy/ included). `restore` deletes
# the files the release removed, but only inside its pathspec; like `reset
# --hard` it leaves untracked files (.env, vendor/, storage/) alone. Both steps
# share one hold of the lock, so a web deploy never runs between them and finds
# HEAD moved with the index only partly updated.
sync_api_tree() {
    log "HEAD and everything but qbazaar-web/ -> $1"
    # shellcheck disable=SC2016 # $1 and $2 belong to the inner bash
    deploy_locked bash -c 'git -C "$1" reset --soft "$2" &&
        git -C "$1" restore --source="$2" --staged --worktree -- . ":(exclude)qbazaar-web"' _ "$REPO_DIR" "$1"
}

# What runs per side: refs/deployed/api and refs/deployed/web point at the last
# release whose deploy finished, with a reflog of every earlier one.
mark_deployed() {
    git_locked update-ref --create-reflog -m "deploy $1" "refs/deployed/$1" "$2"
    log "refs/deployed/$1 -> $2"
}
