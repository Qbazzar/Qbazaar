#!/usr/bin/env bash
# Proof for proxy.ts: against a running `next start`, the anonymous Arabic public pages carry a shared-cache
# Cache-Control and every other kind of request does not. Prints each response's cache headers, fails on any miss.
#   TARGET   origin of the served web (default http://localhost:3000)
#   AD_ID    id of an existing ad
set -u

TARGET="${TARGET:-http://localhost:3000}"
AD_ID="${AD_ID:?AD_ID is required}"
failures=0

# probe ARGS...: the lower-cased response headers plus a final "status: NNN" line. A curl failure is "status: 000".
probe() {
  local out rc
  out="$(curl -s -D - -o /dev/null -w 'status: %{http_code}\n' "$@")"; rc=$?
  [ "$rc" -eq 0 ] || out="status: 000"
  tr -d '\r' <<<"$out" | tr 'A-Z' 'a-z'
}
cache_control() { sed -n 's/^cache-control: *//p' <<<"$1" | head -n 1; }
status_of() { sed -n 's/^status: *//p' <<<"$1" | tail -n 1; }

report() { printf '%-9s %-46s %-4s %s\n' "$1" "$2" "$3" "$4"; }
fail() { failures=$((failures + 1)); echo "::error::$1"; }

# A real answer: three digits, not curl's 000.
real_status() { [[ "$1" =~ ^[1-5][0-9][0-9]$ ]]; }

# expect_public LABEL ARGS...: 200, a shared-cache header, and no Set-Cookie.
expect_public() {
  local label="$1"; shift
  local out cc st; out="$(probe "$@")"; cc="$(cache_control "$out")"; st="$(status_of "$out")"
  report PUBLIC "$label" "$st" "$cc"
  [ "$st" = "200" ] || fail "$label should answer 200, got ${st:-none}"
  grep -Eq '^public, .*s-maxage=[0-9]+' <<<"$cc" || fail "$label should be public, got: ${cc:-none}"
  grep -q '^set-cookie:' <<<"$out" && fail "$label sets a cookie while public"
  return 0
}

# expect_private LABEL STATUS_REGEX EMPTY ARGS...: a real status matching STATUS_REGEX and no shared-cache marking.
# EMPTY is "empty-ok" only for the answers that legitimately carry no Cache-Control (listed at the call sites);
# otherwise an absent Cache-Control fails, so an empty response can never pass by accident.
expect_private() {
  local label="$1" want="$2" empty="$3"; shift 3
  local out cc st; out="$(probe "$@")"; cc="$(cache_control "$out")"; st="$(status_of "$out")"
  report PRIVATE "$label" "$st" "$cc"
  real_status "$st" || { fail "$label got no HTTP answer (status ${st:-none})"; return 0; }
  [[ "$st" =~ ^($want)$ ]] || fail "$label should answer $want, got $st"
  [ -n "$cc" ] || [ "$empty" = "empty-ok" ] || fail "$label sent no Cache-Control"
  grep -Eq 'public|s-maxage' <<<"$cc" && fail "$label must not be public, got: $cc"
  return 0
}

expect_public  "/"                          "$TARGET/"
expect_public  "/ (HEAD)"                   -I "$TARGET/"
expect_public  "/ (NEXT_LOCALE=ar)"         -H 'Cookie: NEXT_LOCALE=ar' "$TARGET/"
expect_public  "/ (unrelated cookie)"       -H 'Cookie: qb_did=abc' "$TARGET/"
expect_public  "/c/cars"                    "$TARGET/c/cars"
expect_public  "/c/cars?page=2"             "$TARGET/c/cars?page=2"
expect_public  "/categories?page=2"         "$TARGET/categories?page=2"
expect_public  "/companies?page=2"          "$TARGET/companies?page=2"
expect_public  "/categories"                "$TARGET/categories"
expect_public  "/help"                      "$TARGET/help"
expect_public  "/ads/{id}"                  "$TARGET/ads/$AD_ID"

PAGE=200
# Empty Cache-Control is expected only on: an RSC header request (Next answers 307 to the _rsc form) and the
# /api/auth handlers answering 405/403 JSON-less errors; every other row must send one.
expect_private "/ (NEXT_LOCALE=en)"         "$PAGE" must-have -H 'Cookie: NEXT_LOCALE=en' "$TARGET/"
expect_private "/ (refresh cookie)"         "$PAGE" must-have -H 'Cookie: qb_refresh_token=x' "$TARGET/"
expect_private "/ (session-only cookie)"    "$PAGE" must-have -H 'Cookie: qb_session_only=1' "$TARGET/"
expect_private "/ (duplicate locale en,ar)" "$PAGE" must-have -H 'Cookie: NEXT_LOCALE=en; NEXT_LOCALE=ar' "$TARGET/"
expect_private "/ (duplicate locale ar,en)" "$PAGE" must-have -H 'Cookie: NEXT_LOCALE=ar; NEXT_LOCALE=en' "$TARGET/"
expect_private "/ (RSC header)"             307     empty-ok  -H 'RSC: 1' "$TARGET/"
expect_private "/ (_rsc query)"             "$PAGE" empty-ok  "$TARGET/?_rsc=abc"
expect_private "/ (router prefetch)"        "$PAGE" empty-ok  -H 'Next-Router-Prefetch: 1' "$TARGET/"
expect_private "/ (odd query)"              "$PAGE" must-have "$TARGET/?utm_source=x"
expect_private "/c/cars?page=2&x=1"         "$PAGE" must-have "$TARGET/c/cars?page=2&x=1"
expect_private "/ads/{id}?page=2"           "$PAGE" must-have "$TARGET/ads/$AD_ID?page=2"
expect_private "/help?page=2"               "$PAGE" must-have "$TARGET/help?page=2"
expect_private "/ (POST)"                   "$PAGE" must-have -X POST "$TARGET/"
expect_private "/search"                    "$PAGE" must-have "$TARGET/search?q=toyota"
expect_private "/account"                   "$PAGE" must-have "$TARGET/account"
expect_private "/login"                     "$PAGE" must-have "$TARGET/login"
expect_private "/post-ad"                   "$PAGE" must-have "$TARGET/post-ad"
expect_private "/ads/{id}/buy"              "$PAGE" must-have "$TARGET/ads/$AD_ID/buy"
expect_private "/api/auth/session"          405 empty-ok "$TARGET/api/auth/session"
expect_private "/api/auth/refresh"          403 empty-ok -X POST "$TARGET/api/auth/refresh"

# A record that does not exist answers 404. The proxy cannot see the status, so Next keeps the public marking on
# it: the edge rule must not keep 4xx/5xx (status_code_ttl). Here only the status is asserted; the header is shown.
missing="$TARGET/ads/00000000000000000000000000"
out="$(probe "$missing")"; status="$(status_of "$out")"
report "INFO" "/ads/missing (404)" "$status" "$(cache_control "$out")"
[ "$status" = "404" ] || fail "/ads/missing should answer 404, got ${status:-none}"

# Same for a category and a help article that do not exist: they must not be stored as pages.
for missing_path in "/c/does-not-exist-zz9" "/help/articles/does-not-exist-zz9"; do
  out="$(probe "$TARGET$missing_path")"; status="$(status_of "$out")"
  report "INFO" "$missing_path (404)" "$status" "$(cache_control "$out")"
  [ "$status" = "404" ] || fail "$missing_path should answer 404, got ${status:-none}"
done

[ "$failures" -eq 0 ] && echo "edge cache headers: all checks passed" || { echo "$failures check(s) failed"; exit 1; }
