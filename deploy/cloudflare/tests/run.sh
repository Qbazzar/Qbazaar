#!/usr/bin/env bash
# CI tests for deploy/cloudflare/cf-rules.sh and the cloudflare-rules workflow
# (run by .github/workflows/ops-ci.yml). No credentials and no network: the
# offline checks read rules.json and fixture responses, and plan, backup, apply
# and rollback run against mock-api.py on 127.0.0.1.
#
#   bash deploy/cloudflare/tests/run.sh
#
# Needs bash, jq, curl, openssl, python3 and yq (all on GitHub's ubuntu runners).

set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$HERE/../../.." && pwd)"
CF="$HERE/../cf-rules.sh"
RULES="$HERE/../rules.json"
WORKFLOW="$ROOT/.github/workflows/cloudflare-rules.yml"
PHASES=(http_request_firewall_custom http_ratelimit http_request_cache_settings)
PORT="${MOCK_PORT:-18787}"
TOKEN=test-token-7f3a91
ZONE=zone-test-0c41d2
WORK="$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/cf-tests.XXXXXX")"
MOCK_PID=""
PASSED=0

cleanup() {
    stop_mock
    rm -rf "$WORK"
}
trap cleanup EXIT

pass() {
    PASSED=$((PASSED + 1))
    echo "ok - $1"
}

fail() {
    echo "FAIL - $1" >&2
    if [[ -n ${2:-} && -f $2 ]]; then
        sed 's/^/    /' "$2" >&2
    fi
    exit 1
}

# expect_fail NAME OUT CMD...: CMD must exit non-zero; its output goes to OUT.
expect_fail() {
    local name=$1 out=$2
    shift 2
    if "$@" > "$out" 2>&1; then
        fail "$name: succeeded, a failure was expected" "$out"
    fi
}

# expect_ok NAME OUT CMD...: CMD must exit 0; its output goes to OUT.
expect_ok() {
    local name=$1 out=$2
    shift 2
    if ! "$@" > "$out" 2>&1; then
        fail "$name: failed" "$out"
    fi
}

contains() {
    grep -qF -- "$2" "$1" || fail "expected \"$2\" in the output" "$1"
}

lacks() {
    if grep -qF -- "$2" "$1"; then
        fail "\"$2\" must not appear in the output" "$1"
    fi
}

# A GET response for PHASE as the API would send it after a PUT of rules.json:
# server fields added, enabled left out when true, ratelimit defaults filled in.
live_like_rules() {
    jq --arg p "$1" '{
        success: true, errors: [], messages: [],
        result: {
          id: "ruleset-1", name: "default", kind: "zone", phase: $p, version: "4",
          last_updated: "2026-12-04T00:00:00Z",
          rules: [.[$p] | to_entries[] | .key as $i | .value | del(._comment)
                  | . + {id: "rule\($i)", version: "1", ref: "rule\($i)", last_updated: "2026-12-04T00:00:00Z"}
                  | if .enabled == true then del(.enabled) else . end
                  | if .ratelimit then .ratelimit += {requests_to_origin: false} else . end]
        }
      }' "$RULES"
}

# ------------------------------------------------------------ rules.json

test_rules_file() {
    local out="$WORK/validate.txt" phase pro
    expect_ok "rules.json validates" "$out" "$CF" validate
    contains "$out" "rules.json: ok"
    pass "rules.json validates"

    pro="$(jq -c '[.pro_only | .. | objects | .expression? | strings]' "$RULES")"
    [[ $(jq 'length' <<< "$pro") -gt 0 ]] || fail "the pro_only section has no rule to check against"
    for phase in "${PHASES[@]}"; do
        "$CF" body "$phase" > "$WORK/body.json"
        jq -e --arg p "$phase" --slurpfile rules "$RULES" --argjson pro "$pro" '
            (.rules | length) == ($rules[0][$p] | length)
            and (keys == ["rules"])
            and all(.rules[]; has("_comment") | not)
            and ([.rules[].expression | select(IN($pro[]))] | length == 0)
            and ([.rules[].description] == [$rules[0][$p][].description])' "$WORK/body.json" > /dev/null ||
            fail "PUT body of $phase" "$WORK/body.json"
    done
    pass "PUT bodies: one per managed phase, same rules in order, no comments, nothing from pro_only"

    expect_fail "body of pro_only" "$WORK/out.txt" "$CF" body pro_only
    contains "$WORK/out.txt" "unknown phase"
    pass "pro_only and unknown phases have no PUT body"
}

# rejected NAME JQ_EDIT EXPECTED: rules.json changed by JQ_EDIT must fail
# validation, and plan must refuse it before calling the API.
rejected() {
    local name=$1 edit=$2 expected=$3 file="$WORK/bad-rules.json" out="$WORK/bad.txt" status=0
    jq "$edit" "$RULES" > "$file"
    CF_RULES_FILE="$file" "$CF" validate > "$out" 2>&1 || status=$?
    [[ $status -eq 2 ]] || fail "$name: validate exited $status, expected 2" "$out"
    contains "$out" "$expected"
    pass "rejects: $name"
}

test_rejections() {
    rejected "six WAF custom rules (Free allows 5)" \
        '.http_request_firewall_custom += [range(3) as $i | .http_request_firewall_custom[0] | .description += " copy \($i)"]' \
        "http_request_firewall_custom: 6 rules, the Free plan allows 5"
    rejected "two rate limiting rules (Free allows 1)" \
        '.http_ratelimit += [.http_ratelimit[0] | .description += " copy"]' \
        "http_ratelimit: 2 rules, the Free plan allows 1"
    rejected "eleven cache rules (Free allows 10)" \
        '.http_request_cache_settings += [range(6) as $i | .http_request_cache_settings[0] | .description += " copy \($i)"]' \
        "http_request_cache_settings: 11 rules, the Free plan allows 10"
    rejected "a blank expression" \
        '.http_request_cache_settings[0].expression = "  "' \
        "http_request_cache_settings[0]: expression is empty"
    rejected "a missing description" \
        'del(.http_request_firewall_custom[1].description)' \
        "http_request_firewall_custom[1]: description is empty"
    rejected "unbalanced parentheses" \
        '.http_request_firewall_custom[1].expression += "("' \
        "http_request_firewall_custom[1]: unbalanced parentheses"
    rejected "a duplicate description" \
        '.http_request_cache_settings[1].description = .http_request_cache_settings[0].description' \
        "is used twice"
    rejected "a duplicate ref" \
        '.http_request_firewall_custom[0].ref = "same" | .http_request_cache_settings[0].ref = "same"' \
        "the ref \"same\" is used twice"
    rejected "a mistyped phase" \
        '.http_request_firewall_custum = []' \
        "unknown top-level key \"http_request_firewall_custum\""
    rejected "a missing phase" \
        'del(.http_ratelimit)' \
        "http_ratelimit: missing, or not an array"
    rejected "an action the phase does not take" \
        '.http_request_cache_settings[0].action = "block"' \
        "action \"block\" is not valid in http_request_cache_settings"
    rejected "an unknown rule key" \
        '.http_request_firewall_custom[0].actoin = "block"' \
        "unknown key \"actoin\""
    rejected "the Log action (Enterprise only)" \
        '.http_request_firewall_custom[2].action = "log"' \
        "the Log action is Enterprise-only"
    rejected "the host in a Free rate limiting rule" \
        '.http_ratelimit[0].expression = "(http.host eq \"api.qbazaar.qa\" and starts_with(http.request.uri.path, \"/api/v1/auth/\"))"' \
        "the Free plan allows only the path in the expression, not http.host"
    rejected "a 60 s period on Free" \
        '.http_ratelimit[0].ratelimit.period = 60' \
        "the Free plan counts over 10 s only"
    rejected "a 60 s block on Free" \
        '.http_ratelimit[0].ratelimit.mitigation_timeout = 60' \
        "the Free plan blocks for 10 s only"
    rejected "counting by something other than the IP on Free" \
        '.http_ratelimit[0].ratelimit.characteristics = ["cf.colo.id", "http.request.headers[\"x-api-key\"]"]' \
        "the Free plan counts per IP only"
    rejected "a rate limiting rule without cf.colo.id" \
        '.http_ratelimit[0].ratelimit.characteristics = ["ip.src"]' \
        "ratelimit.characteristics must include cf.colo.id"
    rejected "the pro_only rule moved into the Free phase" \
        '.http_ratelimit = .pro_only.http_ratelimit' \
        "not http.host"

    # Fields inside string literals are not fields.
    jq '.http_ratelimit[0].expression = "(starts_with(http.request.uri.path, \"/api/v1/auth/http.host\"))"' "$RULES" > "$WORK/quoted.json"
    expect_ok "a field name inside a string literal" "$WORK/out.txt" env CF_RULES_FILE="$WORK/quoted.json" "$CF" validate
    pass "names inside string literals are not counted as fields"
}

# ------------------------------------------------------------ plan logic

test_plan_logic() {
    local phase out="$WORK/diff.txt"

    for phase in "${PHASES[@]}"; do
        "$CF" ops "$phase" none > "$WORK/ops.json"
        jq -e --arg p "$phase" --slurpfile rules "$RULES" '
            .exists == false and .live == 0 and .reordered == false
            and ([.ops[].op] == [$rules[0][$p][] | "add"])' "$WORK/ops.json" > /dev/null ||
            fail "empty zone, $phase: every rule is an add" "$WORK/ops.json"
    done
    "$CF" diff http_request_firewall_custom none > "$out"
    contains "$out" "http_request_firewall_custom: 0 live rule(s), no entrypoint yet; 3 in rules.json; Free limit 5"
    contains "$out" "  + add     \"Optional: challenge the admin panel"
    contains "$out" "(managed_challenge, disabled)"
    contains "$out" 'expression: (http.host eq "cdn.qbazaar.qa" and not http.request.method in {"GET" "HEAD" "OPTIONS"})'
    pass "empty zone: every rule is an add"

    for phase in "${PHASES[@]}"; do
        live_like_rules "$phase" > "$WORK/live.json"
        "$CF" ops "$phase" "$WORK/live.json" > "$WORK/ops.json"
        jq -e '.exists and .reordered == false and all(.ops[]; .op == "same")' "$WORK/ops.json" > /dev/null ||
            fail "applied zone, $phase: every rule is the same" "$WORK/ops.json"
        "$CF" verify "$phase" "$WORK/live.json" > "$WORK/verify.txt" 2>&1 ||
            fail "applied zone, $phase: verify" "$WORK/verify.txt"
    done
    pass "applied zone: every rule is the same and verify passes (server fields, default enabled, nested defaults)"

    live_like_rules http_ratelimit | jq '.result.rules[0].ratelimit.characteristics |= reverse' > "$WORK/live.json"
    "$CF" verify http_ratelimit "$WORK/live.json" > "$WORK/verify.txt" 2>&1 ||
        fail "characteristics returned in another order" "$WORK/verify.txt"
    jq '.result.rules[0].ratelimit.characteristics = ["ip.src"]' "$WORK/live.json" > "$WORK/fewer.json"
    expect_fail "verify with a characteristic missing" "$WORK/verify.txt" "$CF" verify http_ratelimit "$WORK/fewer.json"
    contains "$WORK/verify.txt" "differs in: ratelimit"
    pass "lists of plain values compare as sets: another order is the same, a missing item is not"

    # Drift: rule 0 edited by hand, rule 1 deleted, a hand-made rule added
    # whose expression holds a private value.
    live_like_rules http_request_firewall_custom | jq '
        .result.rules[0].expression += " or http.request.uri.path eq \"/x\""
        | .result.rules |= [.[0], .[2]]
        | .result.rules += [{id: "hand1", ref: "hand1", version: "1", description: "Hand-made bypass",
            action: "skip", action_parameters: {ruleset: "current"},
            expression: "(http.request.headers[\"x-bypass\"][0] eq \"s3cr3t-value\")", enabled: true}]' > "$WORK/drift.json"
    "$CF" ops http_request_firewall_custom "$WORK/drift.json" > "$WORK/ops.json"
    jq -e '
        [.ops[] | [.op, (.fields // [])]] == [["change", ["expression"]], ["add", []], ["same", []], ["remove", []]]
        and .ops[3].description == "Hand-made bypass" and .reordered == false' "$WORK/ops.json" > /dev/null ||
        fail "drift: change, add, same, remove" "$WORK/ops.json"
    "$CF" diff http_request_firewall_custom "$WORK/drift.json" > "$out"
    contains "$out" "  ~ change  \"Block probes"
    contains "$out" "              expression -> (http.host in"
    contains "$out" "  - remove  \"Hand-made bypass\" (skip); live only, its expression is not printed"
    lacks "$out" "s3cr3t-value"
    lacks "$out" "/x\""
    expect_fail "verify on a drifted phase" "$WORK/verify.txt" "$CF" verify http_request_firewall_custom "$WORK/drift.json"
    contains "$WORK/verify.txt" "differs in: expression"
    lacks "$WORK/verify.txt" "s3cr3t-value"
    pass "drift: edited, deleted and hand-made rules are found; live values are never printed"

    live_like_rules http_request_cache_settings | jq '.result.rules |= reverse' > "$WORK/reversed.json"
    "$CF" ops http_request_cache_settings "$WORK/reversed.json" > "$WORK/ops.json"
    jq -e '.reordered and all(.ops[]; .op == "same")' "$WORK/ops.json" > /dev/null ||
        fail "reordered phase" "$WORK/ops.json"
    expect_fail "verify on a reordered phase" "$WORK/verify.txt" "$CF" verify http_request_cache_settings "$WORK/reversed.json"
    "$CF" diff http_request_cache_settings "$WORK/reversed.json" > "$out"
    contains "$out" "  ! order"
    pass "a reordered phase is reported and fails verify (rules run top to bottom)"

    live_like_rules http_request_firewall_custom | jq '.result.rules[0].action_parameters = {response: {status_code: 418}}
        | .result.rules[2].enabled = true' > "$WORK/extra.json"
    "$CF" ops http_request_firewall_custom "$WORK/extra.json" > "$WORK/ops.json"
    jq -e '[.ops[] | [.op, (.fields // [])]] == [["change", ["action_parameters"]], ["same", []], ["change", ["enabled"]]]' \
        "$WORK/ops.json" > /dev/null || fail "settings the live rule has and rules.json has not" "$WORK/ops.json"
    pass "live-only action parameters and a switched-on rule count as changes"

    jq '.http_request_cache_settings[0].ref = "media"' "$RULES" > "$WORK/ref-rules.json"
    live_like_rules http_request_cache_settings | jq '.result.rules[0].ref = "media" | .result.rules[0].description = "Renamed by hand"' > "$WORK/ref-live.json"
    CF_RULES_FILE="$WORK/ref-rules.json" "$CF" ops http_request_cache_settings "$WORK/ref-live.json" > "$WORK/ops.json"
    jq -e '[.ops[] | [.op, (.fields // [])]] == [["change", ["description"]], ["same", []], ["same", []], ["same", []], ["same", []]]' \
        "$WORK/ops.json" > /dev/null || fail "matching by ref" "$WORK/ops.json"
    pass "a rule with a ref is matched by ref, not by description"
}

# ------------------------------------------------------------ the workflow

test_workflow() {
    command -v yq > /dev/null || fail "yq is not installed"
    yq -o=json '.' "$WORKFLOW" > "$WORK/workflow.json"
    jq -e '
        (.on // .true) as $on
        | ($on | keys) == ["workflow_dispatch"]
        and ($on.workflow_dispatch.inputs.mode.options == ["plan", "apply", "rollback"])
        and ($on.workflow_dispatch.inputs.mode.default == "plan")
        and (.permissions == {contents: "read"})
        and all(.jobs[]; .permissions == {contents: "read", actions: "read"})
        and (.concurrency.group | type == "string")
        and (.concurrency["cancel-in-progress"] == false)
        and ([.. | objects | .run? | strings | select(test("secrets\\."))] | length == 0)
        and ([.jobs[].steps[] | select(.uses? // "" | startswith("actions/upload-artifact"))
              | .with["retention-days"]] == [90])' "$WORK/workflow.json" > /dev/null ||
        fail "the workflow: dispatch only, read-only token, one concurrency group, secrets only in env, 90-day backups" "$WORK/workflow.json"
    # The secrets belong to the cloudflare environment, whose branch policy lets
    # only main in; the step that checks the branch is the second lock.
    jq -e 'all(.jobs[]; (.environment | if type == "object" then .name else . end) == "cloudflare")' \
        "$WORK/workflow.json" > /dev/null || fail "every job must run in the cloudflare environment" "$WORK/workflow.json"
    grep -q 'refs/heads/main' "$WORKFLOW" || fail "the workflow must refuse branches other than main"
    pass "the workflow runs only by hand, from main, in the cloudflare environment, with a read-only token and secrets kept out of scripts"

    grep -qF 'http_request_firewall_custom: 5, http_ratelimit: 1, http_request_cache_settings: 10' "$CF" ||
        fail "cf-rules.sh lost its Free limits"
    grep -qE '^\| WAF custom rules \| 5 \|' "$HERE/../README.md" &&
        grep -qE '^\| Rate limiting rules \| 1 ' "$HERE/../README.md" &&
        grep -qE '^\| Cache rules \| 10 \|' "$HERE/../README.md" ||
        fail "the README's Plan limits table and cf-rules.sh disagree"
    pass "the Free limits in cf-rules.sh match the README"
}

# The web HTML rules (S14): bypass first, strict locale test, no 4xx/5xx caching, RSC headers excluded.
test_web_html_rules() {
    jq -e '
        .http_request_cache_settings as $r
        | ([$r[] | select(.description | startswith("Web HTML: never cache"))] | length == 1)
        and ([$r[] | select(.description | startswith("Web HTML: anonymous Arabic"))] | length == 1)
        and ([$r[].description] | index("Web HTML: never cache private or dynamic paths, signed-in or RSC requests")
             < index("Web HTML: anonymous Arabic public pages, edge cache as the origin marks them"))
        and all($r[] | select(.description | startswith("Web HTML")) | .expression;
                (contains("NEXT_LOCALE=ar") | not) and contains("all(http.request.cookies[\"NEXT_LOCALE\"][*] eq \"ar\")")
                and contains("next-router-state-tree") and contains("_rsc"))
        and ($r[] | select(.description | startswith("Web HTML: anonymous Arabic")) | .action_parameters
             | .edge_ttl.mode == "respect_origin"
               and (.edge_ttl.status_code_ttl | any(.value == -1 and .status_code_range.from <= 400 and .status_code_range.to >= 599)))
    ' "$RULES" > /dev/null || fail "the web HTML cache rules lost a safety property" "$RULES"
    pass "web HTML rules: bypass first, strict locale test, RSC headers excluded, 4xx/5xx never cached"
}

# Later rules win, so the cache rule must exclude by itself everything the
# bypass rule lists: the session cookies, /buy and /offer, _rsc and every RSC header.
test_web_html_exclusions() {
    jq -e '
        .http_request_cache_settings as $r
        | ($r[] | select(.description | startswith("Web HTML: never cache private")) | .expression) as $bypass
        | ($r[] | select(.description | startswith("Web HTML: anonymous Arabic")) | .expression) as $cache
        | ["rsc", "next-router-prefetch", "next-router-state-tree", "next-url", "next-action"] as $headers
        | ["http.cookie contains \"qb_refresh_token\"", "http.cookie contains \"qb_session_only\"",
           "ends_with(http.request.uri.path, \"/buy\")", "ends_with(http.request.uri.path, \"/offer\")",
           "http.request.uri.query contains \"_rsc\""] as $terms
        | all($terms[]; . as $t | ($bypass | contains($t)) and ($cache | contains("not " + $t)))
        and all($headers[]; . as $h | ($bypass | contains("\"" + $h + "\"")) and ($cache | contains("\"" + $h + "\"")))
        and ($bypass | contains("any(lower(http.request.headers.names[*])[*] in {"))
        and ($cache | contains("not any(lower(http.request.headers.names[*])[*] in {"))
        and ($r[] | select(.description | startswith("Web HTML: anonymous Arabic")) | .action_parameters.edge_ttl.status_code_ttl
             | length == 1 and .[0].status_code_range == {from: 300, to: 599} and .[0].value == -1)
    ' "$RULES" > /dev/null || fail "the web HTML bypass and cache rules must both exclude the session cookies, /buy, /offer, _rsc and the RSC headers, and the cache rule must not cache 300-599" "$RULES"
    pass "web HTML bypass and cache rules both exclude the session cookies, /buy, /offer, _rsc and the RSC headers; 300-599 are no-store"
}

# ------------------------------------------------------------ against the mock API

stop_mock() {
    if [[ -n $MOCK_PID ]]; then
        kill "$MOCK_PID" 2> /dev/null || true
        wait "$MOCK_PID" 2> /dev/null || true
        MOCK_PID=""
    fi
}

# start_mock SEED_JSON [VAR=VALUE ...]
start_mock() {
    local seed=$1 attempt
    shift
    stop_mock
    printf '%s' "$seed" > "$WORK/seed.json"
    env MOCK_STATE="$WORK/seed.json" MOCK_TOKEN="$TOKEN" MOCK_ZONE="$ZONE" "$@" \
        python3 "$HERE/mock-api.py" "$PORT" 2>> "$WORK/mock.log" &
    MOCK_PID=$!
    for attempt in $(seq 50); do
        if curl -fsS "http://127.0.0.1:$PORT/__state" > /dev/null 2>&1; then
            return 0
        fi
        sleep 0.1
    done
    fail "the mock API did not start ($attempt tries)" "$WORK/mock.log"
}

state() {
    curl -fsS "http://127.0.0.1:$PORT/__state"
}

# cf [VAR=VALUE ...] ARGS...: cf-rules.sh against the mock.
cf() {
    local vars=()
    while [[ $# -gt 0 && $1 == *=* ]]; do
        vars+=("$1")
        shift
    done
    env CF_API_BASE="http://127.0.0.1:$PORT/client/v4" CF_API_TOKEN="$TOKEN" CF_ZONE_ID="$ZONE" \
        GITHUB_STEP_SUMMARY= "${vars[@]}" "$CF" "$@"
}

# The phase in the mock holds rules.json's rules, in order.
phase_applied() {
    state | jq -e --arg p "$1" --slurpfile rules "$RULES" '
        [.phases[$p].rules[] | {description, expression, action}]
        == [$rules[0][$p][] | {description, expression, action}]' > /dev/null
}

test_api_flow() {
    local out="$WORK/api.txt" phase hand_made server_made status

    # An empty zone: plan, backup, apply, plan again, roll back.
    start_mock '{}'
    expect_ok "plan on an empty zone" "$out" cf plan
    contains "$out" "  + add     \"Block probes"
    contains "$out" "  ~ tiered_caching: off -> on"
    contains "$out" "plan: 9 rule(s) to add, 0 to change, 0 to remove, 0 phase(s) to reorder, 2 setting(s) to turn on"
    [[ $(state | jq '.phases | length') -eq 0 ]] || fail "plan wrote to the zone"
    pass "plan lists every add and writes nothing"

    expect_ok "backup" "$out" cf backup "$WORK/a"
    contains "$out" "http_request_firewall_custom 0 rule(s) (no entrypoint yet)"
    [[ -s $WORK/a/artifact/cloudflare-backup.json.enc ]] || fail "no encrypted backup"
    if jq . "$WORK/a/artifact/cloudflare-backup.json.enc" > /dev/null 2>&1; then
        fail "the backup artifact is plain JSON"
    fi
    CF_API_TOKEN="$TOKEN" openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:CF_API_TOKEN \
        -in "$WORK/a/artifact/cloudflare-backup.json.enc" | jq -e '.format == 1 and (.phases | length == 3)' > /dev/null ||
        fail "the backup does not decrypt with the token"
    pass "backup saves every phase and setting, encrypted with the token"

    expect_ok "apply" "$out" cf apply "$WORK/a"
    contains "$out" "apply: done"
    for phase in "${PHASES[@]}"; do
        phase_applied "$phase" || fail "apply: $phase does not hold rules.json" "$out"
    done
    state | jq -e '.settings == {tiered_caching: "on", tiered_cache_smart_topology_enable: "on"}' > /dev/null ||
        fail "apply: Smart Tiered Cache is not on" "$out"
    pass "apply writes every phase, turns on Smart Tiered Cache and verifies"

    expect_ok "plan after apply" "$out" cf plan
    contains "$out" "plan: the zone already matches rules.json"
    lacks "$out" "+ add"
    pass "plan after apply: nothing to do"

    # As the workflow does: only the encrypted artifact is downloaded.
    rm "$WORK/a/backup.json"
    expect_ok "rollback" "$out" cf rollback "$WORK/a"
    contains "$out" "rollback: done"
    state | jq -e '([.phases[].rules[]] | length == 0)
        and .settings == {tiered_caching: "off", tiered_cache_smart_topology_enable: "off"}' > /dev/null ||
        fail "rollback did not empty the phases and turn tiered cache off" "$out"
    pass "rollback from the encrypted artifact puts the empty zone back"

    rm "$WORK/a/backup.json"
    expect_fail "rollback with another token" "$out" cf CF_API_TOKEN=another-token rollback "$WORK/a"
    contains "$out" "cannot decrypt the backup"
    [[ ! -e $WORK/a/backup.json ]] || fail "a failed decryption left a backup.json behind" "$out"
    pass "a backup needs the token it was made with"

    # About once in 256, a wrong key passes the padding check and yields
    # garbage: those bytes must fail as a decryption too, not at a later step.
    mkdir -p "$WORK/g/artifact"
    head -c 4096 /dev/urandom | CF_API_TOKEN="$TOKEN" openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt \
        -pass env:CF_API_TOKEN -out "$WORK/g/artifact/cloudflare-backup.json.enc"
    expect_fail "rollback from bytes that decrypt to garbage" "$out" cf rollback "$WORK/g"
    contains "$out" "cannot decrypt the backup"
    lacks "$out" "is not a backup made by cf-rules.sh"
    [[ ! -e $WORK/g/backup.json ]] || fail "garbage from a decryption was kept as backup.json" "$out"
    expect_ok "rollback with the right token after a failed one" "$out" cf rollback "$WORK/a"
    contains "$out" "rollback: done"
    pass "garbage from a wrong key counts as a failed decryption; the right token still works after it"

    # A hand-made rule with a private value survives apply + rollback, and is never printed.
    hand_made='{"description": "Hand-made bypass", "action": "skip", "action_parameters": {"ruleset": "current"},
        "expression": "(http.request.headers[\"x-bypass\"][0] eq \"s3cr3t-value\")"}'
    start_mock "{\"phases\": {\"http_request_firewall_custom\": [$hand_made]}, \"settings\": {\"tiered_caching\": \"on\"}}"
    expect_ok "plan with a hand-made rule" "$out" cf plan
    contains "$out" "  - remove  \"Hand-made bypass\" (skip)"
    lacks "$out" "s3cr3t-value"
    expect_ok "backup with a hand-made rule" "$out" cf backup "$WORK/b"
    expect_ok "apply over a hand-made rule" "$out" cf apply "$WORK/b"
    lacks "$out" "s3cr3t-value"
    phase_applied http_request_firewall_custom || fail "apply did not replace the hand-made rule" "$out"
    expect_ok "rollback to the hand-made rule" "$out" cf rollback "$WORK/b"
    lacks "$out" "s3cr3t-value"
    state | jq -e '.phases.http_request_firewall_custom.rules as $r
        | ($r | length) == 1 and $r[0].ref == "rule0001" and ($r[0].expression | contains("s3cr3t-value"))
        and .settings == {tiered_caching: "on", tiered_cache_smart_topology_enable: "off"}' > /dev/null ||
        fail "rollback did not restore the hand-made rule with its ref and the settings" "$out"
    pass "apply replaces hand-made rules, rollback restores them with their refs; their values are never printed"

    # The API rejects one phase: that phase is put back at once, the run fails.
    start_mock '{}' MOCK_FAIL_PUT=http_ratelimit
    expect_ok "backup before a rejected PUT" "$out" cf backup "$WORK/c"
    expect_fail "apply with a rejected PUT" "$out" cf apply "$WORK/c"
    contains "$out" "filter parsing error"
    contains "$out" "http_ratelimit: restored from the backup (0 rule(s))"
    contains "$out" "already applied: http_request_firewall_custom"
    phase_applied http_request_firewall_custom || fail "the phase before the failure should stay applied" "$out"
    state | jq -e '(.phases.http_ratelimit.rules == []) and (.phases | has("http_request_cache_settings") | not)
        and .settings.tiered_caching == "off"' > /dev/null || fail "a rejected PUT: the zone after the restore" "$out"
    pass "a rejected phase is put back from the backup and the run fails; later phases are not touched"

    # The PUT answers success but the live phase differs: verify catches it.
    start_mock "{\"phases\": {\"http_request_cache_settings\": [{\"description\": \"Old cache rule\", \"action\": \"set_cache_settings\",
        \"action_parameters\": {\"cache\": false}, \"expression\": \"(http.host eq \\\"qbazaar.qa\\\")\"}]}}" \
        MOCK_DRIFT_PUT=http_request_cache_settings
    expect_ok "backup before a drifted PUT" "$out" cf backup "$WORK/d"
    expect_fail "apply with a drifted PUT" "$out" cf apply "$WORK/d"
    contains "$out" "differs in: expression"
    contains "$out" "http_request_cache_settings: restored from the backup (1 rule(s))"
    state | jq -e '.phases.http_request_cache_settings.rules | length == 1 and .[0].description == "Old cache rule"' > /dev/null ||
        fail "a drifted PUT: the cache phase was not restored" "$out"
    pass "a phase that does not verify is put back and the run fails"

    # Rules read back from the API carry fields only the server sets: the
    # read-only categories, and one standing for whatever a later API version
    # adds. The mock refuses them in a PUT; a restore, after a failed phase and
    # in rollback, sends only the writable fields and keeps the rest of the rule.
    server_made='{"description": "Hand-made skip with server fields", "action": "skip",
        "action_parameters": {"ruleset": "current"}, "logging": {"enabled": false},
        "expression": "(http.request.uri.path eq \"/health\")",
        "categories": ["hand-made"], "server_only_field": {"set_by": "the API"}}'
    start_mock "{\"phases\": {\"http_request_firewall_custom\": [$server_made]}}" MOCK_FAIL_PUT=http_request_firewall_custom
    jq -c '{rules: [.phases.http_request_firewall_custom[0]]}' "$WORK/seed.json" > "$WORK/read-only.json"
    status="$(curl -sS -o "$WORK/put.json" -w '%{http_code}' -X PUT -H "Authorization: Bearer $TOKEN" \
        -H 'Content-Type: application/json' --data-binary "@$WORK/read-only.json" \
        "http://127.0.0.1:$PORT/client/v4/zones/$ZONE/rulesets/phases/http_request_firewall_custom/entrypoint")"
    [[ $status == 400 ]] || fail "the mock took a rule with server-only fields (HTTP $status)" "$WORK/put.json"
    contains "$WORK/put.json" "unexpected rule field(s): categories, server_only_field"
    pass "the mock refuses server-only rule fields in a PUT"

    expect_ok "backup of a rule with server fields" "$out" cf backup "$WORK/f"
    jq -e '.phases.http_request_firewall_custom.rules[0] | has("categories") and has("server_only_field") and has("id")' \
        "$WORK/f/backup.json" > /dev/null || fail "the backup does not hold the rule as the API returned it" "$WORK/f/backup.json"
    expect_fail "apply with a rejected PUT over a rule with server fields" "$out" cf apply "$WORK/f"
    contains "$out" "http_request_firewall_custom: restored from the backup (1 rule(s))"
    lacks "$out" "unexpected rule field"
    lacks "$out" "RESTORE FAILED"
    state | jq -e '.phases.http_request_firewall_custom.rules as $r
        | ($r | length) == 1
        and ($r[0] | .description == "Hand-made skip with server fields" and .ref == "rule0001"
             and .action_parameters == {ruleset: "current"} and .logging == {enabled: false}
             and (has("categories") or has("server_only_field") | not))' > /dev/null ||
        fail "the restore after a rejected PUT" "$out"
    expect_ok "apply over a rule with server fields" "$out" cf apply "$WORK/f"
    phase_applied http_request_firewall_custom || fail "apply did not replace the rule with server fields" "$out"
    expect_ok "rollback to a rule with server fields" "$out" cf rollback "$WORK/f"
    lacks "$out" "unexpected rule field"
    state | jq -e '.phases.http_request_firewall_custom.rules as $r
        | ($r | length) == 1
        and ($r[0] | .description == "Hand-made skip with server fields" and .ref == "rule0001"
             and .logging == {enabled: false} and (has("categories") | not))' > /dev/null ||
        fail "the rollback over a rule with server fields" "$out"
    pass "restores send only the writable rule fields: server-set ones are left out, the rest of the rule is kept"

    # The token lacks the permission for one phase: nothing changed there.
    start_mock '{}' MOCK_FORBID_PUT=http_request_cache_settings
    expect_ok "backup before a forbidden PUT" "$out" cf backup "$WORK/e"
    expect_fail "apply with a forbidden PUT" "$out" cf apply "$WORK/e"
    contains "$out" "lacks a permission"
    contains "$out" "the API refused the PUT, so http_request_cache_settings is unchanged"
    contains "$out" "already applied: http_request_firewall_custom http_ratelimit"
    lacks "$out" "RESTORE FAILED"
    state | jq -e '.phases | has("http_request_cache_settings") | not' > /dev/null ||
        fail "a forbidden PUT changed the phase" "$out"
    pass "a PUT refused for lack of permission reports the phase as unchanged"

    # Errors: the token and the zone id never reach the output.
    start_mock '{}'
    expect_fail "plan with a refused token" "$out" cf CF_API_TOKEN=wrong-token-55aa plan
    contains "$out" "HTTP 403"
    contains "$out" "lacks a permission"
    lacks "$out" "wrong-token-55aa"
    expect_fail "plan with another zone id" "$out" cf CF_ZONE_ID=other-zone-99bb plan
    contains "$out" "Could not route to"
    lacks "$out" "other-zone-99bb"
    pass "API errors are explained without the token or the zone id"

    expect_fail "plan without a token" "$out" cf CF_API_TOKEN= plan
    contains "$out" "CF_API_TOKEN is not set"
    expect_fail "plan without a zone id" "$out" cf CF_ZONE_ID= plan
    contains "$out" "CF_ZONE_ID is not set"
    expect_fail "plan with a plain http API" "$out" cf CF_API_BASE=http://api.example.invalid/client/v4 plan
    contains "$out" "must be an https URL"
    pass "missing secrets and a plain http API are refused before any call"

    jq '.http_request_firewall_custom += [range(3) as $i | .http_request_firewall_custom[0] | .description += " copy \($i)"]' \
        "$RULES" > "$WORK/six.json"
    start_mock '{}'
    expect_fail "plan over the Free limit" "$out" cf CF_RULES_FILE="$WORK/six.json" plan
    contains "$out" "the Free plan allows 5"
    expect_fail "apply over the Free limit" "$out" cf CF_RULES_FILE="$WORK/six.json" apply "$WORK/a"
    [[ $(state | jq '.calls') -eq 0 ]] || fail "rules over the limit reached the API"
    pass "plan and apply refuse rules over the Free limits before any call"

    start_mock '{}' MOCK_429_ONCE=1
    expect_ok "plan after a rate limit" "$out" cf plan
    contains "$out" "HTTP 429, retrying in 1s"
    pass "a 429 is retried after Retry-After"

    stop_mock
}

test_rules_file
test_rejections
test_plan_logic
test_workflow
test_web_html_rules
test_web_html_exclusions
test_api_flow
echo "all $PASSED checks passed"
