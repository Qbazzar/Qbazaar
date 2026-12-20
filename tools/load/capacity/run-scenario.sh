#!/usr/bin/env bash
# One capacity scenario against the local stack (issue #191): k6 on the load
# cores, a CPU sampler beside it, and before/after counters of the server
# (MariaDB, Redis, PHP-FPM, queue depth) so the report can say what gave out.
#
#   run-scenario.sh feed|search|chat|upload
#
# Needs REPO, OUT, PRIV, LOAD_CPUS, SERVER_CPUS, K6_IMAGE, STEP_SECONDS; optional
# RATES_<SCENARIO>, SOCKETS_MAX, IMAGES_PER_BATCH. A failed threshold is the
# normal end of a climb, so the exit code of k6 does not fail the step.
set -uo pipefail

scenario="${1:?scenario}"
: "${REPO:?}" "${OUT:?}" "${PRIV:?}" "${LOAD_CPUS:?}" "${SERVER_CPUS:?}" "${K6_IMAGE:?}" "${STEP_SECONDS:?}"

sql() { docker exec qb-mariadb mariadb -uroot -N -B -e "$1"; }

counters() {
  sql "SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_created','Slow_queries','Created_tmp_disk_tables','Select_full_join','Innodb_row_lock_waits','Innodb_buffer_pool_reads','Innodb_buffer_pool_read_requests','Handler_read_rnd_next','Aborted_connects','Max_used_connections')" | sed 's/^/mariadb./; s/\t/=/'
  docker exec qb-redis-cache redis-cli -p 6380 info stats | tr -d '\r' | grep -E '^(evicted_keys|keyspace_hits|keyspace_misses|total_commands_processed):' | sed 's/^/redis_cache./; s/:/=/'
  docker exec qb-redis-queue redis-cli -p 6379 info stats | tr -d '\r' | grep -E '^(total_commands_processed):' | sed 's/^/redis_queue./; s/:/=/'
  echo "fpm.max_children_reached=$(sudo grep -c 'max_children' /var/log/php8.4-fpm.log 2> /dev/null || echo 0)"
  echo "fpm.slow_requests=$(sudo grep -c 'executing too slow' /var/log/php8.4-fpm-slow.log 2> /dev/null || echo 0)"
  echo "apache.errors=$(sudo grep -c -E '\[(error|crit)\]' /var/log/apache2/qbazaar-error.log 2> /dev/null || echo 0)"
}

queue_depth() {
  for key in $(docker exec qb-redis-queue redis-cli -p 6379 --scan --pattern '*queues:*' | tr -d '\r'); do
    type=$(docker exec qb-redis-queue redis-cli -p 6379 type "$key" | tr -d '\r')
    case "$type" in
      list) size=$(docker exec qb-redis-queue redis-cli -p 6379 llen "$key" | tr -d '\r') ;;
      zset) size=$(docker exec qb-redis-queue redis-cli -p 6379 zcard "$key" | tr -d '\r') ;;
      *) continue ;;
    esac
    echo "queue.${key##*queues:}=$size"
  done
}

slow_log() { docker exec qb-mariadb sh -c 'wc -c < /var/lib/mysql/qbazaar-slow.log 2> /dev/null || echo 0' | tr -d '[:space:]'; }

rates_var="RATES_${scenario^^}"
extra=()
[ -n "${!rates_var:-}" ] && extra+=(-e "RATES=${!rates_var}")

counters > "$OUT/$scenario-server-before.txt"
slow_before=$(slow_log)
python3 "$REPO/tools/load/capacity/sample.py" "$OUT/$scenario-cpu.jsonl" "$SERVER_CPUS" "$LOAD_CPUS" 5 &
sampler=$!

echo "::group::k6 $scenario"
docker run --rm --network host --cpuset-cpus "$LOAD_CPUS" \
  -v "$REPO/tools/load/k6:/scripts:ro" -v "$OUT:/out" -v "$PRIV:/fixtures:ro" \
  -e SCENARIO="$scenario" -e BASE_URL=http://127.0.0.1 -e WS_URL=ws://127.0.0.1 -e REVERB_KEY \
  -e USERS_FILE=/fixtures/k6-users.json -e IMAGE_FILE=/fixtures/photo.jpg -e OUT_DIR=/out \
  -e STEP_SECONDS -e SOCKETS_MAX -e IMAGES_PER_BATCH "${extra[@]}" \
  "$K6_IMAGE" run --no-color --quiet /scripts/capacity.js
echo "k6 exit code: $?"
echo "::endgroup::"

kill "$sampler" 2> /dev/null
wait "$sampler" 2> /dev/null
counters > "$OUT/$scenario-server-after.txt"
queue_depth > "$OUT/$scenario-queues.txt"
docker exec qb-mariadb sh -c "tail -c +$((slow_before + 1)) /var/lib/mysql/qbazaar-slow.log 2> /dev/null" > "$OUT/$scenario-slow.log" || true
echo "$scenario done; queues after the run:"
cat "$OUT/$scenario-queues.txt"
exit 0
