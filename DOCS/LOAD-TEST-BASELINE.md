# Capacity baseline (OPS-18.17): template

Copy this file into the PR that closes OPS-18.17 (or to `DOCS/LOAD-TEST-BASELINE-<date>.md`) and fill it in after the runs in [LOAD-TEST.md](LOAD-TEST.md). Leave a cell empty rather than guess.

## The setup

| | |
|---|---|
| Date | |
| Staging box | plan, vCPU, RAM, disk (must match production) |
| Commit under test | |
| Route | through Cloudflare / straight to the origin |
| Load generator | where, vCPU, peak CPU during the runs |
| Data | `qbazaar:load-fixtures` options; `COUNT(*)` of ads, media, users; Meilisearch documents |
| Staging overrides | rate-limit keys, `REVERB_APP_MAX_CONNECTIONS`, anything else changed from production |

## Public paths (`mix.js`)

Load profile, `VUS=` ___, `DURATION=` ___ (from the summary, `http_req_duration{name:…}`):

| Endpoint | requests | p50 | p95 | p99 | target p95 | errors |
|---|---|---|---|---|---|---|
| home | | | | | 500 ms | |
| categories | | | | | 300 ms | |
| category | | | | | 400 ms | |
| listing | | | | | 600 ms | |
| listing_filtered | | | | | 800 ms | |
| suggestions | | | | | 250 ms | |
| search | | | | | 500 ms | |
| search_filtered | | | | | 600 ms | |
| ad | | | | | 400 ms | |
| similar | | | | | 500 ms | |
| view | | | | | 300 ms | |
| seller_profile | | | | | 400 ms | |
| seller_ads | | | | | 500 ms | |
| seller_reviews | | | | | 400 ms | |
| companies | | | | | 500 ms | |
| signed in (me, account_summary, unread, favorites, conversations, home_member) | | | | | | |

Throughput at the held peak: ___ requests/s, `http_req_failed` ___, `rate_limited` ___.

## Breaking point (`mix.js`, stress)

| Stage | VUs | requests/s | p95 (all) | errors | thresholds |
|---|---|---|---|---|---|
| 0 | 0.5 × VUS | | | | ✓ / ✗ |
| 1 | 1 × VUS | | | | |
| 2 | 2 × VUS | | | | |
| 3 | 3 × VUS | | | | |
| 4 | 4 × VUS | | | | |

Breaking point: stage ___ (___ VUs, ___ requests/s). What gave out first (CPU, FPM workers, MariaDB threads, Meilisearch, Redis, the network): ___

## Sockets (`sockets.js`)

| | value |
|---|---|
| Peak sockets held (`SOCKETS`, profile) | |
| `ws_connecting` p95 | |
| `pusher_established_ms` p95 | |
| `pusher_subscribe_ms` p95 | |
| `pusher_subscribed` / `socket_held` | |
| `pusher_errors` by code | |
| Breaking point (stress stage, sockets) | |
| What gave out first (file descriptors, Apache workers, Reverb CPU, memory) | |

## Chat and uploads (`chat.js`, `upload.js`)

| Path | rate | p50 | p95 | p99 | errors | breaking point |
|---|---|---|---|---|---|---|
| chat send | | | | | | |
| chat delivery (send to socket) | | | | | | |
| upload batch | | | | | | |

## Soak (`mix.js`, soak)

| | start | end |
|---|---|---|
| p95 (all) | | |
| PHP-FPM memory | | |
| MariaDB memory, Threads_connected | | |
| Redis memory | | |
| Queue wait (`media`, `realtime`) | | |

Drift or leaks seen: ___

## The server during the peak

| Resource | peak | limit | notes |
|---|---|---|---|
| CPU (all cores, steal) | | | |
| Memory, swap | | | |
| PHP-FPM workers in use | | `pm_max_children` | |
| MariaDB Threads_running, buffer-pool hit rate | | | |
| Slow queries (new ones, with plans) | | | |
| Redis memory, evictions | | | |
| Meilisearch CPU | | | |
| Established sockets (`ss -s`) | | | |
| Longest queue wait (Horizon) | | | |

## Decisions

What changes because of these numbers (FPM pool size, MariaDB buffers, Reverb proxy and limits, Meilisearch limits, cache TTLs, indexes), each with its PR:

-
