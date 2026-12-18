<?php

declare(strict_types=1);

use App\Enums\DemoAccount;
use App\Enums\PlatformSetting;
use App\Models\User;
use App\Services\Auth\DeviceFingerprintService;
use App\Services\Demo\DemoAccountList;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\ProvisionsDemoAccounts;

// The public settings box, the sign-in rules and the admin panel limits
// that go with the shared demo accounts.
uses(RefreshDatabase::class, ProvisionsDemoAccounts::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    Cache::flush();
    $this->provisionDemoAccounts();
});

function switchDemoBox(bool $on): void
{
    test()->actingAs(User::factory()->create()->assignRole('super_admin'), 'web');
    $values = [];

    foreach (PlatformSetting::cases() as $setting) {
        $values[$setting->value] = $setting->definition()->defaultValue();
    }

    test()->put(route('admin.settings.update'), [...$values, 'demo_accounts_visible' => $on ? '1' : '0'])
        ->assertSessionHasNoErrors();
}

describe('public settings', function (): void {
    it('hides the list while the switch is off', function (): void {
        getJson('/api/v1/settings/public')->assertOk()->assertJsonMissingPath('data.demo_accounts');
    });

    it('shows all six accounts once the switch is on and follows the list', function (): void {
        switchDemoBox(true);

        $accounts = getJson('/api/v1/settings/public')->assertOk()->json('data.demo_accounts');
        $staff = collect($accounts)->firstWhere('role', 'moderator');
        expect($accounts)->toHaveCount(6)
            ->and($staff['admin_url'])->toBe(route('admin.login'))
            ->and(collect($accounts)->pluck('role')->all())->toContain('buyer_1', 'moderator');

        app(DemoAccountList::class)->clear();
        getJson('/api/v1/settings/public')->assertJsonMissingPath('data.demo_accounts');
    });

    it('records the switch in the audit log', function (): void {
        switchDemoBox(true);

        expect(Activity::query()->where('log_name', 'settings')->where('properties->key', 'demo_accounts_visible')->exists())->toBeTrue();
    });

    it('lets only a super admin flip the switch', function (): void {
        $this->actingAs($this->demoUser(DemoAccount::MODERATOR), 'web')
            ->put(route('admin.settings.update'), ['demo_accounts_visible' => '1'])
            ->assertSessionHas('error', __('admin.demo.restricted'));

        expect(app(SettingsService::class)->enabled(PlatformSetting::DEMO_ACCOUNTS_VISIBLE))->toBeFalse();
    });
});

describe('sign-in', function (): void {
    beforeEach(fn () => $this->withoutMiddleware(ThrottleRequests::class));

    function demoLogin(string $identifier, string $password, string $ip): TestResponse
    {
        return test()->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => $password]);
    }

    it('does not let a stranger lock a demo account for everyone else', function (): void {
        $email = DemoAccount::BUYER_1->email();

        foreach (range(1, 5) as $_) {
            demoLogin($email, 'wrong-' . bin2hex(random_bytes(4)), '203.0.113.9')->assertStatus(401);
        }

        demoLogin($email, 'wrong-' . bin2hex(random_bytes(4)), '203.0.113.9')->assertStatus(429);

        demoLogin($email, $this->demoPassword(DemoAccount::BUYER_1), '203.0.113.10')->assertOk();
    });

    it('still locks a real account after repeated failures', function (): void {
        $real = User::factory()->create(['email' => 'real@example.qa']);

        foreach (range(1, 6) as $i) {
            demoLogin($real->email, 'wrong-' . $i . bin2hex(random_bytes(4)), '203.0.113.20' . $i);
        }

        demoLogin($real->email, 'wrong-again', '203.0.113.99')->assertStatus(429);
    });

    it('skips the new-device sms code for a demo account only', function (): void {
        Notification::fake();
        config(['qbazaar.auth.new_device_check.enabled' => true]);
        $device = [DeviceFingerprintService::HEADER => 'unknown-device-0123456789'];
        $buyer = $this->demoUser(DemoAccount::BUYER_1);
        $buyer->forceFill(['last_login_at' => now()->subDay()])->save();

        postJson('/api/v1/auth/login', [
            'identifier' => $buyer->email,
            'password' => $this->demoPassword(DemoAccount::BUYER_1),
        ], $device)->assertOk()->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);
    });
});

describe('admin panel', function (): void {
    it('keeps a demo moderator from changing their own profile or two-factor', function (): void {
        $moderator = $this->demoUser(DemoAccount::MODERATOR);

        $this->actingAs($moderator, 'web')->put(route('admin.profile.update'), ['full_name' => 'Changed'])->assertRedirect();
        $this->actingAs($moderator, 'web')->post(route('admin.profile.two-factor.store'))->assertRedirect();

        expect($moderator->fresh()->full_name)->toBe(DemoAccount::MODERATOR->fullName());
    });

    it('does not require two-factor from demo staff even when it is enforced', function (): void {
        config(['qbazaar.admin.two_factor.enforce' => true, 'qbazaar.admin.two_factor.enforced_roles' => ['moderator', 'support']]);

        $this->actingAs($this->demoUser(DemoAccount::MODERATOR), 'web')
            ->get(route('admin.dashboard'))
            ->assertOk();
    });

    it('hides staff and demo accounts from demo staff', function (): void {
        $admin = User::factory()->create(['full_name' => 'Seeded Owner Account'])->assignRole('super_admin');
        $moderator = $this->demoUser(DemoAccount::MODERATOR);

        $this->actingAs($moderator, 'web')->get(route('admin.users.show', $admin))->assertForbidden();
        $this->actingAs($moderator, 'web')->get(route('admin.users.show', $this->demoUser(DemoAccount::SUPPORT)))->assertForbidden();
        $this->actingAs($moderator, 'web')->get(route('admin.users.index'))->assertOk()->assertDontSee('Seeded Owner Account');
    });

    it('keeps settings closed to demo staff even after the permission is granted', function (): void {
        $moderator = $this->demoUser(DemoAccount::MODERATOR);
        $moderator->givePermissionTo('settings.manage');

        $this->actingAs($moderator, 'web')->get(route('admin.settings.edit'))->assertStatus(403);
    });

    it('refuses to send a broadcast from a demo staff account', function (): void {
        $this->actingAs($this->demoUser(DemoAccount::MODERATOR), 'web')
            ->post(route('admin.broadcasts.store'), ['title' => 'x', 'body' => 'y'])
            ->assertRedirect()
            ->assertSessionHas('error', __('admin.demo.restricted'));
    });

    it('lets demo staff read the catalogue screens but not change them', function (): void {
        $moderator = $this->demoUser(DemoAccount::MODERATOR);

        $this->actingAs($moderator, 'web')->get(route('admin.categories.index'))->assertOk();
        $this->actingAs($moderator, 'web')->post(route('admin.categories.store'), ['name_en' => 'Hijack'])->assertRedirect()
            ->assertSessionHas('error', __('admin.demo.restricted'));
        $this->actingAs($moderator, 'web')->post(route('admin.locations.store'), ['name_en' => 'Hijack'])
            ->assertSessionHas('error', __('admin.demo.restricted'));
        $this->actingAs($moderator, 'web')->post(route('admin.moderation-rules.store'), [])
            ->assertSessionHas('error', __('admin.demo.restricted'));
    });

    it('does not fence a normal moderator', function (): void {
        $real = User::factory()->create()->assignRole('moderator');

        $this->actingAs($real, 'web')->post(route('admin.categories.store'), [])->assertSessionHasErrors();
    });
});
