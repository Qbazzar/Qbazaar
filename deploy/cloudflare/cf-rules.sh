#!/usr/bin/env bash
# QBazaar — apply deploy/cloudflare/rules.json to the zone through the Cloudflare
# Rulesets API (OPS-18.18, OPS-18.9). Run by .github/workflows/cloudflare-rules.yml;
# setup and the order of runs: deploy/cloudflare/README.md, "Applying from GitHub Actions".
#
# Offline, no credentials (the CI tests use these):
#   cf-rules.sh validate              rules.json shape and the Free-plan limits
#   cf-rules.sh body PHASE            the PUT body sent for one managed phase
#   cf-rules.sh ops PHASE LIVE        rule-by-rule plan against a GET response file (JSON)
#   cf-rules.sh diff PHASE LIVE       the same plan as text
#   cf-rules.sh verify PHASE LIVE     exit 0 when the live phase equals rules.json
#   (LIVE is the body of GET .../rulesets/phases/PHASE/entrypoint, or "none" for a 404)
#
# Against the zone, with CF_API_TOKEN and CF_ZONE_ID in the environment:
#   cf-rules.sh plan                  what apply would change; changes nothing
#   cf-rules.sh backup DIR            save the live phases and tiered cache settings in DIR
#   cf-rules.sh apply DIR             replace each managed phase from rules.json, turn on
#                                     Smart Tiered Cache, verify; a phase that fails is put
#                                     back from the backup in DIR at once
#   cf-rules.sh rollback DIR          put the backup in DIR back, verify
#
# Only the three phases below are ever written; the pro_only section of rules.json
# is never sent. Live rules that are not in rules.json are named but their
# expressions are never printed: on a public repository the run logs are public.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RULES_FILE="${CF_RULES_FILE:-$SCRIPT_DIR/rules.json}"
API_BASE="${CF_API_BASE:-https://api.cloudflare.com/client/v4}"
PHASES=(http_request_firewall_custom http_ratelimit http_request_cache_settings)
# Turned on in this order (Smart topology needs Tiered Cache) and off in reverse.
SETTINGS=(tiered_caching tiered_cache_smart_topology_enable)
BACKUP_FILE=backup.json
BACKUP_ENC=cloudflare-backup.json.enc
WORK_DIR=""
HTTP_STATUS=""

IFS= read -r -d '' JQ_LIB <<'JQ' || true
def managed_phases: ["http_request_firewall_custom", "http_ratelimit", "http_request_cache_settings"];

# Free-plan rule counts, as in the README's "Plan limits" table.
def free_limit: {http_request_firewall_custom: 5, http_ratelimit: 1, http_request_cache_settings: 10}[.];

def phase_actions:
  {http_request_firewall_custom: ["block", "challenge", "js_challenge", "managed_challenge", "log", "skip"],
   http_ratelimit: ["block", "challenge", "js_challenge", "managed_challenge", "log"],
   http_request_cache_settings: ["set_cache_settings"]}[.];

def rule_keys: ["description", "expression", "action", "action_parameters", "ratelimit", "enabled", "ref", "logging", "_comment"];

def strip_comments: walk(if type == "object" then del(._comment) else . end);

def nonblank: if type == "string" then test("\\S") else false end;

# The expression with every quoted string emptied, so that names and brackets
# inside string literals are not counted.
def unquoted: gsub("\"(?:[^\"\\\\]|\\\\.)*\""; "\"\"");
def expression_fields: [unquoted | scan("[a-z][a-z0-9_]*\\.[a-z0-9_.]*[a-z0-9_]")] | unique;
def balanced: unquoted | ([scan("\\(")] | length) == ([scan("\\)")] | length);

def duplicates: group_by(.) | map(select(length > 1) | .[0]) | .[];

def rule_errors($phase; $where):
  if type != "object" then "\($where): not an object"
  else
    (if .description | nonblank then empty else "\($where): description is empty" end),
    (if .expression | nonblank
     then (if .expression | balanced then empty else "\($where): unbalanced parentheses in the expression" end)
     else "\($where): expression is empty" end),
    (.action as $a
     | if any($phase | phase_actions | .[]; . == $a) then empty
       else "\($where): action \($a | tojson) is not valid in \($phase)" end),
    (if has("enabled") and (.enabled | type) != "boolean" then "\($where): enabled must be true or false" else empty end),
    ((keys - rule_keys)[] | "\($where): unknown key \"\(.)\""),
    (if $phase == "http_ratelimit" then
       (.ratelimit as $r
        | if ($r | type) != "object" then "\($where): the ratelimit settings are missing"
          else
            (if any(($r.characteristics // [])[]; . == "cf.colo.id") then empty
             else "\($where): ratelimit.characteristics must include cf.colo.id" end),
            (if [$r.period, $r.requests_per_period, $r.mitigation_timeout] | all(type == "number") then empty
             else "\($where): ratelimit needs numeric period, requests_per_period and mitigation_timeout" end)
          end)
     else empty end),
    (if $phase == "http_request_cache_settings" and (.action_parameters | type) != "object"
     then "\($where): set_cache_settings needs action_parameters" else empty end)
  end;

# What the Free plan accepts on top of the API's own rules (README, "Plan limits").
def free_plan_errors:
  (managed_phases[] as $p
   | (.[$p] // []) | if type == "array" then to_entries[] else empty end
   | select(.value | type == "object")
   | select(.value.action == "log")
   | "\($p)[\(.key)]: the Log action is Enterprise-only"),
  ((.http_ratelimit // []) | if type == "array" then to_entries[] else empty end
   | .key as $i | .value | select(type == "object")
   | "http_ratelimit[\($i)]" as $where
   | (.ratelimit // {}) as $r
   | (if $r.period == 10 then empty
      else "\($where): the Free plan counts over 10 s only (period is \($r.period))" end),
     (if $r.mitigation_timeout == 10 then empty
      else "\($where): the Free plan blocks for 10 s only (mitigation_timeout is \($r.mitigation_timeout))" end),
     (if (($r.characteristics // []) | if type == "array" then sort else . end) == ["cf.colo.id", "ip.src"] then empty
      else "\($where): the Free plan counts per IP only (characteristics [\"cf.colo.id\", \"ip.src\"])" end),
     (if .expression | nonblank then
        ((.expression | expression_fields) - ["http.request.uri.path", "cf.client.bot"]) as $extra
        | if $extra == [] then empty
          else "\($where): the Free plan allows only the path in the expression, not \($extra | join(", "))" end
      else empty end));

def validation_errors:
  if type != "object" then ["the file is not a JSON object"]
  else . as $doc
  | [ (keys[] | select(IN(managed_phases[], "_comment", "pro_only") | not)
       | "unknown top-level key \"\(.)\": only the managed phases, _comment and pro_only belong there"),
      (managed_phases[] as $p
       | if ($doc[$p] | type) != "array" then "\($p): missing, or not an array"
         else
           ($doc[$p] | to_entries[] | .key as $i | .value | rule_errors($p; "\($p)[\($i)]")),
           (if ($doc[$p] | length) > ($p | free_limit)
            then "\($p): \($doc[$p] | length) rules, the Free plan allows \($p | free_limit)" else empty end),
           ([$doc[$p][] | objects | .description | strings] | duplicates
            | "\($p): the description \"\(.)\" is used twice (the plan matches rules by description)")
         end),
      ([managed_phases[] as $p | $doc[$p] | arrays | .[] | objects | .ref | strings] | duplicates
       | "the ref \"\(.)\" is used twice"),
      ($doc | free_plan_errors)
    ]
  end;

def put_body($phase): {rules: [.[$phase][] | strip_comments]};

# The rule fields a PUT takes (Rulesets API, the rule object). A rule read back
# also carries fields the server sets (id, version, last_updated, categories,
# and any the API adds later); they are not the request's to send, so a
# restore keeps only this list, whatever the API returns.
def writable_rule_keys:
  ["action", "action_parameters", "description", "enabled", "exposed_credential_check",
   "expression", "logging", "ratelimit", "ref"];

def restore_body($phase):
  {rules: [(.phases[$phase].rules // [])[] | with_entries(select(.key | IN(writable_rule_keys[])))]};

def with_enabled: if has("enabled") then . else .enabled = true end;

# True when every value of the wanted rule is in the live one. Live rules also
# carry server fields (id, version, last_updated, an automatic ref) and may add
# defaults inside nested objects. Lists of plain values (such as the rate
# limit's characteristics) are sets, the API may return them in another order;
# other arrays must match item by item.
def covers($have):
  if type == "object" then
    if ($have | type) == "object"
    then [to_entries[] | .key as $k | .value | covers($have[$k])] | all
    else false end
  elif type == "array" then
    if ($have | type) != "array" or length != ($have | length) then false
    elif all(.[]; type != "object" and type != "array") then sort == ($have | sort)
    else [range(0; length) as $i | .[$i] | covers($have[$i])] | all end
  else . == $have end;

def extra_live_settings($w; $l):
  [("action_parameters", "ratelimit") as $k
   | select((($l[$k] // {}) != {}) and (($w | has($k)) | not)) | $k];

def same_rule($live):
  (strip_comments | with_enabled) as $w
  | ($live | with_enabled) as $l
  | ($w | covers($l)) and (extra_live_settings($w; $l) == []);

def changed_fields($live):
  (strip_comments | with_enabled) as $w
  | ($live | with_enabled) as $l
  | [("ref", "description", "expression", "action", "enabled", "action_parameters", "ratelimit", "logging") as $k
     | select(($w | has($k)) and (($w[$k] | covers($l[$k])) | not)) | $k]
    + extra_live_settings($w; $l);

# A wanted rule matches the live rule with the same ref when it has one,
# otherwise the one with the same description.
def match_index($live):
  . as $w
  | [$live | to_entries[]
     | select(if ($w.ref | type) == "string" then .value.ref == $w.ref
              else .value.description == $w.description end)
     | .key]
  | .[0];

def plan_ops($phase; $want; $livedoc):
  $livedoc.rules as $live
  | [$want[] | match_index($live)] as $idx
  | {
      phase: $phase,
      exists: $livedoc.exists,
      live: ($live | length),
      want: ($want | length),
      limit: ($phase | free_limit),
      reordered: ([$idx[] | numbers] as $m | $m != ($m | sort)),
      ops: (
        [range(0; $want | length) as $i
         | ($want[$i] | with_enabled) as $w
         | $idx[$i] as $j
         | if $j == null then {op: "add", description: $w.description, rule: $w}
           elif ($w | same_rule($live[$j])) then {op: "same", description: $w.description}
           else {op: "change", description: $w.description, fields: ($w | changed_fields($live[$j])), rule: $w} end]
        + [range(0; $live | length) as $j
           | select(any($idx[]; . == $j) | not)
           | $live[$j]
           | {op: "remove", description: (.description // "(no description)"), action: .action, enabled: (.enabled != false)}]
      )
    };

def show: if type == "string" then . else tojson end;

# Only rules.json values are printed; a live value that differs is named, not shown.
def render:
  "\(.phase): \(.live) live rule(s)\(if .exists then "" else ", no entrypoint yet" end); \(.want) in rules.json; Free limit \(.limit)",
  (.ops[]
   | if .op == "add" then
       ("  + add     \"\(.description)\" (\(.rule.action)\(if .rule.enabled == false then ", disabled" else "" end))",
        (.rule as $r | ("expression", "ratelimit", "action_parameters")
         | select($r[.] != null) | "              \(.): \($r[.] | show)"))
     elif .op == "change" then
       ("  ~ change  \"\(.description)\": \(.fields | join(", "))",
        (.rule as $r | .fields[]
         | select($r[.] != null) | "              \(.) -> \($r[.] | show)"))
     elif .op == "remove" then
       "  - remove  \"\(.description)\" (\(.action // "?")\(if .enabled then "" else ", disabled" end)); live only, its expression is not printed"
     else
       "  = same    \"\(.description)\""
     end),
  (if .reordered then "  ! order   differs from rules.json; apply sets the rules.json order (rules run top to bottom)" else empty end);

def verify_errors($want; $live):
  if ($want | length) != ($live | length)
  then ["expected \($want | length) rule(s), found \($live | length)"]
  else [range(0; $want | length) as $i
        | $want[$i] as $w
        | select(($w | same_rule($live[$i])) | not)
        | "rule \($i + 1) \"\($w.description // "")\" differs in: \($w | changed_fields($live[$i]) | join(", "))"]
  end;
JQ

die() { echo "error: $*" >&2; exit 1; }

need() { command -v "$1" > /dev/null || die "needs $1"; }

# jq with the helpers above in front of PROGRAM; the remaining arguments are
# jq options and files (jq takes options after the program too).
jqx() {
    local program=$1
    shift
    jq "$JQ_LIB"$'\n'"$program" "$@"
}

is_managed() {
    local phase
    for phase in "${PHASES[@]}"; do
        [[ $phase == "$1" ]] && return 0
    done
    return 1
}

usage() {
    sed -n '2,/^$/s/^# \{0,1\}//p' "$0" >&2
    exit 64
}

# ---------------------------------------------------------------- offline

validate() {
    local errors
    need jq
    [[ -f $RULES_FILE ]] || die "no rules file at $RULES_FILE"
    errors="$(jqx 'validation_errors | .[]' -r "$RULES_FILE")" || die "$RULES_FILE is not valid JSON"
    if [[ -n $errors ]]; then
        echo "error: rules.json is not ready to apply:" >&2
        sed 's/^/  - /' <<< "$errors" >&2
        exit 2
    fi
}

phase_body() {
    is_managed "$1" || die "unknown phase \"$1\"; managed phases: ${PHASES[*]}"
    jqx 'put_body($phase)' -c --arg phase "$1" "$RULES_FILE"
}

# A GET response file (or "none" for a 404) as {"exists": bool, "rules": [...]}.
live_doc_from() {
    if [[ $1 == none ]]; then
        echo '{"exists":false,"rules":[]}'
    else
        jq -c '{exists: true, rules: (.result.rules // [])}' "$1"
    fi
}

# plan_ops for PHASE, from a PUT body file and a live doc file.
ops_json() {
    jqx 'plan_ops($phase; .[0].rules; .[1])' -c --arg phase "$1" --slurp "$2" "$3"
}

# Prints why the live phase differs from the body, rule by rule; empty when equal.
verify_report() {
    jqx 'verify_errors(.[0].rules; .[1].rules) | .[]' -r --slurp "$1" "$2"
}

offline_live_args() {
    [[ $# -eq 2 ]] || usage
    is_managed "$1" || die "unknown phase \"$1\"; managed phases: ${PHASES[*]}"
    [[ $2 == none || -f $2 ]] || die "no such file: $2"
}

cmd_validate() {
    need jq
    validate
    jq -r '"rules.json: ok; \(.http_request_firewall_custom | length) WAF custom, \(.http_ratelimit | length) rate limiting, \(.http_request_cache_settings | length) cache rule(s) (Free limits 5, 1, 10)"' "$RULES_FILE"
}

cmd_ops() {
    offline_live_args "$@"
    need jq
    ops_json "$1" <(phase_body "$1") <(live_doc_from "$2")
}

cmd_diff() {
    cmd_ops "$@" | jqx 'render' -r
}

cmd_verify() {
    local problems
    offline_live_args "$@"
    need jq
    problems="$(verify_report <(phase_body "$1") <(live_doc_from "$2"))"
    [[ -z $problems ]] && return 0
    echo "$problems"
    return 1
}

# ---------------------------------------------------------------- the API

api_init() {
    need curl
    need jq
    need openssl
    # A secret pasted with a trailing newline would break the header.
    CF_API_TOKEN="${CF_API_TOKEN:-}"
    CF_ZONE_ID="${CF_ZONE_ID:-}"
    CF_API_TOKEN="${CF_API_TOKEN//[$'\t\r\n ']/}"
    CF_ZONE_ID="${CF_ZONE_ID//[$'\t\r\n ']/}"
    [[ -n $CF_API_TOKEN ]] || die "CF_API_TOKEN is not set: add it to the secrets of the cloudflare environment (deploy/cloudflare/README.md, Applying from GitHub Actions)"
    [[ -n $CF_ZONE_ID ]] || die "CF_ZONE_ID is not set: add it to the secrets of the cloudflare environment (deploy/cloudflare/README.md, Applying from GitHub Actions)"
    [[ $CF_ZONE_ID =~ ^[A-Za-z0-9_-]+$ ]] || die "CF_ZONE_ID has characters a zone id never has"
    case $API_BASE in
        https://*) ;;
        http://127.0.0.1:* | http://localhost:*) ;; # the CI mock only
        *) die "CF_API_BASE must be an https URL" ;;
    esac
    # openssl reads the backup passphrase from the environment.
    export CF_API_TOKEN
    umask 077
    WORK_DIR="$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/cf-rules.XXXXXX")"
    trap 'rm -rf "$WORK_DIR"' EXIT
}

retry_delay() {
    local attempt=$1 value=""
    if [[ -f $WORK_DIR/headers.txt ]]; then
        value="$(tr -d '\r' < "$WORK_DIR/headers.txt" | awk -F': *' 'tolower($1) == "retry-after" { v = $2 } END { print v }')"
    fi
    if [[ $value =~ ^[0-9]+$ ]]; then
        ((value <= 60)) || value=60
        echo "$value"
    else
        echo $((2 ** attempt))
    fi
}

# api METHOD PATH [BODY_FILE]: calls the zone's PATH; the answer lands in
# $WORK_DIR/response.json and its status in HTTP_STATUS. The token goes to curl
# on stdin, never on the command line. Rate limits (429) and server errors are
# retried with a pause; the PUTs and PATCHes here replace a whole phase or set
# a fixed value, so repeating one is safe.
api() {
    local method=$1 path=$2 body=${3:-} attempt delay
    local args=(-sS -X "$method" -o "$WORK_DIR/response.json" -D "$WORK_DIR/headers.txt" -w '%{http_code}'
        --connect-timeout 10 --max-time 60 -H @- -H 'Content-Type: application/json')
    [[ -z $body ]] || args+=(--data-binary "@$body")
    for attempt in 1 2 3 4 5; do
        : > "$WORK_DIR/response.json"
        : > "$WORK_DIR/headers.txt"
        HTTP_STATUS="$(curl "${args[@]}" "$API_BASE/zones/$CF_ZONE_ID/$path" <<< "Authorization: Bearer $CF_API_TOKEN")" || HTTP_STATUS=000
        case $HTTP_STATUS in
            429 | 5?? | 000) ;;
            *) return 0 ;;
        esac
        ((attempt < 5)) || return 0
        delay="$(retry_delay "$attempt")"
        echo "  $method /zones/<zone>/$path: HTTP $HTTP_STATUS, retrying in ${delay}s ($attempt/4)" >&2
        sleep "$delay"
    done
}

call_ok() {
    [[ $HTTP_STATUS == 2?? ]] && jq -e '.success == true' "$WORK_DIR/response.json" > /dev/null 2>&1
}

# Why the last call failed, with the zone id and the token taken out.
report_failure() {
    local messages
    messages="$(jq -r '(.errors // [])[] | "    \(.code // "-"): \(.message // "")"' "$WORK_DIR/response.json" 2> /dev/null || true)"
    messages="${messages//"$CF_ZONE_ID"/<zone>}"
    messages="${messages//"$CF_API_TOKEN"/<token>}"
    echo "error: $1: HTTP $HTTP_STATUS" >&2
    [[ -z $messages ]] || echo "$messages" >&2
    case $HTTP_STATUS in
        401 | 403) echo "  The token was refused, lacks a permission for this call, or is not scoped to this zone; the permissions are in deploy/cloudflare/README.md (Applying from GitHub Actions)." >&2 ;;
        429) echo "  Cloudflare's API rate limit: wait five minutes and run again." >&2 ;;
        000) echo "  No answer from the Cloudflare API." >&2 ;;
    esac
}

setting_path() {
    case $1 in
        tiered_caching) echo argo/tiered_caching ;;
        tiered_cache_smart_topology_enable) echo cache/tiered_cache_smart_topology_enable ;;
        *) die "unknown setting $1" ;;
    esac
}

# The live phase as {"exists", "rules"} in OUT; a 404 means no entrypoint yet.
fetch_phase() {
    local phase=$1 out=$2
    api GET "rulesets/phases/$phase/entrypoint"
    if [[ $HTTP_STATUS == 404 ]]; then
        echo '{"exists":false,"rules":[]}' > "$out"
    elif call_ok; then
        jq -c '{exists: true, rules: (.result.rules // [])}' "$WORK_DIR/response.json" > "$out" || return 1
    else
        report_failure "reading the $phase phase"
        return 1
    fi
}

fetch_setting() {
    local name=$1 path
    path="$(setting_path "$name")"
    api GET "$path"
    # Never configured on this zone: the same as off.
    if [[ $name == tiered_cache_smart_topology_enable && $HTTP_STATUS == 404 ]]; then
        echo off
        return 0
    fi
    if ! call_ok; then
        report_failure "reading $name"
        return 1
    fi
    jq -r '.result.value' "$WORK_DIR/response.json"
}

set_setting() {
    local name=$1 value=$2 path now
    path="$(setting_path "$name")"
    jq -n --arg v "$value" '{value: $v}' > "$WORK_DIR/setting.json" || return 1
    api PATCH "$path" "$WORK_DIR/setting.json"
    if ! call_ok; then
        report_failure "setting $name to $value"
        return 1
    fi
    now="$(fetch_setting "$name")" || return 1
    if [[ $now != "$value" ]]; then
        echo "error: $name reads \"$now\" after setting it to \"$value\"" >&2
        return 1
    fi
    echo "  $name: $value"
}

put_phase() {
    api PUT "rulesets/phases/$1/entrypoint" "$2"
    if ! call_ok; then
        report_failure "replacing the $1 phase"
        return 1
    fi
}

# verify_phase PHASE BODY_FILE: the live phase must equal the body, rule by rule.
verify_phase() {
    local phase=$1 body=$2 problems
    fetch_phase "$phase" "$WORK_DIR/live.json" || return 1
    problems="$(verify_report "$body" "$WORK_DIR/live.json")" || {
        echo "error: could not compare the live $phase phase" >&2
        return 1
    }
    [[ -z $problems ]] && return 0
    echo "error: the live $phase phase does not match what was sent:" >&2
    sed 's/^/  - /' <<< "$problems" >&2
    return 1
}

restore_phase() {
    local dir=$1 phase=$2 body="$WORK_DIR/restore.json"
    jqx 'restore_body($phase)' -c --arg phase "$phase" "$dir/$BACKUP_FILE" > "$body" || return 1
    put_phase "$phase" "$body" || return 1
    verify_phase "$phase" "$body" || return 1
    echo "  $phase: restored from the backup ($(jq '.rules | length' "$body") rule(s))"
}

# Puts the tiered cache settings of the backup back: switches off first, top
# down, then switches on, bottom up, since Smart topology needs Tiered Cache.
restore_settings() {
    local dir=$1 name value status=0
    for name in tiered_cache_smart_topology_enable tiered_caching; do
        value="$(jq -r --arg n "$name" '.settings[$n] // "off"' "$dir/$BACKUP_FILE")" || return 1
        if [[ $value != on ]]; then
            set_setting "$name" off || status=1
        fi
    done
    for name in "${SETTINGS[@]}"; do
        value="$(jq -r --arg n "$name" '.settings[$n] // "off"' "$dir/$BACKUP_FILE")" || return 1
        if [[ $value == on ]]; then
            set_setting "$name" on || status=1
        fi
    done
    return "$status"
}

# Needs api_init first (WORK_DIR, the token in the environment).
load_backup() {
    local dir=$1 plain="$WORK_DIR/backup-plain.json"
    if [[ ! -s $dir/$BACKUP_FILE ]]; then
        [[ -s $dir/artifact/$BACKUP_ENC ]] || die "no backup in $dir (expected $BACKUP_FILE or artifact/$BACKUP_ENC)"
        # A wrong key passes the CBC padding check about once in 256 and yields
        # garbage, so only bytes that read as JSON count as decrypted. Nothing
        # lands in $dir on a failure, so a run with the right token decrypts again.
        if ! openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:CF_API_TOKEN \
            -in "$dir/artifact/$BACKUP_ENC" -out "$plain" 2> /dev/null ||
            ! jq -e . "$plain" > /dev/null 2>&1; then
            die "cannot decrypt the backup: it was made with another CF_API_TOKEN (README, Rollback)"
        fi
        mv "$plain" "$dir/$BACKUP_FILE"
    fi
    jq -e '.format == 1 and (.phases | type == "object") and (.settings | type == "object")' "$dir/$BACKUP_FILE" > /dev/null 2>&1 ||
        die "$dir/$BACKUP_FILE is not a backup made by cf-rules.sh"
}

cmd_plan() {
    local phase name value out adds=0 changes=0 removes=0 reordered=0 settings_changes=0
    validate
    api_init
    out="$WORK_DIR/plan.txt"
    {
        # The settings come first: reading them also proves the token and the zone id.
        local settings_lines=()
        for name in "${SETTINGS[@]}"; do
            value="$(fetch_setting "$name")" || exit 1
            if [[ $value == on ]]; then
                settings_lines+=("  = $name: on")
            else
                settings_lines+=("  ~ $name: $value -> on")
                settings_changes=$((settings_changes + 1))
            fi
        done
        for phase in "${PHASES[@]}"; do
            fetch_phase "$phase" "$WORK_DIR/live-$phase.json" || exit 1
            phase_body "$phase" > "$WORK_DIR/want-$phase.json"
            ops_json "$phase" "$WORK_DIR/want-$phase.json" "$WORK_DIR/live-$phase.json" > "$WORK_DIR/ops-$phase.json"
            jqx 'render' -r "$WORK_DIR/ops-$phase.json"
            adds=$((adds + $(jq '[.ops[] | select(.op == "add")] | length' "$WORK_DIR/ops-$phase.json")))
            changes=$((changes + $(jq '[.ops[] | select(.op == "change")] | length' "$WORK_DIR/ops-$phase.json")))
            removes=$((removes + $(jq '[.ops[] | select(.op == "remove")] | length' "$WORK_DIR/ops-$phase.json")))
            if jq -e '.reordered' "$WORK_DIR/ops-$phase.json" > /dev/null; then
                reordered=$((reordered + 1))
            fi
            echo
        done
        echo "tiered cache:"
        printf '%s\n' "${settings_lines[@]}"
        echo
        if ((adds + changes + removes + reordered + settings_changes == 0)); then
            echo "plan: the zone already matches rules.json; apply would change nothing"
        else
            echo "plan: $adds rule(s) to add, $changes to change, $removes to remove, $reordered phase(s) to reorder, $settings_changes setting(s) to turn on"
        fi
    } | tee "$out"
    if [[ -n ${GITHUB_STEP_SUMMARY:-} ]]; then
        {
            echo '### Cloudflare rules: plan'
            echo '```'
            cat "$out"
            echo '```'
        } >> "$GITHUB_STEP_SUMMARY"
    fi
}

cmd_backup() {
    local dir=$1 phase name value backup
    api_init
    mkdir -p "$dir/artifact"
    backup="$dir/$BACKUP_FILE"
    jq -n --arg at "$(date -u +%Y-%m-%dT%H:%M:%SZ)" --arg run "${GITHUB_RUN_ID:-local}" \
        '{format: 1, created_at: $at, run_id: $run, phases: {}, settings: {}}' > "$backup"
    for name in "${SETTINGS[@]}"; do
        value="$(fetch_setting "$name")" || exit 1
        jq --arg n "$name" --arg v "$value" '.settings[$n] = $v' "$backup" > "$WORK_DIR/next.json"
        mv "$WORK_DIR/next.json" "$backup"
    done
    for phase in "${PHASES[@]}"; do
        fetch_phase "$phase" "$WORK_DIR/live.json" || exit 1
        jq --arg p "$phase" --slurpfile live "$WORK_DIR/live.json" '.phases[$p] = $live[0]' "$backup" > "$WORK_DIR/next.json"
        mv "$WORK_DIR/next.json" "$backup"
    done
    # Encrypted with the token: the artifact of a public repository can be
    # downloaded by anyone, and whoever holds the token can read the zone anyway.
    openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:CF_API_TOKEN \
        -in "$backup" -out "$dir/artifact/$BACKUP_ENC"
    jq -r '"backup: " + ([.phases | to_entries[] | "\(.key) \(.value.rules | length) rule(s)\(if .value.exists then "" else " (no entrypoint yet)" end)"] | join(", "))
           + "; " + ([.settings | to_entries[] | "\(.key) \(.value)"] | join(", "))' "$backup"
}

cmd_apply() {
    local dir=$1 phase name put_status done_phases=()
    validate
    api_init
    load_backup "$dir"
    for phase in "${PHASES[@]}"; do
        phase_body "$phase" > "$WORK_DIR/want.json"
        echo "$phase: replacing it with the $(jq '.rules | length' "$WORK_DIR/want.json") rule(s) of rules.json"
        put_status=""
        if put_phase "$phase" "$WORK_DIR/want.json"; then
            if verify_phase "$phase" "$WORK_DIR/want.json"; then
                echo "  $phase: live matches rules.json"
                done_phases+=("$phase")
                continue
            fi
        else
            put_status=$HTTP_STATUS
        fi
        echo "error: $phase failed; putting it back from the backup" >&2
        if ! restore_phase "$dir" "$phase"; then
            # A PUT the API refused (4xx) changed nothing.
            [[ $put_status != 4?? ]] ||
                die "the API refused the PUT, so $phase is unchanged (putting it back failed too, see above); already applied: ${done_phases[*]:-none}."
            die "RESTORE FAILED: $phase is in an unknown state. Run this workflow with mode rollback and this run's id, or check the zone's dashboard."
        fi
        die "$phase is back as it was; already applied: ${done_phases[*]:-none}. Fix rules.json and plan again, or roll back with this run's id."
    done
    echo "tiered cache: turning on Smart Tiered Cache"
    for name in "${SETTINGS[@]}"; do
        if ! set_setting "$name" on; then
            echo "error: the tiered cache settings failed; putting them back from the backup" >&2
            restore_settings "$dir" || die "RESTORE FAILED for the tiered cache settings; roll back with this run's id."
            die "the tiered cache settings are back as they were; the rule phases stay applied."
        fi
    done
    echo "apply: done; every managed phase matches rules.json and Smart Tiered Cache is on"
}

cmd_rollback() {
    local dir=$1 phase failed=()
    api_init
    load_backup "$dir"
    echo "rollback to the backup of $(jq -r '"run \(.run_id), \(.created_at)"' "$dir/$BACKUP_FILE")"
    for phase in "${PHASES[@]}"; do
        jq -e --arg p "$phase" '.phases | has($p)' "$dir/$BACKUP_FILE" > /dev/null || continue
        restore_phase "$dir" "$phase" || failed+=("$phase")
    done
    restore_settings "$dir" || failed+=("tiered cache")
    [[ ${#failed[@]} -eq 0 ]] || die "rollback incomplete, failed: ${failed[*]}"
    echo "rollback: done; the zone matches the backup"
}

main() {
    local cmd=${1:-}
    [[ $# -eq 0 ]] || shift
    case $cmd in
        validate) [[ $# -eq 0 ]] || usage; cmd_validate ;;
        body) [[ $# -eq 1 ]] || usage; need jq; phase_body "$1" ;;
        ops) cmd_ops "$@" ;;
        diff) cmd_diff "$@" ;;
        verify) cmd_verify "$@" ;;
        plan) [[ $# -eq 0 ]] || usage; cmd_plan ;;
        backup | apply | rollback)
            [[ $# -eq 1 && -n $1 ]] || usage
            "cmd_$cmd" "$1"
            ;;
        *) usage ;;
    esac
}

main "$@"
