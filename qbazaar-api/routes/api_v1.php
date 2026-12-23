<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Account\AccountSummaryController;
use App\Http\Controllers\Api\V1\Account\AddressController;
use App\Http\Controllers\Api\V1\Account\BankAccountController;
use App\Http\Controllers\Api\V1\Account\BlockedUsersController;
use App\Http\Controllers\Api\V1\Account\BusinessApplicationController;
use App\Http\Controllers\Api\V1\Account\BusinessProfileController;
use App\Http\Controllers\Api\V1\Account\ContactChangeController;
use App\Http\Controllers\Api\V1\Account\DataExportController;
use App\Http\Controllers\Api\V1\Account\DeactivateAccountController;
use App\Http\Controllers\Api\V1\Account\DeleteAccountController;
use App\Http\Controllers\Api\V1\Account\DeviceTokenController;
use App\Http\Controllers\Api\V1\Account\EmailPreferencesController;
use App\Http\Controllers\Api\V1\Account\FollowsController;
use App\Http\Controllers\Api\V1\Account\NotificationPreferencesController;
use App\Http\Controllers\Api\V1\Account\NotificationsController;
use App\Http\Controllers\Api\V1\Account\PasswordController;
use App\Http\Controllers\Api\V1\Account\PrivacySettingsController;
use App\Http\Controllers\Api\V1\Account\ProfileController;
use App\Http\Controllers\Api\V1\Account\SessionsController;
use App\Http\Controllers\Api\V1\Account\VerificationStatusController;
use App\Http\Controllers\Api\V1\Ads\AdController;
use App\Http\Controllers\Api\V1\Ads\AdImageController;
use App\Http\Controllers\Api\V1\Ads\FeaturedAdsController;
use App\Http\Controllers\Api\V1\Ads\MarkSoldController;
use App\Http\Controllers\Api\V1\Ads\PublishAdController;
use App\Http\Controllers\Api\V1\Ads\RenewAdController;
use App\Http\Controllers\Api\V1\Ads\ReserveAdController;
use App\Http\Controllers\Api\V1\Ads\SimilarAdsController;
use App\Http\Controllers\Api\V1\Auth\DeviceCodeResendController;
use App\Http\Controllers\Api\V1\Auth\DeviceVerificationController;
use App\Http\Controllers\Api\V1\Auth\EmailCodeController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\ImpersonationExchangeController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RefreshTokenController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\SocialSignInController;
use App\Http\Controllers\Api\V1\Cms\PageController;
use App\Http\Controllers\Api\V1\Companies\CompanyController;
use App\Http\Controllers\Api\V1\Favorites\FavoriteCategoryController;
use App\Http\Controllers\Api\V1\Favorites\FavoriteController;
use App\Http\Controllers\Api\V1\Help\HelpController;
use App\Http\Controllers\Api\V1\Home\HomeController;
use App\Http\Controllers\Api\V1\Media\MediaConversionController;
use App\Http\Controllers\Api\V1\Media\MediaOriginalController;
use App\Http\Controllers\Api\V1\Messaging\ConversationController;
use App\Http\Controllers\Api\V1\Messaging\MessageController;
use App\Http\Controllers\Api\V1\Offers\OfferController;
use App\Http\Controllers\Api\V1\Orders\OrderCheckoutController;
use App\Http\Controllers\Api\V1\Orders\OrderController;
use App\Http\Controllers\Api\V1\Promotions\PromotionController;
use App\Http\Controllers\Api\V1\PublicSettingsController;
use App\Http\Controllers\Api\V1\PurchaseRequests\PurchaseRequestController;
use App\Http\Controllers\Api\V1\ReadinessController;
use App\Http\Controllers\Api\V1\Recents\RecentViewController;
use App\Http\Controllers\Api\V1\Reference\CategoryController;
use App\Http\Controllers\Api\V1\Reference\LocationController;
use App\Http\Controllers\Api\V1\Reports\ReportsController;
use App\Http\Controllers\Api\V1\Reviews\ReviewController;
use App\Http\Controllers\Api\V1\Search\SavedSearchController;
use App\Http\Controllers\Api\V1\Search\SearchController;
use App\Http\Controllers\Api\V1\Seo\SitemapController;
use App\Http\Controllers\Api\V1\Support\SupportController;
use App\Http\Controllers\Api\V1\Uploads\AvatarUploadController;
use App\Http\Controllers\Api\V1\Uploads\RemoveAvatarController;
use App\Http\Controllers\Api\V1\Users\BlockController;
use App\Http\Controllers\Api\V1\Users\FollowController;
use App\Http\Controllers\Api\V1\Users\PublicProfileController;
use App\Http\Controllers\Api\V1\Users\UserAdsController;
use App\Http\Controllers\Api\V1\Wallet\SettlementController;
use App\Http\Controllers\Api\V1\Wallet\WalletController;
use App\Http\Controllers\Api\V1\Wallet\WithdrawalController;
use App\Http\Controllers\Api\V1\Webhooks\InfobipDeliveryReportController;
use App\Http\Middleware\ApiResponseWrapper;
use App\Http\Middleware\EnsureApiDocsEnabled;
use App\Http\Middleware\EnsurePasswordLoginEnabled;
use App\Http\Middleware\ThrottleHealthProbe;
use App\Http\Middleware\TrustWebAppClientAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| QBazaar API — v1
|--------------------------------------------------------------------------
|
| All paths here are mounted under `/api/v1/`. The API middleware group
| (TrackClient + LocaleMiddleware + ApiResponseWrapper) is wired in
| bootstrap/app.php and runs automatically.
|
| Endpoints are added per sprint:
|   Sprint 1  → auth/*
|   Sprint 2  → account/*, users/*
|   Sprint 3  → categories/*, locations/*
|   Sprint 4  → uploads/*, media/*
|   Sprint 5  → ads/*
|   Sprint 6  → search, saved-searches/*
|   Sprint 7  → favorites/*
|   Sprint 8  → conversations/*, messages/*
|   Sprint 9  → offers/*
|   Sprint 10 → reports/*, account/notifications/*
|   Sprint 12 → cms/*, support/*
*/

// ────────────────────────────────────────────────────────────────────────────
// Health — used by Sprint 0 verification, CI smoke tests, and uptime monitors
// ────────────────────────────────────────────────────────────────────────────
Route::get('/health', function (): JsonResponse {
    return response()->json([
        'status' => 'ok',
        'version' => config('app.version', '1.0.0'),
        'timestamp' => now()->toIso8601String(),
    ]);
})->name('api.v1.health');

// Dependency checks for uptime monitors: 200 ok/degraded, 503 down
// (deploy/README.md "Health checks and alerts"). Its own bare body, so the
// envelope wrapper is skipped. The throttle fails open: a dead cache must
// still reach the controller to be reported as 503.
Route::get('/health/ready', ReadinessController::class)
    ->middleware(ThrottleHealthProbe::class)
    ->withoutMiddleware(ApiResponseWrapper::class)
    ->name('api.v1.health.ready');

// Provider callbacks: no user session, authenticated by a secret in the path.
// The API group has no CSRF check; the throttle keeps a wrong guess cheap.
Route::post('/webhooks/sms/infobip/{secret}', InfobipDeliveryReportController::class)
    ->middleware('throttle:sms-webhook')
    ->withoutMiddleware(ApiResponseWrapper::class)
    ->where('secret', '[A-Za-z0-9]{1,64}')
    ->name('api.v1.webhooks.sms.infobip');

// ────────────────────────────────────────────────────────────────────────────
// OpenAPI raw spec — served from qbazaar-contracts/openapi/v1.yaml so the spec
// stays the single source of truth. Used by Swagger UI (see web.php /swagger).
// ────────────────────────────────────────────────────────────────────────────
Route::get('/openapi.yaml', function (): Response {
    $path = base_path('../qbazaar-contracts/openapi/v1.yaml');
    abort_unless(is_file($path), 404, 'openapi/v1.yaml not found in qbazaar-contracts/');

    return response((string) file_get_contents($path), 200, [
        'Content-Type' => 'application/yaml; charset=utf-8',
        'Cache-Control' => 'public, max-age=60',
    ]);
})->middleware(EnsureApiDocsEnabled::class)->name('api.v1.openapi');

// ────────────────────────────────────────────────────────────────────────────
// Sprint endpoints land here, one Route group per domain.
// ────────────────────────────────────────────────────────────────────────────

// ── Sprint 1 — Auth ─────────────────────────────────────────────────────────
//   Wave 1: register / login / logout / refresh
//   Wave 2: OTP (send/verify/resend), password reset, email verification
Route::prefix('auth')->name('api.v1.auth.')->group(function (): void {
    Route::post('/register', RegisterController::class)
        ->middleware(['throttle:auth', 'turnstile', EnsurePasswordLoginEnabled::class])
        ->name('register');

    Route::post('/login', LoginController::class)
        ->middleware(['throttle:auth', EnsurePasswordLoginEnabled::class])
        ->name('login');

    Route::post('/logout', LogoutController::class)
        ->middleware('auth:sanctum')
        ->name('logout');

    Route::post('/refresh', RefreshTokenController::class)
        ->middleware([TrustWebAppClientAddress::class, 'throttle:refresh'])
        ->name('refresh');

    // OTP — phone verification (Wave 2)
    Route::post('/send-otp', [OtpController::class, 'send'])
        ->middleware(['throttle:otp', 'turnstile'])
        ->name('send-otp');

    Route::post('/verify-otp', [OtpController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('verify-otp');

    Route::post('/resend-otp', [OtpController::class, 'resend'])
        ->middleware(['throttle:otp', 'turnstile'])
        ->name('resend-otp');

    // Password reset (Wave 2)
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])
        ->middleware(['throttle:auth', 'turnstile', 'throttle:email-links'])
        ->name('forgot-password');

    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:auth')
        ->name('reset-password');

    // Helper alias used by PasswordResetNotification when it can't reach the
    // frontend URL — points clients at an API-signed reset link. Hidden from
    // the public contract.
    Route::get('/password-reset/verify', fn () => response()->noContent())
        ->middleware('signed')
        ->name('password.reset.link');

    // Email verification (Wave 2)
    Route::post('/send-email-verification', [EmailVerificationController::class, 'send'])
        ->middleware(['auth:sanctum', 'throttle:email-links'])
        ->name('send-email-verification');

    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('verify-email');

    // Passwordless sign-in / sign-up, new-device check, Google + Apple (M1)
    Route::post('/email-otp/send', [EmailCodeController::class, 'send'])
        ->middleware(['throttle:otp', 'turnstile'])
        ->name('email-otp.send');

    Route::post('/email-otp/verify', [EmailCodeController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('email-otp.verify');

    Route::post('/device/verify', DeviceVerificationController::class)
        ->middleware('throttle:device-verify')
        ->name('device.verify');

    Route::post('/device/resend', DeviceCodeResendController::class)
        ->middleware('throttle:device-resend')
        ->name('device.resend');

    Route::post('/impersonation/exchange', ImpersonationExchangeController::class)
        ->middleware('throttle:auth')
        ->name('impersonation.exchange');

    Route::post('/social/{provider}', SocialSignInController::class)
        ->middleware('throttle:auth')
        ->name('social');
});

// ── Sprint 2 — Account & Users ──────────────────────────────────────────────
//   /account/* — the signed-in user managing their own data
//   /users/{user}/* — interactions with other users (public profile, block)
Route::prefix('account')
    ->name('api.v1.account.')
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->group(function (): void {
        Route::get('/summary', AccountSummaryController::class)->name('summary');

        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.patch');

        Route::put('/password', PasswordController::class)->middleware('throttle:step-up-code')->name('password.update');

        Route::get('/sessions', [SessionsController::class, 'index'])->name('sessions.index');
        Route::delete('/sessions/{id}', [SessionsController::class, 'destroy'])->name('sessions.destroy');

        Route::get('/verification-status', VerificationStatusController::class)->name('verification-status');

        Route::get('/privacy-settings', [PrivacySettingsController::class, 'show'])->name('privacy.show');
        Route::put('/privacy-settings', [PrivacySettingsController::class, 'update'])->name('privacy.update');

        Route::get('/blocked-users', BlockedUsersController::class)->name('blocked-users');

        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/{id}', [ReportsController::class, 'show'])->name('reports.show');

        Route::middleware('throttle:contact-change')->group(function (): void {
            Route::post('/reauth-code', [ContactChangeController::class, 'sendReauthCode'])->name('reauth-code');
            Route::post('/email', [ContactChangeController::class, 'requestEmailChange'])->name('email.change');
            Route::post('/phone', [ContactChangeController::class, 'requestPhoneChange'])
                ->middleware('throttle:phone-change-send')
                ->name('phone.change');
        });
        Route::post('/phone/verify', [ContactChangeController::class, 'confirmPhoneChange'])
            ->middleware('throttle:otp-verify')
            ->name('phone.verify');

        Route::get('/notification-preferences', [NotificationPreferencesController::class, 'show'])->name('notification-preferences.show');
        Route::put('/notification-preferences', [NotificationPreferencesController::class, 'update'])->name('notification-preferences.update');
        Route::get('/email-preferences', [EmailPreferencesController::class, 'show'])->name('email-preferences.show');
        Route::patch('/email-preferences', [EmailPreferencesController::class, 'update'])->name('email-preferences.update');

        Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
        Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::patch('/addresses/{id}', [AddressController::class, 'update'])->name('addresses.update');
        Route::delete('/addresses/{id}', [AddressController::class, 'destroy'])->name('addresses.destroy');

        Route::get('/followers', [FollowsController::class, 'followers'])->name('followers.index');
        Route::delete('/followers/{user}', [FollowsController::class, 'removeFollower'])->name('followers.destroy');
        Route::get('/following', [FollowsController::class, 'following'])->name('following.index');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
        Route::get('/wallet/transactions', [WalletController::class, 'transactions'])->name('wallet.transactions');
        Route::get('/wallet/settlements', [SettlementController::class, 'index'])->name('wallet.settlements.index');
        Route::post('/wallet/settlements', [SettlementController::class, 'store'])->middleware(['payments.on', 'throttle:uploads', 'idempotent'])->name('wallet.settlements.store');
        Route::get('/wallet/withdrawals', [WithdrawalController::class, 'index'])->name('wallet.withdrawals.index');
        Route::post('/wallet/withdrawals', [WithdrawalController::class, 'store'])->middleware(['payments.on', 'idempotent'])->name('wallet.withdrawals.store');
        Route::get('/bank-accounts', [BankAccountController::class, 'index'])->name('bank-accounts.index');
        Route::post('/bank-accounts', [BankAccountController::class, 'store'])->middleware('payments.on')->name('bank-accounts.store');
        Route::delete('/bank-accounts/{id}', [BankAccountController::class, 'destroy'])->name('bank-accounts.destroy');

        Route::get('/business-profile', [BusinessProfileController::class, 'show'])->name('business-profile.show');
        Route::put('/business-profile', [BusinessProfileController::class, 'update'])->middleware('not.demo')->name('business-profile.update');
        Route::post('/business-profile/cover', [BusinessProfileController::class, 'uploadCover'])->middleware('not.demo')->name('business-profile.cover.store');
        Route::delete('/business-profile/cover', [BusinessProfileController::class, 'removeCover'])->middleware('not.demo')->name('business-profile.cover.destroy');

        // Business applications (AD-17.17): apply to become a verified
        // business, or answer staff's request for more information.
        Route::get('/business-application', [BusinessApplicationController::class, 'show'])->name('business-application.show');
        Route::post('/business-application', [BusinessApplicationController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('business-application.store');

        // Web-push device tokens (FCM). DELETE takes the token in the body —
        // FCM tokens are too long (and too sensitive) to put in the URL.
        Route::post('/device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');
        Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy'])->name('device-tokens.destroy');

        // Account lifecycle (Wave 2) — deactivate / schedule-deletion / data-export.
        Route::post('/deactivate', DeactivateAccountController::class)->middleware('throttle:step-up-code')->name('deactivate');
        Route::delete('/delete-request', DeleteAccountController::class)->middleware('throttle:step-up-code')->name('delete-request');
        Route::post('/data-export-request', [DataExportController::class, 'request'])
            ->name('data-export-request');
    });

// Emailed links opened in a browser: the signature is the credential (no
// bearer), and each link expires and works once.
Route::middleware(['signed', 'throttle:api'])
    ->get('/account/email/confirm', [ContactChangeController::class, 'confirmEmailChange'])
    ->name('api.v1.account.email.confirm');

Route::middleware(['signed', 'throttle:api'])
    ->get('/account/data-export/{id}', [DataExportController::class, 'download'])
    ->name('api.v1.account.data-export.download');

// Alias of GET /account/profile for clients that expect the common /me path.
Route::get('/me', [ProfileController::class, 'show'])
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->name('api.v1.me');

// Uploads (Sprint 2 Wave 2 ships avatar; Sprint 4 will add the ad-image
// pipeline alongside).
Route::prefix('uploads')
    ->name('api.v1.uploads.')
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->group(function (): void {
        Route::post('/avatar', AvatarUploadController::class)->middleware(['not.demo', 'throttle:uploads'])->name('avatar');
        Route::delete('/avatar', RemoveAvatarController::class)->middleware('not.demo')->name('avatar.destroy');
    });

// ── Sprint 3 — Categories & Locations ───────────────────────────────────────
//   Public reference data — browse taxonomy + Qatar location tree. No auth.
//   All endpoints are cached at the controller level (see Reference\*).
Route::prefix('categories')
    ->name('api.v1.categories.')
    ->middleware([TrustWebAppClientAddress::class, 'throttle:api'])
    ->group(function (): void {
        Route::get('tree', [CategoryController::class, 'tree'])->name('tree');
        Route::get('main', [CategoryController::class, 'main'])->name('main');
        Route::get('{slug}/stats', [CategoryController::class, 'stats'])->name('stats');
        Route::get('{slug}/filters', [CategoryController::class, 'filters'])->name('filters');
        Route::get('{slug}/fields', [CategoryController::class, 'fields'])->name('fields');
        Route::get('{slug}', [CategoryController::class, 'show'])->name('show');
    });

Route::get('/home', HomeController::class)
    ->middleware('throttle:api')
    ->name('api.v1.home');

Route::prefix('locations')
    ->name('api.v1.locations.')
    ->middleware('throttle:api')
    ->group(function (): void {
        Route::get('qatar', [LocationController::class, 'qatar'])->name('qatar');
    });

// ── Sprint 4 + 5 Wave A — Ads ───────────────────────────────────────────────
//   Public:
//     GET    /ads               — paginated feed of active ads
//     GET    /ads/{id}          — single ad detail (public visibility rules)
//     GET    /media/{media}/original   — original image (signed, expiring)
//   Authenticated:
//     POST   /ads               — create draft (throttle:drafts)
//     PUT    /ads/{id}          — owner update
//     DELETE /ads/{id}          — owner soft-delete
//     POST   /ads/{id}/publish  — submit for review → pending (throttle:publish)
//     POST   /ads/{id}/mark-sold
//     POST   /ads/{id}/renew
//     POST   /ads/{ad}/images          — multipart image upload
//     POST   /ads/{ad}/images/reorder
//     DELETE /media/{media}            — remove a single image
//     GET    /account/ads              — caller's own ads (optional ?status=)
Route::prefix('ads')
    ->name('api.v1.ads.')
    ->middleware([TrustWebAppClientAddress::class, 'throttle:api'])
    ->group(function (): void {
        Route::get('/', [AdController::class, 'index'])->name('index');

        // Static-segment routes MUST be declared before the {id} catch-all
        // so Laravel's router doesn't match `featured` as an ad ULID.
        Route::get('/featured', FeaturedAdsController::class)->name('featured');

        Route::get('/{id}', [AdController::class, 'show'])->name('show');
        Route::get('/{id}/similar', SimilarAdsController::class)->name('similar');
    });

// Original-resolution image download. Public content (ad images need no
// auth) but `signed`: MediaResource embeds a temporary signed URL so
// originals expire instead of becoming permanent hotlinkable links. The
// sizes.* conversion URLs remain plain public URLs.
Route::get('/media/{media}/original', MediaOriginalController::class)
    ->middleware(['signed', 'throttle:api'])
    ->name('api.v1.media.original');

// Downsized chat photos kept on the private disk, behind the same expiring signature.
Route::get('/media/{media}/conversions/{conversion}', MediaConversionController::class)
    ->middleware(['signed', 'throttle:api'])
    ->name('api.v1.media.conversion');

Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
    Route::post('/ads', [AdController::class, 'store'])
        ->middleware(['throttle:drafts', 'idempotent'])
        ->name('api.v1.ads.store');

    Route::put('/ads/{id}', [AdController::class, 'update'])
        ->middleware('throttle:api')
        ->name('api.v1.ads.update');

    Route::delete('/ads/{id}', [AdController::class, 'destroy'])
        ->middleware('throttle:api')
        ->name('api.v1.ads.destroy');

    Route::post('/ads/{id}/publish', PublishAdController::class)
        ->middleware(['phone.verified', 'throttle:publish', 'idempotent'])
        ->name('api.v1.ads.publish');

    Route::post('/ads/{id}/mark-sold', MarkSoldController::class)
        ->middleware('throttle:api')
        ->name('api.v1.ads.mark-sold');

    Route::post('/ads/{id}/renew', RenewAdController::class)
        ->middleware('throttle:api')
        ->name('api.v1.ads.renew');

    Route::post('/ads/{id}/reserve', [ReserveAdController::class, 'store'])
        ->middleware('throttle:api')
        ->name('api.v1.ads.reserve');

    Route::delete('/ads/{id}/reserve', [ReserveAdController::class, 'destroy'])
        ->middleware('throttle:api')
        ->name('api.v1.ads.release');

    Route::post('/ads/{ad}/images', [AdImageController::class, 'store'])
        ->middleware(['throttle:api', 'throttle:uploads'])
        ->name('api.v1.ads.images.store');

    Route::post('/ads/{ad}/images/reorder', [AdImageController::class, 'reorder'])
        ->middleware('throttle:api')
        ->name('api.v1.ads.images.reorder');

    Route::delete('/media/{media}', [AdImageController::class, 'destroy'])
        ->middleware('throttle:api')
        ->name('api.v1.media.destroy');

    Route::get('/account/ads', [AdController::class, 'myAds'])
        ->middleware('throttle:api')
        ->name('api.v1.account.ads.index');
});

// ── Sprint 6 — Search ───────────────────────────────────────────────────────
//   Public:
//     GET  /search              — paginated keyword + filter search + facets
//     GET  /search/suggestions  — prefix-match title suggestions (cached)
//   Authenticated (account group):
//     GET    /account/saved-searches        — list (cap 10/user)
//     POST   /account/saved-searches        — create
//     PUT    /account/saved-searches/{id}   — replace name + filters
//     PATCH  /account/saved-searches/{id}   — alerts_enabled / rename
//     DELETE /account/saved-searches/{id}   — remove
Route::prefix('search')
    ->name('api.v1.search.')
    ->middleware('throttle:api')
    ->group(function (): void {
        Route::get('/', [SearchController::class, 'index'])->middleware('throttle:search')->name('index');
        Route::get('/suggestions', [SearchController::class, 'suggestions'])->name('suggestions');
    });

Route::prefix('account/saved-searches')
    ->name('api.v1.account.saved-searches.')
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->group(function (): void {
        Route::get('/', [SavedSearchController::class, 'index'])->name('index');
        Route::post('/', [SavedSearchController::class, 'store'])->name('store');
        Route::put('/{id}', [SavedSearchController::class, 'update'])->name('update');
        Route::patch('/{id}', [SavedSearchController::class, 'patch'])->name('patch');
        Route::delete('/{id}', [SavedSearchController::class, 'destroy'])->name('destroy');
    });

// ── Sprint 7 — Favorites & Recently Viewed ──────────────────────────────────
//   Authenticated:
//     POST   /ads/{id}/favorite           — toggle favourite (returns state + count)
//     PUT    /ads/{id}/favorite           — idempotent add
//     DELETE /ads/{id}/favorite           — idempotent remove
//     GET    /account/favorites           — paginated list of caller's favourites
//     GET    /account/favorites/ids       — every favourited ad id (capped)
//     GET    /account/favorite-categories — the caller's favourite categories
//     PUT    /account/favorite-categories/{category}    — idempotent add (slug)
//     DELETE /account/favorite-categories/{category}    — idempotent remove
//     GET    /account/recently-viewed     — paginated history (auth-only)
//     DELETE /account/recently-viewed     — clear caller's history
//   Public-ish:
//     POST   /ads/{id}/view               — track a view (auth user OR X-Session-Id)
Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::post('/ads/{id}/favorite', [FavoriteController::class, 'toggle'])
        ->name('api.v1.ads.favorite.toggle');

    Route::put('/ads/{id}/favorite', [FavoriteController::class, 'add'])
        ->name('api.v1.ads.favorite.add');

    Route::delete('/ads/{id}/favorite', [FavoriteController::class, 'remove'])
        ->name('api.v1.ads.favorite.remove');

    Route::get('/account/favorites', [FavoriteController::class, 'index'])
        ->name('api.v1.account.favorites.index');

    Route::get('/account/favorites/ids', [FavoriteController::class, 'ids'])
        ->name('api.v1.account.favorites.ids');

    Route::get('/account/favorite-categories', [FavoriteCategoryController::class, 'index'])
        ->name('api.v1.account.favorite-categories.index');

    Route::put('/account/favorite-categories/{category}', [FavoriteCategoryController::class, 'add'])
        ->name('api.v1.account.favorite-categories.add');

    Route::delete('/account/favorite-categories/{category}', [FavoriteCategoryController::class, 'remove'])
        ->name('api.v1.account.favorite-categories.remove');

    Route::get('/account/recently-viewed', [RecentViewController::class, 'index'])
        ->name('api.v1.account.recently-viewed.index');

    Route::delete('/account/recently-viewed', [RecentViewController::class, 'destroy'])
        ->name('api.v1.account.recently-viewed.destroy');
});

Route::post('/ads/{id}/view', [RecentViewController::class, 'track'])
    ->middleware(['throttle:api'])
    ->name('api.v1.ads.view');

// ── Sprint 8 Wave A — Messaging ─────────────────────────────────────────────
//   Authenticated:
//     POST   /conversations                       — start / resolve a thread
//     GET    /conversations                       — paginated inbox
//     DELETE /conversations                       — hide {ids} for the caller only
//     GET    /conversations/unread-count          — header badge
//     GET    /conversations/{id}                  — full thread
//     GET    /conversations/{id}/messages         — cursor transcript
//     POST   /conversations/{id}/messages         — append + broadcast (X-Idempotency-Key replays a retry)
//     POST   /conversations/{id}/read             — mark all read
Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::post('/conversations', [ConversationController::class, 'store'])
        ->middleware(['phone.verified', 'throttle:conversations'])
        ->name('api.v1.conversations.store');

    Route::get('/conversations', [ConversationController::class, 'index'])
        ->name('api.v1.conversations.index');

    Route::delete('/conversations', [ConversationController::class, 'destroy'])
        ->name('api.v1.conversations.destroy');

    Route::get('/conversations/unread-count', [ConversationController::class, 'unreadCount'])
        ->name('api.v1.conversations.unread-count');

    Route::get('/conversations/{id}', [ConversationController::class, 'show'])
        ->name('api.v1.conversations.show');

    Route::get('/conversations/{id}/messages', [MessageController::class, 'index'])
        ->name('api.v1.conversations.messages.index');

    Route::post('/conversations/{id}/messages', [MessageController::class, 'store'])
        ->middleware(['phone.verified', 'throttle:messages', 'idempotent'])
        ->name('api.v1.conversations.messages.store');

    Route::post('/conversations/{id}/read', [ConversationController::class, 'markRead'])
        ->name('api.v1.conversations.read');
});

// ── Sprint 9 — Offers ───────────────────────────────────────────────────────
//   Authenticated:
//     POST   /conversations/{id}/offers       — buyer creates an offer
//     GET    /conversations/{id}/offers       — list offers in this thread
//     POST   /offers/{id}/accept              — responder accepts (PENDING only)
//     POST   /offers/{id}/reject              — responder rejects (PENDING only)
//     POST   /offers/{id}/withdraw            — proposer withdraws (PENDING only)
//     POST   /offers/{id}/counter             — responder counters (PENDING only)
Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::post('/conversations/{id}/offers', [OfferController::class, 'store'])
        ->middleware(['phone.verified', 'throttle:offers'])
        ->name('api.v1.conversations.offers.store');

    Route::get('/conversations/{id}/offers', [OfferController::class, 'index'])
        ->name('api.v1.conversations.offers.index');

    Route::post('/offers/{id}/accept', [OfferController::class, 'accept'])
        ->middleware('idempotent')
        ->name('api.v1.offers.accept');

    Route::post('/offers/{id}/reject', [OfferController::class, 'reject'])
        ->middleware('idempotent')
        ->name('api.v1.offers.reject');

    Route::post('/offers/{id}/withdraw', [OfferController::class, 'withdraw'])
        ->middleware('idempotent')
        ->name('api.v1.offers.withdraw');

    Route::post('/offers/{id}/counter', [OfferController::class, 'counter'])
        ->middleware(['phone.verified', 'throttle:offers', 'idempotent'])
        ->name('api.v1.offers.counter');
});

// ── M1b — Orders ────────────────────────────────────────────────────────────
//   GET  /orders/{id}                   — either participant (404 for anyone else)
//   POST /orders/{id}/confirm-handover  — seller; completes the order and books the commission
//   GET  /orders/{id}/history           - the order's status timeline (with its offer or request), both participants
//   POST /orders/{id}/cancel            — either participant, before the handover
//   POST /orders/{id}/report-problem    — buyer, within the window after the handover; opens a dispute
//   POST /orders/{id}/confirm-receipt   — buyer of an escrow order; releases it before the window ends
//   POST /orders/{id}/reviews           — buyer of a completed order; rates the seller once
//   The list lives at GET /account/orders; orders are created by accepting an offer.
Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->prefix('orders')
    ->name('api.v1.orders.')
    ->group(function (): void {
        Route::get('/{id}', [OrderController::class, 'show'])->name('show');
        Route::get('/{id}/history', [OrderController::class, 'history'])->name('history');
        Route::post('/{id}/confirm-handover', [OrderController::class, 'confirmHandover'])->middleware('idempotent')->name('confirm-handover');
        Route::post('/{id}/cancel', [OrderController::class, 'cancel'])->middleware('idempotent')->name('cancel');
        Route::post('/{id}/report-problem', [OrderController::class, 'reportProblem'])->middleware('idempotent')->name('report-problem');
        Route::post('/{id}/confirm-receipt', [OrderController::class, 'confirmReceipt'])->middleware('idempotent')->name('confirm-receipt');
        Route::post('/{id}/reviews', [ReviewController::class, 'store'])->middleware('idempotent')->name('reviews.store');
        Route::get('/{id}/checkout', [OrderCheckoutController::class, 'show'])->name('checkout.show');
        Route::post('/{id}/checkout', [OrderCheckoutController::class, 'store'])->middleware('idempotent')->name('checkout.store');
    });

// ── M1b — "Buy Now" purchase requests ──────────────────────────────────────
//   POST /ads/{id}/purchase-requests         — buyer; card message in the chat about the ad
//   PUT  /purchase-requests/{id}             — buyer edits quantity / note (pending only)
//   POST /purchase-requests/{id}/cancel      — buyer (pending only)
//   POST /purchase-requests/{id}/accept      — seller; places the order and reserves the ad
//   POST /purchase-requests/{id}/reject      — seller (pending only)
Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::post('/ads/{id}/purchase-requests', [PurchaseRequestController::class, 'store'])
        ->middleware(['phone.verified', 'throttle:purchase-requests'])
        ->name('api.v1.ads.purchase-requests.store');

    Route::prefix('purchase-requests')->name('api.v1.purchase-requests.')->group(function (): void {
        Route::put('/{id}', [PurchaseRequestController::class, 'update'])->middleware('throttle:purchase-requests')->name('update');
        Route::post('/{id}/cancel', [PurchaseRequestController::class, 'cancel'])->name('cancel');
        Route::post('/{id}/accept', [PurchaseRequestController::class, 'accept'])->middleware('idempotent')->name('accept');
        Route::post('/{id}/reject', [PurchaseRequestController::class, 'reject'])->name('reject');
    });
});

// ── M1b — Paid promotion ────────────────────────────────────────────────────
//   GET  /promotions            — public catalogue: price and duration per type
//   POST /ads/{id}/promotions   — the ad's owner buys one (wallet or bank transfer)
//   GET  /account/promotions    — the caller's promotions, cursor paginated
Route::get('/promotions', [PromotionController::class, 'index'])
    ->middleware('throttle:api')
    ->name('api.v1.promotions.index');

Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::post('/ads/{id}/promotions', [PromotionController::class, 'store'])
        ->middleware(['payments.on', 'idempotent'])
        ->name('api.v1.ads.promotions.store');
    Route::get('/account/promotions', [PromotionController::class, 'mine'])
        ->name('api.v1.account.promotions.index');
});

// ── Sprint 10 — Notifications inbox ─────────────────────────────────────────
//   Authenticated, scoped to the caller. Mounted under `/account/*` so the
//   ownership invariant is obvious from the URL ("MY notifications").
Route::prefix('account/notifications')
    ->name('api.v1.account.notifications.')
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->group(function (): void {
        Route::get('/', [NotificationsController::class, 'index'])->name('index');
        Route::get('/unread-count', [NotificationsController::class, 'unreadCount'])->name('unread-count');
        Route::post('/read-all', [NotificationsController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationsController::class, 'markRead'])->name('read');
        Route::delete('/{id}', [NotificationsController::class, 'destroy'])->name('destroy');
    });

// ── Sprint 10 — Reports ─────────────────────────────────────────────────────
//   POST /reports — file an abuse report.
//   GET /account/reports[/{id}] — the reporter's own reports (status and outcome).
//   The moderation queue itself lives in the admin panel.
Route::post('/reports', [ReportsController::class, 'store'])
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api', 'throttle:reports-create'])
    ->name('api.v1.reports.store');

Route::prefix('users')
    ->name('api.v1.users.')
    ->group(function (): void {
        // Public — no auth needed
        Route::get('/{user}/public-profile', PublicProfileController::class)
            ->middleware([TrustWebAppClientAddress::class, 'throttle:api'])
            ->name('public-profile');

        Route::get('/{user}/ads', UserAdsController::class)
            ->middleware('throttle:api')
            ->name('ads');

        Route::get('/{user}/reviews', [ReviewController::class, 'index'])
            ->middleware('throttle:api')
            ->name('reviews');

        // Authenticated — block / unblock
        Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
            Route::post('/{user}/block', [BlockController::class, 'store'])->name('block.store');
            Route::delete('/{user}/block', [BlockController::class, 'destroy'])->name('block.destroy');

            Route::post('/{user}/follow', [FollowController::class, 'store'])->middleware('throttle:follows')->name('follow.store');
            Route::delete('/{user}/follow', [FollowController::class, 'destroy'])->middleware('throttle:follows')->name('follow.destroy');
        });
    });

// Companies directory — active business accounts (public, optional Bearer for is_following).
Route::get('/companies', CompanyController::class)
    ->middleware('throttle:api')
    ->name('api.v1.companies.index');

// Sitemap chunks — ids and last changes of the public ad and company pages (cached an hour).
Route::prefix('sitemap')->name('api.v1.sitemap.')->middleware('throttle:api')->group(function (): void {
    Route::get('/ads', [SitemapController::class, 'ads'])->name('ads');
    Route::get('/companies', [SitemapController::class, 'companies'])->name('companies');
});

// ── Sprint 12 — CMS Pages (public, 1h cached) ──────────────────────────────
Route::get('/settings/public', PublicSettingsController::class)->middleware('throttle:api')->name('api.v1.settings.public');

Route::prefix('pages')->name('api.v1.pages.')->middleware('throttle:api')->group(function (): void {
    Route::get('/', [PageController::class, 'index'])->name('index');
    Route::get('/{slug}', [PageController::class, 'show'])->name('show');
});

// ── Sprint 12 — Help Center (public) ───────────────────────────────────────
Route::prefix('help')->name('api.v1.help.')->middleware([TrustWebAppClientAddress::class, 'throttle:api'])->group(function (): void {
    Route::get('/categories', [HelpController::class, 'categories'])->name('categories');
    Route::get('/categories/{slug}', [HelpController::class, 'categoryShow'])->name('categories.show');
    Route::get('/articles/{slug}', [HelpController::class, 'articleShow'])->name('articles.show');
    Route::get('/search', [HelpController::class, 'search'])->name('search');
});

// ── Sprint 12 — Support Tickets ────────────────────────────────────────────
// POST /support/tickets accepts anon submissions; the auth-only endpoints
// under /account/support/* manage the caller's tickets + replies. Admin
// staff workflow lives in the admin panel (/admin/support).
Route::post('/support/tickets', [SupportController::class, 'store'])
    ->middleware(['throttle:api', 'throttle:support-tickets', 'turnstile'])
    ->name('api.v1.support.tickets.store');

Route::prefix('account/support/tickets')
    ->name('api.v1.account.support.tickets.')
    ->middleware(['auth:sanctum', 'active.user', 'throttle:api'])
    ->group(function (): void {
        Route::get('/', [SupportController::class, 'myTickets'])->name('index');
        Route::get('/{id}', [SupportController::class, 'show'])->name('show');
        Route::post('/{id}/reply', [SupportController::class, 'reply'])->name('reply');
    });
