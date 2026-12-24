# QBazaar — Production Deploy

> **Production today (since 2026-10-06):** the Hostinger VPS `<server-hostname>` in Mumbai (`<SERVER_IPV4>`, AlmaLinux 9), cPanel user `qbazaar`, repo clone at `/home/qbazaar/qbazaar`. The real hostname and IPv4 addresses are not kept in this public repo: see the private ops notes or the Hostinger panel.
> Web: `https://qbazaar.qa` (`www.` redirects to it) · API + admin: `https://api.qbazaar.qa` · WebSocket: `wss://api.qbazaar.qa/app`. DNS and the proxy are on Cloudflare; the origin has AutoSSL certificates.
> The Kuala Lumpur box (`<OLD_SERVER_IPV4>`, sslip.io names) and the old `fleeteye` server are retired. The rest of the Cloudflare work (firewall to Cloudflare only, WAF, `cdn.`) is `OPS-18.9` in [MILESTONES-V2.md](../qbazaar-contracts/MILESTONES-V2.md).

First-time setup of this server is in [NEW-SERVER-RUNBOOK.md](NEW-SERVER-RUNBOOK.md). [CPANEL-FLEETEYE-RUNBOOK.md](CPANEL-FLEETEYE-RUNBOOK.md) (Arabic) is the older runbook for the retired server. Promoting `main` to `production`: follow [DEPLOY-CHECKLIST.md](DEPLOY-CHECKLIST.md). This file covers the day-to-day flow.

## Branches and workflows

| Branch | Purpose |
|--------|---------|
| `main` | Development. CI (`.github/workflows/ci.yml`: Pint + PHPStan + Pest for the API) runs on every push and PR. |
| `production` | What is live. A push here deploys. |

Promote with `git switch production && git merge --ff-only main && git push origin production`, or run a deploy workflow by hand (`workflow_dispatch`).

| Workflow | Runs when | Does |
|----------|-----------|------|
| `deploy-api.yml` | Push to `production` touching `qbazaar-api/**`, `deploy/**` or the workflow | Runs `ci.yml` first; if it passes, SSH → `deploy/` to the release → `deploy/scripts/deploy-api.sh` |
| `deploy-web.yml` | Push to `production` touching `qbazaar-web/**`, `deploy/**` or the workflow | Runs `web-ci.yml` first; if it passes, SSH → `deploy/` to the release → `deploy/scripts/deploy-web.sh` |

Changes that only touch `qbazaar-contracts/`, `DOCS/` or the READMEs don't deploy.

**Repository secrets** (`Settings → Secrets and variables → Actions`): `DEPLOY_HOST`, `DEPLOY_USER` (`qbazaar`), `DEPLOY_PORT`, `DEPLOY_SSH_KEY` (private half of `keys/github-actions.pub`). Key auth only; there is no password fallback.

## Server settings file

Hosts and paths live in one non-secret file on the server, `~qbazaar/.qbazaar-deploy.env`:

```bash
API_HOST=api.qbazaar.qa
WEB_HOST=qbazaar.qa
WEB_ALIASES=www.qbazaar.qa
URL_SCHEME=https
REPO_DIR=/home/qbazaar/qbazaar
PHP_BIN_DIR=/opt/cpanel/ea-php84/root/usr/bin
```

The deploy scripts read it (an explicit environment variable wins, e.g. `HEALTH_HOST=… bash deploy/scripts/deploy-api.sh`), and the defaults in `common.sh` match it. `HEALTH_HOST` defaults to `API_HOST`. `WEB_ALIASES` (space separated) lists extra web hosts allowed by CORS. `FPM_SERVICE` (default `ea-php84-php-fpm`) is the PHP-FPM unit the API deploy reloads. `REDIS_CACHE_PORT` (e.g. `6380`), once the cache Redis exists, makes `render-env.sh` point Laravel's cache at it ([Redis roles](#redis-roles)). `scripts/render-env.sh`, run as root, builds both `.env` files from the templates, this file and the secrets in `/root/qbazaar-secrets/` ([runbook §5](NEW-SERVER-RUNBOOK.md#5-environment-files-root)).

## Changing the domain

1. DNS (Cloudflare): `A` records for the web host, `www` and `api` → the server, proxied. Keep "Always Use HTTPS" off until step 2 has a certificate.
2. WHM: add the new domain to the `qbazaar` account (or `whmapi1 modifyacct user=qbazaar DNS=<domain>`), then add the `api` subdomain with docroot `qbazaar/qbazaar-api/public`. Run AutoSSL (`/usr/local/cpanel/bin/autossl_check --user=qbazaar`).
3. Edit `API_HOST`, `WEB_HOST` and `WEB_ALIASES` in `~qbazaar/.qbazaar-deploy.env`.
4. As root: `bash ~qbazaar/qbazaar/deploy/scripts/render-env.sh` (rewrites `APP_URL`, `WEB_URL`, `CORS_ALLOWED_ORIGINS`, mail sender and the web `NEXT_PUBLIC_*` hosts).
5. Install the Apache includes under the new host directories (commands in each file's header), `ensure_vhost_includes`, `configtest`, restart httpd.
6. Redeploy both, one after the other (`gh workflow run deploy-api.yml --ref production`, then web): the web bundle inlines the hosts at build time.
7. Cloudflare: SSL/TLS Full (strict), then Always Use HTTPS ([runbook §9](NEW-SERVER-RUNBOOK.md#9-cloudflare-dashboard)). Keep `TRUSTED_PROXIES` empty.

## What the deploy scripts do

**Both workflows**, before the script: fetch, then bring only `deploy/` to the tip of `production`, so the script that runs is the release's own, and pass that commit to it as `DEPLOY_SHA`.

**`deploy-api.sh`:** move HEAD and every path except `qbazaar-web/` to the release ([One clone, two trees](#one-clone-two-trees)) → maintenance mode → `composer install --no-dev` → `npm install && npm run build` (Tailwind assets for `/admin`) → `migrate --force` → rebuild config/route/view/event caches → reload PHP-FPM (`FPM_SERVICE`, default `ea-php84-php-fpm`; see [PHP-FPM and OPcache](#php-fpm-and-opcache)) → `storage:link` if missing → restart `qbazaar-horizon` and `qbazaar-reverb` → leave maintenance mode → health probe on `/api/v1/health` (fails the deploy if not 200) → `refs/deployed/api`.

**`deploy-web.sh`:** move `qbazaar-web/` (and nothing else) to the release → `npm ci` → `next build` → restart `qbazaar-web` → probe `http://127.0.0.1:3000/` → `refs/deployed/web`.

Run by hand without `DEPLOY_SHA`, a script fetches and takes the tip of `origin/production` itself ([Manual deploy](#manual-deploy-if-actions-is-down)).

### One clone, two trees

Both deploys use the one clone at `/home/qbazaar/qbazaar`: the API docroot, the Horizon, Reverb and scheduler units, `qbazaar-web.service` and the root ops scripts all point into it. Until December 2026 each deploy ran `git reset --hard origin/production` on the whole clone, so a web deploy could put new API code on disk without the API's Composer, migration and cache steps (the 2026-10-11 incident: the API job died on an SSH timeout, the web job's reset broke `/ads`), and a push touching both trees ran two `git` processes on one `.git`. OPcache with `validate_timestamps=0` only hides such a gap until the next PHP-FPM reload. Now each side moves only its own tree:

- **Web:** `git restore --source=<release> --staged --worktree -- qbazaar-web`. Files the release deleted go too; HEAD does not move.
- **API:** `git reset --soft <release>`, then the same `restore` for `. ':(exclude)qbazaar-web'`, both in one hold of the deploy lock so a web deploy never runs between them. HEAD is always the API's release, and `deploy/`, `qbazaar-contracts/` and the rest follow it.
- Untracked files (`.env`, `.env.production`, `vendor/`, `node_modules/`, `.next/`, `storage/`) are never touched. A hand edit of a tracked file is overwritten by the next deploy of its side, as before.
- **One git at a time:** every git command that writes, in the scripts and in the workflows' SSH step, takes `flock` on `.git/qbazaar-deploy.lock` and holds it for git only, so the two deploys can still build at the same time. A deploy that waits more than `DEPLOY_LOCK_WAIT` seconds (300) for it fails with "Another deploy held ..."; re-run it. The GitHub concurrency groups stay one per side: in a group shared by both, a waiting run is replaced by the next run of either side, so a release of the other side would never deploy.
- **A failed deploy** leaves its own tree at the new release and the other side as it was; re-run the failed side.

What runs on each side:

```bash
cd ~/qbazaar
git for-each-ref refs/deployed --format='%(refname:lstrip=2) %(objectname:short) %(subject)'
git reflog --date=iso refs/deployed/web -5    # the last five web deploys; same for api
git status --short                            # empty when both sides run one release, else what differs from the API's release (HEAD)
```

`refs/deployed/<side>` moves only when that side's deploy finished, probe included. To put one side back on an earlier release, run its script with that commit: `DEPLOY_SHA=<full commit id> bash deploy/scripts/deploy-web.sh` (for the API, read [DEPLOY-CHECKLIST.md §8](DEPLOY-CHECKLIST.md#8-rollback) first: migrations do not roll back with the code).

**Never run `git pull`, `git reset --hard` or `git checkout <branch>` in `~/qbazaar` by hand:** they move both trees at once, which is the failure above. Use the scripts.

A second checkout for the web, or release directories with a symlink, would keep the trees apart too, but each needs a one-time root change (the web unit's paths, the env file's place in `render-env.sh` and `backup.sh`, another 1.1 GB of `node_modules`), and release directories cannot hold the API (its docroot, the ACLs on `qbazaar-api/public`, the worker units). Path restores in the one clone need no server change.

Both scripts source `scripts/common.sh`, which reads the server settings file (below) and puts the `ea-php84` CLI and `/usr/local/bin` (Composer, npm 11) first on `PATH`. The `qbazaar` user may restart only `qbazaar-web`, `qbazaar-horizon` and `qbazaar-reverb`, and reload `ea-php84-php-fpm`, through the sudoers drop-in [`sudoers/qbazaar-deploy`](sudoers/qbazaar-deploy).

## Services on the server

| Unit (`deploy/systemd/`) | Runs |
|--------------------------|------|
| `qbazaar-horizon.service` | `artisan horizon`, one supervisor per queue (see Queues below) |
| `qbazaar-reverb.service` | `artisan reverb:start` on `127.0.0.1:8080`, proxied as `wss://api…/app` |
| `qbazaar-scheduler.service` | `artisan schedule:work` (ad and offer expiry, etc.). Use it **or** the cron entry in the runbook, never both. |
| `qbazaar-web.service` | `next start -p 3000`, proxied by Apache |
| `meilisearch.service` | Meilisearch on `127.0.0.1:7700` (section below), at lower CPU and disk priority than the web stack |
| `redis-cache.service` | The cache Redis on `127.0.0.1:6380` ([Redis roles](#redis-roles)); the queue Redis is the distribution's `redis.service` on 6379 |

### Queues

Horizon runs one supervisor per queue (`config/horizon.php`), so a backlog on one queue never delays another:

| Queue | Carries | Connection | Workers (prod) | Timeout |
|-------|---------|------------|----------------|---------|
| `realtime` | WebSocket broadcasts, chat pushes | `redis` | 1–4 | 30 s |
| `otp` | phone verification codes by SMS (own queue so a code never waits behind bulk mail or push) | `redis` | 1–3 | 20 s |
| `notifications` | mail, push, SMS-log polling, inbox notifications and their audience fan-out | `redis` | 1–3 | 120 s |
| `default` | chat screening and other listeners | `redis` | 1–2 | 60 s |
| `search` | Scout index writes | `redis` | 1–2 | 60 s |
| `media` | image conversions, hashes, original downscale, ad auto-moderation | `redis-long` | 1–2 | 300 s |
| `low` | expiry sweeps, account deletion, view-count sync, cache warmer | `redis-long` | 1 | 1800 s |
| `long` | data exports, the due-deletion sweep, the ledger reconcile (minutes long, kept off `low`) | `redis-long` | 1 | 1800 s |

`redis-long` reads the same Redis lists as `redis` with a longer `retry_after` (`REDIS_LONG_QUEUE_RETRY_AFTER`, 1900 s), so a job is never started twice while it is still running. Both connections push only after the surrounding database transaction commits. Peak memory is about 18 workers × 128–512 MB; lower `maxProcesses` in `config/horizon.php` on a smaller box.

Adding a queue means adding a supervisor; `HorizonQueueCoverageTest` fails until every queue the app dispatches onto is consumed.

Apache includes for both vhosts are in `deploy/apache/` (install steps are in each file's header). The API include pins PHP for the vhost, serves `/storage` as static files only, and proxies the Reverb WebSocket.

## Environment files

- API: copy `env.production.template` to `qbazaar-api/.env` on the server and fill every `__FILL_ME__`. Search must stay on `SCOUT_DRIVER=meilisearch` with `SCOUT_QUEUE=true`.
- Web: copy `web.env.production.template` to `qbazaar-web/.env.production`. `NEXT_PUBLIC_*` values are compiled in, so a change needs a web deploy, not just a restart.

Both files are gitignored, so no deploy touches them (the scripts restore tracked files only).

App links (MB-15.13): the web serves `/.well-known/apple-app-site-association` and `/.well-known/assetlinks.json` from `APPLE_TEAM_ID`, `IOS_BUNDLE_ID`, `ANDROID_PACKAGE` and `ANDROID_SHA256_CERT_FINGERPRINTS` in `qbazaar-web/.env.production` (names only here; see `web.env.production.template`). They are read at request time, so a restart of the web service is enough. Each file answers 404 until its values are set.

### Server follow-ups (owner approval)

`apache/web.include.conf` has `ProxyPass /.well-known !`, so Apache keeps all of `/.well-known` and never forwards the two app-link files to Next. Until the include is changed, both URLs return the docroot's 404 (or nothing) on `qbazaar.qa` and `www.qbazaar.qa`. Nothing in this repo applies it to the server. After owner approval, add these two lines **above** the existing `ProxyPass /.well-known !` line (the first matching `ProxyPass` wins), reinstall the include in both tiers as its header says, then `apachectl configtest && systemctl restart httpd`:

```apache
ProxyPass /.well-known/apple-app-site-association http://127.0.0.1:3000/.well-known/apple-app-site-association retry=0
ProxyPass /.well-known/assetlinks.json http://127.0.0.1:3000/.well-known/assetlinks.json retry=0
```

The rest of `/.well-known` (acme-challenge, pki-validation) stays with Apache, so AutoSSL keeps working. The `www` 301 already skips `/.well-known/`, so `www.qbazaar.qa` serves both files without a redirect, as Apple and Android require. Then check both hosts with `curl -sI https://qbazaar.qa/.well-known/apple-app-site-association` (200, `application/json`, no redirect), and fill the four env names above.

## Deploying a release

The one-time steps that the M0, M1 and M1-performance PRs need on the server are in **[DEPLOY-CHECKLIST.md](DEPLOY-CHECKLIST.md)**, in the order an operator runs them: pre-flight, env diff, queue drain, deploy, post-deploy commands, server config, smoke tests and rollback. They replace the earlier "pending production steps" lists. Update that file whenever a PR adds a deploy step.

Clients authorise private channels at `POST /api/v1/broadcasting/auth` with a Bearer token (#149); the old session route `/broadcasting/auth` is gone. The web client already uses the new route.

## Auth limits, proxies and refresh tokens (BE-13.26, BE-13.32, BE-13.35)

- Rate limits are keyed by account, refresh token or inbox, with a looser per-IP ceiling (`qbazaar.auth.rate_limits`, `qbazaar.api`). Their client IP comes from `config/trustedproxy.php`, which trusts Cloudflare's published ranges by default; leave `TRUSTED_PROXIES` empty behind Cloudflare, or list your own proxy. Only `X-Forwarded-For` and `X-Forwarded-Proto` are read. Re-check the list against https://www.cloudflare.com/ips/ when moving to Cloudflare (OPS-18.9).
- Refresh tokens are now HMAC-SHA256 digests keyed by `APP_KEY`. Existing bcrypt rows still work and are replaced on their next refresh, so nothing has to be migrated. If `APP_KEY` is ever rotated, put the old key in `APP_PREVIOUS_KEYS` or every device is signed out.
- Password-reset and verification mails go through the `notifications` queue, so Horizon must be running for them to arrive.

## Admin script policy (CSP)

HTML pages under `/admin` only run scripts that carry the request's nonce. If a panel screen stops working and the browser console names the Content Security Policy, roll back: set `ADMIN_CSP_MODE=report-only` (violations show only in the browser console, there is no server report endpoint) or `ADMIN_CSP_MODE=off` in the API `.env` and in `/root/qbazaar-secrets/api.overrides.env` (so the next `render-env.sh` keeps it), then `php artisan config:cache` and reload PHP-FPM (`systemctl reload ea-php84-php-fpm`): with `opcache.validate_timestamps=0` the old compiled config stays until the reload. Any other value enforces.

## Data retention (scheduled pruning)

The scheduler keeps the fast-growing tables bounded. All jobs need the scheduler unit (or the cron entry) running; nothing extra goes on Horizon.

| Schedule name | Runs | Deletes |
|---|---|---|
| `auth.prune-access-tokens` | hourly | Sanctum access tokens more than 24 h past expiry |
| `auth.prune-refresh-tokens` | hourly | refresh tokens more than 24 h past expiry |
| `auth.prune` | daily 03:00 | spent OTP codes, idle trusted devices |
| `sms.prune` | daily 03:30 | SMS delivery-log rows older than 90 days |
| `sms.poll-infobip-reports` | every 5 min | nothing; fetches Infobip delivery reports (webhook fallback), and only calls Infobip while a message is still waiting for its report |
| `retention.prune-history` | daily 03:30 | guest recently-viewed rows older than 30 days, notifications read more than `READ_NOTIFICATIONS_RETENTION_DAYS` (90) days ago |
| `ads.purge-deleted` | daily 03:20 | ads deleted more than `DELETED_ADS_RETENTION_DAYS` (90) days ago, with their photos; ads that still have orders, offers, purchase requests or reviews stay |
| `retention.prune-pulse` | daily 03:25 | Pulse rows older than `PULSE_RETENTION_DAYS` (7) days |
| `retention.clean-activity-log` | daily 03:45 | activity log older than `ACTIVITY_LOG_RETENTION_DAYS` (365), in batches of 1000 |
| `retention.prune-failed-jobs` | daily 04:00 | failed jobs older than 7 days |
| `auth.clear-password-resets` | every 15 min | expired password reset tokens |
| `horizon.snapshot` | every 5 min | nothing; records Horizon metrics |

First deploy: the migration adds the indexes these deletes use. The first runs clear the whole backlog, so on a large database run them once by hand off-peak before the scheduler does: `php artisan sanctum:prune-expired --hours=24`, `php artisan model:prune --model="App\Models\RefreshToken" --model="App\Models\RecentView" --model="App\Models\DatabaseNotification"`, `php artisan activitylog:clean --force`.

## Set up Infobip SMS (OTP delivery)

QBazaar sends every SMS through the provider chosen in **Admin → Settings → SMS / OTP**. Nothing changes until Infobip is picked there. This adds a new `otp` queue and Horizon supervisor, so follow the queue step in `DEPLOY-CHECKLIST.md` once (drain, deploy, `horizon:terminate`).

Copy these values from the Infobip portal (the reseller account) into the admin, save, then use **Send test SMS** with your own number:

| Admin field (SMS / OTP tab) | Where it comes from |
|---|---|
| SMS provider | Choose **Infobip** |
| Infobip base URL | The account's personal API host on the portal's API page, like `https://xxxxx.api.infobip.com` (https, no path) |
| Infobip authentication | **API key** if the portal issued one; **Username and password** if the reseller only gave portal credentials |
| Infobip API key | API keys page, used with authentication = API key |
| Infobip username / Infobip password | The portal login, used with authentication = Username and password |
| Infobip sender ID | The sender approved for Qatar: up to 11 letters or digits (for example `QBazaar`) or a number. Qatari operators require sender IDs to be registered; the reseller does this |

Delivery status needs no portal setup: each message carries its own callback URL (`POST /api/v1/webhooks/sms/infobip/{secret}`, the secret is derived from `APP_KEY`, so rotating `APP_KEY` rotates it). Allow that path through Cloudflare (no challenge or bot rule on `POST /api/v1/webhooks/*`). If the callback never arrives, `sms.poll-infobip-reports` fetches the reports every 5 minutes. **Admin → Settings → SMS / OTP → Open the SMS log** lists every SMS (masked number, status, provider error code); message texts and full numbers are never stored or logged.

The callback path contains the secret, so treat it as sensitive: it shows up in web-server and Cloudflare access logs, and it only changes when `APP_KEY` changes. Do not paste it into tickets or chat.

The poll only looks at messages sent in the last 24 hours. A message with no report after that is marked **No report** in the SMS log, and the poll stops asking about it (a late callback still updates it). The poll reads the account's whole unconsumed report queue, and Infobip drops each report once it has been fetched, so use an API key that belongs to a sub-account or application dedicated to QBazaar, not one shared with other senders: reports for messages QBazaar does not know are consumed and lost to whoever else relies on them.

**Check after the first real code SMS:** open the SMS log and confirm that row reaches **Delivered** within about a minute. If it stays **Sent** and only changes after the next 5 minute poll, the callback is not arriving: on the Cloudflare free plan Bot Fight Mode can challenge Infobip's server-to-server call, so add a skip rule for `POST /api/v1/webhooks/*`. The poll keeps statuses correct in the meantime, it is only slower.

Optional `.env` fallbacks (the admin values win): `SMS_DRIVER` (`log`, `twilio`, `infobip`), `INFOBIP_BASE_URL`, `INFOBIP_AUTH_MODE`, `INFOBIP_API_KEY`, `INFOBIP_USERNAME`, `INFOBIP_PASSWORD`, `INFOBIP_SENDER`.

### Email through your own SMTP account

**Admin → Settings → Email** sends mail through any SMTP host, so `.env` is not touched. Nothing changes until **SMTP server** is picked as the Email provider (Automatic keeps the old behaviour: Resend when switched on, otherwise the `.env` mailer). For the Infobip SMTP relay copy these from the provider portal:

| Admin field (Email tab) | Value |
|---|---|
| Email provider | **SMTP server** |
| SMTP host | `smtp-api.infobip.com` (or the host the provider gives) |
| SMTP port | `587` (STARTTLS, the default) or `465` for SSL/TLS |
| SMTP encryption | **STARTTLS, required (port 587)**, or **SSL/TLS (port 465)**. STARTTLS is enforced: if the server does not offer it the send fails instead of going out unencrypted. "No encryption (not recommended)" sends the password and mail as plain text; use it only on a trusted private network |
| SMTP username / SMTP password | The SMTP credentials from the portal (stored encrypted, never shown again) |
| From address / From name / Reply-to address | A mailbox on `qbazaar.qa`, for example `no-reply@qbazaar.qa` |

Then press **Send test email**: it uses the saved settings with a 10 second timeout and shows the mail server's reason on failure (credentials removed).

For good delivery add these DNS records for `qbazaar.qa` in Cloudflare DNS (set the proxy to DNS only), with the values the provider shows for the sending domain: an SPF `TXT` record on the root that includes the provider's include (`v=spf1 include:<provider-spf-domain> ~all`, merged into any existing SPF record, never two), the DKIM `TXT` or `CNAME` records the provider lists (selector names are provider-specific), and a DMARC `TXT` at `_dmarc` (start with `v=DMARC1; p=none; rua=mailto:<mailbox>`).

**Do saved changes reach long-running processes?** Settings are applied to the config at every process start. Saving any non-contact integration setting asks Horizon to terminate gracefully (`horizon:terminate`), and systemd restarts it with the new values, so queue workers (OTP SMS, mail) pick them up within seconds. The scheduler needs nothing: `schedule:work` starts a fresh `schedule:run` process every minute, and the jobs it queues run on the restarted workers. If the restart fails the server log shows `integration_settings.worker_restart_failed`; run `php artisan horizon:terminate` by hand.

The web request can only signal Horizon's master processes when it runs as the same user, so **the PHP-FPM pool user must be the user that runs Horizon** (`qbazaar-horizon.service`). With two different users `posix_kill` fails with EPERM and the same `worker_restart_failed` line is logged: the Horizon master is not signalled, so a reload of the master and its supervisors is not guaranteed (the shared `illuminate:queue:restart` stamp is still set, which plain queue workers honour). Run `horizon:terminate` by hand if that line appears.

## Meilisearch (install once, as root)

```bash
# AlmaLinux 9 has glibc 2.34; Meilisearch 1.13+ binaries need 2.35, so install
# the last 1.12 release (the app needs >= 1.4). Re-check when the OS moves on.
curl -fsSL -o meilisearch https://github.com/meilisearch/meilisearch/releases/download/v1.12.8/meilisearch-linux-amd64
install -m 755 meilisearch /usr/local/bin/meilisearch
useradd -r -s /sbin/nologin meilisearch
mkdir -p /var/lib/meilisearch && chown meilisearch: /var/lib/meilisearch

# Loopback only, master key required (shared server)
MASTER_KEY=$(openssl rand -hex 32)
cat > /etc/meilisearch.toml <<TOML
env = "production"
master_key = "${MASTER_KEY}"
db_path = "/var/lib/meilisearch"
http_addr = "127.0.0.1:7700"
dump_dir = "/var/lib/meilisearch/dumps"
snapshot_dir = "/var/lib/meilisearch/snapshots"
TOML
chmod 600 /etc/meilisearch.toml
echo "MEILISEARCH_KEY=${MASTER_KEY}"   # goes into qbazaar-api/.env

cp /home/qbazaar/qbazaar/deploy/systemd/meilisearch.service /etc/systemd/system/
systemctl daemon-reload && systemctl enable --now meilisearch
curl -s http://127.0.0.1:7700/health   # {"status":"available"}
```

Then, as `qbazaar`:

```bash
cd ~/qbazaar/qbazaar-api
# .env: SCOUT_DRIVER=meilisearch, SCOUT_QUEUE=true, MEILISEARCH_HOST=http://127.0.0.1:7700, MEILISEARCH_KEY=<key>
php artisan config:cache
php artisan scout:sync-index-settings
php artisan scout:import "App\Models\Ad"
```

Check with a typo, which only Meilisearch tolerates: `curl -s 'https://api.qbazaar.qa/api/v1/search?q=iphnoe' | head -c 400`.

Run the same two commands after any release that changes the `ads` index settings in `config/scout.php` or the fields in `Ad::toSearchableArray()`. Each ad carries `category_path` and `location_path` (its ancestors), so also run `scout:import` after moving a category or location under a new parent in the admin; until then, filtering by the old parent still matches those ads.

Distance search reads `_geo` (the ad's pin, or its location's `lat`/`lng`), so also run `scout:import` after filling in coordinates for locations. View counters reach the index through the `search.sync-view-counts` scheduled job (every `qbazaar.search.views_sync_minutes`, on the `low` queue) rather than on each view, so `sort=most_viewed` lags by up to that interval.

Each `/search` request is one Meilisearch call (hits, total and facets together) and is limited to 60 per minute per user or IP (`throttle:search`). The ads index declares only the attributes the API filters, sorts or facets on and returns only `id` and `title`, so after deploying BE-13.33 run `php artisan scout:sync-index-settings` once (no reimport needed). Saves that change no indexed column no longer queue a Scout job.

If Meilisearch goes down, keep the driver and restart the service: search returns empty results meanwhile, and `scout:import` rebuilds the index at any time. Do not switch to the `database` driver.

## Catalog cache and view counters

Requests never rebuild the home feed or the category and place counters: the `catalog.warm-cache` job does, every `qbazaar.catalog.warm_every_minutes` (2) on the `low` queue. Ad views are buffered in Redis and `ads.flush-view-counts` writes them every minute, also on `low`. Both need the scheduler and Horizon running; `php artisan schedule:list` must show `catalog.warm-cache` and `ads.flush-view-counts`. If the scheduler stops, the home feed and counters age until their 15-minute TTL, then the first request rebuilds them under a lock; buffered views wait in `ads:views:buffer` and are written once it runs again.

After the BE-13.31 index migrations reach production, run `ANALYZE TABLE ads, media, messages, offers, users, activity_log;` so MySQL picks up the new indexes.

## Upload body size

`POST /api/v1/ads/{ad}/images` takes up to `qbazaar.ads.max_images_per_upload` (10) files per request, each up to `qbazaar.uploads.max_image_size_kb` (5 MB by default, `UPLOAD_MAX_IMAGE_SIZE_KB`; the web and mobile apps resize photos before upload). Each user may send `UPLOAD_REQUESTS_PER_MINUTE` (20) upload requests a minute (`throttle:uploads`). An ad holds up to 20 images in total (admin setting `ad_max_images`), so the apps send them in batches. Every layer must accept one full batch, or the request fails before Laravel can answer with a JSON error:

| Layer | Setting | Value |
|---|---|---|
| Apache (API include) | `LimitRequestBody` | `110100480` (105 MiB), set in `deploy/apache/api.include.conf` |
| PHP 8.4 (cPanel MultiPHP INI Editor, `ea-php84`) | `upload_max_filesize` | `10M` |
| | `post_max_size` | `105M` |
| | `max_file_uploads` | `20` or more |
| | `memory_limit` | `128M` is enough: the request only stores the files, every size is rendered on the queue |
| Cloudflare / any proxy in front | max upload size | 105 MiB or more. Cloudflare Free and Pro cap a request at 100 MB, just under a worst-case batch of ten 10 MB files; if the API is proxied there, set `max_images_per_upload` to 9 |

The limits above still fit a 10 MB per-file override. If one of them has to be lower, lower `max_images_per_upload` to match (`floor(post_max_size / max_image_size)`) rather than the per-file size.

## Image queue and CDN

All image sizes (`thumbnail` included), the BlurHash/pHash metadata, the downscale of large originals (`UPLOAD_ORIGINAL_MAX_SIDE_PX`, 2560 px) and the ad auto-moderation (`ModerateAdJob`) run on the `media` queue, consumed by the `supervisor-media` Horizon supervisor. MediaLibrary queues its conversions there too (`MEDIA_QUEUE`, `media` by default). Deploy once Horizon has drained its queues: a `DetectDuplicateImagesJob` or pending-ad alert queued by the old code fails after the switch, and that ad then misses its duplicate hint or reviewer alert (it still shows in the pending list). After deploying run `php artisan config:cache` and `php artisan horizon:terminate`. Until a size exists the API serves the signed original; until `ModerateAdJob` runs the admin ad page shows "check still running" and reviewers are not alerted yet.

Public conversions are served from `MEDIA_CDN_URL` when it is set: the base URL that maps to the root of the conversions disk, e.g. `https://cdn.<domain>/storage` for a proxied host in front of the local `public` disk, or the R2 custom domain (same value as `R2_PUBLIC_URL`) on R2. Conversion paths never change, so they are sent with `Cache-Control: public, max-age=31536000, immutable` (Apache include for `/storage/*/conversions/`, the `media-library.remote.extra_headers` override on R2). Signed original links appear on ad detail only and expire on the hour, so one URL is reused for a whole hour. Files uploaded to R2 before this release keep their old `max-age=604800` header.

Each ad photo also gets WebP copies of `thumbnail`, `medium` and `large` (`thumbnail_webp`, `medium_webp`, `large_webp`: same box and fit, quality 80, about 40% lighter), rendered with the other sizes on the `media` queue. The API lists them under `webp` in every image payload (null until a copy exists) next to the unchanged JPEG `sizes`, and the web shows the WebP copy first, falling back to the JPEG. Photos uploaded before that release have no copies until the backfill runs. **Owner action, only after you approve it:** once the API with the copies is deployed, run `php artisan media:backfill-webp --dry-run` to count the photos, then `php artisan media:backfill-webp`. It queues one `GenerateWebpCopiesJob` per photo still missing a copy on the `low` queue, at most `--per-minute` (30) starting per minute so the single low worker stays mostly idle. It is safe to stop and re-run: photos that have every copy are skipped, and a photo already queued is not queued again for a day. Pages pick the copies up as their caches turn over (a minute or two).

## Expiry sweeps

`ads.expire-old` runs at minute 0 of every hour and `offers.expire-old` at minute 30. Each sweep only reads due ids and queues one batch job per `qbazaar.sweeps.batch_size` (200) rows on the `low` queue, so Horizon must be running for ads and offers to expire. The sweeps are `ShouldBeUnique` (lock held for up to an hour), which needs a cache store with atomic locks (`redis` in production). Nothing to do on deploy beyond the usual `config:cache`; `php artisan schedule:list` shows both tasks as hourly.

## Saved-search alerts

Each newly live ad queues one fan-out per ad (unique while queued, `notifications` queue). Candidates come from one indexed query on `saved_searches` (`saved_searches_alerts_category_location_idx`). A user gets at most one saved-search push per `qbazaar.search.saved_search_check_interval_minutes` (60); later matches in the window only reach the bell and one `search.digest` push follows when the window closes (a delayed `SendSavedSearchDigestJob` on `notifications`). The window and the pending counts live in the cache, so it must be `redis` in production. Nothing to run on deploy beyond `migrate`.

## Chat inbox

The inbox and the unread badge read `conversation_participants` (one row per side: hide stamp, unread counter, sort keys). The BE-13.30 migration backfills it from `conversations` and `messages` with two `INSERT … SELECT` statements and then drops `conversations.buyer_hidden_at` / `seller_hidden_at`; run it in the deploy window as usual (`migrate --force`), it holds no long locks at current volumes. Badge changes go out as `messages.unread` on `private-user.{id}` from the `realtime` queue, so Reverb and Horizon must be running for live badges; the web client keeps polling `GET /conversations/unread-count` as a fallback.

## Server tuning and operations (M5)

The files below are applied by hand, once, in the order of [DOCS/M5-LAUNCH-RUNBOOK.md](../DOCS/M5-LAUNCH-RUNBOOK.md), which also has the rollback for each. A deploy changes none of them; the only server-side step a deploy adds is the PHP-FPM reload. The steps that restart a shared service (batch B: the MariaDB restart, the Meilisearch limits, the cache Redis cut-over, Apache's event MPM) run through [`scripts/batch-b.sh`](scripts/batch-b.sh), one step at a time, dry-run unless `--apply`, with a backup, a verify and a rollback per step (runbook "Batch B").

| Task | Files |
|---|---|
| OPS-18.7 backups | `scripts/backup.sh`, `scripts/restore-test.sh`, `scripts/install-ops.sh`, `ops.env.example`, `cron/qbazaar-ops`, `logrotate/qbazaar-ops` |
| OPS-18.8 health and alerts | `GET /api/v1/health/ready`, Sentry in `bootstrap/app.php` (off without a DSN) |
| OPS-18.11 PHP-FPM | `php/api.php-fpm.yaml`, `php/zz-qbazaar-opcache.ini`, `sudoers/qbazaar-deploy`, `scripts/fpm-pool-size.sh` |
| OPS-18.12 Redis | `redis/queue.conf`, `redis/cache.conf`, `redis/cache-auth.conf.example`, `systemd/redis-cache.service` |
| OPS-18.13 MariaDB | `mariadb/zz-qbazaar.cnf`, `scripts/mysql-slow-digest.sh` |
| OPS-18.14 Reverb | `systemd/qbazaar-reverb.service`, `qbazaar-api/config/reverb.php`, `apache/ea4-mpm-event.json` |
| OPS-18.15 Meilisearch | `meilisearch/limits.toml`, `systemd/meilisearch.service`, `scripts/meili-restore-test.sh` |
| OPS-18.9 / SRV-03 guard firewall | `firewall/qbazaar-guard.nft`, `systemd/qbazaar-guard-firewall.service` ([firewall/README.md](firewall/README.md)) |
| OPS-18.12 kernel | `sysctl/90-qbazaar-redis.conf` |
| OPS-18.16 Pulse | `PULSE_ENABLED=false` in `env.production.template` |
| OPS-13.1 SSH | `ssh/01-qbazaar-keys-only.conf` (see "SSH by key only" below) |
| OPS-18.17 load test | `../tools/load/k6/`, [DOCS/LOAD-TEST.md](../DOCS/LOAD-TEST.md) |
| OPS-18.18, OPS-18.9 Cloudflare | `cloudflare/`, `apache/cloudflare-only.conf` |
| Batch B (server side of 18.12, 18.13, 18.14, 18.15) | `scripts/batch-b.sh`, tested in CI by `tests/batch-b-b4prep.sh` (b4prep on a mock cPanel account) |

### Memory budget

The box has 7.5 GB of RAM, 1 GB of swap (essentially unused) and 2 vCPU. Measured read-only on 2026-12-23 (`free -m` and per-process RSS): 2.9 GB used and 4.6 GB available. The Typical column below is that measurement; the Peak column takes each component to its configured ceiling at the same moment. Every Total is the sum of the rows above it. Change one limit and re-check both columns.

| Component | Typical (measured) | Peak (ceiling) | Set in |
|---|---|---|---|
| MariaDB (buffer pool 512 MB + per-connection buffers, 150 connections allowed; RSS grows toward the pool) | 0.3 GB | 0.6 GB | `mariadb/zz-qbazaar.cnf` |
| PHP-FPM, API pool (8 children running at about 470 MB together; pool max 12 × at most 68 MB) | 0.5 GB | 0.8 GB | `php/api.php-fpm.yaml` |
| Horizon (9 workers at idle scale, 623 MB together, at most 86 MB each; production ceiling 18 workers) | 0.6 GB | 1.5 GB | `config/horizon.php` |
| Meilisearch (about 65 MB idle; indexing capped at 512 MiB and one thread) | 0.1 GB | 0.6 GB | `meilisearch/limits.toml`, `systemd/meilisearch.service` |
| Redis (about 40 MB; peak: queue growth plus the 384 MB cache) | 0.1 GB | 0.4 GB | `redis/*.conf` |
| Next.js (about 225 MB) | 0.2 GB | 0.3 GB | |
| Reverb (about 80 MB) | 0.1 GB | 0.1 GB | |
| OS, Apache, cPanel services, OPcache shared memory | 1.0 GB | 1.0 GB | `php/zz-qbazaar-opcache.ini` |
| **Total** | **2.9 GB** | **5.3 GB** | |
| **Headroom against 7.5 GB** | **4.6 GB** | **2.2 GB** | |

The peak column assumes a full queue backlog, a Meilisearch re-index and a busy API at the same moment, which is rare but is exactly what a launch day can do; it still leaves about 2 GB free, so no swap is needed. Page cache is not counted and is given back on demand. If `free -m` shows less than 0.5 GB available for long, lower `pm_max_children` (12 now; 16 only after `scripts/fpm-pool-size.sh` shows the real worker size) or the buffer pool before anything else.

A deploy also runs `vite build` and `next build` (up to 1.5 GB heap each, one after the other), and that is on top of the typical column. A deploy during peak load is therefore not safe: run it in a quiet hour. The 2 GB swap file is therefore a prerequisite, not an option. Check it before step 1:

```bash
root# swapon --show
NAME      TYPE SIZE USED PRIO
/swapfile file   2G   0B   -2
```

If the list is empty, create it with the command in the runbook's "Before you start".

### PHP-FPM and OPcache

cPanel's default pool (`pm = ondemand`, `max_children = 5`, `max_requests = 20`) lets five slow requests block the whole API and restarts every worker after 20 requests. [`php/api.php-fpm.yaml`](php/api.php-fpm.yaml) sets a `dynamic` pool of 12 workers (raise it once `scripts/fpm-pool-size.sh` has real numbers) that live for 1000 requests, a 120 s hard limit (an upload batch streams through its worker), and a slowlog of every request over 5 s in `/opt/cpanel/ea-php84/root/usr/var/log/php-fpm/api-slow.log`. After a day of real traffic, run `scripts/fpm-pool-size.sh` as root: it measures the workers and suggests `pm_max_children` for the budget.

[`php/zz-qbazaar-opcache.ini`](php/zz-qbazaar-opcache.ini) gives OPcache room for the ~17k PHP files, a 4 MB realpath cache, and turns off `opcache.validate_timestamps`: PHP stops checking files for changes, so **new code only runs after PHP-FPM reloads**. `deploy-api.sh` reloads it after rebuilding the caches; when the reload fails while `validate_timestamps=0`, the deploy fails rather than leave the previous release running. Anything done by hand outside a deploy (`config:cache` after an `.env` change, a hot fix) needs the same: `systemctl reload ea-php84-php-fpm` as root. Install the sudoers drop-in before the ini, never the other way round.

### Redis roles

Until now one Redis held the queues and the cache, with `noeviction`: when cache keys filled it, every write failed, queue pushes included. Production now runs two:

| Instance | Port | Policy | Holds |
|---|---|---|---|
| queue (`redis.service`, [`redis/queue.conf`](redis/queue.conf)) | 6379 | `noeviction`, AOF every second | queued jobs, Horizon, admin sessions, cache locks (`lock_connection = default`), the ad-view buffer |
| cache (`redis-cache.service`, [`redis/cache.conf`](redis/cache.conf)) | 6380 | `allkeys-lru`, 384 MB, no persistence | Laravel's cache store only: home feed, counters, rate limits, settings |

Both instances fork to rewrite the AOF or save a snapshot. With the kernel default `vm.overcommit_memory=0` that fork can fail on a busy box (`Can't save in background: fork: Cannot allocate memory`), so set `vm.overcommit_memory=1` (`echo 'vm.overcommit_memory = 1' > /etc/sysctl.d/90-qbazaar-redis.conf && sysctl --system`; check with `sysctl vm.overcommit_memory`). The forked copy is copy-on-write, so it is cheap in practice, but it is why the Redis row of the memory budget has a higher peak.

Laravel reaches the cache instance through `REDIS_CACHE_HOST`, `REDIS_CACHE_PORT` and `REDIS_CACHE_PASSWORD` (`config/database.php`; each falls back to the shared `REDIS_*` value). `render-env.sh` writes them once `REDIS_CACHE_PORT=6380` is in `~qbazaar/.qbazaar-deploy.env` and the password is in `/root/qbazaar-secrets/redis_cache_password`. On the running server, batch B step b3 (`scripts/batch-b.sh b3`) does the whole move: it installs the instance, fills the `requirepass` include from [`redis/cache-auth.conf.example`](redis/cache-auth.conf.example), adds the three keys to the API `.env` and `REDIS_CACHE_PORT` to the settings file (without re-rendering the rest), then runs `config:cache` and reloads PHP-FPM, which OPcache needs to see the new config. A day later step b5 empties db 1 of the queue instance, the old cache. A restart of the cache instance empties it; the catalog warmer refills the home feed within two minutes and rate-limit counters start again from zero.

The PHP client is phpredis (the `redis` extension of ea-php84, already on the server: `render-env.sh` writes `REDIS_CLIENT=phpredis`, and the template now says the same). If a rebuilt server lacks it, install it first (WHM → Module Installers → PHP PECL for ea-php84, or `/opt/cpanel/ea-php84/root/usr/bin/pecl install redis`), then run `render-env.sh`. `predis/predis` is no longer in `composer.json`: without the extension the Redis connections fail, so a rebuilt server needs it before the first deploy. Check: `php -m | grep -x redis` and `php artisan tinker --execute="echo get_class(Redis::connection()->client());"` prints `Redis`.

#### Persistent connections

PHP-FPM used to open a new connection, with AUTH and SELECT, to each Redis on every request (measured on 2026-12-04: about 3.6 new connections a second on the cache instance, 0.1 on the queue one). The two connections the request path uses, `cache` and `default` (sessions, cache locks, the ad-view buffer), are now phpredis persistent connections: each FPM worker keeps its socket for its next request, so a new connection is made only when a worker starts (after 1000 requests, when `pm = dynamic` adds one, and after an FPM reload). Laravel still sends AUTH and SELECT on every request, so a reused socket is always authenticated and on its own database. phpredis pools persistent sockets per host and port (`redis.pconnect.pooling_enabled`, on by default) and lends each to one connection at a time; each connection also has its own `persistent_id`, which keeps `cache` and `default` on separate sockets if pooling is ever turned off. A pooled socket is checked (`ECHO`) before it is lent, so after a Redis restart each worker replaces its dead socket on its next request; a socket that dies during a request is reconnected by the `REDIS_MAX_RETRIES` backoff, as before.

Not persistent: `queue`, on the same server and database as `default`, which carries queue pushes, the Horizon workers and Horizon itself (`horizon.use`), and `health`, the admin probes. The workers and Horizon keep one connection for their whole life anyway, and their pops and transactions stay on sockets no other connection is lent. Reverb's scaling link has its own client and is not affected.

To turn it off: `REDIS_PERSISTENT=false` in the API `.env` and in `/root/qbazaar-secrets/api.overrides.env` (so the next `render-env.sh` keeps it), then `config:cache`, reload PHP-FPM (the reload also closes the sockets) and restart `qbazaar-horizon` and `qbazaar-reverb`. Unset, it is on.

To measure, as root, count new connections over a minute on both instances, before and after the deploy (`total_connections_received` only grows until Redis restarts):

```sh
conns() { REDISCLI_AUTH="$(cat "/root/qbazaar-secrets/$2")" redis-cli -p "$1" INFO stats | tr -d '\r' | awk -F: '$1 == "total_connections_received" { print $2 }'; }
c0=$(conns 6380 redis_cache_password); q0=$(conns 6379 redis_password); sleep 60
echo "new connections/min: cache $(( $(conns 6380 redis_cache_password) - c0 )), queue $(( $(conns 6379 redis_password) - q0 ))"
```

Before the change the cache figure is about 200 a minute. After it, expect a handful: worker restarts, the scheduler's per-minute processes, Horizon workers that restart. `connected_clients` (`INFO clients`) rises to about one socket per FPM worker and connection plus the long-running processes, far below `maxclients` (10 000). `cd ~qbazaar/qbazaar/qbazaar-api && runuser -u qbazaar -- php artisan tinker --execute='echo json_encode(array_map(fn ($c) => config("database.redis.$c.persistent"), ["cache", "default", "queue", "horizon"]));'` prints `[true,true,false,false]`.

### MariaDB

[`mariadb/zz-qbazaar.cnf`](mariadb/zz-qbazaar.cnf) sizes InnoDB for the budget above, keeps `innodb_flush_log_at_trx_commit = 1` (the wallet ledger needs every commit on disk), allows 150 connections (12 FPM + 14 Horizon + the rest) and logs every query slower than 0.5 s to `/var/lib/mysql/qbazaar-slow.log`. Every Monday `scripts/mysql-slow-digest.sh` rotates that log and summarises it with `pt-query-digest` (percona-toolkit, from Percona's repository) or, without it, `mariadb-dumpslow`. Reports stay in `/var/log/qbazaar/slow-digest/` (root only, 12 weeks); with `DIGEST_MAILTO` set, a summary of query shapes (no literal values) is mailed. Review the top five by total time each week; the PHP side of a slow request is in the FPM slowlog.

### Reverb capacity

Each open WebSocket costs Reverb one file descriptor, and costs Apache one worker thread for as long as `mod_proxy_wstunnel` tunnels it.

- `qbazaar-reverb.service` raises `LimitNOFILE` to 65535 and runs Reverb at a slightly higher priority (`Nice=-2`).
- Past about 1000 connections Reverb needs an event-loop extension: its default `stream_select` loop is capped at 1024 descriptors whatever the limit. ReactPHP (under Reverb) uses `uv` (`pecl install uv-beta`, with `libuv-devel` from EPEL), `ev` or `event` on its own once one is loaded in the CLI (`php -m`).
- The event-loop extension is `ev`, built once with `pecl download ev`, `phpize`, `./configure --with-php-config=/opt/cpanel/ea-php84/root/usr/bin/php-config` and `make` (`ea-php84-php-devel`, `ea-php84-pear` and gcc are enough), then installed as `/usr/local/lib/qbazaar-php/ev.so`. The Reverb unit loads it with `-d extension=`, so PHP-FPM and the CLI tools are untouched and a cPanel PHP update cannot remove it; rebuild it only after a PHP major/API bump (for example ea-php85) or a change of build flags, not after an 8.4.x patch. `php -d extension=/usr/local/lib/qbazaar-php/ev.so -m | grep -x ev` proves it loads. If the load fails, Reverb still starts but degrades to `stream_select` (1024 cap); the unit logs a warning, and `journalctl -u qbazaar-reverb | grep -i "unable to load"` shows PHP's own message.
- Apache must run the `event` MPM (`httpd -V | grep -i mpm`; WHM → EasyApache 4) with `MaxRequestWorkers` above the expected sockets plus the normal HTTP load: `ServerLimit 16`, `ThreadsPerChild 64`, `MaxRequestWorkers 1024`. Threads cost little memory; the risk of a low value is that sockets take every worker and HTTP requests queue. Batch B step b4 makes the swap from [`apache/ea4-mpm-event.json`](apache/ea4-mpm-event.json): the box's current EasyApache 4 profile minus `mod_mpm_prefork`, `mod_ruid2` and `mod_cgi`, plus `mod_mpm_event` and `mod_cgid`.
  - The three numbers go into `/etc/apache2/conf.d/includes/pre_virtualhost_global.conf` (WHM → Include Editor → Pre VirtualHost Include), inside `<IfModule mpm_event_module>`. cPanel's httpd.conf includes that file after the `ServerLimit` and `MaxRequestWorkers` it writes from WHM → Apache Configuration → Global Configuration, and Apache keeps the last value it reads, so the include wins and survives `rebuildhttpdconf` and EasyApache updates. The Global Configuration page cannot hold them: it has no `ThreadsPerChild` field. b4 refuses when a file read after the include sets them too.
  - Without `mod_ruid2` Apache reads static files as its own user (`nobody`). Step b4prep, a day before b4, gives `nobody` POSIX ACL entries: read on the API and web docroots and the uploads behind `public/storage` (with a default ACL, so files a deploy or an upload creates later inherit it), enter-only on the directories on the way, and an explicit deny on every other entry there, `.env`, `.git`, `vendor` and `storage/logs` included. No mode bit is widened. b4prep refuses when a path already carries ACL entries it did not write, because the ACL mask that setfacl recalculates would widen them. b4 refuses until `nobody` can read both docroots and cannot read the env files or `.git/config`.
  - A deploy cannot undo b4prep: files that the deploys' `git restore`, `npm install` and the Vite build create inherit the default ACLs, `storage:link` only adds the link, and `deploy-api.sh` and `deploy-web.sh` change no owner, group or mode. A new API `.env` from `render-env.sh` inherits the deny as well. If the checkout or a docroot moves, run `batch-b.sh b4prep --apply` and `batch-b.sh verify b4prep` again. Only files created in place inherit the default ACLs: a file moved in with `mv` from elsewhere keeps its own mode and gets no entry, and `batch-b.sh verify b4prep`, which reads every file in the docroots and the uploads as `nobody`, names it. If one static file returns 403 after b4, run `setfacl -m u:nobody:rX <file>` or re-run `batch-b.sh b4prep --apply`.
  - On 2026-12-18, while `mod_ruid2` was still installed, both docroots were found on the account's group: something outside the deploys changed it, most likely cPanel's nightly update (the cause is not proven). The ACL entries for `nobody` stayed intact, but `batch-b.sh verify b4prep` fails on the group. Re-run `batch-b.sh b4prep --apply` before b4 when that happens.
- If the load test shows Apache as the limit, move the sockets off it: a `ws.` host proxied by Cloudflare to Reverb on its own TLS port (an Origin Rule sends edge port 443 to, say, 8443; Reverb serves the Cloudflare Origin Certificate; only Cloudflare may reach that port). The web and mobile clients then use `ws.` as `REVERB_HOST`.
- [`config/reverb.php`](../qbazaar-api/config/reverb.php) is published, every value env-driven: `REVERB_APP_MAX_CONNECTIONS` (unset = no cap; never set it empty), `REVERB_APP_ACTIVITY_TIMEOUT` (30), `REVERB_APP_PING_INTERVAL` (60), `REVERB_APP_MAX_MESSAGE_SIZE` and `REVERB_MAX_REQUEST_SIZE` (10 000 bytes), `REVERB_ALLOWED_ORIGINS` (`*`; a narrower list refuses clients that send no `Origin` header, which may include the mobile app, so test it first).

`tools/load/k6/sockets.js` holds thousands of subscribed sockets and `tools/load/k6/chat.js` sends 100 messages a second over open sockets; together they are the acceptance test ([DOCS/LOAD-TEST.md](../DOCS/LOAD-TEST.md)).

### Meilisearch limits and snapshots

[`meilisearch/limits.toml`](meilisearch/limits.toml) caps indexing at 512 MiB and one thread (of the 2 vCPUs) and turns on a daily snapshot in `/var/lib/meilisearch/snapshots/meilisearch.snapshot` (Meilisearch names it after the last part of `db_path`). `meilisearch.service` runs it at a lower CPU and disk weight than the web stack and throttles it past 1 GB (`MemoryHigh`, no kill). Batch B step b2 appends the limits to `/etc/meilisearch.toml` and installs the unit. A full `scout:import` gets slower; the site does not. `backup.sh` copies the snapshot off-site and `scripts/meili-restore-test.sh` proves it loads, on a throwaway instance on port 7701. The index can always be rebuilt from MariaDB with `scout:import`; the snapshot only makes that take minutes.

### Pulse

Off in production (`PULSE_ENABLED=false`, set in `api.overrides.env` and the API `.env` on 2026-12-03; `render-env.sh` re-renders the whole env, so never run it for a one-key change): with the default `storage` ingest it writes to MariaDB on every request, and nobody can open its dashboard there (no `viewPulse` gate is defined). To use it later: add the gate, set `PULSE_INGEST_DRIVER=redis`, sample rates of 0.1 (`PULSE_*_SAMPLE_RATE`), turn off cache interactions, and run `artisan pulse:work` as a systemd unit like Horizon.

### Health checks and alerts

| URL | Answers | Use |
|---|---|---|
| `https://<WEB_HOST>/` | the web home | site monitor |
| `https://<API_HOST>/up` | 200 while Laravel boots | Laravel's own check |
| `https://<API_HOST>/api/v1/health` | 200, touches nothing | the deploy probe |
| `https://<API_HOST>/api/v1/health/ready` | 200 `ok` / `degraded`, 503 `down` | uptime monitors |

`/api/v1/health/ready` checks, each with a short timeout: the database, the queue Redis and the cache (critical, 503 when one fails), and Meilisearch, the scheduler heartbeat and Horizon's workers (200 `degraded`). The body lists each check as `ok`, `fail`, `stale`, `unknown` or `disabled`; failures are logged with the reason, never shown.

Uptime monitoring runs outside the server (UptimeRobot or Better Stack free plans), every minute:

1. `https://qbazaar.qa/`, expect 200, alert after 2 failed checks.
2. `https://api.qbazaar.qa/api/v1/health/ready`, expect 200: pages when the API is down.
3. The same URL as a keyword monitor for `"status":"ok"`, alert after 5 minutes: catches a stopped scheduler, Horizon or Meilisearch. Right after a deploy the scheduler reads `unknown` for up to a minute (the cache is cleared), which the 5-minute delay absorbs.
4. Heartbeat (cron) monitors for `BACKUP_HEARTBEAT_URL` (daily, 2 h grace) and `RESTORE_HEARTBEAT_URL` (monthly, once enabled).

Send alerts to e-mail plus a phone channel (SMS, the app's push, or Telegram) that reaches the owner at night.

**Sentry:** unhandled exceptions are reported through `Integration::handles()` in `bootstrap/app.php`; without `SENTRY_LARAVEL_DSN` the SDK sends nothing. Put the DSN in `/root/qbazaar-secrets/api.overrides.env`, re-run `render-env.sh`, `config:cache`, reload PHP-FPM, restart Horizon, then `php artisan sentry:test`. 5% of requests are traced (`SENTRY_TRACES_SAMPLE_RATE=0.05`) and no personal data is sent (`SENTRY_SEND_DEFAULT_PII=false`). In Sentry, alert on new issues and on a spike in events.

### Backups

`scripts/backup.sh` runs as root every night at 04:30 Qatar time, after the pruning jobs. Cron runs the root-owned copy that `scripts/install-ops.sh` puts in `/usr/local/lib/qbazaar-ops/`, never the clone the deploy user can write.

| What | Local (`/var/backups/qbazaar`, 7 days) | Off-site (`BACKUP_OFFSITE`) |
|---|---|---|
| Database: consistent dump, no lock (`--single-transaction`), checked complete | `db/` | `db/daily/` 14 days, `db/monthly/` one per month for a year |
| Config: both `.env` files, `/root/qbazaar-secrets`, the settings file, service and Apache configs | `config/` | `config/` 14 days |
| Meilisearch snapshot | (in `/var/lib/meilisearch/snapshots`) | `meili/`, latest |
| Media: the R2 buckets (`BACKUP_MEDIA_SOURCES`) and `storage/app` | — | `media/<source>/current`, with removed or replaced files kept 30 days under `deleted/<date>/` |

Off-site copies go through rclone to a **`crypt`** remote (the script refuses any other): the dumps hold personal data and the config bundle holds secrets. R2 is read through its own read-only token. A media sync that would delete more than `BACKUP_MEDIA_MAX_DELETE` files stops instead, so a wrong or empty source cannot empty the mirror. Every run pings `BACKUP_HEARTBEAT_URL`, or `<url>/fail` when it fails.

**Restore tests:** `scripts/restore-test.sh` loads the newest dump (or, with `RESTORE_FROM_OFFSITE=1`, the newest off-site one, which also proves the crypt password) into a scratch database, compares it with live table by table, and drops it. `scripts/meili-restore-test.sh` does the same for the search snapshot. Run both once before launch (the OPS-18.7 acceptance), then monthly from cron.

**Restoring for real** (runbook "Restore" section): put the API in maintenance mode, stop Horizon and the scheduler, load the dump into `qbazaar_app` (it drops and recreates each table), `migrate --force`, `scout:import`, start the workers, leave maintenance mode. Media comes back with `rclone copy <offsite>/media/<source>/current <source>`; a single lost file can be taken from `deleted/<date>/`.

### SSH by key only (OPS-13.1)

`ssh/01-qbazaar-keys-only.conf` is an sshd drop-in that turns off password and keyboard-interactive logins, so only keys work. It is installed on the server as `/etc/ssh/sshd_config.d/01-qbazaar-keys-only.conf` (since 2026-12-04). The `01-` prefix sorts it before `50-cloud-init.conf`, and sshd keeps the first value it reads for a keyword.

**Install:** keep one root session open for the whole procedure. Copy the file to `/etc/ssh/sshd_config.d/`, then `chown root:root` and `chmod 0644` the copied file, run `sshd -t` (it must print nothing), then `systemctl reload sshd`. Open a second terminal and log in with your key. Only close the first session once that new key login works.
**Check:** `sshd -T | grep -E 'passwordauthentication|kbdinteractiveauthentication'` shows `no` for both.
**Rollback:** `rm /etc/ssh/sshd_config.d/01-qbazaar-keys-only.conf && systemctl reload sshd`.

## Manual deploy (if Actions is down)

```bash
ssh qbazaar@<SERVER_IPV4>
cd ~/qbazaar
flock -o .git/qbazaar-deploy.lock git fetch origin --prune
flock -o .git/qbazaar-deploy.lock git restore --source=origin/production --staged --worktree -- deploy
bash deploy/scripts/deploy-api.sh    # or deploy-web.sh
```

The two `flock` lines do what the workflows do first: they bring the deploy scripts, and nothing else, to `origin/production`. Each script then fetches and moves only its own tree ([One clone, two trees](#one-clone-two-trees)).

## Folder layout

```
deploy/
├── README.md                       this file
├── DEPLOY-CHECKLIST.md             ordered production deploy checklist
├── NEW-SERVER-RUNBOOK.md          first-time setup of the current server
├── CPANEL-FLEETEYE-RUNBOOK.md      first-time setup of the retired fleeteye server (Arabic)
├── env.production.template         API .env template
├── web.env.production.template     web .env.production template
├── ops.env.example                 /etc/qbazaar/ops.env: settings of the root ops scripts (names only)
├── scripts/                        deploy-api.sh, deploy-web.sh (run by the workflows), common.sh, render-env.sh (root, writes both .env files);
│                                   root ops: install-ops.sh, backup.sh, restore-test.sh, meili-restore-test.sh, mysql-slow-digest.sh, fpm-pool-size.sh, ops-common.sh;
│                                   batch-b.sh (server batch B, one step at a time)
├── tests/                          tree-split.sh (Ops CI: each deploy moves only its own tree, git under the lock);
│                                   batch-b-b4prep.sh (Ops CI, root on a throwaway runner: b4prep on a mock cPanel account)
├── systemd/                        horizon, reverb, scheduler, web, meilisearch, redis-cache, qbazaar-guard-firewall units
├── apache/                         web.include.conf (WEB_HOST), api.include.conf (API_HOST), cloudflare-only.conf (both),
│                                   ea4-mpm-event.json (EasyApache 4 prefork -> event delta)
├── php/                            api.php-fpm.yaml (cPanel pool), zz-qbazaar-opcache.ini
├── firewall/                       qbazaar-guard.nft + README (own nft table, drops 3306, 3000, 110, 143, 111)
├── sysctl/                         90-qbazaar-redis.conf
├── redis/                          queue.conf (6379), cache.conf (6380), cache-auth.conf.example (requirepass template)
├── mariadb/                        zz-qbazaar.cnf
├── meilisearch/                    limits.toml (lines for /etc/meilisearch.toml)
├── sudoers/                        qbazaar-deploy
├── cron/, logrotate/               qbazaar-ops (installed by install-ops.sh)
├── cloudflare/                     WAF, rate-limit and cache rules; cache-hit-ratio.sh
└── keys/github-actions.pub         public key for the deploy user
```
