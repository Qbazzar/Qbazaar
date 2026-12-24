<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\TrustWebAppClientAddress;
use App\Models\Ad;
use App\Models\Category;
use App\Models\Location;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Notifications\Channels\CategorizedDatabaseChannel;
use App\Observers\AdDetailCacheObserver;
use App\Observers\AdListingCacheObserver;
use App\Observers\AdObserver;
use App\Observers\AdOffersObserver;
use App\Observers\AdPurchaseRequestsObserver;
use App\Observers\AdReviewQueueObserver;
use App\Observers\SellerAdsCountObserver;
use App\Observers\TaxonomyCacheObserver;
use App\Observers\UserAvatarCacheObserver;
use App\Observers\UserObserver;
use App\Services\Ads\Views\AdViewCounter;
use App\Services\Ads\Views\AdViewCountWriter;
use App\Services\Ads\Views\DatabaseAdViewCounter;
use App\Services\Ads\Views\RedisAdViewCounter;
use App\Services\Auth\AuthRateLimiters;
use App\Services\Deals\DealStageRecorder;
use App\Services\Health\WebAppThrottleAlert;
use App\Services\Mailbox\InboxProvider;
use App\Services\Mailbox\ResendInboxProvider;
use App\Services\Moderation\ModerationRulesService;
use App\Services\Payments\CashGateway;
use App\Services\Payments\PaymentGateways;
use App\Services\Settings\IntegrationConfigApplier;
use App\Services\Settings\IntegrationSettings;
use App\Services\Users\FollowTableSellerFollowers;
use App\Services\Users\SellerFollowers;
use App\Support\IdentifierNormalizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use PDO;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One cache read per request/job, however many times the overlay and views ask.
        $this->app->scoped(IntegrationSettings::class);
        $this->app->scoped(DealStageRecorder::class);

        // Scoped, not a singleton: a long-lived Horizon worker must pick up
        // rules the admin edits, so the parsed lists live for one request or
        // job and the shared copy stays in the cache.
        $this->app->scoped(ModerationRulesService::class);

        $this->app->bind(DatabaseChannel::class, CategorizedDatabaseChannel::class);

        $this->app->bind(AdViewCounter::class, fn ($app): AdViewCounter => config('qbazaar.ads.views_buffer') === 'redis'
            ? new RedisAdViewCounter($app->make(AdViewCountWriter::class), (string) config('qbazaar.ads.views_buffer_connection'))
            : new DatabaseAdViewCounter);

        // Follows land with BE-14.28, which binds the real directory here.
        $this->app->bind(InboxProvider::class, ResendInboxProvider::class);
        $this->app->bind(SellerFollowers::class, FollowTableSellerFollowers::class);

        // Cash only until an electronic gateway is contracted (M7).
        $this->app->bind(PaymentGateways::class, fn ($app): PaymentGateways => new PaymentGateways(
            $app->make(CashGateway::class),
        ));

        // Telescope is installed as a dev dependency, so its classes only
        // exist when composer ran without --no-dev. Guard the registration so
        // production deploys (composer install --no-dev) don't blow up.
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        User::observe(UserObserver::class);
        Ad::observe([AdObserver::class, AdOffersObserver::class, AdListingCacheObserver::class, AdReviewQueueObserver::class]);
        Category::observe(TaxonomyCacheObserver::class);
        Location::observe(TaxonomyCacheObserver::class);
        Ad::observe([SellerAdsCountObserver::class, AdDetailCacheObserver::class]);
        Ad::observe(AdPurchaseRequestsObserver::class);
        Media::observe([AdDetailCacheObserver::class, UserAvatarCacheObserver::class]);

        Model::preventLazyLoading(! $this->app->isProduction());

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Rate limiters MUST be registered here (not in the withRouting `then:`
        // closure) so they survive route:cache — Laravel skips that closure when
        // routes come from cache, and the throttle middleware would crash with
        // "Rate limiter [api] is not defined" in production.
        AuthRateLimiters::register();
        // Every send costs an SMS: cap each phone and each IP per day so
        // rotating either one alone cannot pump messages.
        RateLimiter::for('otp', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.otp.max_per_minute'))->by('otp:' . $r->ip() . '|' . self::recipientKey($r)),
            Limit::perDay((int) config('qbazaar.otp.max_per_day_per_phone'))->by('otp-phone:' . self::recipientKey($r)),
            Limit::perDay((int) config('qbazaar.otp.max_per_day_per_ip'))->by('otp-ip:' . $r->ip()),
        ]);
        // The recipient is the caller's choice, so the address also gets a ceiling of its own.
        RateLimiter::for('otp-verify', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.otp.verify_max_per_minute'))->by('otp-verify:' . $r->ip() . '|' . self::recipientKey($r)),
            Limit::perMinute((int) config('qbazaar.otp.verify_max_per_minute_per_ip'))->by('otp-verify-ip:' . $r->ip()),
        ]);
        // The new-device screens carry no phone or email, only the challenge
        // token: each challenge gets its own bucket (plus the IP, so a guesser
        // cannot spend the owner's tries), and the per-IP cap stays loose enough
        // for a carrier NAT. The per-account ceilings live in ThrottledOtpIssuer.
        RateLimiter::for('device-resend', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.otp.max_per_minute'))->by('device-resend:' . $r->ip() . '|' . self::challengeKey($r)),
            Limit::perMinute((int) config('qbazaar.otp.verify_max_per_minute_per_ip'))->by('device-resend-ip:' . $r->ip()),
        ]);
        RateLimiter::for('device-verify', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.otp.verify_max_per_minute'))->by('device-verify:' . $r->ip() . '|' . self::challengeKey($r)),
            Limit::perMinute((int) config('qbazaar.otp.verify_max_per_minute_per_ip'))->by('device-verify-ip:' . $r->ip()),
        ]);
        // A phone change texts a number the caller picked, so it gets the same
        // per-address and per-IP daily ceilings as the public send routes.
        RateLimiter::for('phone-change-send', fn (Request $r) => [
            Limit::perDay((int) config('qbazaar.otp.max_per_day_per_phone'))->by('phone-change-phone:' . self::phoneKey($r)),
            Limit::perDay((int) config('qbazaar.otp.max_per_day_per_ip'))->by('phone-change-ip:' . $r->ip()),
        ]);
        RateLimiter::for('support-tickets', fn (Request $r) => $r->user('sanctum') !== null
            ? Limit::perDay((int) config('qbazaar.support.tickets_per_day_per_user'))->by('support-tickets-user:' . $r->user('sanctum')->getAuthIdentifier())
            : Limit::perHour((int) config('qbazaar.support.tickets_per_hour_per_ip'))->by('support-tickets-ip:' . $r->ip()));
        RateLimiter::for('reports-create', fn (Request $r) => Limit::perDay((int) config('qbazaar.reports.max_per_user_per_day'))
            ->by('reports-user:' . (optional($r->user())->id ?: $r->ip())));
        RateLimiter::for('conversations', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.messaging.new_conversations_per_minute'))->by('conversations:' . (optional($r->user())->id ?: $r->ip())),
            Limit::perDay((int) config('qbazaar.messaging.new_conversations_per_day'))->by('conversations-day:' . (optional($r->user())->id ?: $r->ip())),
        ]);
        RateLimiter::for('offers', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.offers.max_per_minute'))->by('offers:' . (optional($r->user())->id ?: $r->ip())),
            Limit::perDay((int) config('qbazaar.offers.max_per_day'))->by('offers-day:' . (optional($r->user())->id ?: $r->ip())),
        ]);
        RateLimiter::for('purchase-requests', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.purchase_requests.max_per_minute'))->by('purchase-requests:' . (optional($r->user())->id ?: $r->ip())),
            Limit::perDay((int) config('qbazaar.purchase_requests.max_per_day'))->by('purchase-requests-day:' . (optional($r->user())->id ?: $r->ip())),
        ]);
        RateLimiter::for('integration-test', fn (Request $r) => [
            Limit::perMinute(3)->by('integration-test:' . (optional($r->user())->id ?: $r->ip())),
            Limit::perHour(20)->by('integration-test-hour:' . (optional($r->user())->id ?: $r->ip())),
        ]);
        RateLimiter::for('mailbox-webhook', fn (Request $r) => Limit::perMinute((int) config('qbazaar.mailbox.webhook_per_minute'))->by('mailbox-webhook:' . $r->ip()));
        RateLimiter::for('mailbox-reply', fn (Request $r) => Limit::perMinute((int) config('qbazaar.mailbox.reply_per_minute'))->by('mailbox-reply:' . (optional($r->user())->id ?: $r->ip())));
        RateLimiter::for('sms-webhook', fn (Request $r) => Limit::perMinute(120)->by('sms-webhook:' . $r->ip()));
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute((int) config('qbazaar.api.search_requests_per_minute'))->by(optional($r->user())->id ?: $r->ip()));
        RateLimiter::for('publish', fn (Request $r) => Limit::perMinute((int) config('qbazaar.ads.publish_attempts_per_minute_per_user'))->by(optional($r->user())->id ?: $r->ip()));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute((int) config('qbazaar.uploads.requests_per_minute'))->by('uploads:' . (optional($r->user())->id ?: $r->ip())));
        RateLimiter::for('drafts', fn (Request $r) => Limit::perHour((int) config('qbazaar.ads.drafts_per_hour_per_user'))->by(optional($r->user())->id ?: $r->ip()));
        RateLimiter::for('messages', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.messaging.rate_limit_per_minute'))->by(optional($r->user())->id ?: $r->ip()),
            ...($r->hasFile('image') ? [
                Limit::perMinute((int) config('qbazaar.messaging.images_per_minute'))->by('chat-images:' . (optional($r->user())->id ?: $r->ip())),
                Limit::perDay((int) config('qbazaar.messaging.images_per_day'))->by('chat-images-day:' . (optional($r->user())->id ?: $r->ip())),
            ] : []),
        ]);
        RateLimiter::for('api', fn (Request $r) => $r->user() !== null
            ? Limit::perMinute((int) config('qbazaar.api.requests_per_minute'))->by('api-user:' . $r->user()->getAuthIdentifier())
            : $this->guestApiLimit($r));
        // Each hit sends an email or SMS.
        RateLimiter::for('contact-change', fn (Request $r) => Limit::perHour((int) config('qbazaar.account.contact_change_attempts_per_hour'))
            ->by('contact-change:' . (optional($r->user())->id ?: $r->ip())));
        // A step-up code spent on a password change, a deactivation or a deletion gets the same
        // hourly cap as on an email or phone change; requests confirmed with the
        // password keep only the api limit, as before.
        RateLimiter::for('step-up-code', fn (Request $r) => $r->filled('reauth_code')
            ? Limit::perHour((int) config('qbazaar.account.contact_change_attempts_per_hour'))->by('step-up-code:' . (optional($r->user())->id ?: $r->ip()))
            : Limit::none());

        RateLimiter::for('follows', fn (Request $r) => [
            Limit::perMinute((int) config('qbazaar.social.follows_per_minute'))->by('follows:' . (optional($r->user())->id ?: $r->ip())),
            Limit::perDay((int) config('qbazaar.social.follows_per_day'))->by('follows-day:' . (optional($r->user())->id ?: $r->ip())),
        ]);

        Event::listen(ConnectionEstablished::class, static function (ConnectionEstablished $event): void {
            if ($event->connection instanceof SQLiteConnection) {
                self::addMySqlFunctionsToSqlite($event->connection);
            }
        });

        // Last: reading the settings opens the DB connection, which must already have the listener above.
        $this->app->make(IntegrationConfigApplier::class)->applySafely();
    }

    /** The web server's record checks get their own bucket, so made-up slugs cannot starve its other reads. */
    private function guestApiLimit(Request $request): Limit
    {
        if ($request->attributes->get(TrustWebAppClientAddress::SERVER_ATTRIBUTE) === true) {
            return $this->webAppLimit();
        }

        return Limit::perMinute((int) config('qbazaar.api.guest_requests_per_minute'))->by('api-guest:' . $request->ip());
    }

    /** Throws rather than returns a response, so the 429 stays the framework's own. */
    private function webAppLimit(): Limit
    {
        $limit = (int) config('qbazaar.api.web_app_requests_per_minute');

        return Limit::perMinute($limit)->by('api-web-app')->response(
            function (Request $request, array $headers) use ($limit): never {
                $this->app->make(WebAppThrottleAlert::class)->recordRejection($limit);

                throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
            },
        );
    }

    /**
     * The duplicate-image check uses MySQL's BIT_COUNT; SQLite (the test
     * suite) has no equivalent, so it gets one.
     */
    private static function addMySqlFunctionsToSqlite(SQLiteConnection $connection): void
    {
        $connection->getPdo()->sqliteCreateFunction(
            'BIT_COUNT',
            static fn (int|string|null $value): ?int => $value === null ? null : substr_count(decbin((int) $value), '1'),
            1,
            PDO::SQLITE_DETERMINISTIC,
        );
    }

    private static function challengeKey(Request $request): string
    {
        $token = $request->input('challenge_token');

        return is_string($token) ? sha1($token) : '';
    }

    /**
     * The address a code goes to. Email routes read only `email`, phone routes
     * only `phone`: a spare field in the body must never pick another bucket.
     * Limiters run before validation, so a non-string value still yields a
     * key instead of an array-to-string error.
     */
    private static function recipientKey(Request $request): string
    {
        if ($request->is('*/email-otp/*')) {
            return self::normalizedField($request, 'email');
        }

        return self::phoneKey($request);
    }

    private static function phoneKey(Request $request): string
    {
        return self::normalizedField($request, 'phone');
    }

    private static function normalizedField(Request $request, string $field): string
    {
        $value = $request->input($field);

        return is_string($value) ? IdentifierNormalizer::normalize($value) : '';
    }
}
