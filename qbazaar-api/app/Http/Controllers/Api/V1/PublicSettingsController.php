<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Auth\Social\SocialSignInAvailability;
use App\Services\Payments\PaymentsSwitch;
use App\Services\Settings\IntegrationSettings;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Read-only public values (contact details, social links, GA4 id, Turnstile
 * site key, which social sign-ins are usable) for the web footer and contact
 * page. Credentials never appear here: the payload is built from fields
 * flagged public only. The feature flags come from the settings map, which is
 * cache-busted on every save; the short max-age lets a change reach the CDN
 * within a minute. If the cache or database cannot be read the endpoint still
 * answers, with payments off.
 */
class PublicSettingsController extends Controller
{
    public function __invoke(IntegrationSettings $settings, PaymentsSwitch $payments, SocialSignInAvailability $social): JsonResponse
    {
        try {
            $public = $settings->publicPayload();
        } catch (Throwable $e) {
            report($e);

            return response()
                ->json(['features' => ['payments' => false], 'auth' => SocialSignInAvailability::none(), 'auth_ids' => SocialSignInAvailability::noIds()])
                ->header('Cache-Control', 'no-store');
        }

        return response()
            ->json([
                ...$public,
                'features' => ['payments' => $payments->enabled()],
                'auth' => $social->flags(),
                'auth_ids' => $social->publicIds(),
            ])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
