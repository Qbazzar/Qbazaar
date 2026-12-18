# QBazaar V2: milestones and tasks

> **Updated:** 2026-11-29 · **Plan and decisions:** [`V2-PLAN.md`](V2-PLAN.md) · **Roadmap:** [`ROADMAP.md`](ROADMAP.md) · **Audit:** [`DOCS/AUDIT-2026-09-30.md`](../DOCS/AUDIT-2026-09-30.md) · **Mobile gaps:** [`GAP-ANALYSIS-MOBILE.md`](GAP-ANALYSIS-MOBILE.md)
> The MVP (Sprints 0–12) is archived in [`MILESTONES.md`](MILESTONES.md).

## How to read this file

- The phases below run in execution order, M0 → M7. Each phase is a GitHub milestone, and each table row is a GitHub issue titled `<ID> <task>`.
- Backend, web, admin, contract and ops tasks live in `Qbazzar/Qbazaar`. Mobile tasks (`MB-*`) live in `Qbazzar/Qbazaar-mobile`.
- A script syncs the issues from this file. Keep the `## Sprint N — Mx …` headings, the table headers and the ID cells exactly as they are. Tasks can move between tables; IDs are never renumbered or reused.
- A task is open unless it sits in a **Done** table.

**Priority:** `[P0]` needed for the phase to exit · `[P1]` should land in the phase · `[P2]` can slip to a later phase.
**ID prefixes:** `SEC` security · `BE` backend · `CT` contract (OpenAPI) · `QA` tests · `OPS` operations/deployment · `AD` admin panel · `MB` mobile app · `FE` web.

**Definition of done**
- **Backend:** FormRequest + Resource + Policy (where it applies) + Pest tests + an OpenAPI entry + Pint and PHPStan passing in CI (`.github/workflows/ci.yml`).
- **Mobile:** `tsc --noEmit` clean + no mock left on the switched path + the flow tested on a real device or in Expo Go.
- **Web:** `npm run typecheck` + `npm test` + `npm run build` pass, and the page matches its `Qbazaar-front` reference.

## Status

| Phase | Sprint | Tasks | Done | Open | State |
|---|---|---|---|---|---|
| M0 Preparation and alignment | 13 | 25 | 23 | 2 | Audit fixes merged (#147–#153); OpenAPI v1.1 and the reviews endpoints merged (#290); the mobile polish, category tree and branch cleanup are done (Qbazaar-mobile #28, #30); left: owner actions (OPS-13.1) and the client decisions (OPS-13.2) |
| M1 Closing the backend gaps | 14 | 75 | 73 | 2 | Performance batch merged (#199–#203); R2 storage live; left: new-device SMS and Google/Apple, both built and waiting for provider credentials |
| M1b Orders and payments | 14 | 10 | 10 | 0 | Backend done: ledger, orders, checkout, settlements, withdrawals, disputes, promotions, notifications (#207–#212); demo data now follows the original design (#287, run on production on 2026-11-11) |
| M2 Connecting the mobile app | 15 | 15 | 10 | 5 | Qbazaar-mobile #24–#26 (API layer, catalog, passwordless sign-in) and #27–#31 are merged: chat with realtime and push taps, selling, photo compression, favorites and social, Arabic + RTL, and (#31) the passwordless password change and account deletion with the emailed code from API #296; the wallet, seller accept/reject, settlements, withdrawals, bank accounts and paid promotion are built in #31 but MB-15.11 stays open until a device check; left: that device check, Google/Apple and Firebase credentials, and the deep-link files |
| M3 Web on the new design | 16 | 18 | 17 | 1 | Every page is on the new design, orders included (#218, #221–#227); design parity phases 1 and 2 merged (#237–#242, #254, #256, #257, #263, #265, #266, #269), then phase 3: copy pass and shared components (#274–#276) and the final rounds F1 to F3 (#283–#285, #291); the gate itself was fixed (#286, #288); web performance part 2 merged (#282); the owner accepted the current web performance on 2026-12-12 (FE-16.18, FE-16.7 done); left only FE-16.17, the gate on the signed-in pages |
| M4 Admin additions | 17 | 26 | 26 | 0 | Every M4 task is done (#249–#280): settings, page shell, dashboard, deal panel, revenue page, companies and business verification, home sections, category tree and fields editor, moderation tools, staff inbox and queue, staff 2FA, conversation access with a reason, broadcasts and permission matrix; the gateway-dependent payments work waits for M7 |
| M5 Deployment on the new server | 18 | 18 | 11 | 7 | Live on qbazaar.qa through Cloudflare (Mumbai box), images on R2 at cdn.qbazaar.qa; push-to-deploy works (#215) and the web deploy now waits for typecheck, lint, test and build; Meilisearch, Horizon and Reverb run in production, media on R2; the repo side of the rest is merged in #292 (runbook, configs, backup and restore scripts, the health/ready endpoint, k6); on 2026-12-03 the firewall guard, PHP-FPM, Redis and MariaDB tuning, Pulse off and daily local backups were applied, and OPcache on 2026-12-04 (MySQL tuning, Pulse, PHP-FPM/OPcache, the Redis split and the Meilisearch limits count as done, the rest is partly applied, see "Done — server tuning on production" below); left: off-site backups, alerts, Reverb capacity, WAF and rate limits, the load test, real SMS and push |
| M6 Releasing the mobile app | 19 | 5 | 3 | 2 | Release prep done (Qbazaar-mobile #33, #305): brand icons and splash, the Arabic app name, EAS profiles with native Android and iOS builds green on CI, store listings in both languages, privacy answers, screenshots and the real privacy policy; left: TestFlight and Play internal testing, then the store submission, both on the owner's accounts |
| M7 Electronic payment (later) | 20+ | 7 | 1 | 6 | Seller reviews after a completed order are done (#302, #303, Qbazaar-mobile #32); the rest is postponed by the owner until after launch (decision 2026-12-12) |
| **Total** | | **199** | **174** | **25** | |

---

## Sprint 13 — M0 Preparation and alignment

**Goal:** make the current system safe and predictable before any V2 work: close the critical audit findings, get CI gating deploys, and align the mobile app and the contract with the backend.

**Exit criteria:** every [P0] below is done · CI is green on `main` · the production steps listed in [`deploy/README.md`](../deploy/README.md#pending-production-steps-after-m0) have been run.

### Done (merged 2026-09-30)

> Status: ✅ done. #147 → OPS-13.3, OPS-13.4, OPS-13.5, OPS-13.6, BE-13.1 · #148 → SEC-13.6, SEC-13.7 · #149 → BE-13.2, BE-13.3 · #150 → SEC-13.1, SEC-13.2 · #151 → SEC-13.3, SEC-13.4, AD-17.8 · #152 → SEC-13.5, SEC-13.8 · #153 → QA-13.1, OPS-13.7

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| SEC-13.1 | Escape JSON-LD + reject markup in ad title/description + </script> regression test | [P0] | Fixes audit finding SEC-02 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.2 | Server-generated upload filenames; FilesMatch instead of AddHandler; disable PHP in /storage | [P0] | Fixes audit finding SEC-01 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.3 | Enforce Spatie permissions per admin route + no actions on higher/equal staff + role tests | [P0] | Fixes audit finding SEC-03, ADM-01, ADM-02 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.4 | Admin login throttle + status check in login/EnsureStaff + force change of seeded password | [P0] | Fixes audit finding ADM-03, ADM-02 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.5 | Re-moderation on edit/image add of ACTIVE ads | [P0] | Fixes audit finding SEC-06, F2 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.6 | Phone OTP via SMS only + purpose/channel column + apply phone.verified | [P0] | Fixes audit finding SEC-04, F6 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.7 | Link refresh tokens to sessions; revoke both; status check in rotate; burn on suspend | [P0] | Fixes audit finding SEC-05, F4 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.8 | Suspending a user hides their ads; block chat/offers on inactive seller/ad or allow_chat=false | [P0] | Fixes audit finding ADM-06, F7, PRD-06 (DOCS/AUDIT-2026-09-30.md) |
| OPS-13.3 | Horizon consumes default+low + queue coverage test | [P0] | Fixes audit finding RT-1 (DOCS/AUDIT-2026-09-30.md) |
| OPS-13.4 | Scheduler systemd unit (promote OPS-14.1) | [P0] | Fixes audit finding RT-2 (DOCS/AUDIT-2026-09-30.md) |
| OPS-13.5 | SCOUT_DRIVER=meilisearch default, drop database rollback, driver guard + null-safe toSearchableArray | [P0] | Fixes audit finding RT-4, PERF-01 (DOCS/AUDIT-2026-09-30.md) |
| OPS-13.6 | SCOUT_QUEUE=true + after_commit, remove double sync | [P1] | Fixes audit finding RT-3, PERF-07 (DOCS/AUDIT-2026-09-30.md) |
| OPS-13.7 | Merge ci/monorepo-workflows; deploy-api depends on CI | [P0] | Fixes audit finding RT-5 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.1 | Remove double listener registration + listener count test | [P0] | Fixes audit finding F1 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.2 | Promote BE-14.1: broadcasting auth under api/v1 with auth:sanctum | [P0] | Fixes audit finding F3 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.3 | Fix support ticket guard + reply/new-ticket notifications + tests | [P0] | Fixes audit finding F8, PRD-12 (DOCS/AUDIT-2026-09-30.md) |
| QA-13.1 | Hermetic tests: SCOUT_DRIVER=collection + meilisearch group | [P0] | Fixes audit finding ARCH-02, F18, RT-8 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.8 | Fix admin ads bulk delete (ULID) via model delete | [P1] | Fixes audit finding ARCH-04, ADM-05 (DOCS/AUDIT-2026-09-30.md) |

### Done — contract (merged 2026-11-11)

> Status: ✅ done. #290 → CT-13.1, CT-13.2. The spec is v1.1.0, validates with 0 errors (it had 83), and a CI job (`contract.yml`) now lints it on every change.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| CT-13.1 | OpenAPI v1.1: add all the new M1 endpoints and mark them `x-status: planned` | [P0] | `v1.yaml` validates; each new endpoint has a request and a response |
| CT-13.2 | Add the missing `reviews` endpoints to OpenAPI | [P2] | They match the existing routes |

### Done — mobile and branches (merged 2026-11)

> Status: ✅ done. Qbazaar-mobile #30 → MB-13.1 (re-shot at 360/390/430, Orders icon fixed) · Qbazaar-mobile #28 → MB-13.2 (one category tree) · OPS-13.8: branch cleanup done; QB has only `main` and `production`, and the mobile repo only `main` plus active work.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| MB-13.1 | Finish the mobile design polish round (re-shoot at 390/430, fix the Transactions title at 360, merge `polish/mobile-ergonomics`) | [P0] | No text overflow or broken wrapping at 360/390/430; branch merged |
| MB-13.2 | Unify the app's browse and sell category trees into one taxonomy that matches the backend | [P0] | One `Category` type with the same slugs as `/categories/tree` |
| OPS-13.8 | Branch cleanup (delete merged, merge docs/v2-plan, drop stale) | [P2] | Fixes audit finding الفروع (DOCS/AUDIT-2026-09-30.md) |

### Still open

> OPS-13.1 needs the owner's actions. OPS-13.2: the domain is decided (qbazaar.qa) and the owner's decisions are recorded (commission, debt ceiling, deadline and promotion prices are admin settings; in-app promotion works the same as the web; legal pages go through Admin → Pages and the Help Centre). The payment gateway is decided (2026-12-12): it is postponed until after launch, and the launch goes ahead without it (cash on delivery or handover, plus bank transfer or wallet for commission debt and paid promotions). The SMS provider and account ownership still wait on the client, so OPS-13.2 stays open.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-13.1 | Security: revoke the Figma token; move and rotate the Firebase key; change the VPS root password and disable password SSH | [P0] | No secrets outside `.env`; SSH by key only |
| OPS-13.2 | Settle the open questions in `V2-PLAN.md §4` with the client | [P0] | Every question has a written decision |

## Sprint 14 — M1 Closing the backend gaps (no payments)

**Goal:** give the mobile app and the new web everything they need from the API, and close the remaining audit findings on the way, so M1b builds money features on a sound base. Every new endpoint goes into OpenAPI (CT-13.1) before it's built.

**Entry:** M0 [P0] tasks done. **Do first:** BE-13.4 and SEC-13.9 (both block M1b), then the security block.

**Exit criteria:** every [P0] below is done and in OpenAPI · the M1 rows in `GAP-ANALYSIS-MOBILE.md` are ✅ · new uploads land on R2 · Turnstile protects registration and code requests.

### Done — performance batch (merged 2026-10-02)

> Status: ✅ done. #199 → BE-13.26, BE-13.27, BE-13.32, BE-13.35 · #200 → BE-13.9, BE-13.17, BE-13.19, BE-13.23 · #201 → BE-13.29, BE-13.30, BE-13.33, BE-13.37 · #202 → BE-13.24, BE-13.28, BE-13.34 · #203 → BE-13.25, BE-13.31, BE-13.36, BE-13.38. All critical and high findings of DOCS/PERF-AUDIT-2026-10-01.md on the backend are closed; the server-side ones are OPS-18.11–OPS-18.18.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| BE-13.9 | Scheduled pruning (sanctum, refresh/otp, activitylog, guest recents) | [P1] | Fixes audit finding RT-6, PERF-13, F17 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.17 | NOT_FOUND/FORBIDDEN error codes + config-driven validation limits | [P2] | Fixes audit finding ARCH-11, ARCH-12 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.19 | Small fixes: reviews withTrashed, queued reset/verify mails, ReportCreated listener | [P2] | Fixes audit finding PERF-15, PERF-16, F16 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.23 | Layering refactor: Review/Support actions, UserModerationService, resources | [P2] | Fixes audit finding ARCH-06 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.24 | Async ad moderation + pHash duplicate detection in a ModerateAdJob chained after ProcessAdImagesJob, compared in SQL (BIT_COUNT on an integer phash) | [P0] | Fixes PERF2-01: publishing never scans all images or holds row locks while moderating; duplicate detection still works; tests |
| BE-13.25 | Catalog cache warmer (home feed, category/place counts) on the scheduler + stale-while-revalidate reads; no per-ad-event invalidation | [P0] | Fixes PERF2-02: no rebuild stampede; counts at most ~2 minutes stale; supporting indexes added |
| BE-13.26 | Refresh tokens hashed with HMAC-SHA256 (lazy migration from bcrypt) + token-keyed /refresh limiter + rate limiters not keyed by IP alone (TrustProxies-aware) | [P0] | Fixes PERF2-03/04: refresh costs no bcrypt; users behind CGNAT/Cloudflare are not locked out; old tokens keep working |
| BE-13.27 | Queue topology: realtime, notifications, search, media, low queues; per-job tries/backoff/timeout; broadcasts and Scout on their queues; after_commit; Horizon supervisors per queue | [P0] | Fixes PERF2-06: image work cannot delay chat; transient failures retry; a test asserts every queue used is consumed |
| BE-13.28 | Image pipeline: thumbnail generated on the queue (or Imagick), dedicated uploads limiter, short lock wait, originals downscaled on the queue, lower max image size | [P1] | Fixes PERF2-05: an upload request does no heavy image work; stored originals are bounded |
| BE-13.29 | Saved-search matching on indexed filter columns with an SQL prefilter, hourly digest, ShouldBeUnique | [P1] | Fixes PERF2-07: approving an ad does not scan every saved search in PHP |
| BE-13.30 | Chat inbox at scale: denormalized unread counters or a participants table, inbox query without OR, badge updates over Reverb | [P1] | Inbox and unread badge use indexed queries only; tests |
| BE-13.31 | Public feed: stored seller_active flag, cursor/simple pagination, the full index migration from the perf audit | [P1] | Feed queries use indexes (EXPLAIN noted in the PR); no COUNT(*) on hot paths |
| BE-13.32 | Throttle Sanctum last_used_at writes to at most once per 5 minutes | [P1] | No write per authenticated request |
| BE-13.33 | Search: one rawSearch for hits + facets, throttle:search, no N+1 in toSearchableArray, searchIndexShouldBeUpdated, leaner index settings | [P1] | One Meilisearch call per search request; reindex cost reduced |
| BE-13.34 | CDN-friendly media URLs: public conversions on `cdn.` with immutable cache headers; signed originals only on ad detail with hour-bucketed expiry | [P1] | Image URLs are cacheable by Cloudflare; originals stay private |
| BE-13.35 | Forgot-password and verification mails queued + per-email limiter (Turnstile is added by BE-14.11's PR) | [P0] | Reset/verify requests return fast and cannot be used to flood one inbox |
| BE-13.36 | Buffer ad view counts in Redis with a 1-minute flush; cap recently-viewed writes; guest history on the client | [P2] | No row write per ad view |
| BE-13.37 | Expiry sweeps as hourly chunked batches with ShouldBeUnique | [P2] | Sweeps never overlap or run as one huge transaction |
| BE-13.38 | Small perf fixes: stored seller ads_count, public ad-detail cache, scoped ModerationRulesService, no double JSON decode in the response wrapper, StartConversation race, one activity-log row per ad change | [P2] | Each item covered by a test or a benchmark note in the PR |


### Done — batch 2 (merged 2026-10-01)

> Status: ✅ done. #193 → BE-14.6, BE-14.8, BE-14.9, BE-14.10, BE-13.12, BE-13.22 · #194 → BE-14.11, BE-14.14 · #195 → BE-14.28, BE-14.29, BE-14.30, BE-14.21, BE-14.22, BE-14.32, BE-13.21 · #196 → BE-14.24, BE-14.25, BE-14.26, BE-14.27, BE-13.5, BE-13.14, BE-13.16, BE-13.18 · #197 → BE-14.15, BE-14.16, BE-14.18, BE-14.44, BE-14.19, BE-14.31, BE-13.13. BE-14.12 and BE-14.13 are merged in #194 behind config and stay open until the SMS provider and Google/Apple credentials exist.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| BE-13.12 | Cache invalidation (per-slug fields/filters, featured/similar status filter) | [P2] | Fixes audit finding PERF-10, ARCH-10 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.22 | Missing indexes (ads(status,price), notifications created_at, users last_login_at) | [P2] | Fixes audit finding PERF-14 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.21 | Async pHash duplicate detection + persisted moderation result | [P2] | Fixes audit finding PERF-02 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.13 | Saved-search matcher fix + alerts_enabled + PUT | [P1] | Fixes audit finding F10, PRD-08 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.5 | Account deletion via Eloquent + grace check + daily sweep + handle() test | [P1] | Fixes audit finding SEC-11, PERF-09, F9 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.14 | Notification preferences GET/PUT checked in via() | [P1] | Fixes audit finding PRD-08 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.16 | LocaleMiddleware uses sanctum user + real HTTP test | [P2] | Fixes audit finding ARCH-07 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.18 | Browser-openable data export link + complete export | [P2] | Fixes audit finding F15 (DOCS/AUDIT-2026-09-30.md) |

| ID | Task | Endpoint | Priority | Acceptance criteria |
|---|---|---|---|---|
| BE-14.11 | Passwordless login: a code to the email on every login (`/auth/email-otp/send` + `/verify`), and passwordless registration (name, email, phone, account type) | `POST /auth/email-otp/send`, `POST /auth/email-otp/verify` | [P0] | No password field; code is 6 digits, expires in 10 minutes, max 5 attempts, rate-limited; returns tokens on success |
| BE-14.14 | Alias `GET /me` → the current profile | `GET /me` | [P1] | Same shape as `/account/profile` |
| BE-14.6 | Fetch ads by list | `GET /ads?ids=` | [P1] | Preserves order; ignores inactive ads |
| BE-14.8 | `is_favorited` on the ad (optional token) | `/ads/{id}`, lists | [P1] | true/false for the logged-in user, false for guests |
| BE-14.9 | Distance search: `_geo` in Meilisearch + `lat,lng,radius_km` | `GET /search` | [P0] | Results within the radius, sorted by distance when requested |
| BE-14.10 | `most_viewed` sort (index `views_count`) | `GET /search` | [P1] | Correct sort; works together with the filters |
| BE-14.21 | New ad fields: `ad_type`, `shipping`, `postal_code`, `street`, `show_full_address` | `POST/PUT /ads` | [P0] | Migration + validation + in the Resource and in search |
| BE-14.22 | Reserved status + toggle | `POST /ads/{id}/reserve`, `DELETE …/reserve` | [P1] | `reserved` shows on the listing; can't be reserved while a draft |
| BE-14.32 | Notify the admins about every ad waiting for review (database + email + a counter in the panel) | — | [P0] | Every admin with the moderation permission gets a notification the moment an ad is submitted |
| BE-14.15 | Image attachments in messages (`type=image`, media) | `POST /conversations/{id}/messages` multipart | [P0] | Image ≤ 10MB; the message comes back with a `media` URL; `message.sent` is broadcast |
| BE-14.16 | Hide conversations in bulk (per user) | `DELETE /conversations` `{ids}` | [P1] | Hidden only for the requester; reappears on a new message |
| BE-14.18 | New notification types (`ads.new_from_followed`, `ad.price_changed`) + filter `?category=` | `/account/notifications` | [P1] | A price drop on a favorited ad notifies whoever favorited it |
| BE-14.44 | Translatable chat system bubbles: store `message_key` + `params` instead of English text (offer accepted/rejected/countered/withdrawn/expired, offer amount), render in the viewer's language, backfill existing rows | `GET /conversations/{id}/messages` | [P1] | Arabic and English clients see system bubbles in their own language; old messages are migrated; Reverb payload carries the key + params |
| BE-14.19 | IDs list + idempotent add and remove | `GET /account/favorites/ids`, `PUT`/`DELETE /ads/{id}/favorite` | [P0] | Repeating add or remove doesn't fail; the old toggle stays working |
| BE-14.31 | Toggle for saved-search alerts | `PATCH /account/saved-searches/{id}` | [P1] | Alerts stop when it's `false` |
| BE-14.24 | Partial profile update + delete the avatar | `PATCH /account/profile`, `DELETE /uploads/avatar` | [P0] | Editing the name alone works |
| BE-14.25 | Change email / phone with the password + verification | `POST /account/email`, `POST /account/phone` | [P1] | Email: link to the new address + notice to the old one. Phone: OTP |
| BE-14.26 | Saved addresses (table + CRUD) | `/account/addresses` | [P1] | Max 10; one default |
| BE-14.27 | Email preferences | `GET/PATCH /account/email-preferences` | [P1] | Respected when sending emails |
| BE-14.28 | Follows (table + follow/unfollow + lists + counts + remove a follower) | `/users/{id}/follow`, `/account/followers`, `/account/following` | [P0] | Can't follow yourself; blocking removes the follow in both directions |
| BE-14.29 | Companies directory (business accounts) with search and pagination | `GET /companies` | [P0] | Only `business` accounts that are active |
| BE-14.30 | Business seller profile: about, legal info, contact, hours, cover image + `is_following` | `GET /users/{id}/public-profile`, `PUT /account/business-profile` | [P1] | Fields editable by the owner only; shown per privacy settings |

### Done — batch 1 (merged 2026-10-01)

> Status: ✅ done. #160 → BE-13.4, BE-14.17, BE-14.2, BE-13.15 · #161 → BE-14.43 · #162 → BE-14.20, BE-13.7, BE-13.6, BE-13.8, BE-14.23, BE-13.20 · #163 → SEC-13.9, SEC-13.10, SEC-13.11, SEC-13.12 · #164 → BE-14.3, BE-14.4, BE-14.5, BE-13.10, BE-13.11, BE-14.7.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| SEC-13.9 | Admin audit logger with correct causer; short-lived reasoned impersonation | [P0] | Fixes audit finding SEC-09, ADM-04, ARCH-08 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.10 | Rate limits: conversations/offers, OTP by IP+phone, per-identifier login limiter | [P0] | Fixes audit finding SEC-07 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.11 | Sanitize CMS/help HTML on write + DOMPurify | [P1] | Fixes audit finding SEC-08 (DOCS/AUDIT-2026-09-30.md) |
| SEC-13.12 | Hardening: scope Gate::before, fillable cleanup, OTP_FIXED_CODE guard, view cap, CORS, hide swagger | [P2] | Fixes audit finding SEC-12, SEC-13 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.10 | Hierarchical category/location filtering + leaf/active validation | [P1] | Fixes audit finding PERF-11, PRD-07 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.11 | Remove N+1 (category tree, inbox, primary media) + preventLazyLoading | [P1] | Fixes audit finding PERF-04, PERF-06, PERF-12 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.6 | AdLifecycleService: guarded transitions, remove status from fillable, min_images/daily limit, publish no-op, idempotency lock | [P1] | Fixes audit finding ARCH-05, ADM-07, F12, F13 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.7 | Queued image conversions, max_images=20, locked count, body size alignment | [P1] | Fixes audit finding RT-7, PERF-03 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.8 | Fix expiry chunkById + ads(status,expires_at) index + expiring_notified_at | [P1] | Fixes audit finding PERF-05, F11 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.20 | My Ads status filter, full summary, accepted_terms on publish | [P2] | Fixes audit finding PRD-15, PRD-14 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.4 | Locked OfferTransitionService, ad-status check, close competing offers, unique pending offer | [P0] | Fixes audit finding SEC-10, F5, ARCH-09 (DOCS/AUDIT-2026-09-30.md) |
| BE-13.15 | Apply moderation rules to chat messages | [P1] | Fixes audit finding PRD-10 (DOCS/AUDIT-2026-09-30.md) |

| ID | Task | Endpoint | Priority | Acceptance criteria |
|---|---|---|---|---|
| BE-14.43 | Cloudflare Turnstile on registration and requesting a code (email and phone): server-side token verification, an on/off switch, bypass in testing | `POST /auth/register`, `/auth/email-otp/send`, `/auth/send-otp` | [P0] | A request without a valid token is rejected with a clear error code; the Turnstile secret is in `.env` only; tests with a fake verifier |
| BE-14.3 | Real `ads_count` / `today_count` for categories (counter + parent rollup) | `/categories/tree` | [P0] | Counts match the active ads, including children; cached and invalidated on publish/expiry |
| BE-14.4 | Category page with a section per child | `GET /categories/{slug}` | [P0] | `{category, parent, sub_category_count, sections[{category, ads[≤6]}]}` |
| BE-14.5 | Searching a category includes all its descendants | `/search`, `/ads` | [P0] | An ad in a grandchild category shows up when searching the grandparent |
| BE-14.7 | Home in one request | `GET /home` | [P0] | categories, recommended, featured_sellers, best_selling, places; cached for 5 minutes |
| BE-14.20 | Raise the image limit to 20 + separate the draft limiter from the publish limiter | config + `throttle:drafts` | [P0] | 20 images accepted; creating a draft doesn't count against publishing |
| BE-14.23 | My ads with a status filter + stats per ad | `GET /account/ads?status=` | [P0] | views/favorites/messages counts for each ad |
| BE-14.2 | FCM push for a new message and for offer events | — | [P0] | Offline recipient gets a push; no push to the sender; test with a fake FCM |
| BE-14.17 | Counter-offer (one round from each side) | `POST /offers/{id}/counter` | [P1] | A new `countered` state; `offer.countered` event; a limit on the number of rounds |

### Done — catalog and CMS follow-ups (merged 2026-10-11)

> Status: ✅ done. #243 and #246 → BE-14.45 · #244 → BE-14.46

| ID | Task | Endpoint | Priority | Acceptance criteria |
|---|---|---|---|---|
| BE-14.45 | Catalog filters with facet counts and favourite categories (the MariaDB reserved word `condition` is quoted in the facet queries, #246) | `GET /ads`, `GET /categories` | [P1] | The web filters show live counts; tests cover the filters and the facet counts |
| BE-14.46 | Home "recommended" = promoted ads plus ads from the last 24 hours; the CMS footer pages come from the API | `GET /home`, `GET /pages` | [P1] | The home feed and the footer follow the CMS |

### Security hardening


### Auth (passwordless)

> Both tasks are built and covered by tests; the API answers `/auth/device/verify` and `/auth/social/{provider}` (the latter returns `AUTH_015` while a provider is not configured). They stay open until real SMS and Google/Apple credentials exist and the flows are seen working.

| ID | Task | Endpoint | Priority | Acceptance criteria |
|---|---|---|---|---|
| BE-14.12 | SMS code to the phone when logging in from a new device (device fingerprint + `challenge_token`) | `POST /auth/device/verify` | [P0] | A new device gets no tokens until the SMS code is right; a known device skips it; a `security.new_device` notification |
| BE-14.13 | Google + Apple login (id_token) | `POST /auth/social/{provider}` | [P1] | Verifies the token signature; links by email; creates a new user with `phone_verified=false` |

### Cloudflare (storage and bot protection)

### Done — R2 storage (live on production, migrated October 2026)

> Status: ✅ done. #161 → BE-14.42. Images are served from `cdn.qbazaar.qa` (Cloudflare R2); the existing media was migrated in October.

| ID | Task | Endpoint | Priority | Acceptance criteria |
|---|---|---|---|---|
| BE-14.42 | Store ad images, avatars and chat images on Cloudflare R2 (an S3 disk with the R2 endpoint) through Spatie Media Library, with the thumbnails there too, a script to move existing images, and short-lived signed links for the original images | — (config + `FILESYSTEM_DISK`/`MEDIA_DISK`) | [P0] | A new upload lands in R2 and is served from it; the old images move over with no broken links; storage settings come from `.env` only; a test with a fake disk |

### Catalog and search

> Pairs: BE-13.10 with BE-14.5 (both are hierarchical category filtering), BE-13.11 with BE-14.3.



### Selling, my ads and moderation

> Pairs: BE-13.7 with BE-14.20 (both raise the image limit to 20; today it is 10), BE-13.20 with BE-14.23 (My Ads status filter). The admin notification in BE-14.32 already exists as a database notification (`NotifyAdminsOfPendingAd`); email and the panel counter are what's left.



### Messages, offers, notifications and push

> BE-13.4 must land before M1b: orders are created from accepted offers. Channel authorization for Bearer clients is done (BE-13.2, #149).



### Favorites and saved searches

> Pair: BE-13.13 with BE-14.31 (both add the saved-search alert switch).



### Account and settings

> Pair: BE-13.14 with BE-14.27 (notification and email preferences share one settings store).



### Social: follows, companies, business profiles


### Platform upkeep


### Performance and load (from [`DOCS/PERF-AUDIT-2026-10-01.md`](../DOCS/PERF-AUDIT-2026-10-01.md))

> Owner rule (2026-10-01): every change accounts for indexes, queues, the service layer, caching and behaviour under load. BE-13.24 supersedes BE-13.21; BE-13.31 extends BE-13.22.


## Sprint 14 — M1b Orders and payments (no gateway)

**Goal:** orders from the first launch without an online gateway: cash on delivery or at handover, a QBazaar commission set by the admin, a seller wallet, and admin-approved settlements and withdrawals. Everything goes through a `PaymentGateway` interface (only `CashGateway` today) so an electronic gateway can be added in M7 without touching orders. Stripe is excluded.

**Entry:** BE-13.4 (locked offer transitions) and SEC-13.9 (admin audit log) from M1 are done. AD-17.9 comes first inside this phase.

**Exit criteria:** a full cycle works through the API with tests: request → accept → checkout → handover confirmation → sale and commission entries in the wallet → settlement approved by an admin. The admin screens for it are AD-17.7 (M4).

### Done (merged 2026-09-30)

> Status: ✅ done. #156 → AD-17.9 (the expiry-warning part of BE-13.8 also landed there; BE-13.8 stays open for its index)

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| AD-17.9 | Settings store + SettingsService + settings.manage permission; the commission debt ceiling, the settlement deadline and the ad-expiry warning days are admin-controlled settings (owner decision 2026-09-30) | [P0] | Fixes audit finding PRD-11 (DOCS/AUDIT-2026-09-30.md); each of the three values is editable in `/admin`, read through SettingsService, and defaults to the config value (expiry warning: 3 days) |

### Done — M1b backend (merged 2026-10-03 to 2026-10-05)

> Status: ✅ done. #207 → BE-14.33, BE-14.35, BE-14.36, BE-14.38 · #209 → BE-14.34, BE-14.37 · #211 → BE-14.39 · #212 → BE-14.40, BE-14.41. Owner decisions on the way: withdrawable and wallet-paid promotions = wallet − commission owed (debt netted first on withdrawal); account deletion is blocked by commission owed, an open order, a wallet balance or a pending payout (#208, #211).

| ID | Task | Endpoint | Priority | Acceptance criteria |
|---|---|---|---|---|
| BE-14.33 | Platform settings editable from admin: commission % (general + optional per category), commission debt ceiling, settlement deadline, promotion prices | — (settings table + cache) | [P0] | Changing a value takes effect immediately on new orders; changes are logged in the activity log |
| BE-14.34 | Purchase request ("Buy Now") inside the chat: create / edit / cancel (buyer) and accept / reject (seller), as a card message | `POST /ads/{id}/purchase-requests`, `POST /purchase-requests/{id}/accept, reject, cancel`, `PUT /purchase-requests/{id}` | [P0] | Card states match the design (pending, accepted, rejected, cancelled, paid); Reverb + push events |
| BE-14.35 | Orders + state machine: created from an accepted request or accepted offer → `awaiting_handover` → `completed` or `cancelled` / `disputed` | `GET /account/orders`, `GET /orders/{id}` | [P0] | One active order per ad; the ad becomes `reserved` automatically; tests for every transition |
| BE-14.36 | `PaymentGateway` interface + `CashGateway`: a cash order is completed by seller confirmation (and optionally the buyer's), with the order amount and commission frozen at creation time | `POST /orders/{id}/confirm-handover` | [P0] | Completing an order posts ledger entries; switching gateway later needs no change to orders |
| BE-14.37 | Checkout: address, delivery or pickup, shipping fee (set by the seller on the ad), total, choosing the payment method (cash only now) | `GET /orders/{id}/checkout`, `POST /orders/{id}/checkout` | [P0] | Fees and total are calculated on the server only |
| BE-14.38 | Wallet with a ledger (entries: sale, commission, settlement, adjustment): balance, commission debt, history | `GET /account/wallet`, `GET /account/wallet/transactions` | [P0] | The balance always equals the sum of the entries (a test); no direct edits |
| BE-14.39 | Settlements and withdrawals: the seller pays off the commission debt (bank transfer + reference number), requests a withdrawal of a positive balance (IBAN), and the admin approves or rejects | `POST /account/wallet/settlements`, `POST /account/wallet/withdrawals`, `GET/POST /account/bank-accounts` | [P0] | A notification at every step; once the debt ceiling is exceeded the seller can't accept new orders until they settle |
| BE-14.40 | Paid promotion (highlight / push up / premium / gallery): request + activate after payment is confirmed (bank transfer or deducted from the balance) + expiry | `GET /promotions`, `POST /ads/{id}/promotions` | [P1] | Prices come from the admin settings; a promoted ad rises in search and on the home page for the duration |
| BE-14.41 | Order notifications (new request, accepted, rejected, handover done, commission due, settlement approved) via Reverb + FCM + email | — | [P0] | Every event reaches both parties through the right channels |

## Sprint 15 — M2 Connecting the mobile app (`Qbazaar-mobile`)

**Goal:** the Expo app runs on the real API instead of mock data, with realtime chat, push and Arabic. The app keeps its screens; each domain gets an `ApiRepository` in `src/repositories/api/*`, switched in `src/repositories/index.ts`.

**Entry:** the M1 endpoints each task uses exist (and M1b for MB-15.11). Realtime for Bearer clients already works (`POST /api/v1/broadcasting/auth`, BE-13.2).

**Exit criteria:** every [P0] flow works on a real device against a staging API, in Arabic and English, with no mock left on the switched paths.

### Done — API layer (Qbazaar-mobile, 2026-10)

> Status: ✅ done. Qbazaar-mobile #24 → MB-15.1, MB-15.2, MB-15.3, MB-15.4 (the tab bar and account hub followed in #25)

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| MB-15.1 | HTTP client: base URL from env, envelope, snake↔camel, error mapping, `Accept-Language`, `X-Client-Platform` | [P0] | Unit tests for the mappers; a 422 turns into field errors |
| MB-15.2 | Session: tokens in `expo-secure-store`, automatic refresh, restore on launch (`/me`) | [P0] | The app remembers the user after a restart; an expired token refreshes without disturbing the user |
| MB-15.3 | Repository switch `mock` / `api` from the environment | [P0] | One line in `src/repositories/index.ts` |
| MB-15.4 | Catalog on the API: home, categories, category page, listing, product, search + distance | [P0] | All browse screens run on real data |

### Done — mobile features (Qbazaar-mobile, merged 2026-11)

> Status: ✅ done. Qbazaar-mobile #27 → MB-15.6 (chat, Reverb realtime, push taps) · #28 → MB-15.8 (selling), MB-15.15 (on-device photo compression) · #29 → MB-15.9 (favorites, saved searches, follows, companies, seller profile) · #30 → MB-15.12 (Arabic + RTL, checked at 360 on the web build) · #31 → MB-15.10 (passwordless password change and account deletion with the emailed code, push unregister on session end, idempotent sends; squash 03d9c50, 2026-11-29)

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| MB-15.6 | Messages and offers on the API + realtime via Reverb (`laravel-echo` + `pusher-js`) | [P0] | A new message shows up without refreshing; offers update live |
| MB-15.8 | Selling on the API: drafts, 20-image upload with `expo-image-picker`, publish → "Under review" | [P0] | Real images get uploaded; publishing shows the review state |
| MB-15.9 | Favorites, saved searches, follows, companies, seller profile on the API | [P0] | All work with the real data |
| MB-15.15 | Resize and compress photos on the device before upload (long side 2048px, quality ~0.8) | [P1] | A 12MP photo uploads as well under 1MB; EXIF orientation kept, location stripped |
| MB-15.12 | Arabic + RTL: `ar/*.json` files, mirrored arrows, language setting saved on the device and sent to the API | [P0] | Every screen works right in Arabic at 360 |
| MB-15.10 | Settings on the API: name, photo, email, phone, password, addresses, email preferences, delete account | [P1] | Every screen saves for real |

> The owner's on-device check (Expo Go or a device build) is still pending for these, per the mobile Definition of done.

### Open

> Qbazaar-mobile #26 built the passwordless sign-in screens against the real API. MB-15.5 and MB-15.14 stay open until Google/Apple sign-in has credentials and both are checked on a device. MB-15.7: the API side of native push is built (FCM with a notification block for Android, APNs sent directly for iOS, device tokens tied to the session that registered them, a test push button in Admin → Integrations); it needs credentials in Admin → Integrations + a device test. MB-15.11 is built in Qbazaar-mobile #31 (seller accept/reject, wallet, settlements, withdrawals, bank accounts, paid promotion, order-push routing), device check pending; it is not counted done until the full cycle runs on a device. The API follow-ups found in the #31 review are fixed in the item 4 API PR (native push): a password change keeps the current device's refresh token and burns only the other sessions; the deletion reauth code is spent only after `AccountDeletionGuard` lets the deletion through; device tokens are dropped with the session that registered them. MB-15.13 is built (#30) and the web side is built too: qbazaar-web serves `/.well-known/apple-app-site-association` and `/.well-known/assetlinks.json` from server-side env (`APPLE_TEAM_ID`, `IOS_BUNDLE_ID`, `ANDROID_PACKAGE`, `ANDROID_SHA256_CERT_FINGERPRINTS`) and answers 404 until they are set. Still needed: the owner adds the Apple Team ID and the Android signing SHA-256 to the web env, approves the Apache include change in `deploy/README.md` (Server follow-ups), then a device check. It stays open until then.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| MB-15.5 | Real login: passwordless registration, login with an email code, SMS code from a new device, Google/Apple (the password fields are removed from the screens) | [P0] | Full login journeys on a device |
| MB-15.14 | Turnstile in the app's registration and code-request screens (inside a small WebView) and send the token with the request | [P0] | Registration and code requests work with protection on; the widget is invisible to a normal user |
| MB-15.7 | Push notifications: native FCM/APNs token registration + opening the right screen from a notification | [P0] | A notification opens the chat or the ad |
| MB-15.11 | Connect orders and payments: purchase request and offer cards in chat, checkout (cash only; the other methods hidden until a gateway exists), orders, wallet, settlements and withdrawals, paid promotion | [P0] | Full cycle on a device: request → accept → checkout → handover confirmation → the balance and commission show in the wallet |
| MB-15.13 | Deep links: `qbazaar://ad/{id}` + universal links once the domain is decided | [P1] | A shared ad link opens in the app |

## Sprint 16 — M3 Web on the new design (`qbazaar-web`)

**Goal:** reskin the existing Next.js app to the new Figma design, using `Qbazaar-front` as the pixel reference. The routing, data layer and API connection stay; the old QBFront styles (`styles/qbfront.css`) go away in stages.

**Entry:** done for every task except FE-16.17, the only open one.

**Exit criteria:** every page matches its reference at 1440/744/390 in both languages · the cash order cycle works on the web · Lighthouse and axe reports attached.

### Done (merged 2026-09-30)

> Status: ✅ done. #157 → FE-16.10 · #206 → FE-16.9

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| FE-16.10 | Web phone-verification flow: route AUTH_003 and gated actions (post ad, chat, offers) to verification and back, all scenarios | [P0] | A user without a verified phone who publishes an ad, starts a chat, sends a message or makes an offer is taken to phone verification and returned to the same action; any `AUTH_003` response does the same; guests go to login first; tests for every entry point |
| FE-16.9 | Turnstile on the web's registration and code-request pages | [P0] | The token goes with the request; clear error on failure |

### Done — web on the new design (merged October 2026)

> Status: ✅ done. #218 → FE-16.1, FE-16.2 · #227 (home), #225 (catalog), #222 (product) → FE-16.3 · #223 → FE-16.4 · #224 → FE-16.5, FE-16.11 · #222 → FE-16.6 · #226 → FE-16.8 · #221 → static and help pages

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| FE-16.1 | Map every Next.js page to its matching page in `Qbazaar-front` (a table in `qbazaar-web/DESIGN-MAP.md`) | [P0] | No page without a design reference |
| FE-16.2 | Design system: the Figma tokens (colors, Poppins, spacing, shadows) in Tailwind + shared components | [P0] | Remove `qbfront.css` in stages without breaking anything |
| FE-16.3 | Header, footer, home, categories, category page, search, product | [P0] | Matches the reference at 1440/744/390 |
| FE-16.4 | Login, account, my ads, messages, notifications, favorites, saved searches, settings | [P0] | Matches the reference |
| FE-16.5 | Post-an-ad flow on the new design | [P0] | Draft → preview → publish |
| FE-16.6 | Seller profile, companies, follows | [P1] | — |
| FE-16.8 | Orders and payments on the web: request/offer cards, checkout (cash), orders, wallet, settlements | [P0] | Same cycle as the app |
| FE-16.11 | Resize and compress photos in the browser before upload (long side 2048px, quality ~0.8) | [P1] | Large photos upload small and fast; orientation kept, metadata stripped |

### Done — design parity (merged October 2026)

> Status: ✅ done. #237–#241 → FE-16.12 · #266 (S3), #263 (S4), #269 (S5), #265 (S6) → FE-16.13 · #242, #257 → FE-16.14 · #254, #256 → FE-16.15 · #245, #247, #248 → FE-16.16

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| FE-16.12 | Page parity pass: catalog, product, home, account and sell pages match the original design's behaviour and look | [P0] | Each page checked against its `Qbazaar-front` reference |
| FE-16.13 | Parity phase 2: home and catalog (S3), product, seller and companies (S4), account and auth (S5), sell, deal and wallet (S6) | [P0] | Reviewed against the reference, every element clicked |
| FE-16.14 | Automated design-parity gate and its false-positive tuning | [P1] | The gate runs on demand and reports real differences only |
| FE-16.15 | Foundation: icon registry from the reference SVGs, motion, hover, radii and chrome | [P1] | One icon registry; no lucide icons left in the shared chrome |
| FE-16.16 | Catalog filters and facet counts on the web, favourite categories, Promotions link in settings, footer columns linked to the CMS pages | [P1] | Filters match the API facets; the footer opens the CMS pages |

### Done — web performance accepted (2026-12-12)

> Status: ✅ done. Owner decision 2026-12-12: the current web performance is accepted and the speed tasks are closed. The owner accepted the current mobile Lighthouse scores (category, search and product 82–87 after four rounds, #307 #312 #322 #340; home and login 99–100; CLS about 0; the LCP photo is served as WebP). RTL is done. axe has no violation outside the owner-accepted exceptions (the 17 exact-design colour-contrast pairs and the home carousel dots, owner decision 2026-10-08). The Lighthouse floors in tools/parity/baseline.json stay as regression guards. FE-16.17 stays open.

> FE-16.18: merged in #282 (SSR of the first results, LCP priority, lazy map, no prefetch storms). The local Lighthouse numbers did not show a clear mobile gain (for example category 42 → 42), it was closed on 2026-12-12 by the owner's acceptance of the current scores. On GitHub CI (Lighthouse 13.6, mobile, simulated throttling, median of 3 runs, [run 46301601611](https://github.com/Qbazzar/Qbazaar/actions/runs/46301601611) on the head 66eeacf6 of #300): home 82 → 99 and login 100 after the page-fade fix of #300; category 79, search 79–80 and product 82–83, where the LCP is a listing photo painted in the first frame, so every script evaluated before that paint (about 430 KB) counts toward it. No layout shift on the first results (CLS 0.000–0.005). The check fails those three pages only under a baseline floor, which stays as a regression guard. #307 loads only the visitor's language in the browser (one dictionary of about 25 KB instead of both, about 54 KB) and keeps the share, report and save-search dialogs out of the page load: JavaScript per page 432 → 395 KB on category, 428 → 390 KB on search, 373 → 336 KB on product (279 KB of it before the first paint) and 329 → 302 KB on home. Medians of [run 47067528041](https://github.com/Qbazzar/Qbazaar/actions/runs/47067528041) and [run 47071307048](https://github.com/Qbazzar/Qbazaar/actions/runs/47071307048) against [run 46897553093](https://github.com/Qbazzar/Qbazaar/actions/runs/46897553093) of main: LCP category 5.24 → 4.91–5.01 s, search 5.24–5.37 → 4.85–5.42 s (the page waits for the search API before its first byte), product 4.67–4.91 → 3.84–4.44 s; scores category 80 → 77–79, search 80–81 → 78–81, product 82–83 → 83–86, home 98–99 and login 100. Both runs had slower runners (Lighthouse CPU benchmark about 2,400 and 2,650 against 3,900 for main), which doubles the blocking time on every page, home and login included, so the scores understate the gain. On runners closer to main's (benchmark about 3,400, [run 47074308537](https://github.com/Qbazzar/Qbazaar/actions/runs/47074308537) and [run 47077920061](https://github.com/Qbazzar/Qbazaar/actions/runs/47077920061) on the last heads): category 80 → 81, search 80–81 → 82–83, product 82–83 → 84–86, home and login 100; LCP category 4.90–4.99 s, search 4.83–4.85 s, product 4.21–4.44 s. Floors raised to category 74, search 75, product 80 (lowest median minus 3). What is left before the first paint is shared by every page: about 280 KB of JavaScript (framework, header, data and HTTP clients, icons, toasts) and 176 KB of fonts (the Arabic variable font alone is 110 KB and is preloaded on English pages too). #312 loads axios, with the Buffer polyfill it brings, at the first API call instead of with every page, and the session check on each load goes through fetch: 22 KB less JavaScript before the first paint on every page (category 370 → 348 KB, search 365 → 343 KB, product 280 → 257 KB, home 277 → 255 KB). [Run 47298630696](https://github.com/Qbazzar/Qbazaar/actions/runs/47298630696) against [run 47101117211](https://github.com/Qbazzar/Qbazaar/actions/runs/47101117211) of main (CPU benchmark about 3,450 against 3,900): category 80/81 → 82/82, search 82/83 → 83/83, product 86/84 → 87/85 (ar/en), home and login 100; LCP category 4.99–5.22 → 4.83–4.84 s, search 4.76–4.83 → 4.69 s, product 4.21–4.43 → 4.06–4.36 s; CLS 0.000–0.005. Preloading Noto Kufi Arabic only on Arabic pages was tried and reverted ([run 47296073880](https://github.com/Qbazzar/Qbazaar/actions/runs/47296073880)): English listings and product pages show Arabic ad titles above the fold, so they still load the font before the first paint, only later, and category en lost 1 to 2 points. The plain /search page (no keyword, filter or page) now keeps its first results for a minute, as a category listing does; Lighthouse measures a keyword search, so this does not show in its numbers. Floors raised to category 76, search 76, product 81. Reaching 90 on these three pages needs about 0.6 s (product) to 1.3 s (category) less LCP in the simulation, roughly 120 to 270 KB less before the first paint; the levers left change loading behaviour, the photos or the fonts and wait for the owner (listed in #312). #322 (round 3, the four levers the owner approved on 2026-12-04, each measured alone): WebP copies of the ad photos (API conversions at quality 80, a `webp` field in the media resource, a `media:backfill-webp` command on the low queue, and the web trying the WebP copy first; no effect on CI until the API is deployed and the backfill has run, Lighthouse estimates 40 KiB on category, 38 on search and 15 on product); card photos from the third card on stay hidden on phones until they come within 200 px of the viewport, so category loads 105 KB of photos before the first paint instead of 146 to 382 KB; Noto Kufi Arabic cut to weights 400 to 700 and the Arabic blocks in use, 110 to 61 KB, with a `unicode-range` (outlines and advances unchanged at 400 to 700); and no Suspense boundary around the category and search islands, so the first results are in the first HTML and React's 300 ms reveal no longer delays the category LCP. Before the first paint: category 939/702 KB to 615/613 KB (ar/en), search 643 to 596 KB, product 511/547 to 463/500 KB. [Run 47326675184](https://github.com/Qbazzar/Qbazaar/actions/runs/47326675184) (CPU benchmark about 3,470) against [run 47307722649](https://github.com/Qbazzar/Qbazaar/actions/runs/47307722649) of main (about 3,000): category 81/81 to 83/83, search 81/83 to 85/83, product 86/85 to 89/87 (ar/en), home and login 100; LCP category 4.84/4.85 to 4.46/4.53 s, search 4.79/4.69 to 4.41 s, product 4.06/4.29 to 3.78/3.97 s; CLS 0.000 to 0.005. On slower runners, [run 47324537500](https://github.com/Qbazzar/Qbazaar/actions/runs/47324537500) (about 2,670): category 82/82, search 82/81, product 87/87; [run 47328676750](https://github.com/Qbazzar/Qbazaar/actions/runs/47328676750) (about 2,480): category 80/81, search 81/83, product 87/88; [run 47344909727](https://github.com/Qbazzar/Qbazaar/actions/runs/47344909727) on the final code (about 2,320, the slowest): category 80/77, search 82/81, product 87/85. Product ar reached 92 once, on a fast runner, not on two runs. What keeps the three pages under 90: Chrome evaluates the framework chunk before it paints the listing photo, so the simulation counts about 350 KB of JavaScript toward the LCP (home and login paint text first and score 100 with the same scripts); search also waits for the keyword-search API before its first byte. Floors raised to search 78 and product 82 (lowest median on the slow runners minus 3); category stays 76, as its lowest median was 77. #340 (round 4): sonner loads with the first toast or once the page is idle, and the phone filter sheet's dialog code when the sheet is about to open, so each page transfers 12 to 34 KB less (category 717/712 to 705/699 KB, search 694/688 to 671/665 KB, product 596/628 to 562/594 KB, home 679/698 to 648/667 KB, ar/en). The WebP copies count on CI: its Lighthouse loads the listing photos from the production CDN and now gets the medium WebP copy (category's LCP photo 44 KB, 51 KB as a JPEG). The scores did not move. [Run 47411883303](https://github.com/Qbazzar/Qbazaar/actions/runs/47411883303) (CPU benchmark about 3,450) against [run 47389364734](https://github.com/Qbazzar/Qbazaar/actions/runs/47389364734) on the main tree of #337 (about 4,000 to 4,400): category 83/83 to 82/82, search 84/85 to 84/82, product 88/87 to 88/87 (ar/en), home and login 100; [run 47510772997](https://github.com/Qbazzar/Qbazaar/actions/runs/47510772997) on a slow runner (about 2,450 to 2,520): category 82/79, search 81/84, product 86/88, home 96/97, login 100, within the range of the slow runs of #322; LCP category 4.60/4.56 s on main, 4.67/4.75 and 4.15/4.36 s, search 4.49/4.45, 4.60/4.82 and 4.44/4.21 s, product 3.85/4.01, 3.87/3.94 and 3.93/3.77 s. The listing photo arrives from the CDN about 180 ms after the HTML; by then Chrome has loaded and evaluated about 630 KB of local files (the framework, react-dom alone 72 KB, the dictionary of about 25 KB that hydration waits for, the CSS and the fonts, Noto Kufi Arabic's 60 KB on English pages too), and the simulation counts all of it toward the LCP. One module per icon glyph (about 13 KB, 199 new files) was left out, as the 12 to 34 KB above moved no score. Floors unchanged.
> FE-16.7: Lighthouse mobile and axe run on GitHub CI for every PR that touches the web (#300). [Run 46301601611](https://github.com/Qbazzar/Qbazaar/actions/runs/46301601611) on the head 66eeacf6 of #300: no critical axe node; the only serious one left is target-size on the home carousel dots (9 px dots 7 px apart, as the design draws them: 12 nodes at 390, 3 at 1440), which the owner keeps as designed (decision in #300, an accepted exception listed in the baseline); contrast failures of the 17 documented pairs of exact design colours are accepted (owner rule, tools/parity/accepted-contrast.json), any other pair fails; the RTL document checks pass. Lighthouse reaches 90 on home and login only (see FE-16.18); on 2026-12-12 the owner accepted category, search and product below 90 (82–87). #307 ([run 47077920061](https://github.com/Qbazzar/Qbazaar/actions/runs/47077920061)): no new serious or critical axe node (1,043 serious nodes, the same as main); category 81/81, search 82/82, product 86/84 (ar/en), home 100/100, login 100/100. #312 ([run 47298630696](https://github.com/Qbazzar/Qbazaar/actions/runs/47298630696)): no critical axe node and no new serious one (1,043 serious nodes, the same as main); category 82/82, search 83/83, product 87/85 (ar/en), home 100/100, login 100/100. #322 ([run 47326675184](https://github.com/Qbazzar/Qbazaar/actions/runs/47326675184)): no critical axe node and no new serious one (1,041 serious nodes, 1,043 on main); category 83/83, search 85/83, product 89/87 (ar/en), home 100/100, login 100/100. #340 ([run 47510772997](https://github.com/Qbazzar/Qbazaar/actions/runs/47510772997)): no critical axe node and no new serious one (1,046 serious nodes, the same as [run 47389364734](https://github.com/Qbazzar/Qbazaar/actions/runs/47389364734) on the main tree of #337: 1,016 contrast nodes, all of them accepted design pairs, and the 30 carousel-dot nodes); category 82/79, search 81/84, product 86/88 (ar/en, a slow runner), home 96/97, login 100/100.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| FE-16.18 | Web performance part 2: SSR first results, LCP image priority, image loader, lazy map | [P1] | Lighthouse mobile performance up; no layout shift on the first results |
| FE-16.7 | RTL + Lighthouse (≥ 90 performance on mobile) + axe with no serious violations | [P1] | Report attached |

### Open

> FE-16.17: copy pass (#274), shared components (#275), final rounds F1 to F3 (#283, #284, #285, #291) and the gate fixes (#286, #288) are merged. The last measured run on live (2026-11-10) still reported 95 findings on four pages, so the task stays open until the gate passes on every page. The gate now runs on GitHub CI for every PR that touches the web (#300, workflow web-quality.yml). CI run of the fixes of #300 on its head 66eeacf6 ([run 46301601611](https://github.com/Qbazzar/Qbazaar/actions/runs/46301601611)): 290 findings (100 high, 165 medium, 25 low), all on the English pages at 1440/744/390, while the RTL checks of the Arabic leg pass; signed-in pages are pending until the demo-account secrets exist. Until the task is done, those 290 findings are the baseline of the check (tools/parity/baseline.json, a regression guard the owner chose in #300): it reports them and fails on any new or worse finding. Parity round of #306 (CI [run 47078509746](https://github.com/Qbazzar/Qbazaar/actions/runs/47078509746) on its head d9cedc35): 127 findings (45 high, 73 medium, 9 low; 66 at 1440, 30 at 744, 31 at 390), down from 290 with no new one, and the baseline shrank to them. index 34 to 9, all-categories 2 to 1, seller 20 to 2, seller-individual 20 to 13, seller-organization 62 to 7, companies 36 to 7, login 17 to 2, signup 5 to 0; parent-category 17 to 15, category 54 to 51 and product 23 to 20 are left for the next round. What is left on the owned pages needs data or an owner decision (the header bell's unread dot, the live category tree in the hero cascade, seller breadcrumbs without an ad, the seller tabs' margin where two designs share one route, seller and company filters that need API parameters, the 24 px password eye). On 2026-12-04 the owner accepted those five differences as designed exceptions (29 baseline entries, each with a `why`, counted apart from the residuals by the gate), which leaves 98 residuals. Seller round of #319 (CI [run 47309124219](https://github.com/Qbazzar/Qbazaar/actions/runs/47309124219) on its head f614490e): the private seller's "Newest" sort and the company page's "Advanced Filters" (keyword, price range, type, region; a bottom sheet below 1001 px) work on new parameters of `GET /users/{user}/ads` (sort, q, price range, category, location, with their seller indexes), and the baseline shrank from 127 to 118 findings (45 high, 64 medium, 9 low): seller-individual 13 to 10, seller-organization 7 to 1, with no new one, which leaves 89 residuals beside the 29 accepted exceptions. The companies directory's category and location filters are in the API (`GET /companies`), but their fields stay out of the search bar: the design's third select, Distance, needs a position for each company that the data does not have, and without it the sweep pairs Distance with the last select (seven new findings), so the owner decides on Distance first. Parity round of #323 on category, parent-category and product (issue #315, CI [run 47322347203](https://github.com/Qbazzar/Qbazaar/actions/runs/47322347203) on its head ae87c81d): category 51 to 7, parent-category 15 to 3, product 20 to 3 (each count keeps its accepted header bell), with no new finding, and the baseline shrank from 118 to 45 findings (10 high, 35 medium), which leaves 16 residuals beside the 29 accepted exceptions. Most were gate false positives fixed in tools/parity (stale toolbar, sort and view-toggle targets, the closed filter sheet kept off-screen, the sheet's screen-reader title, Arial drawn as Liberation Sans on Linux, the drawn filter radios, the gallery photo as an img, the share link's host, the report dialog that needs a signed-in person, the seller's other ads as live data); the page fixes are the filter radio's transparent fill and the 24 px Medium sheet title. Left on these pages: the filter panel's live groups against the design's sample groups (ca.aside height and icons at 1440, the sheet's icons at 744 and 390, the sheet pixels at 390, pc.aside icons at 1440), the seller badge squeezed by the sample name at 744, and the title line-height at 390 (42 px on the reference against 46 px with the same 30 px Poppins and no line-height in the design), still to explain. Parity round 4 of #337 (issue #315, CI [run 47347716663](https://github.com/Qbazzar/Qbazaar/actions/runs/47347716663) on its head b533c6d7): a copy pass (the home "Recommended" subtitle, the categories search placeholder and six toasts now use the design's wording, with the Arabic in step) and two shared title styles (`pageTitle` and `compactPageTitle` in components/design-system/page-title.ts, used by companies, the account pages, the wishlist, saved searches and settings). The gate reports the same 45 findings with no new one (16 residuals beside the 29 accepted exceptions): category 6 to 6, companies 6 to 6, parent-category 2 to 2, product 2 to 2, and 0 residuals on index, all-categories, seller, seller-individual, seller-organization, login, signup, enter-number, signup-verify, forgot-password and new-password. The rest needs the owner or data: the filter panel's live groups, keyword search and selects against the design's sample groups (category 5, parent-category 1), the companies search's Distance select (companies 6), the seller badge that the design squeezes beside its long sample name at 744 (product 2), and the 42 px title line height at 390 (category 1, parent-category 1). The twelve signed-in pages (add-ads, account, my-ads, wallet, messages, notifications, wishlist, saved-search, sales-overview, payment-method, buy-now, offer) are not compared on CI until the demo-login secrets exist, and the Arabic leg runs the RTL checks only. Owner decisions of 2026-12-04 (#339, CI [run 47411868123](https://github.com/Qbazzar/Qbazaar/actions/runs/47411868123) on its head 74490958): the company page's "Advanced Filters" say "Search Ads.." and "Category" (Arabic in step) in place of the design's real-estate sample copy ("Search Properties..", "Property Type"), which the gate does not compare (a div label and a placeholder); the companies search bar gets its "Choose Category" and "Location" selects back while Distance stays out (companies have no stored position, so a distance filter would be fake); the filter panel's live groups, keyword search and location selects on category and parent-category and the seller badge at 744 on product are accepted exceptions, each id with its `why`. The 390 title line height was a gate artifact: the line-height probe named its font in its style attribute, and the prototype's polish.css restyles `[style*="font-size: 30px"]` to 28 px, so the reference's 30 px title read 42 px where it draws 46 px; the probe now sets its declarations `!important` and the reference reads 46 px like the target, with 1440 and 744 unchanged. The gate reports 44 findings with no new one, all accepted exceptions: the baseline went from 45 findings (16 residuals, 29 accepted) to 44 (0 residuals, 44 accepted), with residuals category 6 to 0, companies 6 to 0, parent-category 2 to 0 and product 2 to 0, and 0 on the other eleven public pages. Local stack of #347 (workflow parity-local.yml, no secret needed): a second CI job boots MariaDB, the API seeded with the design's demo data and the web built for it, signs in as the design's member with a password generated inside the job, and runs the gate against `http://localhost:3000` and `http://localhost:8000`, so the twelve signed-in pages, `users` (`/account/following`, `/account/followers`) and `checkout` (`/checkout/{order}`), their scenarios, flows and sweeps, and the pages that write (`enter-code`, with send-code and verify-identity through the `forgot-password-sent` scenario and the `enter-code` audit) are compared for the first time. Its runs (CI [run 48975353825](https://github.com/Qbazzar/Qbazaar/actions/runs/48975353825) on head c986d25a, then [run 48984348234](https://github.com/Qbazzar/Qbazaar/actions/runs/48984348234) on head 08423867 once the demo member had the design's two saved searches) found 798 findings and, after main fixed many of them in #358, #359 and #361 and the stack was made the same on every run, 562 are left (212 high, 300 medium, 50 low; 86 of them accepted exceptions, so 476 are open; measured on [run 49644447757](https://github.com/Qbazzar/Qbazaar/actions/runs/49644447757), head b2c85c27), listed as residuals in tools/parity/baseline-local.json so that job blocks only what is new or worse. Per page: checkout 107, saved-search 87, seller 49, users 46, enter-code 34, account 35, index 32, wallet 30, add-ads 29, notifications 24, offer 12, companies 11, category 10, product 10, sales-overview 8, seller-individual 7, messages 6, buy-now 4, parent-category 4, payment-method 4, wishlist 3, forgot-password 2, login 2, seller-organization 2, signup-verify 2, all-categories 1, my-ads 1. The public pages count differently from baseline.json because the local job reads the seeded demo data, not the production API. No UI was changed in that PR. Left for the task: those residuals, and the Arabic pages beyond the RTL checks. Still open.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| FE-16.17 | Parity phase 3: copy pass and shared components, then a full run of the parity gate on every page | [P0] | The gate passes on all pages at 1440/744/390 in both languages |

## Sprint 17 — M4 Admin additions (`/admin`)

**Goal:** extend the existing custom Blade panel at `/admin` (no Filament, no new design) with what V2 needs: companies and verification, home sections, the category field editor, payments, and the remaining admin audit findings.

**Entry:** M1 for most tasks; AD-17.7 needs the M1b API (it can start as soon as BE-14.33 and BE-14.39 land).

**Exit criteria:** an admin can run companies, home sections, moderation, reports and payments from the panel, with every action permission-checked and logged.

### Done — admin additions (merged 2026-10-12 to 2026-10-19)

> Status: ✅ done. #249 → AD-17.18 · #250 → AD-17.19 · #251 → AD-17.20 · #252, #260 → AD-17.21 · #253 → AD-17.22 · #255 → AD-17.23 · #258 → AD-17.24 · #259, #261, #262, #264 → AD-17.25 · #267, #268, #270 → AD-17.26 · #273 → AD-17.27 · #272 → AD-17.28 · #277 → AD-17.1, AD-17.17, AD-17.2 · #278 → AD-17.5, AD-17.13, AD-17.10, AD-17.4 · #279 → AD-17.3, AD-17.12 · #280 → AD-17.14, AD-17.11, AD-17.15, AD-17.16, AD-17.6, AD-17.7

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| AD-17.18 | `/admin/settings` in tabs with a wider grid and proper RTL | [P1] | Every setting group has its own tab |
| AD-17.19 | User avatars everywhere, localised chat events, the ads list without the ID column | [P2] | — |
| AD-17.20 | TipTap rich-text editor for CMS pages and help articles | [P1] | Staff edit formatted content without HTML |
| AD-17.21 | Role-aware admin Home with a chart-based, grid-organised dashboard | [P1] | Each role sees the stats it is allowed to |
| AD-17.22 | Contact and integration tabs on `/admin/settings`: encrypted keys for Resend, Twilio, Google, Apple, FCM, Turnstile and the payment gateway, visible to super_admin only | [P0] | Keys are stored encrypted and never committed or shown to other roles |
| AD-17.23 | Self-hosted Noto Kufi Arabic and Poppins in the admin | [P2] | No third-party font requests |
| AD-17.24 | Category commission card inside the commission tab | [P1] | The commission settings live in one tab |
| AD-17.25 | Wide page shell and side-column components for every detail and edit page (layout S1–S4) | [P1] | Ads, reports, people, finance, support, content and configuration pages share one shell |
| AD-17.26 | Needs-attention cards on one row and the layout follow-ups from the S1–S4 reviews | [P2] | — |
| AD-17.27 | Ad deal panel in the ad page: buyer, order steps, payment and escrow, settlement, chats, offers and a timeline | [P0] | Staff can follow one deal from offer to settlement without leaving the ad |
| AD-17.28 | "Revenue and net profit" finance page | [P0] | Commission income, promotion income and net profit by period |
| AD-17.1 | Companies: verify a business account, featured companies with an order | [P0] | Shows up in `/home` and `/companies` |
| AD-17.2 | Home sections: choose/order recommended and best selling (or automatic mode) | [P1] | `/home` respects the setting |
| AD-17.3 | Unified category tree + fields per category (fields editor) | [P0] | Every category has a clear attribute schema |
| AD-17.4 | Handle an offer from the panel (cancel/resolve a dispute) | [P2] | Logged in the activity log |
| AD-17.5 | Act directly from a report (suspend the ad/ban the user from the report screen) | [P1] | One button with a confirmation |
| AD-17.6 | Follow and message stats on the dashboard | [P2] | — |
| AD-17.7 | Payments section in the admin panel (non-gateway parts): platform settings (commission, debt ceiling, promotion prices), orders, settlement/withdrawal queue with approve/reject, disputes, revenue report | [P0] | The admin changes the commission and it applies to the next order; approving a settlement updates the seller's wallet |
| AD-17.10 | Staff notification bell/inbox + FIFO moderation queue with SLA + bulk approve/reject | [P1] | Fixes audit finding ADM-08 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.11 | conversations.view permission with reason, logging, pagination | [P1] | Fixes audit finding ADM-09 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.12 | Safe category/location delete (usage check or deactivate) | [P1] | Fixes audit finding ADM-10 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.13 | Mandatory sanction reasons + AdSuspended/UserSuspended notifications | [P1] | Fixes audit finding ADM-11 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.14 | Staff 2FA | [P1] | Fixes audit finding ADM-03 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.15 | Broadcast composer, permission matrix editor, route-protect /admin/roles | [P2] | Fixes audit finding ADM-12 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.16 | Admin i18n flash strings, remove Filament comments, mutation tests | [P2] | Fixes audit finding ARCH-13 (DOCS/AUDIT-2026-09-30.md) |
| AD-17.17 | Business applications and verification flow | [P1] | Fixes audit finding PRD-11 (DOCS/AUDIT-2026-09-30.md) |

## Sprint 18 — M5 Deployment on the new server

**Goal:** the whole system (API, web, workers, search, WebSocket) running natively on the new cPanel VPS (`<server-hostname>`, no Docker) behind Cloudflare, deployed from GitHub Actions. Production runs there since 2026-10-05 under temporary sslip.io hosts ([`deploy/NEW-SERVER-RUNBOOK.md`](../deploy/NEW-SERVER-RUNBOOK.md)); the old `fleeteye` server is retired.

**Entry:** M1–M4 feature-complete. The domain must be decided before OPS-18.9 (V2-PLAN §2.6); `.qa` domains are bought from a Qatari registrar and their DNS moved to Cloudflare.

**Exit criteria:** HTTPS on the final domain through Cloudflare · a push to `production` deploys after CI passes · real SMS and push arrive · a backup has been restored on a copy · alerts fire when the site goes down.

### Done — new server (2026-10-05)

> Status: ✅ done. #215 → OPS-18.1, OPS-18.2, OPS-18.6 (the push of `ca450f3` to `production` deployed by itself: API run 37352150188 and web run 37352840096, both green)

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.1 | cPanel account + domain (or the server name for now) + AutoSSL for `api.` and the main domain | [P0] | HTTPS works on both |
| OPS-18.2 | EA-PHP 8.4 + required extensions, MySQL, Redis | [P0] | `php artisan about` is clean |
| OPS-18.6 | Point `deploy-api.yml` at the new server + unify the paths in `deploy/` | [P0] | A push to `production` deploys automatically |

### Done — real domain on the Mumbai box (2026-10-06)

> Status: ✅ done. #217 → OPS-18.4. `https://qbazaar.qa` serves the Next.js app (systemd `qbazaar-web` behind the Apache proxy, through Cloudflare); `www.` redirects to it.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.4 | Next.js on systemd behind an Apache proxy; the static prototype moves off the root | [P0] | The real web on the domain |

### Done — runtime and storage (live on production, October 2026)

> Status: ✅ done. OPS-18.3: Meilisearch, Horizon and Reverb run as systemd services in production (`deploy-api.sh` restarts Horizon and Reverb, and runs `scout:sync-index-settings`) · OPS-18.10: media lives on Cloudflare R2 (#161, #217), served from `cdn.qbazaar.qa`

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.3 | Meilisearch + Horizon + Reverb as systemd services + `mod_proxy_wstunnel` for Reverb | [P0] | WebSocket connects from mobile and web |
| OPS-18.10 | Cloudflare R2: create the bucket and access keys, and set the CORS rules for uploading | [P0] | The keys are in the production `.env` only |

### Done — server tuning on production (applied 2026-12-03 to 2026-12-18)

> Status: ✅ done, applied by hand on the production box and mirrored in the repo ([#310](https://github.com/Qbazzar/Qbazaar/pull/310), [DOCS/M5-LAUNCH-RUNBOOK.md](../DOCS/M5-LAUNCH-RUNBOOK.md#status-2026-12-03)). OPS-18.13: buffer pool 512M, redo log 128M, Aria 64M, slow log at 0.5 s and the Monday digest are live (online `SET GLOBAL` plus `zz-qbazaar.cnf`, no restart; `bind-address` and the new log size apply at the planned restart in batch B) · OPS-18.16: `PULSE_ENABLED=false` in production, `pulse_entries` no longer grows.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.13 | MySQL tuning + slow query log + a weekly query digest | [P1] | Settings documented; slow queries reviewed weekly |
| OPS-18.16 | Pulse on Redis ingest with sampling, or disabled in production | [P1] | Monitoring adds no per-request DB writes |
| OPS-18.11 | PHP-FPM pool tuning + OPcache/realpath cache + FPM reload in the deploy script + slowlog | [P0] | Pool sized to the server's RAM; documented in deploy/; a deploy reloads FPM |
| OPS-18.12 | Two Redis roles: queue (noeviction + AOF) and cache (LRU), phpredis instead of predis | [P0] | Cache pressure can never evict queued jobs |
| OPS-18.15 | Meilisearch resource limits (indexing memory/threads) + daily snapshots | [P1] | Indexing cannot starve the web server; restore tested once |

> Batch B step b5 was applied on 2026-12-05 and verified by `deploy/scripts/batch-b.sh verify b5`. OPS-18.12: the stale cache data in the queue Redis database 1 was emptied, and the queues in database 0 are intact, so cache pressure can no longer touch queued jobs. OPS-18.15: the daily Meilisearch snapshot restore test passed (`ads_index` 152 = 152) after [#342](https://github.com/Qbazzar/Qbazaar/pull/342) fixed the snapshot file name, which is the acceptance "restore tested once". [#343](https://github.com/Qbazzar/Qbazaar/pull/343) follows up on the script's exit code.

> Batch B step b4 was applied on 2026-12-18 and verified by `deploy/scripts/batch-b.sh verify b4`. OPS-18.14 (server side): the Reverb unit runs with 65535 open files at nice -2, and Apache runs the event MPM without `mod_ruid2`, with `ServerLimit 16`, `ThreadsPerChild 64` and `MaxRequestWorkers 1024` from the pre-VirtualHost include. The site, the admin, the API, a CDN image and the WebSocket endpoint (101 and `connection_established`) answered from outside afterwards. b4prep was re-run first because its verify found both docroots on the account's group (see [deploy/README.md](../deploy/README.md)). OPS-18.14 stays open until the k6 socket test (OPS-18.17) accepts it.

> Prepared in the repo (2026-11-11), not yet applied: config files, scripts and an ordered runbook with a rollback per step for OPS-18.5, 18.7, 18.8, 18.11–18.18 and the rest of 18.9 ([DOCS/M5-LAUNCH-RUNBOOK.md](../DOCS/M5-LAUNCH-RUNBOOK.md)). Each task stays open until its runbook step has run on the server and its acceptance check passes.

### Server and runtime

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.5 | Secrets: Twilio, Firebase, Sentry, Mail | [P0] | A real SMS arrives; a real push arrives |

### Resilience

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.7 | Daily database + media backups + a restore test | [P0] | A successful restore on a copy |
| OPS-18.8 | Health checks + Sentry + uptime alerts | [P1] | An alert arrives when it goes down |

### Cloudflare

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| OPS-18.14 | Reverb capacity: LimitNOFILE, a proxy that does not hold one Apache worker per socket (event MPM or ws. through Cloudflare), published reverb config | [P0] | Thousands of concurrent sockets in a load test |
| OPS-18.17 | k6 load test on staging (100k ads, 1M media) and a capacity baseline before launch | [P0] | Report with p95 latencies and the breaking point for search, feed, chat and upload |
| OPS-18.18 | Cloudflare cache rules for `cdn.` + rate-limit rules for expensive endpoints | [P1] | Image cache hit ratio reported; abusive bursts stopped at the edge |
| OPS-18.9 | Move the domain to Cloudflare: DNS + proxy + SSL "Full (strict)" with an Origin Certificate + WAF and rate-limiting rules + caching static files + a custom domain for R2 images (`cdn.`) + WebSocket for Reverb + the server firewall only accepts Cloudflare IPs + real visitor IPs in Laravel (`TrustProxies`) | [P0] | The site and API go through Cloudflare; the server's IP address doesn't answer directly; the chat works; images come from `cdn.` |

> Status 2026-12-03 (#310): OPS-18.7: daily backup, Monday digest and logrotate installed, restore test passed on a scratch database; backups are LOCAL ONLY, off-site encrypted copies wait for the owner (batch C), so it stays open. OPS-18.8: the readiness endpoint exists; Sentry and uptime monitors wait for the owner (batch C). OPS-18.11: done (moved to the Done table above): sudoers and the dynamic FPM pool (12 workers, graceful reload) went live on 2026-12-03, and the OPcache ini (`validate_timestamps` off, 256 MB, 30k files, realpath cache) on 2026-12-04 (A8), after the API deploy of `bb8f009` showed a clean FPM reload; from then on any manual `.env`, `config:cache` or hotfix on the server needs an FPM reload. OPS-18.12: the queue Redis has AOF and `vm.overcommit_memory=1`; the separate cache instance waits for batch B. OPS-18.14: unchanged, waits for batch B (Reverb limits, event MPM). OPS-18.15: unchanged, waits for batch B (Meilisearch limits and snapshots). Batch B needs the owner's approval and a quiet window. OPS-18.9 also gained a guard firewall that drops public 3306 and 3000.

> Batch B prepared in the repo (2026-12-04, #318); OPS-18.12 and OPS-18.15 were applied on production 2026-12-03 to 2026-12-05 (see "Done — server tuning on production" above), OPS-18.14 is still open: `deploy/scripts/batch-b.sh` runs it one step at a time (a dry run unless `--apply`; a backup, a verify and a rollback per step; order, window and user impact in DOCS/M5-LAUNCH-RUNBOOK.md "Batch B"). OPS-18.12: Laravel's cache store reads `REDIS_CACHE_HOST`, `REDIS_CACHE_PORT` and `REDIS_CACHE_PASSWORD` while sessions, queues, Horizon and locks stay on `default` (Pest test), and predis is gone from composer.json (phpredis only); step b3 starts the 6380 instance and moves the cache, b5 empties the old db 1 a day later. OPS-18.14: step b4 installs the Reverb unit and swaps Apache to the event MPM through EasyApache 4 (`deploy/apache/ea4-mpm-event.json`), then the WHM worker numbers; the k6 socket test (OPS-18.17) is still its acceptance. OPS-18.15: limits sized for the 2 vCPU box (512 MiB, one indexing thread, a daily snapshot, `MemoryHigh` 1 GB) in step b2; b5 runs the first restore test. Step b1 is the MariaDB restart for `bind-address=127.0.0.1` (OPS-18.13 follow-up). Step b4 ran on production on 2026-12-18 (see "Done — server tuning on production" above); OPS-18.14 stays open until the k6 socket test (OPS-18.17) accepts it.

> OPS-18.17 (2026-12-04): the load-test kit is ready, the runs are not. k6 `mix.js` (the public read paths with think time and a weighted mix, plus an optional signed-in scenario from env-only staging credentials) and `sockets.js` (Reverb sockets held on a public channel) with smoke, load, stress (per-stage thresholds that show the breaking point) and soak profiles; a production guard in every script (the `qbazaar.qa` zone and `PROD_HOSTS`); `php artisan qbazaar:load-fixtures` for 100k ads and about 1M media rows on staging (deterministic, resumable, refuses production); staging-only rate-limit keys; a CI smoke run against an API booted in the job and a manual workflow for staging runs; [DOCS/LOAD-TEST.md](../DOCS/LOAD-TEST.md) and the baseline template. Still missing: the staging box (owner decision), the runs and the baseline report with p95 latencies and breaking points, so the task stays open.

> OPS-18.9 progress (2026-10-06, #217): DNS on Cloudflare with `@`, `www` and `api` proxied; AutoSSL origin certificates for all three hosts (ready for SSL mode Full (strict) in the dashboard); the Reverb WebSocket works through Cloudflare; real visitor IPs reach Laravel (`mod_remoteip` with Cloudflare's ranges, plus `TrustProxies`). Still open: WAF and rate-limit rules, static caching, `cdn.` for R2, and the firewall that only accepts Cloudflare.
>
> Update (2026-10-14): SSL mode is Full (strict) and `cdn.qbazaar.qa` serves R2 media. Still open on OPS-18.9: the WAF and rate-limit rules, static caching and the firewall that only accepts Cloudflare.
>
> OPS-18.18 / OPS-18.9 (2026-12-04): the rules in `deploy/cloudflare/rules.json` can now be applied without the dashboard: the manual workflow *Cloudflare rules* (`plan`, `apply` with a 90-day encrypted backup and a read-back check, `rollback`), tested in Ops CI against a mock of the API. Nothing is applied yet: it waits for the owner to create the API token and add the secrets `CF_API_TOKEN` and `CF_ZONE_ID` (deploy/cloudflare/README.md, Applying from GitHub Actions).

## Sprint 19 — M6 Releasing the mobile app

**Goal:** ship the app to TestFlight and Google Play internal testing, then to the stores.

**Entry:** M2 done and the production API live (M5).

**Exit criteria:** the app is published on both stores.

### Done — release prep (2026-12)

> Status: ✅ done. Qbazaar-mobile #33 → MB-19.2 (the real Q Bazaar mark from the logo as the iOS icon, the Android adaptive icon with a themed monochrome layer, splash and favicon, rebuilt by `tools/gen-brand-assets.mjs`; the Arabic home-screen name كيو بازار and the photo-library purpose string in English and Arabic; `com.qbazaar.app`, version 1.0.0 with build numbers kept by EAS), MB-19.1 (EAS profiles: preview = internal APK + ad hoc iOS, production = AAB + App Store, a submit section with no ids; `native-build.yml` builds a release APK and an iOS simulator app on every native change, both green; the EAS cloud build waits for the owner's Expo account), MB-19.4 (store listings in English and Arabic, App Privacy and Data safety answers with the code evidence, store screenshots from the web build of the app taken on CI, the privacy policy and terms linked from the app's settings) · #305 (the real privacy policy at `/p/privacy` in both languages, live after the next deploy). The owner's steps are in Qbazaar-mobile `docs/release/README.md`.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| MB-19.1 | EAS Build: development/preview/production profiles + environment variables | [P0] | Successful iOS and Android builds |
| MB-19.2 | App icon, splash screen, name, bundle ids `com.qbazaar.app` | [P0] | — |
| MB-19.4 | Privacy policy, store listings (Arabic and English), screenshots | [P0] | Ready for review |

### Open

> MB-19.3 and MB-19.5 need the owner's Expo, Apple Developer and Google Play accounts (`eas init`, the App Store Connect and Play Console apps, the Play service account key in EAS). Paid ad promotion and Apple's in-app purchase rule: decided by the owner on 2026-12-03, hide it in the store builds. [Qbazaar-mobile #35](https://github.com/Qbazzar/Qbazaar-mobile/pull/35) adds the build switch `EXPO_PUBLIC_PAID_PROMOTION` (on only in development builds), hides every promotion entry point and guards its routes and links. Turn it on in a store build only once promotion is sold through Apple in-app purchase and Google Play Billing; see the mobile release README.
>
> #317: the server's promotion notices (push, inbox and email) only report the status now; the expired notice no longer asks the seller to promote again.

| ID | Task | Priority | Acceptance criteria |
|---|---|---|---|
| MB-19.3 | TestFlight + Google Play internal testing | [P0] | Testers install the app |
| MB-19.5 | Submit for production review and release | [P0] | The app is on the stores |

## Sprint 20+ — M7 Electronic payment and monetization (later phase)

**Decision 2026-12-12:** the owner postponed the online payment gateway; the launch goes ahead without it (cash on delivery or handover for orders; bank transfer with a reference and receipt approved by finance, or the wallet, for the seller's commission debt and paid promotions). M7 moves to after launch and nothing in M7 blocks the launch.

**Goal:** add electronic payment on top of the M1b order and wallet system. Orders, wallet, commission and settlements already exist by then; this phase only plugs a gateway in behind `PaymentGateway`, plus escrow (Safe Pay), a premium subscription and seller reviews.

**Entry:** M5 live (after launch, by the owner's decision of 2026-12-12) and a signed contract with a gateway that supports Qatar (QNB or another; Stripe is excluded). Subscriptions and digital promotions may fall under Apple/Google in-app purchase rules. BE-20.7 does not wait for the gateway: a review belongs to a completed order, cash included (`POST /orders/{id}/reviews` replaces `POST /ads/{ad}/reviews`); the API part is merged first, then the web and app review forms.

| ID | Task | Priority |
|---|---|---|
| BE-20.1 | Choose the electronic gateway (QNB or another gateway that supports Qatar) + contract + test environment | [P0] |
| BE-20.2 | Safe Pay: hold the amount and release it after the buyer confirms receipt, or automatically after N days (setting) + disputes and refunds | [P0] |
| BE-20.3 | Implement the chosen gateway behind the `PaymentGateway` interface + a webhook + reconciliation | [P0] |
| BE-20.6 | Premium subscription (bearing in mind Apple/Google in-app purchase rules) | [P2] |
| MB-20.1 | Turn on electronic payment methods in the app | [P0] |
| FE-20.1 | Turn on electronic payment methods on the web | [P0] |

### Done — seller reviews (merged 2026-12-02)

> Status: ✅ done. #302 (API: reviews belong to completed orders, cash included; the seller is notified by inbox, email and push; the rating keeps a running sum) · #303 (web: rate the seller from a completed order, the seller reviews list with Show more) · Qbazaar-mobile #32 (app: the same rate action, the star rating and the reviews list on the seller). The old review after an accepted offer is gone; earlier reviews stay valid.

| ID | Task | Priority |
|---|---|---|
| BE-20.7 | Seller reviews after a completed order: one review per completed order (cash included), the seller is notified, the rating shows on profiles | [P2] |
