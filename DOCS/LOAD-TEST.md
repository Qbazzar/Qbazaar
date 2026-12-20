# Load test (OPS-18.17)

How to find the capacity of the stack before launch: the p95 latency of each critical path, the load at which it breaks, and what gives out first. Everything here runs against **staging only**.

| Piece | Where | What it does |
|---|---|---|
| `mix.js` | `tools/load/k6/` | Visitors walking the public read paths with think time and a weighted mix: home feed, categories, listings with filters, keyword search, an ad (with similar ads and the view), a seller's page. An optional signed-in scenario reads the account pages. |
| `sockets.js` | `tools/load/k6/` | Concurrent Reverb sockets: connect with the Pusher protocol, subscribe to a public channel, hold N sockets. |
| `browse.js`, `search.js`, `chat.js`, `upload.js` | `tools/load/k6/` | Arrival-rate scripts per path (feed, search, chat delivery time, photo uploads). They need pre-issued test users (section 3). |
| `lib/target.js`, `lib/profiles.js` | `tools/load/k6/lib/` | The production guard, and the smoke / load / stress / soak shapes of `mix.js` and `sockets.js`. |
| `qbazaar:load-fixtures` | `qbazaar-api` | Scale data for staging: 100k ads, about 1M media rows, users and sellers in proportion. |
| Load test workflows | `.github/workflows/load-test.yml`, `load-test-staging.yml` | A smoke run on every pull request that touches the kit; a run against staging started by hand. |
| Baseline template | [LOAD-TEST-BASELINE.md](LOAD-TEST-BASELINE.md) | Where the numbers of a run are recorded. |

## 0. Never production

A load test against production slows every real user down and can page the owner. Three locks keep it off:

- **k6** (`lib/target.js`): `BASE_URL` and `WS_URL` come only from the environment, and every host in the `qbazaar.qa` zone (`qbazaar.qa`, `api.qbazaar.qa`, `cdn.`, any other subdomain) is refused before the first request, together with every entry of `PROD_HOSTS` (a comma-separated list for names or addresses the repo cannot know, such as the origin server's address; `.example.com` also covers its subdomains). `ALLOW_PRODUCTION=yes` would switch this off. **Never set it.**
- **The staging workflow** refuses the same zone and the `LOAD_PROD_HOSTS` repository variable before k6 starts (`tools/load/refuse-production.sh`), and never passes `ALLOW_PRODUCTION`.
- **The generator** (`qbazaar:load-fixtures`) refuses `APP_ENV=production` and has no flag to override it.

## 1. The staging box

A copy of the production box, never production itself:

1. Snapshot the production VPS in the hosting panel and create a new VPS of the **same plan** from it (same CPU, RAM and disk, or the numbers mean nothing). Give it its own hostnames on a domain that is not `qbazaar.qa`, its own certificates, and `APP_ENV=staging`.
2. On the copy, before anything else: remove the production deploy key from `~qbazaar/.ssh/authorized_keys` (GitHub Actions must never deploy there), empty every integration secret (SMS, mail, push: a test sends thousands of messages), point `MEDIA_DISK` at a staging bucket or the local disk, and turn off the backup cron.
3. Route the test the way users come: through Cloudflare for one run (a proxied staging hostname) and straight to the box for the others, so Cloudflare's share and the origin's share can be told apart.
4. Set these in the staging `.env`, then `php artisan config:cache` and reload PHP-FPM, Reverb and Horizon:

| Key | Staging value | Why |
|---|---|---|
| `API_GUEST_REQUESTS_PER_MINUTE` | `100000` | One load generator is one IP. The guest limit (300/min per IP) would answer instead of the server. |
| `SEARCH_REQUESTS_PER_MINUTE` | `100000` | The same for search (60/min per IP or user). |
| `API_REQUESTS_PER_MINUTE` | `100000` | The signed-in scenario shares one account (120/min per user). |
| `AUTH_NEW_DEVICE_CHECK_ENABLED` | `false` | Otherwise the k6 sign-in stops at the new-device check (HTTP 202). |
| `REVERB_APP_MAX_CONNECTIONS` | unset (remove the line; never set it empty) | No cap, so the test finds the box's limit rather than the setting's. Put the production value back for a run that checks it. |
| `REVERB_ALLOWED_ORIGINS` | `*`, or pass `WS_ORIGIN` | Reverb answers `4009` to an origin it does not allow. |

These keys exist for staging; production keeps the defaults. Note the staging `REVERB_APP_KEY` (public: the web bundle carries it) for `sockets.js`.

## 2. Data: 100k ads and 1M media rows

The point is table, index and search sizes like a busy launch year, so query plans, Meilisearch and the caches behave as they will.

```bash
qbazaar$ php artisan migrate --seed --force   # reference data (categories, places) on a fresh staging database
qbazaar$ php artisan qbazaar:load-fixtures      # 100k ads, 20k users, about 1M media rows
```

| Option | Default | |
|---|---|---|
| `--ads` | `100000` | listings, up to 2M |
| `--users` | ads / 5 | members; the first `--business-share` of them are verified businesses with a business profile |
| `--media-per-ad` | `10` | average photos per listing (1 to 2 × average − 1 each, at most 10 on average) |
| `--business-share` | `0.1` | share of members that are businesses |
| `--seed` | `974` | the random seed: the same seed and run give the same rows and ids |
| `--run` | `1` | 1 to 9: a second, independent data set beside the first |
| `--chunk` | `1000` | rows per insert and per transaction |

What it writes, and what it does not:

- **Members** `load{run}.u{index}@load-test.invalid` (a reserved domain, so no mail can go out), phones `+9742{run}{6 digits}`, all verified, with one random password nobody knows (they cannot sign in); business profiles for the business share.
- **Listings** in the categories and places of the reference data, Arabic and English titles from the demo catalogue, about 86% active, 5% sold, 5% expired, 2% pending and 2% draft, 3% featured; sellers skewed so a few have many listings, as on a real marketplace. `users.active_ads_count` is recounted at the end.
- **Media rows** (`media` table, collection `images`) that point at eight placeholder file names. No file is written and no conversion runs, so image URLs answer 404 on staging. The API never reads the files, so its numbers are unaffected; if the web front end is load-tested against this data, add a staging-only rewrite that serves one placeholder for any missing media path.
- Plain chunked inserts, one transaction per chunk: no model events, no observers, no notifications and no per-row Scout sync.
- **Resumable**: if it stops (a timeout, a closed terminal), run the same command again. It finds the rows already there by their ids and writes only the missing ones. Running it with another `--seed` on a run that exists is refused; use another `--run` instead.

Then index and analyse, once:

```bash
qbazaar$ php artisan scout:sync-index-settings
qbazaar$ php artisan scout:import "App\Models\Ad"
qbazaar$ curl -s http://127.0.0.1:7700/tasks?statuses=enqueued,processing\&limit=1   # wait until "total" is 0 (add the Meilisearch key header)
MariaDB> ANALYZE TABLE users, business_profiles, ads, media;
```

Check: `SELECT COUNT(*) FROM ads` ≈ 100 000, `SELECT COUNT(*) FROM media` ≈ 1 000 000, and Meilisearch's `numberOfDocuments` matches the live ads. Staging is disposable: to start over, restore the snapshot.

## 3. Test users for `chat.js` and `upload.js`

The API limits each user (120 requests/min, 30 messages/min, 20 uploads/min), so chat and upload load must come from many users. `mix.js` and `sockets.js` do not need this. Create the tokens on staging only and write them to a file that never leaves the test machine:

```bash
qbazaar$ php artisan tinker --execute='
  $rows = App\Models\User::query()->limit(2100)->get()->reject(fn ($u) => $u->isStaff())->take(2000)->map(fn ($u) => [
      "token" => $u->createToken("k6")->plainTextToken,
      "user_id" => $u->id,
      "conversation_id" => DB::table("conversation_participants")->where("user_id", $u->id)->value("conversation_id"),
      "ad_id" => $u->ads()->where("status", "draft")->value("id"),
  ])->values();
  file_put_contents(storage_path("app/k6-users.json"), $rows->toJson());'
```

A sketch, not a tested command: users need a conversation for `chat.js` and a draft ad of their own for `upload.js` (the demo data from `php artisan qbazaar:demo` has both). Copy `k6-users.json` to the test machine, delete it from the server, and revoke the tokens after the run (`DELETE FROM personal_access_tokens WHERE name = 'k6'`). Rule of thumb: twice the peak arrival rate in users for `search.js`, 4 × `MSG_RATE` users with a conversation for `chat.js`.

## 4. Running

Run k6 (0.54 or later) from a machine with a good uplink close to the server (another VPS in the same region), never from the server itself. Start every session with a smoke run: it proves the target, the data and the script in a minute.

```bash
export BASE_URL=https://api.staging.example WS_URL=wss://ws.staging.example
cd tools/load/k6
k6 run -e PROFILE=smoke mix.js                                       # setup check
k6 run -e PROFILE=load -e VUS=300 --summary-export=mix-load.json mix.js
k6 run -e PROFILE=stress -e VUS=300 --summary-export=mix-stress.json mix.js
k6 run -e PROFILE=soak -e VUS=200 -e SOAK_DURATION=3h mix.js
k6 run -e PROFILE=load -e REVERB_KEY=<staging REVERB_APP_KEY> -e SOCKETS=3000 sockets.js
```

| Profile | Shape |
|---|---|
| `smoke` (default) | a few VUs for a few iterations; every journey and branch in turn, so one short run touches every endpoint; latency targets × 10 |
| `load` | ramps to `VUS` over 5 minutes, holds it for `DURATION` (20m), ramps down |
| `stress` | steps of 0.5, 1, 2, 3 and 4 × `VUS`; each step has its own thresholds (section 5) |
| `soak` | holds `VUS` for `SOAK_DURATION` (2h) to surface leaks, growing queues and slow drifts |

Knobs, all optional: `STAGES` (`"100:5m,400:10m,0:2m"` replaces the ramp), `THRESHOLD_SCALE` (stretches every latency target, e.g. `2` through Cloudflare from far away), `THINK_MIN` / `THINK_MAX` / `THINK_SCALE` (seconds between steps, 2 to 8), `WEIGHTS` (`home:25,category:25,search:20,ad:20,seller:10`), `SEARCH_TERMS`, `FEED_PAGES`, `LOCALE`; for `sockets.js`: `SOCKETS`, `HOLD_SECONDS` (300), `WS_CHANNEL` (`load-test`), `WS_ORIGIN`, `PING_SECONDS`.

**Signed in.** `mix.js` adds a members scenario (`SIGNED_IN_SHARE` of the VUs, 0.1) when `LOAD_EMAIL` and `LOAD_PASSWORD` hold a **staging** account that signs in with a password. Pass them through the environment only, never a file, a script or the command line:

```bash
read -r LOAD_EMAIL && read -rs LOAD_PASSWORD && export LOAD_EMAIL LOAD_PASSWORD
k6 run -e PROFILE=load mix.js
unset LOAD_EMAIL LOAD_PASSWORD
```

**The older scripts** (`browse.js`, `search.js`, `chat.js`, `upload.js`) use arrival rates: `PROFILE=smoke` runs one VU, `RATE_STAGES=50:2m,200:5m` sets the ramp, and they need `USERS_FILE` (section 3); `chat.js` also `REVERB_KEY`, `SOCKETS` and `MSG_RATE`, `upload.js` `IMAGE_FILE`.

**From GitHub.** Actions → Load test (staging) → Run workflow (one run at a time), with the staging `base_url` (and `ws_url` for sockets), a profile and a script. The summary is uploaded as an artifact. The run uses the repository variables `LOAD_PROD_HOSTS` (refused hosts) and `LOAD_TEST_REVERB_KEY`, and the optional secrets `LOAD_TEST_EMAIL` / `LOAD_TEST_PASSWORD` for the signed-in scenario. A GitHub runner has a few cores and sits far from the server: use it for smoke and moderate load runs; run stress and thousands of sockets from a VPS near staging.

**On every pull request** that touches the kit, the Load test workflow boots the API in the job (SQLite, a small `qbazaar:load-fixtures` set, Meilisearch, Reverb) and runs both scripts' smoke profile, so a broken endpoint, script or generator shows before merge.

## 5. Reading the results

k6 ends with a summary; each threshold is marked ✓ or ✗ and the exit code is non-zero if any failed.

- `http_req_duration{name:…}`: p95 per endpoint, the main number. Targets are in `ENDPOINT_P95` at the top of `mix.js` (home 500 ms, listing 600 ms, search 500 ms, ad 400 ms, ...).
- `http_req_failed` (under 1%) and `checks` (over 99%): wrong statuses.
- `rate_limited`: any 429. A non-zero count means the staging limits were not raised (section 1), not a capacity problem.
- **Stress**: every request carries `stage:0`, `stage:1`, ... and each stage has its own `http_req_duration` p95 and `http_req_failed` thresholds. The first stage whose thresholds fail is the breaking point; its VU count is that stage's target (0.5, 1, 2, 3, 4 × `VUS`).
- **Sockets**: `ws_connecting` (TCP + TLS + upgrade), `pusher_established_ms`, `pusher_subscribe_ms`, `pusher_subscribed` (share that got a subscription), `socket_held` (share held for the full `HOLD_SECONDS`), `pusher_errors` (tagged with `code`: `4100` is over capacity, `4001` an unknown key, `4009` an origin not allowed) and `socket_errors`.
- `--summary-export=file.json` keeps the numbers; the workflow uploads it.
- Watch the load generator too: if its CPU passes about 80%, the numbers measure the generator, not the server. Split the run over two machines.

## 6. What to watch on the server

During each run, in separate terminals on staging:

| What | Command | Look for |
|---|---|---|
| Sockets and connections | `ss -s`, `ss -tn state established '( sport = :8080 )' \| wc -l` | established count follows `SOCKETS`; TIME-WAIT pile-ups |
| CPU, memory, swap | `top` (or `htop`), `vmstat 5` | CPU steal, load above the core count, any swap |
| Reverb | `journalctl -u qbazaar-reverb -f` | errors, restarts, `Too many open files` (LimitNOFILE, OPS-18.14) |
| Horizon and queues | `journalctl -u qbazaar-horizon -f`, the Horizon dashboard | queue wait times (`media`, `realtime`), failed jobs |
| MariaDB | `tail -f /var/lib/mysql/qbazaar-slow.log`, `mysqladmin processlist`, `SHOW GLOBAL STATUS LIKE 'Threads_running'` | new slow queries and their plans, threads piling up |
| PHP-FPM | the pool's slowlog (`deploy/php/api.php-fpm.yaml`), the FPM error log | `pm.max_children` reached, slow requests |
| Redis | `redis-cli info stats`, `redis-cli info memory` | evictions, memory near the limit |
| Meilisearch | `top -p $(pgrep meilisearch)` | CPU during search-heavy steps |
| Readiness | `curl -s https://<API_HOST>/api/v1/health/ready` | every dependency still `ok` |

Afterwards: `deploy/scripts/mysql-slow-digest.sh` for the slow log summary.

## 7. Recording the baseline

Copy [LOAD-TEST-BASELINE.md](LOAD-TEST-BASELINE.md) into the PR that closes OPS-18.17 and fill it in. The numbers feed back into `deploy/php/api.php-fpm.yaml`, `deploy/mariadb/zz-qbazaar.cnf`, the Reverb limits (OPS-18.14) and steps 4, 5, 6 and 8 of [M5-LAUNCH-RUNBOOK.md](M5-LAUNCH-RUNBOOK.md).

## 8. Capacity run on a throwaway stack (issue #191)

When there is no staging box, the workflow **Load test (capacity baseline)** builds a production-like stack inside a GitHub runner and climbs each critical path until it breaks. Nothing touches production or Cloudflare, and no synthetic data reaches production.

- **Stack** (`tools/load/capacity/`): PHP 8.4 with production's OPcache file and PHP-FPM pool behind Apache's event MPM, MariaDB 10.11 with `deploy/mariadb/zz-qbazaar.cnf`, the queue and cache Redis roles (`deploy/redis/`), Meilisearch 1.12.8 with `deploy/meilisearch/limits.toml`, Reverb with a raised file limit, Horizon with production's supervisors. The server side is pinned to 2 cores (the production box has 2 vCPU, 7.9 GB RAM) and k6 to the other 2.
- **Data**: `qbazaar:load-fixtures` (100k listings, about 1M media rows, bulk inserts), `qbazaar:load-users` (2000 members with a token, a conversation and a draft listing), then the Meilisearch import. Photos are uploaded to the local disk; nothing goes to R2.
- **Scenarios** (`tools/load/k6/capacity.js`, one per run of `SCENARIO`): `feed` (home, a feed page, an ad), `search` (suggestions and a search), `chat` (sockets that connect and subscribe, plus messages through the API, and the send-to-socket delivery time), `upload` (multipart photo batches). Each climbs ten steps of 70 s. A step breaks when a p95 passes its target or more than 1% of requests fail; the first such step is the breaking point.
- **Report**: `report.md` in the run's artifact (and in the job summary): p95 and p99 per step, requests per second, server CPU and the busiest processes per step, counters (tmp tables, buffer pool reads, evictions, FPM `max_children` warnings, queue depth left) and the slowest statements of the MariaDB slow log. The runner is not the production VPS, so read the numbers as a baseline to compare against, not as production's capacity.

Run it from Actions → Load test (capacity baseline) → Run workflow. Tick `smoke` first: it uses 2000 listings and two short steps per scenario, and proves the pipeline in about 20 minutes. The full run takes about 90 minutes. The report's findings belong in `qbazaar-contracts/reports/`.
