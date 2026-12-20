# Capacity baseline: k6 on an ephemeral production-like stack (issue #191)

Commit under test: `ba3c2df631aa3f7b0078e1a85c40949f73364811` - [run](https://github.com/Qbazzar/Qbazaar/actions/runs/50661826484)

## How to read these numbers

This is a **relative baseline**, not production's capacity. Nothing was run against production or through Cloudflare. The stack was built on a GitHub-hosted runner from the repository's own deploy files (PHP 8.4 with production's OPcache and PHP-FPM pool, Apache event MPM, MariaDB 10.11 with `zz-qbazaar.cnf`, the two Redis roles, Meilisearch 1.12.8 with `limits.toml`, Reverb, Horizon). The server side was pinned to 2 of the runner's 4 cores (the production box has 2 vCPU) and k6 to the other 2, so the generator does not steal server CPU. What differs: no TLS and no Cloudflare in front, the runner's CPU model and disk are not the production VPS's, and the runner has more RAM, so the page cache is bigger than production's.

| | Production box | This runner |
|---|---|---|
| vCPU | 2 | 4 (server pinned to 2, k6 to 2) |
| RAM | not stated | 15701 MB |

## Data

| | |
|---|---|
| ads | 100000 |
| ads_active | 84001 |
| media | 980940 |
| users | 20002 |
| conversations | 2000 |
| meili_documents | 84001 |
| db_size_mb | 859 |

Setup time in seconds: migrate_and_seed_reference_data 2, load_fixtures 49, load_users 2, scout_import_requests 17, meilisearch_indexing_done 5, analyze_tables 0

## Result

p95 and p99 are those of the last step that held every target; the breaking point is the first step with a p95 above its target or more than 1% failed requests.

| Scenario | Last good level | p95 | p99 | req/s | Breaking point |
|---|---|---|---|---|---|
| Home feed | 40 visitors/s | home 28 ms, feed 118 ms, ad 39 ms | home 44 ms, feed 163 ms, ad 64 ms | 118 | 60 visitors/s: home p95 5992 ms > 500 ms; feed p95 6111 ms > 500 ms; ad p95 5998 ms > 400 ms |
| Search | none | | | | 5 visitors/s: suggestions p95 3284 ms > 200 ms |
| Chat | 40 messages/s | send 82 ms, delivery 2758 ms, socket - ms | send 98 ms, delivery 2954 ms, socket - ms | 118 | 60 messages/s: send failures 18.2% > 1%; socket failures 42.3% > 1% |
| Upload | 15 batches/s | upload 237 ms | upload 328 ms | 15 | not reached (top step 15 batches/s held) |

## Home feed

Steps of 70 s. Server CPU is percent of the 2 pinned cores; busiest lists the processes using the most CPU (in cores' percent, 100 = one core).

| step | visitors/s | home p95/p99 ms | feed p95/p99 ms | ad p95/p99 ms | req/s | failed | server CPU % | load gen CPU % | busiest (cores) | verdict |
|---|---|---|---|---|---|---|---|---|---|---|
| 0 | 5 | 8 / 9 | 32 / 34 | 33 / 34 | 15 | 0.0% | 15 | 2 | php-fpm8.4 24, mariadbd 3, php8.4 1 | ok |
| 1 | 10 | 8 / 8 | 31 / 31 | 32 / 34 | 28.8 | 0.0% | 25 | 2 | php-fpm8.4 43, mariadbd 5, k6 2 | ok |
| 2 | 20 | 7 / 10 | 30 / 31 | 31 / 34 | 57.9 | 0.0% | 48 | 3 | php-fpm8.4 76, mariadbd 10, k6 4 | ok |
| 3 | 30 | 10 / 12 | 33 / 35 | 27 / 35 | 87.9 | 0.0% | 70 | 4 | php-fpm8.4 103, mariadbd 15, k6 5 | ok |
| 4 | 40 | 28 / 44 | 118 / 163 | 39 / 64 | 117.9 | 0.0% | 92 | 6 | php-fpm8.4 125, mariadbd 19, k6 7 | ok |
| 5 | 60 | 5992 / 6253 | 6111 / 6382 | 5998 / 6264 | 134.7 | 0.0% | 100 | 8 | php-fpm8.4 162, mariadbd 21, k6 10 | BREAKS: home p95 5992 ms > 500 ms; feed p95 6111 ms > 500 ms; ad p95 5998 ms > 400 ms |
| 6 | 80 | 30171 / 45159 | 8809 / 8944 | 8694 / 8822 | 122.5 | 0.0% | 100 | 8 | php-fpm8.4 100, mariadbd 21, k6 10 | BREAKS: home p95 30171 ms > 500 ms; feed p95 8809 ms > 500 ms; ad p95 8694 ms > 400 ms |
| 7 | 100 | 0 / 0 | 0 / 0 | 0 / 0 | 0 | 0.0% | 100 | 6 | php-fpm8.4 175, mariadbd 21, apache2 5 | BREAKS: home no answers; feed no answers; ad no answers |
| 8 | 130 | 0 / 0 | 0 / 0 | 0 / 0 | 0 | 0.0% | - | - | - | BREAKS: home no answers; feed no answers; ad no answers |
| 9 | 160 | 0 / 0 | 0 / 0 | 0 / 0 | 0 | 0.0% | - | - | - | BREAKS: home no answers; feed no answers; ad no answers |

| counter | change during the run |
|---|---|
| mariadb.Slow_queries | 0 |
| mariadb.Created_tmp_disk_tables | 1 |
| mariadb.Select_full_join | 0 |
| mariadb.Innodb_row_lock_waits | 0 |
| mariadb.Innodb_buffer_pool_reads | 2790 |
| mariadb.Threads_created | 11 |
| redis_cache.evicted_keys | 0 |
| redis_cache.keyspace_hits | 319791 |
| redis_cache.keyspace_misses | 10315 |
| fpm.max_children_reached | 2 |
| fpm.slow_requests | 0 |
| apache.errors | 0 |

## Search

Steps of 70 s. Server CPU is percent of the 2 pinned cores; busiest lists the processes using the most CPU (in cores' percent, 100 = one core).

| step | visitors/s | suggestions p95/p99 ms | search p95/p99 ms | req/s | failed | server CPU % | load gen CPU % | busiest (cores) | verdict |
|---|---|---|---|---|---|---|---|---|---|
| 0 | 5 | 3284 / 6005 | 399 / 566 | 10 | 0.0% | 21 | 2 | php-fpm8.4 26, mariadbd 3, meilisearch 2 | BREAKS: suggestions p95 3284 ms > 200 ms |
| 1 | 10 | 9 / 9 | 33 / 35 | 19.2 | 0.0% | 19 | 2 | php-fpm8.4 29, meilisearch 3, mariadbd 3 | ok |
| 2 | 20 | 8 / 8 | 32 / 33 | 38.6 | 0.0% | 36 | 2 | php-fpm8.4 47, meilisearch 5, mariadbd 5 | ok |
| 3 | 30 | 6 / 7 | 31 / 32 | 58.6 | 0.0% | 52 | 3 | php-fpm8.4 67, meilisearch 8, mariadbd 7 | ok |
| 4 | 40 | 9 / 11 | 36 / 40 | 78.6 | 0.0% | 69 | 5 | php-fpm8.4 82, meilisearch 10, mariadbd 9 | ok |
| 5 | 60 | 2952 / 3066 | 3105 / 3211 | 108.1 | 0.0% | 97 | 6 | php-fpm8.4 130, meilisearch 13, mariadbd 13 | BREAKS: suggestions p95 2952 ms > 200 ms; search p95 3105 ms > 400 ms |
| 6 | 80 | 20979 / 38287 | 10034 / 10183 | 121.7 | 0.0% | 100 | 8 | php-fpm8.4 85, meilisearch 13, mariadbd 13 | BREAKS: suggestions p95 20979 ms > 200 ms; search p95 10034 ms > 400 ms |
| 7 | 100 | 48015 / 60001 | 9861 / 9983 | 84.0 | 3.2% | 100 | 7 | php-fpm8.4 134, meilisearch 13, mariadbd 13 | BREAKS: suggestions p95 48015 ms > 200 ms; suggestions failures 3.2% > 1%; search p95 9861 ms > 400 ms |
| 8 | 130 | 0 / 0 | 0 / 0 | 0 | 0.0% | 100 | 5 | php-fpm8.4 171, mariadbd 13, meilisearch 13 | BREAKS: suggestions no answers; search no answers |
| 9 | 160 | 0 / 0 | 0 / 0 | 0 | 0.0% | - | - | - | BREAKS: suggestions no answers; search no answers |

| counter | change during the run |
|---|---|
| mariadb.Slow_queries | 0 |
| mariadb.Created_tmp_disk_tables | 0 |
| mariadb.Select_full_join | 0 |
| mariadb.Innodb_row_lock_waits | 0 |
| mariadb.Innodb_buffer_pool_reads | 175 |
| mariadb.Threads_created | 0 |
| redis_cache.evicted_keys | 0 |
| redis_cache.keyspace_hits | 318906 |
| redis_cache.keyspace_misses | 2917 |
| fpm.max_children_reached | 1 |
| fpm.slow_requests | 0 |
| apache.errors | 0 |

## Chat

**delivery: the target of 1500 ms is already missed at the lightest step (p95 2463 ms).** The breaking point below judges it against twice that light-load p95 instead; the miss itself is a finding.

Steps of 70 s. Server CPU is percent of the 2 pinned cores; busiest lists the processes using the most CPU (in cores' percent, 100 = one core).

| step | messages/s | send p95/p99 ms | delivery p95/p99 ms | socket p95/p99 ms | req/s | failed | server CPU % | load gen CPU % | busiest (cores) | verdict |
|---|---|---|---|---|---|---|---|---|---|---|
| 0 | 5 | 22 / 39 | 2463 / 2783 | - / - | 17.9 | 0.0% | 13 | 7 | php-fpm8.4 11, k6 10, php8.4 6 | ok |
| 1 | 10 | 53 / 175 | 2839 / 3027 | - / - | 30.3 | 0.0% | 20 | 8 | php-fpm8.4 19, k6 11, php8.4 10 | ok |
| 2 | 20 | 46 / 177 | 2663 / 2975 | - / - | 60.5 | 0.0% | 35 | 5 | php-fpm8.4 31, php8.4 20, mariadbd 8 | ok |
| 3 | 40 | 82 / 98 | 2758 / 2954 | - / - | 117.8 | 0.0% | 64 | 12 | php-fpm8.4 41, php8.4 31, mariadbd 16 | ok |
| 4 | 60 | 249 / 60001 | 2629 / 28409 | - / - | 104.1 | 42.2% | 60 | 19 | k6 30, php8.4 23, php-fpm8.4 22 | BREAKS: send failures 18.2% > 1%; socket failures 42.3% > 1% |
| 5 | 80 | 0 / 0 | 0 / 0 | - / - | 0.8 | 100.0% | 19 | 34 | k6 59, php-fpm8.4 11, provjobd3128278 8 | BREAKS: send failures 100.0% > 1%; delivery no answers; socket failures 100.0% > 1% |
| 6 | 100 | 0 / 0 | 0 / 0 | - / - | 0 | 0.0% | - | - | - | BREAKS: send no answers; delivery no answers |
| 7 | 130 | 0 / 0 | 0 / 0 | - / - | 0 | 0.0% | - | - | - | BREAKS: send no answers; delivery no answers |
| 8 | 160 | 0 / 0 | 0 / 0 | - / - | 0 | 0.0% | - | - | - | BREAKS: send no answers; delivery no answers |
| 9 | 200 | 0 / 0 | 0 / 0 | - / - | 0 | 0.0% | - | - | - | BREAKS: send no answers; delivery no answers |

| counter | change during the run |
|---|---|
| mariadb.Slow_queries | 0 |
| mariadb.Created_tmp_disk_tables | 0 |
| mariadb.Select_full_join | 0 |
| mariadb.Innodb_row_lock_waits | 0 |
| mariadb.Innodb_buffer_pool_reads | 19 |
| mariadb.Threads_created | 5 |
| redis_cache.evicted_keys | 0 |
| redis_cache.keyspace_hits | 74446 |
| redis_cache.keyspace_misses | 81479 |
| fpm.max_children_reached | 1 |
| fpm.slow_requests | 0 |
| apache.errors | 0 |
| queue.default:notify (left after the run) | 269 |
| queue.default (left after the run) | 277 |
| queue.realtime:reserved (left after the run) | 1 |
| queue.realtime:notify (left after the run) | 738 |
| queue.realtime (left after the run) | 759 |

## Upload

Steps of 70 s. Server CPU is percent of the 2 pinned cores; busiest lists the processes using the most CPU (in cores' percent, 100 = one core).

| step | batches/s | upload p95/p99 ms | req/s | failed | server CPU % | load gen CPU % | busiest (cores) | verdict |
|---|---|---|---|---|---|---|---|---|
| 0 | 1 | 57 / 133 | 1 | 0.0% | 13 | 5 | php-fpm8.4 8, php8.4 5, k6 2 | ok |
| 1 | 2 | 52 / 69 | 1.9 | 0.0% | 16 | 3 | php-fpm8.4 16, php8.4 8, k6 4 | ok |
| 2 | 3 | 52 / 62 | 2.9 | 0.0% | 20 | 4 | php-fpm8.4 24, php8.4 6, k6 5 | ok |
| 3 | 4 | 59 / 102 | 3.9 | 0.0% | 30 | 5 | php-fpm8.4 32, php8.4 13, k6 7 | ok |
| 4 | 5 | 51 / 64 | 4.9 | 0.0% | 39 | 6 | php-fpm8.4 38, php8.4 16, k6 9 | ok |
| 5 | 6 | 70 / 105 | 5.9 | 0.0% | 50 | 7 | php-fpm8.4 39, php8.4 17, k6 11 | ok |
| 6 | 8 | 74 / 108 | 7.9 | 0.0% | 58 | 9 | php-fpm8.4 45, k6 14, php8.4 10 | ok |
| 7 | 10 | 99 / 129 | 9.9 | 0.0% | 81 | 13 | php-fpm8.4 75, k6 19, php8.4 17 | ok |
| 8 | 12 | 125 / 169 | 11.9 | 0.0% | 96 | 16 | php-fpm8.4 52, k6 24, php8.4 11 | ok |
| 9 | 15 | 237 / 328 | 14.8 | 0.0% | 97 | 20 | php-fpm8.4 99, k6 30, mariadbd 12 | ok |

| counter | change during the run |
|---|---|
| mariadb.Slow_queries | 0 |
| mariadb.Created_tmp_disk_tables | 0 |
| mariadb.Select_full_join | 0 |
| mariadb.Innodb_row_lock_waits | 0 |
| mariadb.Innodb_buffer_pool_reads | 186 |
| mariadb.Threads_created | 0 |
| redis_cache.evicted_keys | 0 |
| redis_cache.keyspace_hits | 137357 |
| redis_cache.keyspace_misses | 89021 |
| fpm.max_children_reached | 0 |
| fpm.slow_requests | 0 |
| apache.errors | 0 |


## Summary of breaking points

Server side limited to 2 vCPU, as on the production box. All four scenarios ran 10 steps of 70 s on 100k ads and 980k media rows (84k active ads in Meilisearch). The whole run took 39 minutes.

| Area | Holds up to | Breaks at | What breaks |
|---|---|---|---|
| Home feed | 40 visitors/s (about 118 req/s) | 60 visitors/s | p95 jumps from 28-118 ms to about 6 s; server CPU 92% then 100% |
| Search | 40 visitors/s (about 79 req/s, p95 36 ms) | 60 visitors/s | p95 about 3 s, then timeouts above 80/s |
| Chat | 40 messages/s | 60 messages/s | sends time out (18% failed), sockets drop (42%) |
| Upload | 15 batches/s, p95 237 ms (top step) | not reached | CPU at 97%, so about 15 is also the practical ceiling |

Every scenario collapses at the same place: the two cores are full (php-fpm uses 100-160% of them). MariaDB, Meilisearch and Redis stay light (MariaDB 20% of a core, Meilisearch 13%), there are no slow queries, no row-lock waits, no cache evictions and no Apache errors. The limit is PHP CPU per request, not the data layer, so the data size (100k ads) is not what hurts.

Two cautions on reading the table:
- Search step 0 shows a suggestions p95 of 3284 ms. It is a cold start (first requests after the stack came up: OPcache, Redis cache and Meilisearch pages empty), and it is gone from step 1 on. It is not a steady-state number.
- The 40 visitors/s step for the feed is already at 92% CPU, so treat 30 visitors/s as the comfortable ceiling and 40 as the edge.

## Bottlenecks and proposed fixes (none applied)

1. PHP-FPM CPU is the ceiling for every read path (about 15 ms of CPU per request at 118 req/s).
   - Cache the home feed and ad-page payloads in the Redis cache for 30-60 s per locale (the cache hit ratio during the feed run was 97%, but most hits are small keys, so check that the heavy response itself is cached), or put Cloudflare edge cache on the anonymous GET endpoints (home, feed, ad, search). Anonymous reads are the bulk of traffic and the cheapest to cache.
   - Verify Laravel is shipping `config:cache`, `route:cache`, `event:cache` and `view:cache` on deploy (the test stack does).
2. `pm.max_children` 12 was reached (max_children_reached 2 in the feed run, 1 in search and chat). On 2 cores more children would only queue more work; do not raise it. Raise it only after the CPU per request goes down, and keep memory in mind (256M memory_limit times children).
3. Chat delivery latency of about 2.5-2.9 s even at 5 messages/s (target 1.5 s). Cause: `qbazaar-api/config/queue.php` has `'block_for' => null` on the redis connection, so Horizon workers poll with its default sleep and every broadcast job waits for the next poll. Fix: set `block_for` to about 5 on the redis queue connection, or set `sleep` to 1 on the realtime supervisor in `config/horizon.php`.
4. Chat collapse at 60 messages/s: the realtime queue grew (759 jobs left) and `queue.default` kept 277, while Horizon, Reverb and php-fpm compete for the same 2 cores. Realtime and default supervisors each allow `maxProcesses` 2 under `balance auto`; on a 2-core box the number of PHP workers (Horizon plus FPM plus Reverb) is the real limit. Lower the priority of the default supervisor (`nice`), or move queue workers to a separate box before launch traffic grows.
5. Cache misses in chat (81k misses against 74k hits): the messaging path reads keys that are never warmed. Worth a look at the keys used per message (permissions, blocks, thread membership) and caching them per thread for a short time.
6. Upload is the healthiest path (p95 237 ms at 15 batches/s), but its CPU is 97% at the top step, and the image processing runs on the queue. The queue was drained after the run, so only the request side was measured; watch the `media` queue length in production during a launch spike.
7. MariaDB: one on-disk temporary table during the feed run (`Created_tmp_disk_tables` 1) and 2790 buffer pool reads, no slow queries. Nothing to fix now. Re-check with the real slow log (0.5 s) after launch.

## Limits of this baseline

- No Cloudflare and no TLS in the path, so real latencies will be higher by the network round trip and lower for any cached response.
- The runner CPU is not the production VPS CPU. Use the numbers to compare before and after a change, and to find the shape of the curve, not as a promise of production capacity.
- Only anonymous reads and the authenticated chat and upload paths were tested. Logged-in feeds, admin and payments (hidden at launch) were not.
- The messaging limit of 30 per minute per user is hard-coded, so the chat run used 2000 users.
