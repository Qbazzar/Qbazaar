#!/usr/bin/env bash
# Proof for proxy.ts: against a running `next start`, the anonymous Arabic public pages carry a shared-cache
# Cache-Control and every other kind of request does not. Prints each response's cache headers, fails on any miss.
#   TARGET   origin of the served web (default http://localhost:3000)
#   AD_ID    id of an existing ad
set -u

TARGET="${TARGET:-http://localhost:3000}"
AD_ID="${AD_ID:?AD_ID is required}"
failures=0

headers() { curl -s -D - -o /dev/null "$@" | tr -d '\r' | tr 'A-Z' 'a-z'; }
cache_control() { sed -n 's/^cache-control: *//p' <<<"$1" | head -n 1; }

report() { printf '%-9s %-46s %s\n' "$1" "$2" "$3"; }
fail() { failures=$((failures + 1)); echo "::error::$1"; }

# expect_public LABEL ARGS...: a shared-cache header, and no Set-Cookie.
expect_public() {
  local label="$1"; shift
  local out cc; out="$(headers "$@")"; cc="$(cache_control "$out")"
  report PUBLIC "$label" "$cc"
  grep -Eq '^public, .*s-maxage=[0-9]+' <<<"$cc" || fail "$label should be public, got: ${cc:-none}"
  grep -q '^set-cookie:' <<<"$out" && fail "$label sets a cookie while public"
  return 0
}

# expect_private LABEL ARGS...: no shared-cache marking at all.
expect_private() {
  local label="$1"; shift
  local out cc; out="$(headers "$@")"; cc="$(cache_control "$out")"
  report PRIVATE "$label" "$cc"
  grep -Eq 'public|s-maxage' <<<"$cc" && fail "$label must not be public, got: $cc"
  return 0
}

expect_public  "/"                          "$TARGET/"
expect_public  "/ (HEAD)"                   -I "$TARGET/"
expect_public  "/ (NEXT_LOCALE=ar)"         -H 'Cookie: NEXT_LOCALE=ar' "$TARGET/"
expect_public  "/ (unrelated cookie)"       -H 'Cookie: qb_did=abc' "$TARGET/"
expect_public  "/c/cars"                    "$TARGET/c/cars"
expect_public  "/c/cars?page=2"             "$TARGET/c/cars?page=2"
expect_public  "/categories"                "$TARGET/categories"
expect_public  "/help"                      "$TARGET/help"
expect_public  "/ads/{id}"                  "$TARGET/ads/$AD_ID"

expect_private "/ (NEXT_LOCALE=en)"         -H 'Cookie: NEXT_LOCALE=en' "$TARGET/"
expect_private "/ (refresh cookie)"         -H 'Cookie: qb_refresh_token=x' "$TARGET/"
expect_private "/ (session-only cookie)"    -H 'Cookie: qb_session_only=1' "$TARGET/"
expect_private "/ (duplicate locale en,ar)" -H 'Cookie: NEXT_LOCALE=en; NEXT_LOCALE=ar' "$TARGET/"
expect_private "/ (duplicate locale ar,en)" -H 'Cookie: NEXT_LOCALE=ar; NEXT_LOCALE=en' "$TARGET/"
expect_private "/ (RSC header)"             -H 'RSC: 1' "$TARGET/"
expect_private "/ (_rsc query)"             "$TARGET/?_rsc=abc"
expect_private "/ (router prefetch)"        -H 'Next-Router-Prefetch: 1' "$TARGET/"
expect_private "/ (odd query)"              "$TARGET/?utm_source=x"
expect_private "/c/cars?page=2&x=1"         "$TARGET/c/cars?page=2&x=1"
expect_private "/ (POST)"                   -X POST "$TARGET/"
expect_private "/search"                    "$TARGET/search?q=toyota"
expect_private "/account"                   "$TARGET/account"
expect_private "/login"                     "$TARGET/login"
expect_private "/post-ad"                   "$TARGET/post-ad"
expect_private "/ads/{id}/buy"              "$TARGET/ads/$AD_ID/buy"
expect_private "/api/auth/session"          "$TARGET/api/auth/session"
expect_private "/api/auth/refresh"          -X POST "$TARGET/api/auth/refresh"

# A record that does not exist answers 404. The proxy cannot see the status, so Next keeps the public marking on
# it: the edge rule must not keep 4xx/5xx (status_code_ttl), and this only reports what the origin sends.
missing="$TARGET/ads/00000000000000000000000000"
status="$(curl -s -o /dev/null -w '%{http_code}' "$missing")"
report "STATUS" "/ads/missing" "$status"
[ "$status" = "404" ] || fail "/ads/missing should answer 404, got $status"
report "INFO" "/ads/missing (404)" "$(cache_control "$(headers "$missing")")"

[ "$failures" -eq 0 ] && echo "edge cache headers: all checks passed" || { echo "$failures check(s) failed"; exit 1; }
