#!/usr/bin/env bash
# MariaDB, the two Redis roles and Meilisearch as containers pinned to the
# server cores, with the settings of production's deploy/ files (issue #191).
# Same versions as the production box: MariaDB 10.11, Redis 7.2, Meilisearch 1.12.8.
#
#   data-services.sh up      starts them and waits until each answers
#   data-services.sh down    removes them
#
# Needs REPO (the checkout), WORK (a roomy folder for the data), SERVER_CPUS
# and MEILI_KEY in the environment.
set -euo pipefail

: "${REPO:?}" "${WORK:?}" "${SERVER_CPUS:?}"
cpus=(--cpuset-cpus "$SERVER_CPUS" --network host)

up() {
  sudo mkdir -p "$WORK"/{mariadb,redis-queue,redis-cache,meili}
  sudo chmod -R 777 "$WORK"

  # The cache role keeps its production policy (allkeys-lru, 384mb, no persistence); the paths and
  # the systemd settings in the file belong to the box, not to the container.
  grep -vE '^(include|logfile|supervised|dir|daemonize)[[:space:]]' "$REPO/deploy/redis/cache.conf" > "$WORK/cache.conf"

  docker run -d --name qb-mariadb "${cpus[@]}" \
    -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=qbazaar_app \
    -v "$WORK/mariadb:/var/lib/mysql" \
    -v "$REPO/deploy/mariadb/zz-qbazaar.cnf:/etc/mysql/conf.d/zz-qbazaar.cnf:ro" \
    mariadb:10.11 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci > /dev/null

  docker run -d --name qb-redis-queue "${cpus[@]}" \
    -v "$WORK/redis-queue:/data" -v "$REPO/deploy/redis/queue.conf:/etc/redis/queue.conf:ro" \
    redis:7.2 redis-server /etc/redis/queue.conf --dir /data --bind 127.0.0.1 --port 6379 > /dev/null

  docker run -d --name qb-redis-cache "${cpus[@]}" \
    -v "$WORK/redis-cache:/data" -v "$WORK/cache.conf:/etc/redis/cache.conf:ro" \
    redis:7.2 redis-server /etc/redis/cache.conf --dir /data > /dev/null

  docker run -d --name qb-meili "${cpus[@]}" \
    -e MEILI_ENV=production -e MEILI_MASTER_KEY="$MEILI_KEY" -e MEILI_NO_ANALYTICS=true \
    -e MEILI_HTTP_ADDR=127.0.0.1:7700 -e MEILI_DB_PATH=/meili_data/data.ms \
    -v "$WORK/meili:/meili_data" -v "$REPO/deploy/meilisearch/limits.toml:/etc/meilisearch.toml:ro" \
    getmeili/meilisearch:v1.12.8 meilisearch --config-file-path /etc/meilisearch.toml > /dev/null

  wait_for 'MariaDB' docker exec qb-mariadb healthcheck.sh --connect --innodb_initialized
  wait_for 'Redis queue' docker exec qb-redis-queue redis-cli -p 6379 ping
  wait_for 'Redis cache' docker exec qb-redis-cache redis-cli -p 6380 ping
  wait_for 'Meilisearch' curl -fsS http://127.0.0.1:7700/health
}

wait_for() {
  local name="$1"
  shift
  for _ in $(seq 1 60); do
    if "$@" > /dev/null 2>&1; then echo "$name is up"; return 0; fi
    sleep 2
  done
  echo "::error::$name did not come up"
  docker ps -a
  exit 1
}

down() {
  docker rm -f qb-mariadb qb-redis-queue qb-redis-cache qb-meili > /dev/null 2>&1 || true
}

case "${1:-}" in
  up) up ;;
  down) down ;;
  *) echo "usage: $0 up|down" >&2; exit 2 ;;
esac
