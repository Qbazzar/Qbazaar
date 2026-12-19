<?php

declare(strict_types=1);

use App\Enums\PlatformSetting;
use App\Models\User;
use App\Services\Demo\DemoAccountList;
use App\Services\Demo\DemoAccountProvisioner;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsDemoAccounts;

uses(RefreshDatabase::class, ProvisionsDemoAccounts::class);

beforeEach(function (): void {
    $this->provisionDemoAccounts();
});

it('erases the six demo accounts, empties the list and switches the setting off', function (): void {
    app(SettingsService::class)->put(PlatformSetting::DEMO_ACCOUNTS_VISIBLE, 1, null);

    expect(app(DemoAccountProvisioner::class)->remove())->toBe(6)
        ->and(User::withTrashed()->where('is_demo', true)->exists())->toBeFalse()
        ->and(app(DemoAccountList::class)->entries())->toBe([])
        ->and(app(SettingsService::class)->enabled(PlatformSetting::DEMO_ACCOUNTS_VISIBLE))->toBeFalse();
});

it('removes nothing the second time', function (): void {
    app(DemoAccountProvisioner::class)->remove();

    expect(app(DemoAccountProvisioner::class)->remove())->toBe(0);
});

it('leaves an unflagged user with a demo address alone', function (): void {
    $real = User::factory()->create(['email' => 'someone@demo.qbazaar.qa']);
    $real->forceFill(['is_demo' => false])->save();

    app(DemoAccountProvisioner::class)->remove();

    expect(User::withTrashed()->whereKey($real->id)->exists())->toBeTrue();
});
