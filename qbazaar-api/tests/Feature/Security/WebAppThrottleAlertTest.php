<?php

declare(strict_types=1);

use App\Enums\UserStatus;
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

function recordCheck(int $status, bool $fromWebServer = true): void
{
    $headers = $fromWebServer ? ['X-Web-Proxy-Key' => 'web-proxy-test-key'] : [];

    getJson('/api/v1/categories/no-such-slug', $headers)->assertStatus($status);
}

function alertForNewWindow(): void
{
    recordCheck(404);
    recordCheck(429);

    $job = Queue::pushed(AlertWebAppThrottledJob::class)->last();
    assert($job instanceof AlertWebAppThrottledJob);
    $job->handle(app(WebAppThrottleAlert::class));
}

it('keeps the 429 as it was and queues one alert for the first rejection', function (): void {
    recordCheck(404);

    getJson('/api/v1/categories/no-such-slug', ['X-Web-Proxy-Key' => 'web-proxy-test-key'])
        ->assertStatus(429)
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');

    Queue::assertPushed(AlertWebAppThrottledJob::class, 1);
    Queue::assertPushed(AlertWebAppThrottledJob::class, fn (AlertWebAppThrottledJob $job): bool => $job->delay === 60);
});

it('still answers with the plain 429 when alerting fails', function (): void {
    Event::listen(MessageLogged::class, function (MessageLogged $log): void {
        if ($log->message === 'api.web_app_throttled') {
            throw new RuntimeException('boom');
        }
    });

    recordCheck(404);

    getJson('/api/v1/categories/no-such-slug', ['X-Web-Proxy-Key' => 'web-proxy-test-key'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');

    Queue::assertNotPushed(AlertWebAppThrottledJob::class);
});

it('only counts further rejections in the same window', function (): void {
    $warnings = 0;
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$warnings): void {
        $warnings += $log->message === 'api.web_app_throttled' ? 1 : 0;
    });

    recordCheck(404);
    recordCheck(429);
    recordCheck(429);
    recordCheck(429);

    Queue::assertPushed(AlertWebAppThrottledJob::class, 1);
    expect((int) RateLimiter::attempts(WebAppThrottleAlert::COUNTER_KEY))->toBe(3)
        ->and($warnings)->toBe(1);
});

it('alerts again once the window has passed', function (): void {
    recordCheck(404);
    recordCheck(429);

    travel(WebAppThrottleAlert::WINDOW_SECONDS + 1)->seconds();

    recordCheck(404);
    recordCheck(429);

    Queue::assertPushed(AlertWebAppThrottledJob::class, 2);
});

it('stays quiet when an ordinary guest is throttled', function (): void {
    recordCheck(404, false);
    recordCheck(429, false);

    Queue::assertNotPushed(AlertWebAppThrottledJob::class);
});

it('tells the super admins how many requests were rejected', function (): void {
    Notification::fake();
    seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('super_admin');
    $customer = User::factory()->create();
    $suspended = User::factory()->create(['status' => UserStatus::SUSPENDED])->assignRole('super_admin');

    recordCheck(404);
    recordCheck(429);
    recordCheck(429);
    $job = Queue::pushed(AlertWebAppThrottledJob::class)->sole();
    assert($job instanceof AlertWebAppThrottledJob);
    $job->handle(app(WebAppThrottleAlert::class));

    Notification::assertSentTo(
        $admin,
        WebAppThrottledNotification::class,
        fn (WebAppThrottledNotification $sent): bool => $sent->rejected === 2
            && $sent->limit === 1
            && $sent->via($admin) === ['database', 'mail']
            && str_contains($sent->toArray($admin)['body'], 'API_WEB_APP_REQUESTS_PER_MINUTE'),
    );
    Notification::assertNotSentTo($customer, WebAppThrottledNotification::class);
    Notification::assertNotSentTo($suspended, WebAppThrottledNotification::class);
});

it('mails at most once per cooldown while the inbox hears of every window', function (): void {
    Notification::fake();
    seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('super_admin');

    alertForNewWindow();
    travel(WebAppThrottleAlert::WINDOW_SECONDS + 1)->seconds();
    alertForNewWindow();
    travel(6)->hours();
    alertForNewWindow();

    $channels = Notification::sent($admin, WebAppThrottledNotification::class)
        ->map(fn (WebAppThrottledNotification $sent): array => $sent->via($admin))
        ->all();

    expect($channels)->toBe([['database', 'mail'], ['database'], ['database', 'mail']]);
});
