<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Demo\DemoAccountList;
use App\Services\Payments\PaymentsSwitch;
use App\Services\Settings\IntegrationSettings;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Read-only public values (contact details, social links, GA4 id, Turnstile
 * site key) for the web footer and contact page. Credentials never appear
 * here: the payload is built from fields flagged public only. The feature
 * flags come from the settings map, which is cache-busted on every save; the
 * short max-age lets a change reach the CDN within a minute. If the cache or
 * database cannot be read the endpoint still answers, with payments off.
 * `demo_accounts` (shared test logins) is present only while its admin switch
 * is on and the list is not empty.
 */
class PublicSettingsController extends Controller
{
    public function __invoke(IntegrationSettings $settings, PaymentsSwitch $payments, DemoAccountList $demoAccounts): JsonResponse
    {
        try {
            $public = $settings->publicPayload();
        } catch (Throwable $e) {
            report($e);

            return response()
                ->json(['features' => ['payments' => false]])
                ->header('Cache-Control', 'no-store');
        }

        $demo = $demoAccounts->visibleEntries();

        return response()
            ->json([
                ...$public,
                'features' => ['payments' => $payments->enabled()],
                ...($demo === [] ? [] : ['demo_accounts' => $demo]),
            ])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
