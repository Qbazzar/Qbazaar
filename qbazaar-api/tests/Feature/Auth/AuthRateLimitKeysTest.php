<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withServerVariables;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();
});

function clientIpSeenBehind(string $remoteAddress, string $forwardedFor): ?string
{
    $request = Request::create('/api/v1/health', server: [
        'REMOTE_ADDR' => $remoteAddress,
        'HTTP_X_FORWARDED_FOR' => $forwardedFor,
    ]);

    return app(TrustProxies::class)->handle($request, fn (Request $trusted) => $trusted->ip());
}

describe('sign-in attempts', function (): void {
    it('limits attempts per account, not per shared address', function (): void {
        config(['qbazaar.auth.rate_limits.attempts_per_minute' => 1]);

        postJson('/api/v1/auth/login', ['identifier' => 'first@example.qa', 'password' => 'wrong'])->assertStatus(401);
        postJson('/api/v1/auth/login', ['identifier' => 'second@example.qa', 'password' => 'wrong'])->assertStatus(401);

        postJson('/api/v1/auth/login', ['identifier' => 'FIRST@example.qa', 'password' => 'wrong'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');
    });

    it('keeps recovery and sign-up requests from using up sign-in tries', function (): void {
        User::factory()->create(['email' => 'member@example.qa', 'password' => Hash::make('Str0ng!Pass')]);
        $account = ['email' => 'member@example.qa'];

        for ($i = 0; $i < 5; $i++) {
            postJson('/api/v1/auth/forgot-password', $account);
            postJson('/api/v1/auth/reset-password', [...$account, 'token' => 'bad', 'password' => 'New!Pass5678', 'password_confirmation' => 'New!Pass5678']);
            postJson('/api/v1/auth/register', [...$account, 'password' => 'x']);
        }

        postJson('/api/v1/auth/login', ['identifier' => 'member@example.qa', 'password' => 'Str0ng!Pass'])->assertOk();
    });

    it('still stops the sixth sign-in of one account within a minute', function (): void {
        foreach (range(1, 5) as $ignored) {
            postJson('/api/v1/auth/login', ['identifier' => 'six@example.qa', 'password' => 'wrong'])->assertStatus(401);
        }

        postJson('/api/v1/auth/login', ['identifier' => 'six@example.qa', 'password' => 'wrong'])->assertStatus(429);
    });

    it('counts different endpoints against the one address ceiling', function (): void {
        config(['qbazaar.auth.rate_limits.attempts_per_minute_per_ip' => 2]);

        postJson('/api/v1/auth/login', ['identifier' => 'a@example.qa', 'password' => 'wrong'])->assertStatus(401);
        postJson('/api/v1/auth/forgot-password', ['email' => 'b@example.qa']);

        postJson('/api/v1/auth/reset-password', ['email' => 'c@example.qa', 'token' => 'bad', 'password' => 'New!Pass5678', 'password_confirmation' => 'New!Pass5678'])
            ->assertStatus(429);
    });

    it('still caps one address trying many accounts', function (): void {
        config(['qbazaar.auth.rate_limits.attempts_per_minute_per_ip' => 2]);

        postJson('/api/v1/auth/login', ['identifier' => 'a@example.qa', 'password' => 'wrong'])->assertStatus(401);
        postJson('/api/v1/auth/login', ['identifier' => 'b@example.qa', 'password' => 'wrong'])->assertStatus(401);
        postJson('/api/v1/auth/login', ['identifier' => 'c@example.qa', 'password' => 'wrong'])->assertStatus(429);
    });
});

describe('refresh', function (): void {
    it('lets many devices behind one address refresh', function (): void {
        config(['qbazaar.auth.rate_limits.refresh_per_minute_per_token' => 1]);
        $service = app(RefreshTokenService::class);

        foreach (User::factory()->count(6)->create() as $user) {
            postJson('/api/v1/auth/refresh', ['refresh_token' => $service->issue($user)->refreshToken])->assertOk();
        }
    });

    it('limits retries of one token', function (): void {
        config(['qbazaar.auth.rate_limits.refresh_per_minute_per_token' => 1]);
        $raw = app(RefreshTokenService::class)->issue(User::factory()->create())->refreshToken;

        postJson('/api/v1/auth/refresh', ['refresh_token' => $raw])->assertOk();
        postJson('/api/v1/auth/refresh', ['refresh_token' => $raw])->assertStatus(429);
    });

    it('caps one address cycling through tokens', function (): void {
        config(['qbazaar.auth.rate_limits.refresh_per_minute_per_ip' => 2]);

        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01aaaaaaaaaaaaaaaaaaaaaaaa1'])->assertStatus(401);
        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01bbbbbbbbbbbbbbbbbbbbbbbb1'])->assertStatus(401);
        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01cccccccccccccccccccccccc1'])->assertStatus(429);
    });
});

describe('proxies', function (): void {
    it('reads the client address that Cloudflare forwards', function (): void {
        expect(clientIpSeenBehind('173.245.48.10', '203.0.113.7'))->toBe('203.0.113.7');
    });

    it('ignores a forwarded address from a client that is not a trusted proxy', function (): void {
        expect(clientIpSeenBehind('198.51.100.20', '203.0.113.7'))->toBe('198.51.100.20');
    });

    it('ignores an address a client prepends before Cloudflare appends its own', function (): void {
        expect(clientIpSeenBehind('173.245.48.10', '10.0.0.1, 203.0.113.7'))->toBe('203.0.113.7');
    });

    it('applies limits per real client behind Cloudflare', function (): void {
        config(['qbazaar.auth.rate_limits.attempts_per_minute_per_ip' => 1]);
        withServerVariables(['REMOTE_ADDR' => '173.245.48.10']);

        postJson('/api/v1/auth/login', ['identifier' => 'a@example.qa', 'password' => 'wrong'], ['X-Forwarded-For' => '203.0.113.7'])->assertStatus(401);
        postJson('/api/v1/auth/login', ['identifier' => 'b@example.qa', 'password' => 'wrong'], ['X-Forwarded-For' => '203.0.113.8'])->assertStatus(401);
    });
});

describe('refreshes made by the web app server', function (): void {
    beforeEach(function (): void {
        config(['qbazaar.auth.web_proxy_key' => 'web-proxy-test-key']);
        withServerVariables(['REMOTE_ADDR' => '198.51.100.5']);
    });

    it('counts each visitor the web server forwards on its own', function (): void {
        config(['qbazaar.auth.rate_limits.refresh_per_minute_per_ip' => 1]);
        $from = fn (string $ip): array => ['X-Web-Proxy-Key' => 'web-proxy-test-key', 'X-Web-Client-IP' => $ip];

        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01aaaaaaaaaaaaaaaaaaaaaaaa1'], $from('203.0.113.7'))->assertStatus(401);
        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01bbbbbbbbbbbbbbbbbbbbbbbb1'], $from('203.0.113.8'))->assertStatus(401);
        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01cccccccccccccccccccccccc1'], $from('203.0.113.7'))->assertStatus(429);
    });

    it('ignores a forwarded address without the shared key', function (string $configured, string $presented): void {
        config([
            'qbazaar.auth.rate_limits.refresh_per_minute_per_ip' => 1,
            'qbazaar.auth.web_proxy_key' => $configured,
        ]);
        $from = fn (string $ip): array => ['X-Web-Proxy-Key' => $presented, 'X-Web-Client-IP' => $ip];

        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01aaaaaaaaaaaaaaaaaaaaaaaa1'], $from('203.0.113.7'))->assertStatus(401);
        postJson('/api/v1/auth/refresh', ['refresh_token' => 'rt_01bbbbbbbbbbbbbbbbbbbbbbbb1'], $from('203.0.113.8'))->assertStatus(429);
    })->with([
        'wrong key' => ['web-proxy-test-key', 'guessed-key'],
        'no key configured' => ['', ''],
    ]);

    it('records the visitor address and browser on the rotated session', function (): void {
        $raw = app(RefreshTokenService::class)->issue(User::factory()->create())->refreshToken;

        postJson('/api/v1/auth/refresh', ['refresh_token' => $raw], [
            'X-Web-Proxy-Key' => 'web-proxy-test-key',
            'X-Web-Client-IP' => '203.0.113.9',
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36',
        ])->assertOk();

        $session = PersonalAccessToken::query()->where('ip_address', '203.0.113.9')->sole();

        expect($session->device_label)->toBe('web / Chrome');
    });
});

describe('record checks made by the web server', function (): void {
    beforeEach(function (): void {
        config([
            'qbazaar.auth.web_proxy_key' => 'web-proxy-test-key',
            'qbazaar.api.guest_requests_per_minute' => 1,
            'qbazaar.api.web_app_requests_per_minute' => 2,
        ]);
    });

    it('count in their own bucket, apart from the web server\'s other reads', function (): void {
        $check = ['X-Web-Proxy-Key' => 'web-proxy-test-key'];

        getJson('/api/v1/categories/no-such-slug', $check)->assertNotFound();
        getJson('/api/v1/categories/no-such-slug', $check)->assertNotFound();
        getJson('/api/v1/categories/no-such-slug', $check)->assertStatus(429);

        getJson('/api/v1/categories/tree')->assertOk();
    });

    it('are keyed on the forwarded visitor address when one comes with the key', function (): void {
        $from = fn (string $ip): array => ['X-Web-Proxy-Key' => 'web-proxy-test-key', 'X-Web-Client-IP' => $ip];

        getJson('/api/v1/categories/no-such-slug', $from('203.0.113.7'))->assertNotFound();
        getJson('/api/v1/categories/no-such-slug', $from('203.0.113.7'))->assertStatus(429);
        getJson('/api/v1/categories/no-such-slug', $from('203.0.113.8'))->assertNotFound();
        getJson('/api/v1/categories/no-such-slug', ['X-Web-Proxy-Key' => 'web-proxy-test-key'])->assertNotFound();
    });

    it('stay in the shared guest bucket without the right key', function (string $presented): void {
        $headers = $presented === '' ? [] : ['X-Web-Proxy-Key' => $presented];

        getJson('/api/v1/categories/no-such-slug', $headers)->assertNotFound();
        getJson('/api/v1/categories/no-such-slug', $headers)->assertStatus(429);
    })->with([
        'wrong key' => ['guessed-key'],
        'no key' => [''],
    ]);
});
