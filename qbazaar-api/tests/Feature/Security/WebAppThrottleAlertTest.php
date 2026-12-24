<?php

declare(strict_types=1);

use App\Jobs\Health\AlertWebAppThrottledJob;
use App\Models\User;
use App\Notifications\Admin\WebAppThrottledNotification;
use App\Services\Health\WebAppThrottleAlert;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    Queue::fake();
    config([
        'qbazaar.auth.web_proxy_key' => 'web-proxy-test-key',
        'qbazaar.api.guest_requests_per_minute' => 1,
        'qbazaar.api.web_app_requests_per_minute' => 1,
    ]);
});

/**
 * @param  array<string, string>  $headers
 * @return TestResponse<Response>
 */
function recordCheck(array $headers = ['X-Web-Proxy-Key' => 'web-proxy-test-key']): TestResponse
{
    return getJson('/api/v1/categories/no-such-slug', $headers);
}

it('keeps the 429 as it was and queues one alert for the first rejection', function (): void {
    recordCheck()->assertNotFound();

    recordCheck()
        ->assertStatus(429)
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');

    Queue::assertPushed(AlertWebAppThrottledJob::class, 1);
});

it('only counts further rejections in the same window', function (): void {
    $warnings = 0;
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$warnings): void {
        $warnings += $log->message === 'api.web_app_throttled' ? 1 : 0;
    });

    recordCheck();
    recordCheck()->assertStatus(429);
    recordCheck()->assertStatus(429);
    recordCheck()->assertStatus(429);

    Queue::assertPushed(AlertWebAppThrottledJob::class, 1);
    expect((int) RateLimiter::attempts(WebAppThrottleAlert::COUNTER_KEY))->toBe(3)
        ->and($warnings)->toBe(1);
});

it('alerts again once the window has passed', function (): void {
    recordCheck();
    recordCheck()->assertStatus(429);

    travel(WebAppThrottleAlert::WINDOW_SECONDS + 1)->seconds();

    recordCheck()->assertNotFound();
    recordCheck()->assertStatus(429);

    Queue::assertPushed(AlertWebAppThrottledJob::class, 2);
});

it('stays quiet when an ordinary guest is throttled', function (): void {
    recordCheck([])->assertNotFound();
    recordCheck([])->assertStatus(429);

    Queue::assertNotPushed(AlertWebAppThrottledJob::class);
});

it('tells the super admins how many requests were rejected', function (): void {
    Notification::fake();
    seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('super_admin');
    $customer = User::factory()->create();

    recordCheck();
    recordCheck();
    recordCheck();
    $job = Queue::pushed(AlertWebAppThrottledJob::class)->sole();
    assert($job instanceof AlertWebAppThrottledJob);
    $job->handle(app(WebAppThrottleAlert::class));

    Notification::assertSentTo(
        $admin,
        WebAppThrottledNotification::class,
        fn (WebAppThrottledNotification $sent): bool => $sent->rejected === 2
            && $sent->limit === 1
            && str_contains($sent->toArray($admin)['body'], 'API_WEB_APP_REQUESTS_PER_MINUTE'),
    );
    Notification::assertNotSentTo($customer, WebAppThrottledNotification::class);
});
