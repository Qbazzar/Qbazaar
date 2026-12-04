#!/usr/bin/env bash
# Runs batch-b.sh b4prep, its verify and its rollback against a mock cPanel
# account, as root, on a throwaway CI runner (ops-ci.yml). It creates a user
# and files under /home, so it refuses to run anywhere else.
#
# Both sides are checked: Apache's user reads the docroots, also files a
# deploy or the app writes later, and nothing else; b4 refuses before b4prep
# and after the rollback; the rollback gives back the exact ACLs, owners and
# modes. The tree starts world-readable inside (umask 022), the worst case.

set -Eeuo pipefail

[[ $EUID -eq 0 ]] || { echo "run as root (sudo)"; exit 1; }
[[ "${CI:-}" == true && ! -e /var/cpanel ]] || { echo "CI runners only: this test adds a user and files under /home"; exit 1; }

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SCRIPT="$REPO/deploy/scripts/batch-b.sh"
WORK=/srv/qbazaar-b4prep-test
OWNER=qbazaar
HOME_DIR=/home/$OWNER
ROOT_DIR=$HOME_DIR/qbazaar
API=$ROOT_DIR/qbazaar-api
HTML=$HOME_DIR/public_html
APACHE_GROUP="$(id -gn nobody)"
OUT=""
RUNS=0

export HTTPD_CONF=$WORK/conf/httpd.conf
export APACHE_INCLUDES_DIR=$WORK/includes
export CPANEL_USERDATA_DIR=$WORK/userdata
export BATCH_B_BACKUP_ROOT=$WORK/backup
export EA_CURRENT_TO_PROFILE=$WORK/bin/ea_current_to_profile
export EA_INSTALL_PROFILE=$WORK/bin/ea_install_profile
export PATH="$WORK/bin:$PATH"

pass() { printf 'ok    %s\n' "$*"; }
fail() {
    printf 'FAIL  %s\n' "$*"
    exit 1
}

# Each run writes its own file: an --apply run logs through tee, which can
# still be writing when the script has exited.
batch_b() {
    RUNS=$((RUNS + 1))
    OUT="$WORK/run-$RUNS.txt"
    bash "$SCRIPT" "$@" > "$OUT" 2>&1
}

show_output() {
    sleep 1
    sed 's/^/    | /' "$OUT"
}

must_pass() {
    if ! batch_b "$@"; then
        show_output
        fail "batch-b.sh $*"
    fi
    pass "batch-b.sh $*"
}

must_refuse() {
    local reason="$1"
    shift
    if batch_b "$@"; then
        show_output
        fail "batch-b.sh $* did not refuse"
    fi
    grep -qF -- "$reason" "$OUT" || { show_output; fail "batch-b.sh $* refused for another reason"; }
    pass "batch-b.sh $* refuses: $reason"
}

as_nobody() { setpriv --reuid=nobody --regid="$(id -g nobody)" --init-groups -- "$@"; }

can_read() {
    as_nobody cat -- "$1" > /dev/null 2>&1 || fail "nobody cannot read $1"
    pass "nobody reads $1"
}

cannot_read() {
    if as_nobody cat -- "$1" > /dev/null 2>&1; then fail "nobody can read $1"; fi
    pass "nobody cannot read $1"
}

cannot_list() {
    if as_nobody ls -- "$1" > /dev/null 2>&1; then fail "nobody can list $1"; fi
    pass "nobody cannot list $1"
}

acl_dump() { getfacl -R -P -p -- "$ROOT_DIR" "$HTML"; }
group_and_mode() { find "$1" -maxdepth 0 -printf '%g %m\n'; }

same_as_start() {
    acl_dump > "$WORK/acl-now.txt"
    diff -u "$WORK/acl-start.txt" "$WORK/acl-now.txt" || fail "$1: owners, modes or ACLs differ from the start"
    pass "$1: owners, modes and ACLs equal the start"
}

write_file() {
    mkdir -p "$(dirname "$1")"
    printf '%s\n' "$2" > "$1"
}

mock_server() {
    rm -rf "$WORK"
    mkdir -p "$WORK/bin" "$WORK/conf" "$WORK/conf.d" "$APACHE_INCLUDES_DIR" "$CPANEL_USERDATA_DIR/$OWNER"
    id "$OWNER" > /dev/null 2>&1 || useradd --create-home --home-dir "$HOME_DIR" --shell /bin/bash "$OWNER"
    chmod 711 "$HOME_DIR"

    # The account as it is live: repo, API and public 750, .env files 600.
    umask 022
    write_file "$ROOT_DIR/.git/config" '[core]'
    write_file "$ROOT_DIR/README.md" 'readme'
    write_file "$ROOT_DIR/deploy/scripts/deploy-api.sh" 'echo deploy'
    write_file "$ROOT_DIR/qbazaar-web/.env.production" 'AUTH_SECRET=test-only'
    write_file "$ROOT_DIR/qbazaar-web/.next/server/app.js" 'server bundle'
    write_file "$API/.env" 'APP_KEY=test-only'
    write_file "$API/artisan" '<?php'
    write_file "$API/vendor/autoload.php" '<?php'
    write_file "$API/bootstrap/cache/config.php" '<?php return [];'
    write_file "$API/storage/logs/laravel.log" 'log line'
    write_file "$API/storage/framework/cache/data/x" 'cache'
    write_file "$API/storage/app/private/id.jpg" 'private upload'
    write_file "$API/storage/app/public/.htaccess" 'Options -ExecCGI'
    write_file "$API/storage/app/public/1/photo.jpg" 'upload'
    write_file "$API/storage/app/public/1/conversions/photo-thumb.webp" 'thumb'
    write_file "$API/public/index.php" '<?php'
    write_file "$API/public/.htaccess" 'RewriteEngine On'
    write_file "$API/public/robots.txt" 'User-agent: *'
    write_file "$API/public/build/assets/app.css" 'body{}'
    write_file "$HTML/.well-known/acme-challenge/token" 'token'
    mkdir -p "$HTML/cgi-bin"
    ln -s "$API/storage/app/public" "$API/public/storage"
    chmod 755 "$API/artisan"
    chmod 600 "$API/.env" "$ROOT_DIR/qbazaar-web/.env.production"
    chmod 750 "$ROOT_DIR" "$API" "$API/public" "$HTML"
    chown -R -h "$OWNER:$OWNER" "$HOME_DIR"
    # The runner's /home hands a default ACL down; a cPanel account has none.
    setfacl -R -b "$HOME_DIR"

    printf 'API_HOST=api.example.test\nWEB_HOST=example.test\n' > "$HOME_DIR/.qbazaar-deploy.env"
    printf 'documentroot: %s\n' "$API/public" > "$CPANEL_USERDATA_DIR/$OWNER/api.example.test"
    printf 'documentroot: %s\n' "$HTML" > "$CPANEL_USERDATA_DIR/$OWNER/example.test"
    printf 'documentroot: %s/\n' "$HTML" > "$CPANEL_USERDATA_DIR/$OWNER/example.test_SSL"
    printf 'documentroot: %s\n' "$HTML/blog" > "$CPANEL_USERDATA_DIR/$OWNER/blog.example.test"
    printf 'documentroot: %s\n' "$HOME_DIR/staging.example.test" > "$CPANEL_USERDATA_DIR/$OWNER/staging.example.test"
    printf 'main_domain: example.test\n' > "$CPANEL_USERDATA_DIR/$OWNER/main"

    # httpd.conf in cPanel's order: WHM's numbers, conf.d, then the include.
    cat > "$HTTPD_CONF" << EOF
ServerRoot "$WORK"
User nobody
Group $APACHE_GROUP
StartServers 5
ServerLimit 256
MaxRequestWorkers 150
MaxConnectionsPerChild 10000
Include "$WORK/conf.d/*.conf"
Include "$APACHE_INCLUDES_DIR/pre_virtualhost_global.conf"
EOF
    printf 'KeepAlive On\n' > "$WORK/conf.d/keepalive.conf"
    printf '# Include Editor content\nTraceEnable Off\n' > "$APACHE_INCLUDES_DIR/pre_virtualhost_global.conf"

    # httpd -V and -M answer from $WORK/mpm and $WORK/modules (fake_apache).
    # Dry runs never call the EasyApache tools; they only have to exist.
    cat > "$WORK/bin/httpd" << 'EOF'
#!/bin/sh
work="$(dirname "$0")/.."
case "$1" in
    -V) echo "Server MPM:     $(cat "$work/mpm")" ;;
    -M) echo "Loaded Modules:"; sed 's/.*/ & (shared)/' "$work/modules" ;;
esac
EOF
    printf '#!/bin/sh\necho "Syntax OK" >&2\n' > "$WORK/bin/apachectl"
    printf '#!/bin/sh\nexit 1\n' > "$EA_CURRENT_TO_PROFILE"
    cp "$EA_CURRENT_TO_PROFILE" "$EA_INSTALL_PROFILE"
    chmod 755 "$WORK/bin/"*
    fake_apache prefork mpm_prefork_module ruid2_module cgi_module
}

# The MPM and the modules the fake httpd reports.
fake_apache() {
    printf '%s\n' "$1" > "$WORK/mpm"
    shift
    printf '%s\n' "$@" > "$WORK/modules"
}

# Before b4prep: Apache's user reaches nothing and b4 refuses.
test_before() {
    cannot_read "$API/public/robots.txt"
    cannot_read "$HTML/.well-known/acme-challenge/token"
    must_refuse "cannot enter $API/public" b4
    must_refuse "check(s) failed" verify b4prep
    must_pass b4prep
    same_as_start "the dry run"
    grep -qF "stay closed to nobody, so Apache cannot serve them after b4: $HOME_DIR/staging.example.test" "$OUT" \
        || { show_output; fail "the dry run does not name the docroot it leaves closed"; }
    pass "the dry run names the one other docroot it leaves closed"
}

test_open_and_closed() {
    can_read "$API/public/robots.txt"
    can_read "$API/public/index.php"
    can_read "$API/public/.htaccess"
    can_read "$API/public/build/assets/app.css"
    can_read "$API/public/storage/1/photo.jpg"
    can_read "$API/public/storage/1/conversions/photo-thumb.webp"
    can_read "$API/storage/app/public/.htaccess"
    can_read "$HTML/.well-known/acme-challenge/token"
    cannot_read "$API/.env"
    cannot_read "$ROOT_DIR/qbazaar-web/.env.production"
    cannot_read "$ROOT_DIR/.git/config"
    cannot_read "$ROOT_DIR/README.md"
    cannot_read "$ROOT_DIR/deploy/scripts/deploy-api.sh"
    cannot_read "$ROOT_DIR/qbazaar-web/.next/server/app.js"
    cannot_read "$API/artisan"
    cannot_read "$API/vendor/autoload.php"
    cannot_read "$API/bootstrap/cache/config.php"
    cannot_read "$API/storage/logs/laravel.log"
    cannot_read "$API/storage/framework/cache/data/x"
    cannot_read "$API/storage/app/private/id.jpg"
    cannot_list "$ROOT_DIR"
    cannot_list "$API"
    cannot_list "$API/storage"
    cannot_list "$API/storage/app"
    [[ "$(group_and_mode "$API/public")" == "$APACHE_GROUP 750" ]] || fail "API docroot: $(group_and_mode "$API/public")"
    [[ "$(group_and_mode "$HTML")" == "$APACHE_GROUP 750" ]] || fail "public_html: $(group_and_mode "$HTML")"
    pass "both docroots are group $APACHE_GROUP, mode 750"
}

# Once: apply, verify, b4's refusals pass, a re-run changes nothing, and the
# rollback gives back the exact start.
test_apply_and_rollback() {
    must_pass b4prep --apply
    show_output
    test_open_and_closed
    must_pass verify b4prep
    must_pass b4
    grep -qF 'ThreadsPerChild 64' "$OUT" || fail "the b4 dry run does not show the worker block"
    pass "b4 passes its refusals and shows the worker block"

    acl_dump > "$WORK/acl-applied.txt"
    must_pass b4prep --apply
    acl_dump > "$WORK/acl-again.txt"
    diff -u "$WORK/acl-applied.txt" "$WORK/acl-again.txt" || fail "a second b4prep changed something"
    pass "a second b4prep changes nothing"

    must_pass rollback b4prep --apply
    same_as_start "the rollback"
    cannot_read "$API/public/robots.txt"
    must_refuse "cannot enter $API/public" b4
}

# Twice: what a deploy and the app write later inherits the right side, and
# the rollback also clears it.
test_later_files() {
    must_pass b4prep --apply
    runuser -u "$OWNER" -- bash -c "
        set -e
        umask 077
        cd '$API'
        rm -rf public/build
        mkdir -p public/build/assets
        echo 'body{}' > public/build/assets/app-new.css
        rm public/robots.txt
        echo 'User-agent: *' > public/robots.txt
        mkdir -p storage/app/public/2/conversions
        echo upload > storage/app/public/2/photo.jpg
        echo thumb > storage/app/public/2/conversions/photo-thumb.webp
        chmod 644 storage/app/public/2/photo.jpg
        umask 022
        echo secret > .env.backup
        mkdir -p storage/media-library/temp storage/app/private/2
        echo temp > storage/media-library/temp/upload.jpg
        echo private > storage/app/private/2/id.jpg
        cd '$ROOT_DIR'
        mkdir -p tools/new
        echo tool > tools/new/run.sh
        echo note > NOTES.md
    "
    can_read "$API/public/build/assets/app-new.css"
    can_read "$API/public/robots.txt"
    can_read "$API/public/storage/2/photo.jpg"
    can_read "$API/public/storage/2/conversions/photo-thumb.webp"
    cannot_read "$API/.env.backup"
    cannot_read "$API/storage/media-library/temp/upload.jpg"
    cannot_read "$API/storage/app/private/2/id.jpg"
    cannot_read "$ROOT_DIR/tools/new/run.sh"
    cannot_read "$ROOT_DIR/NOTES.md"
    must_pass verify b4prep
    test_moved_in_file

    fake_apache event mpm_event_module cgid_module
    must_refuse "roll back b4 first" rollback b4prep
    fake_apache prefork mpm_prefork_module ruid2_module cgi_module

    # public/build/assets/app.css is gone: setfacl --restore skips it.
    must_pass rollback b4prep --apply
    cannot_read "$API/public/robots.txt"
    cannot_read "$API/public/storage/2/photo.jpg"
    [[ -z "$(getfacl -R -P -p --skip-base -- "$ROOT_DIR" "$HTML" 2> /dev/null)" ]] \
        || { getfacl -R -P -p --skip-base -- "$ROOT_DIR" "$HTML"; fail "ACL entries are left after the rollback"; }
    pass "no ACL entry is left after the rollback, also on files made since b4prep"
    [[ "$(group_and_mode "$HTML")" == "$OWNER 750" ]] || fail "public_html did not get its group back: $(group_and_mode "$HTML")"
    pass "public_html has its group back"
}

# A file moved into a tree keeps its own mode and gets no default ACL entry
# (those come only with open and mkdir), so Apache would answer 403 for it:
# verify must name it, and the runbook's setfacl line must fix it.
test_moved_in_file() {
    local moved="$API/public/build/assets/moved.css"
    runuser -u "$OWNER" -- bash -c "umask 077; echo 'body{}' > '$HOME_DIR/moved.css'; mv '$HOME_DIR/moved.css' '$moved'"
    [[ "$(find "$moved" -maxdepth 0 -printf '%m')" == 600 && -z "$(getfacl -p --skip-base -- "$moved" 2> /dev/null)" ]] \
        || fail "the moved file should be mode 600 with no ACL entry"
    cannot_read "$moved"
    must_refuse "check(s) failed" verify b4prep
    grep -qF "$moved" "$OUT" || { show_output; fail "verify b4prep does not name the file moved in"; }
    pass "verify b4prep names a file moved in with mode 0600"
    setfacl -m u:nobody:rX "$moved"
    can_read "$moved"
    must_pass verify b4prep
    rm -f "$moved"
}

# The worker block wins over WHM's numbers and refuses a later override.
test_worker_block() {
    (
        # shellcheck source=deploy/scripts/batch-b.sh
        source "$SCRIPT"
        [[ "$(apache_effective ServerLimit)" == 256 && "$(apache_effective MaxRequestWorkers)" == 150 ]] \
            || fail "WHM's numbers are not read before the block"
        refuse_mpm_overrides
        append_mpm_block
        mpm_block_present || fail "no block after append_mpm_block"
        [[ "$(apache_effective ServerLimit)" == 16 ]] || fail "ServerLimit is $(apache_effective ServerLimit)"
        [[ "$(apache_effective ThreadsPerChild)" == 64 ]] || fail "ThreadsPerChild is $(apache_effective ThreadsPerChild)"
        [[ "$(apache_effective MaxRequestWorkers)" == 1024 ]] || fail "MaxRequestWorkers is $(apache_effective MaxRequestWorkers)"
        grep -qx 'TraceEnable Off' "$MPM_INCLUDE" || fail "the include lost its own content"
        refuse_mpm_overrides
    )
    pass "the worker block wins: ServerLimit 16, ThreadsPerChild 64, MaxRequestWorkers 1024"
    printf 'ServerLimit 32\n' > "$APACHE_INCLUDES_DIR/post_virtualhost_global.conf"
    if (
        # shellcheck source=deploy/scripts/batch-b.sh
        source "$SCRIPT"
        refuse_mpm_overrides
    ) > "$WORK/override.txt" 2>&1; then
        fail "a later ServerLimit was not refused"
    fi
    grep -qF 'which would win' "$WORK/override.txt" || { cat "$WORK/override.txt"; fail "refused for another reason"; }
    pass "a ServerLimit read after the block is refused"
}

# An .htaccess on the way to a docroot would turn into a 403 once denied.
test_htaccess_on_the_way() {
    runuser -u "$OWNER" -- touch "$API/.htaccess"
    must_refuse "Apache reads $API/.htaccess" b4prep
    rm -f "$API/.htaccess"
}

# An entry b4prep did not write: setfacl's new mask would widen it.
test_foreign_acl() {
    setfacl -m u:daemon:rw- "$API/public/robots.txt"
    acl_dump > "$WORK/acl-foreign.txt"
    must_refuse "ACL entries it did not write" b4prep --apply
    grep -qF "$API/public/robots.txt: user:daemon:rw-" "$OUT" || { show_output; fail "the refusal does not name the entry"; }
    acl_dump | diff -u "$WORK/acl-foreign.txt" - || fail "b4prep changed something before it refused"
    pass "b4prep names the entry and changes nothing"
    setfacl -b "$API/public/robots.txt"
}

# Which coreutils and findutils the runner has (Ubuntu 26.04: uutils).
for tool in stat find chgrp; do
    echo "$tool: $("$tool" --version 2>&1 | head -n 1)"
done
mock_server
acl_dump > "$WORK/acl-start.txt"
test_before
test_apply_and_rollback
test_later_files
test_worker_block
test_htaccess_on_the_way
test_foreign_acl
echo "b4prep: every check passed"
