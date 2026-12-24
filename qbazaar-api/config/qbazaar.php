<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| QBazaar — Project Constants
|--------------------------------------------------------------------------
|
| Centralised business-rule values referenced across the app. Anything that
| changes per-environment should be wired through .env; anything that
| represents a product decision lives here so future tweaks land in
| one diff.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Web URLs — used by mailed notifications to build deep links into the
    | seller-facing web app. Falls back to APP_URL when WEB_URL isn't set so
    | the contract stays predictable in dev (everything points at the API
    | host until the FE is wired up).
    |--------------------------------------------------------------------------
    */
    'web_url' => env('WEB_URL', env('APP_URL', 'http://localhost')),

    // Swagger UI (/swagger, /docs) and /api/v1/openapi.yaml. Off in
    // production unless API_DOCS_ENABLED=true.
    'api_docs_enabled' => in_array(env('API_DOCS_ENABLED'), [null, ''], true)
        ? env('APP_ENV', 'production') !== 'production'
        : (bool) env('API_DOCS_ENABLED'),

    /*
    |--------------------------------------------------------------------------
    | Locale & Currency
    |--------------------------------------------------------------------------
    */
    'supported_languages' => ['ar', 'en'],
    'default_language' => 'ar',
    'supported_currencies' => ['QAR'],
    'default_currency' => 'QAR',
    'phone_country_code' => '+974',
    'phone_regex' => '/^\+974[0-9]{8}$/',
    'timezone_display' => 'Asia/Qatar',

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */
    'auth' => [
        'password_min_length' => 8,
        'full_name_min_length' => 3,
        'full_name_max_length' => 80,
        'access_token_ttl_minutes' => 15,
        'refresh_token_ttl_days' => 30,
        // How long a rotated refresh token still answers with the same new pair
        // for the same client, so overlapping refreshes do not sign anyone out.
        // 0 turns it off.
        'refresh_reuse_window_seconds' => 30,
        // How long a refresh waits for another one on the same token to finish.
        'refresh_lock_wait_seconds' => 3,
        // How stale a session's last_used_at may get before a request rewrites it.
        'token_last_used_write_minutes' => 5,
        // Failed password sign-ins per account + IP, per account from any IP
        // and per IP across accounts, each within the lockout window.
        'max_login_attempts' => 5,
        'max_login_attempts_per_account' => 20,
        'max_login_attempts_per_ip' => 40,
        'login_lockout_minutes' => 15,

        // Password sign-in stays on while the clients move to email codes;
        // turning it off makes /auth/login and /auth/register answer AUTH_014.
        'password_login_enabled' => (bool) env('AUTH_PASSWORD_LOGIN_ENABLED', true),

        // A device the user has not proven yet gets an SMS challenge instead
        // of tokens. Off by default until real SMS delivery is configured,
        // since without it nobody could finish the challenge. Never on under
        // APP_ENV=testing; tests that cover it turn it on.
        'new_device_check' => [
            'enabled' => (bool) env('AUTH_NEW_DEVICE_CHECK_ENABLED', false) && env('APP_ENV') !== 'testing',
            'challenge_ttl_minutes' => 10,
            'trusted_device_days' => 180,
        ],

        'social' => [
            'jwks_cache_minutes' => 360,
            'clock_leeway_seconds' => 60,
        ],

        // Keyed by account, token or inbox; the per-IP ceilings are loose
        // because carrier NAT puts many users behind one address. The
        // per-account minute count is separate for each auth endpoint, the
        // per-IP one is shared by all of them.
        'rate_limits' => [
            'attempts_per_minute' => 5,
            'attempts_per_minute_per_ip' => 30,
            'refresh_per_minute_per_token' => 5,
            'refresh_per_minute_per_ip' => 120,
            'email_links_per_hour' => 3,
        ],

        // Shared with the web app's server (same variable there): it marks
        // the refreshes that server makes for browsers, so the visitor address
        // it forwards counts instead of its own (TrustWebAppClientAddress).
        // Unset means no forwarded address is trusted.
        'web_proxy_key' => (string) env('QBAZAAR_WEB_PROXY_KEY', ''),
    ],

    // The env overrides exist for the staging load test (DOCS/LOAD-TEST.md):
    // one load generator is one IP, so the guest and search limits would cap
    // it long before the server. Production keeps the defaults.
    'api' => [
        'requests_per_minute' => (int) env('API_REQUESTS_PER_MINUTE', 120),
        'guest_requests_per_minute' => (int) env('API_GUEST_REQUESTS_PER_MINUTE', 300),
        // The web server's own record checks (missing-slug 404s), all from one source.
        'web_app_requests_per_minute' => (int) env('API_WEB_APP_REQUESTS_PER_MINUTE', 1200),
        'search_requests_per_minute' => (int) env('SEARCH_REQUESTS_PER_MINUTE', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP (one-time password) — phone verification
    |--------------------------------------------------------------------------
    */
    'otp' => [
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 3,
        'resend_cooldown_seconds' => 60,
        'max_per_hour' => 5,
        'max_per_minute' => 3,
        'max_per_day_per_phone' => 10,
        'max_per_day_per_ip' => 30,
        // Ceiling per account across every new-device code it is sent, SMS and email together.
        'max_device_codes_per_day' => 10,
        // Resends one new-device challenge accepts before the sign-in must start over.
        'max_device_resends' => 5,
        'verify_max_per_minute' => 5,
        // Ceiling per address across every code check, whatever recipient it names.
        'verify_max_per_minute_per_ip' => 30,

        // Per-purpose overrides of ttl_minutes / max_attempts above.
        'purposes' => [
            'email_sign_in' => [
                'ttl_minutes' => 10,
                'max_attempts' => 5,
            ],
        ],

        // Dev override: when set, OtpService::issue() short-circuits the random
        // generator and emits this exact code (still goes through Twilio/log/email
        // channels so the full flow is exercised). Leave null in production —
        // a non-null value here is a security risk.
        'fixed_code' => env('OTP_FIXED_CODE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ads
    |--------------------------------------------------------------------------
    */
    'ads' => [
        // max_images and daily_publish_limit_per_user are defaults for the
        // admin-editable platform settings of the same meaning.
        'max_images' => 20,
        'max_images_per_upload' => 10,
        'min_images' => 1,
        'lifetime_days' => 30,
        'expiry_warning_days_before' => 3,
        'daily_publish_limit_per_user' => 10,
        'drafts_per_hour_per_user' => 30,
        'publish_attempts_per_minute_per_user' => 10,
        'title_min_length' => 5,
        'title_max_length' => 120,
        'description_min_length' => 20,
        'description_max_length' => 5000,
        'price_max' => 9_999_999,
        // Largest magnitude of a `number` custom field (year, mileage, rooms...).
        'custom_field_number_max' => 999_999_999,
        // Delivery fee the seller may charge on an ad, and units one ad may offer.
        'shipping_fee_max' => 10_000,
        'quantity_max' => 999,
        'postal_code_max_length' => 10,
        'street_max_length' => 255,
        'view_throttle_per_user_per_minute' => 60,
        // Public ad detail served to visitors other than the seller; saves to the
        // ad or its images drop the entry, so this only bounds seller/counter staleness.
        'detail_cache_seconds' => 60,
        // GET /ads page totals are shared per filter set for this long.
        'feed_total_cache_seconds' => 60,
        // GET /ads is offset-paginated; deeper pages cost a scan of every row
        // before them, so browsing stops here and filters or search take over.
        'feed_max_page' => 250,
        // `redis` buffers ad views and FlushAdViewCountsJob writes them every
        // minute; `database` writes each view (local setups without Redis).
        'views_buffer' => env('AD_VIEWS_BUFFER', 'redis'),
        'views_buffer_connection' => env('AD_VIEWS_REDIS_CONNECTION', 'default'),
        // One in N history writes also trims the viewer's history to the cap.
        'recent_views_cap' => 50,
        'recent_views_trim_odds' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    */
    'search' => [
        'results_per_page' => 20,
        'suggestions_max' => 8,
        'saved_search_max_per_user' => 10,
        'saved_search_check_interval_minutes' => 60,
        // GET /ads?ids= — favourites synced from another device, recently viewed on the web.
        'ids_lookup_max' => 50,
        'geo_max_radius_km' => 200,
        // Facet counts the database computes (GET /ads on its DB path, and /search
        // without Meilisearch) are shared per filter set for this long; 0 counts on
        // every request. The unfiltered counts come from the catalog warmer instead.
        'facets_cache_seconds' => 60,
        // A facet count that runs longer than this is stopped and answered empty.
        'facet_timeout_seconds' => 2,
        // The same limit for the catalog warmer, which runs on the low queue and may take longer.
        'facet_warm_timeout_seconds' => 30,
        // Keyword search on the database (LIKE) scans; production leaves it off and
        // answers an empty page when Meilisearch is not the engine. Always on in
        // local and testing.
        'db_keyword_fallback' => (bool) env('SEARCH_DB_KEYWORD_FALLBACK', false),
        // Select filters of the chosen category that also get value counts.
        'facet_custom_fields_max' => 5,
        // View counters change on every visit, so they reach the index in batches instead of per view.
        'views_sync_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Catalog — category pages and the home feed
    |--------------------------------------------------------------------------
    */
    'catalog' => [
        // WarmCatalogCacheJob rebuilds the counters and the home feed this often;
        // the two TTLs below only bound staleness if the scheduler stops.
        'warm_every_minutes' => 2,
        'counts_cache_seconds' => 900,
        'category_section_ads' => 6,
        // Category landing pages are shared by every visitor and served
        // stale-while-revalidate: fresh this long, stale for up to 5x.
        'category_page_cache_seconds' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sitemaps — the ad and company URLs the web lists for crawlers
    |--------------------------------------------------------------------------
    | One chunk is one sitemap file of the web: far below the 50,000 URLs a
    | sitemap may hold, and small enough for the web's fetch cache (2 MB).
    */
    'sitemap' => [
        'chunk_size' => 5000,
        'cache_seconds' => 3600,
        // 1000 chunks of 5000 cover five million ads; deeper pages are a 422.
        'max_page' => 1000,
    ],

    'cards' => [
        // The one-line description and the spec chips shown on listing cards.
        'summary_length' => 120,
        'max_spec_chips' => 4,
        'spec_chip_max_length' => 40,
    ],

    'demo' => [
        // Retired: the sign-in box is gone. Kept as the stored switch's default (always off).
        'accounts_visible' => (bool) env('DEMO_ACCOUNTS_VISIBLE', false),
        // Demo accounts (@demo.qbazaar.qa) only. Off unless a demo site turns it on:
        // then `demo:keep-alive` runs daily and renews their ads before they expire.
        'keep_alive' => (bool) env('DEMO_KEEP_ALIVE', false),
        'keep_alive_days' => (int) env('DEMO_KEEP_ALIVE_DAYS', 60),
    ],

    'home' => [
        // Safety net only: the warmer (every catalog.warm_every_minutes) and the
        // ad listing events rebuild the feed. Kept short because "recommended"
        // is a 24-hour freshness window.
        'cache_seconds' => 300,
        'recommended_limit' => 12,
        // Recommended = promoted ads, then the newest ads published within this many hours.
        'recommended_window_hours' => 24,
        // Top-up when the fresh ads do not fill the rail: most viewed within this many days.
        'recommended_window_days' => 30,
        // An ad entering or leaving the listings rebuilds the feed after this
        // many seconds; every event inside the window shares one rebuild.
        // 0 turns the event-driven rebuild off (the warmer still runs).
        'refresh_debounce_seconds' => (int) env('HOME_FEED_REFRESH_DEBOUNCE_SECONDS', 15),
        'best_selling_limit' => 12,
        'featured_sellers_limit' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Social — follows, companies directory, business profiles
    |--------------------------------------------------------------------------
    */
    'social' => [
        'follows_per_page' => 20,
        'follows_per_minute' => 30,
        'follows_per_day' => 500,
        'companies_per_page' => 20,
        'business_about_max_length' => 2000,
        'max_cover_size_kb' => 5_120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Business accounts — verification, applications, featured companies
    |--------------------------------------------------------------------------
    */
    'business' => [
        // Commercial registrations and IDs are legal documents: keep them on a
        // private disk (`local` or the private R2 bucket), never a public one.
        'documents_disk' => env('BUSINESS_DOCUMENTS_DISK', 'local'),
        'document_mime_types' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
        'document_max_size_kb' => 10_240,
        'max_documents' => 5,
        // Featured companies lead the directory and the home screen; the cap
        // keeps that pinned block (and its one indexed query) small.
        'featured_max' => 20,
        'admin_per_page' => 20,
        // Shorter company searches are ignored: one character matches nearly every row.
        'admin_search_min_length' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Favorites & Recently Viewed
    |--------------------------------------------------------------------------
    */
    'favorites' => [
        'max_per_user' => 1000,
        'max_categories_per_user' => 100,
    ],

    // Fan-out alerts (price drops, new ads from followed sellers, saved
    // searches): users per queued chunk, and how long a user stays marked
    // as alerted for one event so retries and repeated events stay silent.
    'notifications' => [
        'fan_out_chunk' => 500,
        'alert_dedupe_hours' => 72,
    ],

    'recently_viewed' => [
        'cap_per_user' => 50,
        'cleanup_interval_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Messaging
    |--------------------------------------------------------------------------
    */
    'messaging' => [
        'max_message_length' => 5_000,
        'rate_limit_per_minute' => 30,
        'new_conversations_per_minute' => 10,
        'new_conversations_per_day' => 50,
        'auto_archive_inactive_days' => 90,
        // Skip the push when the recipient has an app open on Reverb.
        'push_skip_online_recipients' => (bool) env('CHAT_PUSH_SKIP_ONLINE', true),
        // File a report for staff when a message matches the moderation rules.
        'auto_report_flagged_messages' => (bool) env('CHAT_AUTO_REPORT_FLAGGED', true),
        // Photos cost storage and bandwidth, so they get a tighter budget than text.
        'images_per_minute' => 10,
        'images_per_day' => 200,
        'bulk_hide_max' => 100,
        'page_size_max' => 100,
        // A small file can still decode to a huge bitmap; this keeps the
        // queued preview conversion within worker memory.
        'image_max_side_px' => 8192,
    ],

    /*
    |--------------------------------------------------------------------------
    | Offers
    |--------------------------------------------------------------------------
    */
    'offers' => [
        'expiry_days' => 7,
        'max_active_per_ad_per_user' => 1,
        'max_per_minute' => 10,
        'max_per_day' => 50,
        // Default for the admin setting; each side may counter this many times.
        'counter_rounds_per_side' => 1,
        'note_max_length' => 280,
    ],

    /*
    |--------------------------------------------------------------------------
    | Payments master switch
    |--------------------------------------------------------------------------
    | Off for this stage: no online payment, wallet, commission or paid
    | promotion. A super admin overrides this from /admin/settings (setting
    | `payments_enabled`); App\Services\Payments\PaymentsSwitch answers it.
    */
    'payments' => [
        'enabled' => (bool) env('PAYMENTS_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Orders and wallet
    |--------------------------------------------------------------------------
    */
    'orders' => [
        'per_page' => 20,
        'cancellation_reason_max_length' => 500,
        'dispute_reason_max_length' => 1000,

        // Defaults for the admin settings: how long a buyer can report a
        // problem after a cash handover, and how many days after the
        // handover an escrow order is released to the seller on its own.
        'dispute_window_hours' => 48,
        'escrow_auto_release_days' => 3,

        // Default for the admin setting: an order still waiting for checkout or
        // the handover after this many days is cancelled by the hourly sweep.
        'stale_expiry_days' => 14,
    ],

    'purchase_requests' => [
        // Default for the admin setting: a request the seller has not answered
        // after this many days expires (same window as offers).
        'expiry_days' => 7,
        'max_per_minute' => 10,
        'max_per_day' => 50,
        'note_max_length' => 280,
    ],

    'wallet' => [
        'statement_per_page' => 20,
        'requests_per_page' => 20,
        'max_bank_accounts' => 5,

        // Withdrawals to a payout account open this many hours after it was
        // added: a safety hold on new accounts. 0 turns it off.
        'new_payout_account_hold_hours' => (int) env('WALLET_NEW_PAYOUT_ACCOUNT_HOLD_HOURS', 48),

        // Settlement transfer receipts are bank documents: keep them on a
        // private disk (`local` or the private R2 bucket), never a public one.
        'proof_disk' => env('FINANCE_PROOF_DISK', 'local'),
        'proof_max_size_kb' => 5_120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Paid promotion
    |--------------------------------------------------------------------------
    | Prices and durations are defaults for the admin settings (see
    | App\Enums\PlatformSetting); the live values are edited in /admin.
    */
    'promotions' => [
        'types' => [
            'highlight' => ['price' => '15.00', 'days' => 7],
            'push_up' => ['price' => '10.00', 'days' => 3],
            'premium' => ['price' => '50.00', 'days' => 14],
            'gallery' => ['price' => '30.00', 'days' => 7],
        ],
        'per_page' => 20,
        'transfer_reference_max_length' => 64,
        'expire_every_minutes' => 10,
        // How many promoted ads lead the home feed's recommended section.
        'home_promoted_limit' => 6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Commission
    |--------------------------------------------------------------------------
    | Defaults only: the live values are admin-editable platform settings
    | (see App\Enums\PlatformSetting) and fall back to these until saved.
    */
    'commission' => [
        // Default for the admin setting: percent of the item price, rounded half-up to 2 decimals.
        'rate' => '5.00',
        'debt_ceiling' => '500.00',
        'settlement_deadline_days' => 14,
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    */
    'uploads' => [
        // Clients resize photos before upload (~2048 px), so 5 MB leaves room.
        'max_image_size_kb' => (int) env('UPLOAD_MAX_IMAGE_SIZE_KB', 5_120),
        'max_avatar_size_kb' => 5_120, // 5 MB
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],

        // Ad photo uploads per user per minute (each request carries up to
        // qbazaar.ads.max_images_per_upload files).
        'requests_per_minute' => (int) env('UPLOAD_REQUESTS_PER_MINUTE', 20),

        // Stored originals larger than this on their longest side are shrunk
        // on the queue, which bounds storage and egress per ad.
        'original_max_side_px' => (int) env('UPLOAD_ORIGINAL_MAX_SIDE_PX', 2560),

        // Base URL that public conversions are served from, e.g. a Cloudflare
        // proxied cdn. host. Empty: the public disk's own URL.
        'cdn_url' => env('MEDIA_CDN_URL'),

        // Lifetime of the signed link to an original-resolution image —
        // originals are served via an expiring signed route so they can't
        // be hotlinked permanently (conversions stay public).
        'original_url_ttl_hours' => 24,

        // Originals live on MEDIA_DISK (see config/media-library.php). Files
        // that are linked permanently — conversions and avatars — go to
        // MEDIA_PUBLIC_DISK, which defaults to the same disk.
        'public_disk' => env('MEDIA_PUBLIC_DISK', env('MEDIA_DISK', 'public')),

        // On a remote disk the signed original route redirects to a presigned
        // URL valid for this long.
        'original_redirect_ttl_minutes' => 5,
        'image_conversions' => [
            'thumbnail' => ['width' => 200, 'height' => 200],
            'medium' => ['width' => 640],
            'large' => ['width' => 1024],
            'original_webp' => ['width' => 1920],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Support mailbox (Resend Inbox)
    |--------------------------------------------------------------------------
    | Read and answered from the admin panel. Lists are cached briefly and
    | busted by the Resend webhook; the notification lock keeps a burst of mail
    | from alerting staff once per message.
    */
    'mailbox' => [
        'timeout_seconds' => 5,
        'quick_timeout_seconds' => 2,
        'retries' => 1,
        'retry_sleep_ms' => 200,
        'cache_seconds' => 45,
        'failure_cache_seconds' => 15,
        'unread_stale_seconds' => 86400,
        'per_page' => 20,
        'unread_scan_limit' => 100,
        'reply_max_length' => 10000,
        'reply_per_minute' => 10,
        'webhook_per_minute' => 120,
        'webhook_tolerance_seconds' => 300,
        'notify_lock_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin panel
    |--------------------------------------------------------------------------
    | Failed sign-ins are counted per email + IP, so an attacker guessing a
    | password cannot also lock the real staff member out from their network.
    | The wider per-email and per-IP ceilings slow guessing spread over many
    | addresses or many emails.
    */
    'admin' => [
        // Script policy of the panel. 'off' disables it; 'report-only' only shows violations in the
        // browser console (there is no report endpoint); any other value enforces.
        'csp_mode' => env('ADMIN_CSP_MODE', 'enforce'),

        'login_max_attempts' => 5,
        'login_max_attempts_per_account' => 20,
        'login_max_attempts_per_ip' => 40,
        'login_lockout_seconds' => 900,
        'bulk_action_max' => 100,
        'impersonation_ttl_minutes' => 15,
        // The hand-off code is single use and only has to survive one redirect.
        'impersonation_code_ttl_seconds' => 60,
        'impersonation_reason_min_length' => 10,
        'impersonation_reason_max_length' => 500,
        'pending_review_count_cache_seconds' => 300,

        // Moderation queue: a pending ad should be reviewed within this many
        // hours; past the warning share of it the row turns amber, past it red.
        'moderation_sla_hours' => 24,
        'moderation_sla_warn_ratio' => 0.75,
        'review_queue_per_page' => 25,

        // Staff inbox: the bell polls the unread count (cached per person) and
        // the queue cards are cached once for everyone.
        'inbox_per_page' => 20,
        'inbox_poll_seconds' => 60,
        'inbox_unread_cache_seconds' => 30,
        'inbox_queue_cache_seconds' => 60,

        // Staff two-factor sign-in (TOTP). Enforced roles must enrol before
        // any other admin page opens; every other staff member may opt in.
        'two_factor' => [
            'enforce' => (bool) env('ADMIN_TWO_FACTOR_ENFORCED', true),
            'enforced_roles' => ['super_admin'],
            'issuer' => env('ADMIN_TWO_FACTOR_ISSUER', 'QBazaar Admin'),
            'window' => 1,
            'challenge_ttl_minutes' => 5,
            'max_attempts' => 5,
            'lockout_seconds' => 900,
            'trusted_browser_days' => 30,
            'recovery_codes' => 8,
            // Setup starts with the password; the new key stays visible and
            // confirmable this long before the password is asked again.
            'password_confirm_minutes' => 15,
        ],

        // Opening a private conversation needs a written reason; the grant
        // covers every page of that transcript for this long.
        'conversation_access' => [
            'reason_min_length' => 10,
            'reason_max_length' => 500,
            'grant_minutes' => 30,
            'max_grants_per_session' => 50,
            'log_list_limit' => 5,
        ],

        // Staff broadcasts: who may send how often, and how fast the fan-out
        // reaches the notifications queue (one chunk per spacing interval).
        'broadcasts' => [
            'max_per_hour' => 3,
            'max_per_day' => 10,
            'chunk_size' => 500,
            'chunk_spacing_seconds' => 10,
            'title_max_length' => 120,
            'body_max_length' => 1000,
            'history_per_page' => 15,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Account lifecycle
    |--------------------------------------------------------------------------
    */
    'account' => [
        'deletion_grace_period_days' => 30,
        // A deletion held by debt or an open order is retried daily; the user hears about it at most this often.
        'deletion_on_hold_notice_days' => 7,
        'data_export_link_ttl_hours' => 48,
        'max_addresses' => 10,

        // Step-up code emailed before an email or phone change.
        'reauth_code_ttl_minutes' => 10,
        'reauth_code_max_attempts' => 3,
        'reauth_code_cooldown_seconds' => 60,
        'email_change_link_ttl_minutes' => 60,
        'contact_change_attempts_per_hour' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS budget
    |--------------------------------------------------------------------------
    | One platform-wide daily ceiling on provider sends, whoever asks for them.
    | Staff can change both values in Admin, Settings; these are the defaults.
    | A budget of 0 turns the ceiling off.
    */
    'sms' => [
        'daily_budget' => (int) env('SMS_DAILY_BUDGET', 2000),
        'paused' => (bool) env('SMS_PAUSED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reports
    |--------------------------------------------------------------------------
    */
    'reports' => [
        'max_per_target_per_user_per_week' => 1,

        // Window the duplicate-report guard uses when refusing a follow-up
        // report against the same target. Tightening this is the first
        // dial to turn if "report spam" becomes an abuse vector.
        'duplicate_window_days' => 7,
        'description_max_length' => 1000,
        'max_per_user_per_day' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Auto-moderation patterns
    |--------------------------------------------------------------------------
    | Used by ModerateAdAction and ContentSafetyService. Banned word list
    | itself lives in the moderation_rules DB table (admin-editable);
    | these are the regex shapes the service applies regardless.
    */
    'moderation' => [
        'phone_in_text_regex' => '/(?:\+?974[\s-]?)?[0-9]{8}/',
        'external_link_regex' => '/https?:\/\/(?!qbazaar\.qa)[^\s]+/i',
        'phash_distance_threshold' => 8, // for duplicate image detection
    ],

    'reviews' => [
        'comment_max_length' => 1000,
    ],

    'support' => [
        'subject_min_length' => 3,
        'subject_max_length' => 160,
        'body_min_length' => 10,
        'body_max_length' => 5000,
        'tickets_per_hour_per_ip' => 5,
        'tickets_per_day_per_user' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Data retention — nightly pruning
    |--------------------------------------------------------------------------
    */
    // Activity log retention is activitylog.clean_after_days (ACTIVITY_LOG_RETENTION_DAYS).
    'retention' => [
        'read_notifications_days' => (int) env('READ_NOTIFICATIONS_RETENTION_DAYS', 90),
        'guest_recent_views_days' => 30,
        // Kept a day past expiry so a late refresh still gets a clear "expired" answer.
        'expired_tokens_hours' => 24,
        'failed_jobs_hours' => 168,
        'prune_chunk' => 1000,
        // Soft-deleted ads are purged, files included, once this old.
        'deleted_ads_days' => (int) env('DELETED_ADS_RETENTION_DAYS', 90),
        'pulse_days' => (int) env('PULSE_RETENTION_DAYS', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduled sweeps (ad and offer expiry)
    |--------------------------------------------------------------------------
    | The hourly sweep only collects due ids; each batch of `batch_size` rows
    | is expired by its own queued job so no run outgrows a worker timeout.
    */
    'sweeps' => [
        'batch_size' => 200,
    ],

];
