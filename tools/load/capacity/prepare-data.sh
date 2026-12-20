#!/usr/bin/env bash
# Migrates, loads the scale data and indexes it (issue #191): the reference
# data, ADS listings with about ADS x MEDIA_PER_AD photo rows, the test
# members for chat and upload, the Meilisearch index.
#
# Needs REPO, OUT (the report folder), PRIV (a folder for the users file that
# is never uploaded), MEILI_KEY, ADS, MEDIA_PER_AD, USERS. The commands run as
# APP_ENV=staging, because the fixture generator refuses production; the
# served stack runs as production.
set -euo pipefail

: "${REPO:?}" "${OUT:?}" "${PRIV:?}" "${MEILI_KEY:?}" "${ADS:?}" "${MEDIA_PER_AD:?}" "${USERS:?}"
cd "$REPO/qbazaar-api"
export APP_ENV=staging

mark() { printf '%s %s\n' "$1" "$(( $(date +%s) - started ))" >> "$OUT/timings.txt"; started=$(date +%s); }
sql() { docker exec qb-mariadb mariadb -uroot qbazaar_app -N -B -e "$1"; }
started=$(date +%s)

php artisan migrate --seed --force --no-interaction 2>&1 | tail -n 15
mark migrate_and_seed_reference_data

php artisan qbazaar:load-fixtures --ads="$ADS" --media-per-ad="$MEDIA_PER_AD" --chunk=1000 --no-interaction | tail -n 8
mark load_fixtures

mkdir -p "$PRIV"
php artisan qbazaar:load-users --count="$USERS" --file="$PRIV/k6-users.json" --no-interaction
php "$REPO/tools/load/capacity/make-photo.php" "$PRIV/photo.jpg"
# The k6 container runs as another user; the runner is thrown away after the job.
chmod a+r "$PRIV"/*
mark load_users

SCOUT_QUEUE=false php artisan scout:sync-index-settings --no-interaction > /dev/null
SCOUT_QUEUE=false php artisan scout:import 'App\Models\Ad' --no-interaction > /dev/null
mark scout_import_requests
for _ in $(seq 1 720); do
  pending=$(curl -fsS -H "Authorization: Bearer $MEILI_KEY" 'http://127.0.0.1:7700/tasks?statuses=enqueued,processing&limit=1' | python3 -c 'import json,sys; print(json.load(sys.stdin)["total"])')
  [ "$pending" = "0" ] && break
  sleep 5
done
mark meilisearch_indexing_done

sql 'ANALYZE TABLE users, business_profiles, ads, media, conversations, conversation_participants' > /dev/null
mark analyze_tables

{
  echo "ads=$(sql 'SELECT COUNT(*) FROM ads')"
  echo "ads_active=$(sql "SELECT COUNT(*) FROM ads WHERE status = 'active'")"
  echo "media=$(sql 'SELECT COUNT(*) FROM media')"
  echo "users=$(sql 'SELECT COUNT(*) FROM users')"
  echo "conversations=$(sql 'SELECT COUNT(*) FROM conversations')"
  echo "meili_documents=$(curl -fsS -H "Authorization: Bearer $MEILI_KEY" http://127.0.0.1:7700/stats | python3 -c 'import json,sys; print(sum(i["numberOfDocuments"] for i in json.load(sys.stdin)["indexes"].values()))')"
  echo "db_size_mb=$(sql "SELECT ROUND(SUM(data_length + index_length) / 1048576) FROM information_schema.tables WHERE table_schema = 'qbazaar_app'")"
} | tee "$OUT/data.txt"
