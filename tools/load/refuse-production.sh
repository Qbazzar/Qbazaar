#!/usr/bin/env bash
# Refuses a production target for a load test (OPS-18.17): the shell twin of
# tools/load/k6/lib/target.js, run by the staging workflow before k6 starts.
# Production is every host in the qbazaar.qa zone and every PROD_HOSTS entry
# (comma-separated; ".example.com" also covers its subdomains). Nothing here
# switches it off.
#
#   PROD_HOSTS="origin.example" tools/load/refuse-production.sh BASE_URL "$BASE_URL" 'https?'
#
# Exits 0 for a staging URL, 1 for production or a URL it cannot read.
set -euo pipefail

readonly PRODUCTION_ZONE='qbazaar.qa'

# Scheme, user info, then a bracketed IPv6 address or everything up to the
# port or path; lower case, without a trailing dot.
host_of() {
  local rest="${1#*://}"
  rest="${rest%%[/?#]*}"
  rest="${rest##*@}"
  if [[ "$rest" == \[* ]]; then
    rest="${rest#\[}"
    rest="${rest%%]*}"
  else
    rest="${rest%%:*}"
  fi
  rest="${rest,,}"
  while [[ "$rest" == *. ]]; do rest="${rest%.}"; done
  printf '%s' "$rest"
}

is_production() {
  local host="$1" entry
  local -a entries=()

  if [[ "$host" == "$PRODUCTION_ZONE" || "$host" == *".$PRODUCTION_ZONE" ]]; then
    return 0
  fi

  IFS=',' read -ra entries <<< "${PROD_HOSTS:-}"
  for entry in "${entries[@]}"; do
    entry="${entry//[[:space:]]/}"
    entry="${entry,,}"
    while [[ "$entry" == ?*. ]]; do entry="${entry%.}"; done
    [[ -n "$entry" ]] || continue
    if [[ "$entry" == .* ]]; then
      [[ "$host" == "${entry#.}" || "$host" == *"$entry" ]] && return 0
    elif [[ "$host" == "$entry" ]]; then
      return 0
    fi
  done

  return 1
}

main() {
  local name="${1:?usage: refuse-production.sh NAME URL [SCHEMES]}" url="${2:-}" schemes="${3:-https?|wss?}" host

  if [[ ! "$url" =~ ^($schemes):// ]]; then
    echo "::error::$name must be a $schemes:// URL, got \"$url\""
    return 1
  fi

  host="$(host_of "$url")"
  if [[ -z "$host" ]]; then
    echo "::error::$name has no host: $url"
    return 1
  fi

  if is_production "$host"; then
    echo "::error::$name points at $host, a production host. Load tests run against staging only (DOCS/LOAD-TEST.md)."
    return 1
  fi

  echo "$name: $host"
}

main "$@"
