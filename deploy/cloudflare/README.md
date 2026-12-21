# Cloudflare: cache, rate-limit and WAF rules (OPS-18.18, OPS-18.9)

The zone `qbazaar.qa` is on Cloudflare with `@`, `www` and `api` proxied, SSL mode Full (strict), and `cdn.qbazaar.qa` as the R2 custom domain. This folder holds the rules that are still open, as reviewed config:

| File | What |
|---|---|
| [`rules.json`](rules.json) | Every rule, grouped by Rulesets API phase. The source of truth: change it here first, then in Cloudflare. |
| [`cf-rules.sh`](cf-rules.sh) | Plans, backs up, applies and rolls back `rules.json` through the Rulesets API; run by the *Cloudflare rules* workflow ([below](#applying-from-github-actions)). |
| [`tests/`](tests/) | Its CI tests (Ops CI): `rules.json` against the Free limits, the plan logic, and every mode against a mock of the API. No credentials. |
| [`cache-hit-ratio.sh`](cache-hit-ratio.sh) | Edge cache hit ratio for a host over the last 24 h (GraphQL Analytics API). |
| [`../apache/cloudflare-only.conf`](../apache/cloudflare-only.conf) | The origin side: Apache answers only Cloudflare's addresses. |

The order to apply them, with rollback for each step, is in [DOCS/M5-LAUNCH-RUNBOOK.md](../../DOCS/M5-LAUNCH-RUNBOOK.md), steps 12 and 13.

## Plan limits

The rules are written to fit the **Free** plan; the Pro-only rules live apart in the `pro_only` section of `rules.json`, which `cf-rules.sh` never sends, so the Free-plan `PUT` body stays valid. `cf-rules.sh` refuses to plan or apply when a phase has more rules than the Free column allows, when the rate limiting rule counts anything but the IP over 10 s or tests anything but the path, and when a rule uses the *Log* action (Enterprise only).

| | Free | Pro |
|---|---|---|
| WAF custom rules | 5 | 20 |
| Rate limiting rules | 1 (period 10 s, block 10 s, counted per IP; the expression may use only the path) | 2 (period up to 1 min; host, path and query, not the method) |
| Cache rules | 10 | 25 |
| Managed rules | Cloudflare Free Managed Ruleset | Cloudflare Managed Ruleset + OWASP |

Check the current numbers on the zone's *Security → WAF* page before applying: Cloudflare changes them from time to time.

## The rules

### WAF custom rules (*Security → WAF → Custom rules*)

1. **Block probes** for paths this stack never serves: any `.php` other than Laravel's `/index.php`, `/.env*`, `/.git*`, `/vendor/`, `/wp-*`, `/xmlrpc*`, on all three hosts. Bots try these by the thousand; blocking them at the edge keeps them out of PHP-FPM and the logs.
2. **Media host is read-only:** anything but `GET`, `HEAD` and `OPTIONS` on `cdn.` is blocked.
3. **Admin panel challenge (optional, off):** a managed challenge on `/admin` from outside the listed countries. Start it in *Log* mode for a week where the plan has that action (Enterprise only; on Free, turn it on and watch *Security → Events*); a challenge in the middle of an admin session can break the panel's background requests until the page reloads.

Also on this page:

- **Managed rules:** make sure the managed ruleset is deployed (the PHP2Shell follow-up). On Free it is on by default.
- **Bot Fight Mode: leave off.** It cannot be limited to the web host on Free, and its JavaScript challenges break the mobile app's API calls.

### Rate limiting rule (*Security → WAF → Rate limiting rules*)

Free allows one rule, so it guards the endpoints whose abuse costs money: `/api/v1/auth/*` (sign-in, sign-up, password reset and the SMS and e-mail codes), 40 requests per 10 seconds per IP, blocked for 10 seconds. `/api/v1/auth/refresh` is left out: the web server refreshes the session of every browser from its own address, so an edge limit per IP would sign every web visitor out at once; Laravel limits refresh per token and per visitor address (the web server forwards it with `QBAZAAR_WEB_PROXY_KEY`). On Free the expression may only test the path (not the host or the method); that is enough here, because only the API serves `/api/v1/auth/` and every route under it but the two e-mail link checks is a `POST`. Laravel's own limits (`throttle:auth`, `throttle:otp`, per account and per IP) stay the precise layer; this one only stops floods before they reach PHP. Mobile carriers in Qatar put many users behind one address (CGNAT), so the edge threshold is deliberately loose. The *Log* action that would let it watch before blocking is Enterprise-only, so on Free the first day runs with this loose threshold: look at *Security → Events* during that day, and if real users are blocked, roll back (or set `"enabled": false` in `rules.json` and apply); a threshold that hits real users is worse than none.

With Pro, take the rule from the `pro_only.http_ratelimit` section of `rules.json`, add it to the `http_ratelimit` array (a `PUT` replaces the whole phase, so send both rules together) and enable it: search and image uploads, 100 requests per minute per IP. In the same change, raise the Free checks in `cf-rules.sh` (`free_limit` and `free_plan_errors`) to the Pro column, or it will refuse the file.

### Cache rules (*Caching → Cache Rules*)

| Rule | Match | Setting | Why |
|---|---|---|---|
| Media | host `cdn.qbazaar.qa` | Eligible for cache; edge and browser TTL respect origin | R2 objects carry their own `Cache-Control`: conversions `public, max-age=31536000, immutable`, older uploads a week |
| Next.js assets | host `qbazaar.qa`, path starts with `/_next/static/` | Eligible; edge TTL 1 year | File names are content hashes |
| API | host `api.qbazaar.qa`, path not under `/storage/` | Bypass cache | Answers depend on the token and `Accept-Language`, and the edge ignores `Vary` |

#### Web HTML (the two rules after these three, order matters)

| Rule | Match | Setting | Why |
|---|---|---|---|
| Web HTML bypass (first) | host `qbazaar.qa`, and any of: private paths (`/api/`, `/account`, `/checkout`, `/post-ad`, `/impersonate`, the auth pages, `/search`, `/_next/data`, `/help/search`, paths ending `/buy` or `/offer`), `_rsc` in the query, an RSC request header, a refresh or session cookie, or a `NEXT_LOCALE` cookie that is not exactly `ar` | Bypass cache | Signed-in, English and Flight (RSC) traffic must never share a copy |
| Web HTML cache | host `qbazaar.qa`, GET or HEAD, the public page paths (`/`, `/categories`, `/companies`, `/help`, `/c/`, `/ads/`, `/u/`, `/p/`, `/help/articles/`, `/help/c/`), no query or `page=2..5` on the listing routes only, none of the bypass conditions | Eligible; edge TTL respect origin with status codes 300-599 set to -1 (never cached); browser TTL respect origin | The origin (`qbazaar-web/proxy.ts`) marks only anonymous Arabic pages `public, s-maxage`; browsers get `max-age=0` and never keep stale HTML |

Later rules override earlier ones, so the cache rule repeats every bypass condition itself; the bypass rule is the readable list and the cache rule cannot re-enable what it excludes. Cloudflare ignores `Vary`, which is why the RSC request headers (`RSC`, `Next-Router-Prefetch`, `Next-Router-State-Tree`, `Next-Url`, `Next-Action`) are tested by name, not only the `_rsc` query. The names are compared lower-cased (`any(lower(http.request.headers.names[*])[*] in {...})`) because HTTP/1.1 keeps the sender's case.

The language test is `all(http.request.cookies["NEXT_LOCALE"][*] eq "ar")`: true with no cookie or only `ar` values, false for anything else, so `x=NEXT_LOCALE=ar` inside another cookie cannot poison the shared copy (a plain `contains` test could).

`Set-Cookie`: Cloudflare's documented default is not to cache a response carrying `Set-Cookie` (default cache behavior page, "Set-Cookie header exists"; Free plans cannot switch Origin Cache Control off). No public page sets a cookie either; `markPublic` guards the headers the proxy sees and the edge default is the second line of defence. Verify it in the smoke test below.

If the API refuses a field when applying (the workflow restores the previous phase and fails):
- `any(lower(http.request.headers.names[*])[*] in {...})` refused: replace it in both rules with `http.request.headers["rsc"][0] eq "1"` or `http.request.headers["next-router-prefetch"][0] eq "1"`, or drop it. Next 16 puts `_rsc` on every Flight fetch and the origin never marks an RSC response public, so `_rsc` plus respect origin still holds.
- `all(http.request.cookies["NEXT_LOCALE"][*] eq "ar")` refused: use `not http.cookie contains "NEXT_LOCALE"` instead (caches only visitors who never switched language; poison-proof).
- `status_code_ttl` refused together with respect origin: use `override_origin` with `default` 120 and the same `status_code_ttl`, browser TTL `bypass`, and per-path TTL rules.

Smoke test after apply (replace the ids and slugs with real ones; two requests per page, the second must be a hit):

```bash
curl -sI https://qbazaar.qa/ | grep -iE 'cf-cache-status|^age|cache-control|set-cookie'   # MISS or EXPIRED
curl -sI https://qbazaar.qa/ | grep -iE 'cf-cache-status|^age|set-cookie'                # HIT, age grows, no set-cookie
curl -sI https://qbazaar.qa/ads/{id} | grep -i cf-cache-status                           # twice: second is HIT
curl -sI 'https://qbazaar.qa/c/{slug}?page=2' | grep -i cf-cache-status                  # twice: second is HIT
curl -sI https://qbazaar.qa/help/search | grep -i cf-cache-status                        # DYNAMIC or BYPASS
curl -sI https://qbazaar.qa/login | grep -i cf-cache-status                              # DYNAMIC or BYPASS
curl -sI -H 'Cookie: NEXT_LOCALE=en' https://qbazaar.qa/ | grep -i cf-cache-status       # DYNAMIC or BYPASS
curl -sI -H 'Cookie: qb_refresh_token=<real signed-in cookie>' https://qbazaar.qa/ | grep -i cf-cache-status  # DYNAMIC or BYPASS
curl -sI -H 'RSC: 1' https://qbazaar.qa/ | grep -i cf-cache-status                       # DYNAMIC or BYPASS
curl -sI 'https://qbazaar.qa/?_rsc=x' | grep -i cf-cache-status                          # DYNAMIC or BYPASS
curl -sI 'https://qbazaar.qa/?utm_source=x' | grep -i cf-cache-status                    # DYNAMIC
curl -sI https://qbazaar.qa/ads/00000000000000000000000000 | grep -iE 'HTTP/|cf-cache-status'  # 404, never HIT
curl -sI https://qbazaar.qa/c/no-such-category | grep -iE 'HTTP/|cf-cache-status'        # 404, never HIT
curl -s https://qbazaar.qa/ | grep -o '<html[^>]*>'                                     # lang="ar" dir="rtl"
```

Also check after apply:

- No `Set-Cookie` header on any HIT (the greps above show it; it must stay empty).
- The `_next/static` rule and the API rule behave as before: a static chunk under `/_next/static/` is a HIT with a one-year edge TTL, and `api.qbazaar.qa` answers are never cached except `/storage/`.
- The expression functions (`all()`, `any()`, `lower()`, `http.request.headers.names`, `http.request.cookies`) must be accepted by the Free plan when the rules are applied; if the API refuses one, use the fallbacks listed above. `all()` over an absent cookie must be true: if it is not, nothing caches and the second request to `/` will not be a HIT.
- Rollback = disable the cache rule (below).

A day later: `bash deploy/cloudflare/cache-hit-ratio.sh qbazaar.qa` (HTML target above 60%, lower than media).

Rollback of the web HTML rules, fastest first: switch the cache rule off in the dashboard (caching stops at once; entries expire by TTL, or use *Purge Everything* once); or run the workflow in **rollback** mode with the apply run id; or revert the `proxy.ts` change (the origin goes back to `private, no-store`, which a respect-origin rule never caches).

Also turn on **Tiered Cache → Smart Tiered Cache** (free): edge locations ask a regional tier before R2, which raises the media hit ratio and cuts R2 reads. If the plan offers it, set the media rule's cache key to ignore the query string, so `?anything` cannot bypass the cache and bill R2 reads.

### Reporting the hit ratio

```bash
CF_API_TOKEN=... CF_ZONE_ID=... bash deploy/cloudflare/cache-hit-ratio.sh            # cdn.qbazaar.qa
CF_API_TOKEN=... CF_ZONE_ID=... bash deploy/cloudflare/cache-hit-ratio.sh qbazaar.qa
```

The token needs only *Zone → Analytics → Read* on `qbazaar.qa`; the token of the workflow below has it too. Pass it in the environment; never save it in the repo or in shell history files. The dashboard shows the same number under *Caching → Overview*.

## Applying from GitHub Actions

The workflow **Cloudflare rules** ([`.github/workflows/cloudflare-rules.yml`](../../.github/workflows/cloudflare-rules.yml)) applies `rules.json` with [`cf-rules.sh`](cf-rules.sh). It runs only by hand, only from `main` (so only reviewed rules are applied), one run at a time, and it writes only the three phases in `rules.json` (custom rules, rate limiting, cache rules) and the two tiered cache settings. Managed rules, Bot Fight Mode, DNS and SSL are not touched.

Its two secrets are kept in the GitHub environment `cloudflare`, not in the repository. A job gets an environment's secrets only when it names the environment and its branch passes the environment's branch policy, which here lets only `main` in. So anyone who can push a branch still cannot run an edited copy of the workflow (one without the `main` check, say) with the token: GitHub refuses that job before its first step. The `main` check inside the workflow stays as a second lock. GitHub lists each run as a deployment to `cloudflare`; that is how it records the use of an environment, nothing else is deployed.

A `PUT` on a phase replaces **every** rule in that phase, including rules made by hand in the dashboard; `plan` lists those as *remove*, and `apply` saves them in its backup first.

### One-time setup

Steps 1, 2 and 4 are the owner's; step 3 needs a repository admin and comes before step 4.

1. **Create the API token.** Cloudflare dashboard → *My Profile → API Tokens → Create Token → Create Custom Token*. Name it `qbazaar-github-rules`. Permissions, all *Zone*:

   | Permission | Level | Used for |
   |---|---|---|
   | Zone WAF | Edit | custom rules (`http_request_firewall_custom`) and the rate limiting rule (`http_ratelimit`) |
   | Cache Rules | Edit | cache rules (`http_request_cache_settings`) |
   | Zone Settings | Edit | Tiered Cache and Smart Tiered Cache |
   | Analytics | Read | `cache-hit-ratio.sh` (optional) |

   *Zone Resources:* Include → Specific zone → `qbazaar.qa`. Leave *Client IP Address Filtering* empty (GitHub's runners change address). Create it and copy it once; Cloudflare does not show it again.
2. **Find the zone id:** the dashboard → `qbazaar.qa` → *Overview* → *API* box on the right → *Zone ID*.
3. **Create the `cloudflare` environment** (a repository admin): GitHub → the repository → *Settings → Environments → New environment*, name `cloudflare` → *Configure environment*. On its page:
   - *Deployment branches and tags*: choose **Selected branches and tags** → *Add deployment branch or tag rule* → *Ref type* **Branch**, name pattern `main` → *Add rule*. The list then holds `main` and nothing else: no other branch, no tag, no wildcard.
   - *Deployment protection rules*: untick **Allow administrators to bypass configured protection rules** → *Save protection rules*. *Required reviewers* and *Wait timer* can stay empty; a required reviewer would make every run, `plan` included, wait for an approval.

   A run of the workflow that names an environment which does not exist yet creates it, without any rule. If the workflow has run before this step, `cloudflare` is already in the list: open it and set the same two things.
4. **Add both as secrets of that environment:** *Settings → Environments → `cloudflare` → Environment secrets → Add environment secret*: `CF_API_TOKEN` (the token) and `CF_ZONE_ID` (the zone id). **Not** under *Settings → Secrets and variables → Actions → Repository secrets*: a repository secret reaches every workflow on every branch. If they were added there earlier, delete them there. Paste them in the environment and nowhere else: not in an issue, a PR, a commit or a chat.

### Each time rules.json changes

1. Change `rules.json` in a PR; Ops CI checks it against the Free limits. Merge it.
2. *Actions → Cloudflare rules → Run workflow*, branch `main`, mode **plan**. It changes nothing. Read the log or the run's summary: rule by rule *add*, *change* (with the field names and the new value from `rules.json`), *remove*, *same*, a note when the order changes, and the tiered cache settings. Live rules that are not in `rules.json` are named only: the logs of a public repository are public, so their expressions are never printed.
3. Run it again with mode **apply**. It prints the plan once more, saves the zone as it is (the artifact `cloudflare-backup-<run id>`, kept 90 days), then replaces each phase in turn and reads it back. If a phase is refused or does not read back as sent, that phase is put back from the backup at once and the run fails; the log names the phases already applied before it. Last it turns on Tiered Cache and Smart Tiered Cache the same way.
4. Check the site as in step 12 of the [runbook](../../DOCS/M5-LAUNCH-RUNBOOK.md#12-cloudflare-rules-ops-1818-ops-189).
5. A day later, the hit ratio: `bash deploy/cloudflare/cache-hit-ratio.sh` (media above 90%).

### Rollback

*Run workflow*, mode **rollback**, `apply_run_id` = the id of the apply run (the number at the end of its URL, `…/actions/runs/<id>`). It puts back every phase and both settings from that run's backup and reads them back. It saves its own backup first, so a rollback can be undone the same way with its own run id. A single rule can also be switched off faster in the dashboard; the next `plan` shows it as *change*.

The backup is encrypted with the token (AES-256, key from PBKDF2), because anyone signed in to GitHub can download the artifacts of a public repository, and whoever holds the token can read the zone anyway. So a backup can only be put back with the token it was made with: after rotating the token, older backups cannot be read, and the next apply makes a fresh one. To read a backup yourself, download the artifact and, in a shell that keeps no history of it:

```bash
read -rs CF_API_TOKEN && export CF_API_TOKEN
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:CF_API_TOKEN -in cloudflare-backup.json.enc | jq .
```

### Without GitHub Actions

`cf-rules.sh` runs anywhere with bash, curl, jq and openssl, with the same two values in the environment, read so they stay out of the shell history (`read -rs CF_API_TOKEN; read -rs CF_ZONE_ID; export CF_API_TOKEN CF_ZONE_ID`): `plan`, `backup DIR`, `apply DIR` (needs the backup in `DIR`) and `rollback DIR`. Its header lists the offline commands (`validate`, `body`, `diff`) that need no credentials.
