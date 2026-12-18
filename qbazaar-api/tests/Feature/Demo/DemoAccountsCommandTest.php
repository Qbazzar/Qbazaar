<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\DemoAccount;
use App\Enums\PlatformSetting;
use App\Enums\UserStatus;
use App\Models\IntegrationSettingRow;
use App\Models\User;
use App\Services\Demo\DemoAccountList;
use App\Services\Settings\SettingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsDemoAccounts;

uses(RefreshDatabase::class, ProvisionsDemoAccounts::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('creates the six demo accounts, active, verified and flagged', function (): void {
    $this->runDemoAccountsCommand();

    $users = User::query()->where('is_demo', true)->get()->keyBy('email');

    expect($users)->toHaveCount(6);

    foreach (DemoAccount::cases() as $account) {
        $user = $users[$account->email()];

        expect($user->status)->toBe(UserStatus::ACTIVE)
            ->and($user->email_verified)->toBeTrue()
            ->and($user->phone_verified)->toBeTrue()
            ->and($user->must_change_password)->toBeFalse()
            ->and($user->phone)->toStartWith('+9740')
            ->and($user->account_type)->toBe($account->accountType())
            ->and($user->email)->toEndWith('@demo.qbazaar.qa');
    }
});

it('gives the staff accounts their roles and nobody else any', function (): void {
    $this->runDemoAccountsCommand();

    expect(User::query()->where('email', DemoAccount::MODERATOR->email())->first()->hasRole('moderator'))->toBeTrue()
        ->and(User::query()->where('email', DemoAccount::SUPPORT->email())->first()->hasRole('support'))->toBeTrue()
        ->and(User::query()->where('email', DemoAccount::BUYER_1->email())->first()->isStaff())->toBeFalse()
        ->and(User::query()->where('is_demo', true)->get()->filter->hasRole('super_admin'))->toBeEmpty();
});

it('dresses the business seller with company details', function (): void {
    $this->runDemoAccountsCommand();

    $business = User::query()->where('email', DemoAccount::SELLER_BUSINESS->email())->firstOrFail();

    expect($business->account_type)->toBe(AccountType::BUSINESS)
        ->and($business->isVerifiedBusiness())->toBeTrue()
        ->and($business->businessProfile->legal_name)->not->toBeEmpty()
        ->and($business->businessProfile->commercial_registration_number)->not->toBeEmpty()
        ->and($business->businessProfile->contact_email)->toBe($business->email);
});

it('stores a working password hash on each user and the list for the box', function (): void {
    $this->runDemoAccountsCommand();

    $entries = app(DemoAccountList::class)->entries();

    expect($entries)->toHaveCount(6);

    foreach ($entries as $entry) {
        $user = User::query()->where('email', $entry['identifier'])->firstOrFail();

        expect($user->passwordMatches($entry['password']))->toBeTrue()
            ->and($user->password)->not->toBe($entry['password'])
            ->and(strlen($entry['password']))->toBeGreaterThanOrEqual(16);
    }

    $staff = collect($entries)->where('role', 'moderator')->first();
    expect($staff['sign_in'])->toBe('admin')
        ->and($staff['admin_url'])->toBeNull()
        ->and(collect($entries)->where('role', 'buyer_1')->first()['sign_in'])->toBe('site');
});

it('keeps the list encrypted at rest', function (): void {
    $this->runDemoAccountsCommand();

    $stored = (string) DB::table('integration_settings')->where('key', 'demo_accounts')->value('value');

    expect($stored)->not->toBe('')
        ->and(IntegrationSettingRow::query()->whereKey('demo_accounts')->value('is_secret'))->toBeTrue();

    foreach ($this->demoPasswords() as $password) {
        expect($stored)->not->toContain($password);
    }
});

it('is idempotent and keeps each password until a rotation is asked for', function (): void {
    $this->runDemoAccountsCommand();
    $before = $this->demoPasswords();
    $ids = User::query()->where('is_demo', true)->pluck('id')->sort()->values()->all();

    $this->runDemoAccountsCommand();

    expect($this->demoPasswords())->toBe($before)
        ->and(User::query()->where('is_demo', true)->count())->toBe(6)
        ->and(User::query()->where('is_demo', true)->pluck('id')->sort()->values()->all())->toBe($ids);
});

it('puts a drifted account back and keeps its password', function (): void {
    $this->runDemoAccountsCommand();
    $before = $this->demoPasswords();
    $buyer = User::query()->where('email', DemoAccount::BUYER_1->email())->firstOrFail();
    $buyer->forceFill(['status' => UserStatus::SUSPENDED, 'email_verified' => false])->save();

    $this->runDemoAccountsCommand();

    expect($buyer->fresh()->status)->toBe(UserStatus::ACTIVE)
        ->and($buyer->fresh()->email_verified)->toBeTrue()
        ->and($this->demoPasswords())->toBe($before);
});

it('sets a new password for every account with --rotate', function (): void {
    $this->runDemoAccountsCommand();
    $before = $this->demoPasswords();

    $this->runDemoAccountsCommand('--rotate');
    $after = $this->demoPasswords();

    foreach ($before as $role => $password) {
        expect($after[$role])->not->toBe($password);
    }

    $buyer = User::query()->where('email', DemoAccount::BUYER_1->email())->firstOrFail();
    expect($buyer->passwordMatches($after['buyer_1']))->toBeTrue()
        ->and($buyer->passwordMatches($before['buyer_1']))->toBeFalse();
});

it('never prints a password', function (): void {
    $created = $this->runDemoAccountsCommand();
    $first = $this->demoPasswords();
    $rotated = $this->runDemoAccountsCommand('--rotate');

    foreach ([...$first, ...$this->demoPasswords()] as $password) {
        expect($created)->not->toContain($password)
            ->and($rotated)->not->toContain($password);
    }

    expect($created)->toContain(DemoAccount::BUYER_1->email());
});

it('removes the accounts and empties the list with --remove', function (): void {
    $this->runDemoAccountsCommand();
    app(SettingsService::class)->put(PlatformSetting::DEMO_ACCOUNTS_VISIBLE, 1, null);
    $realUser = User::factory()->create();

    $output = $this->runDemoAccountsCommand('--remove');

    expect(User::withTrashed()->where('is_demo', true)->count())->toBe(0)
        ->and(app(DemoAccountList::class)->entries())->toBe([])
        ->and(IntegrationSettingRow::query()->whereKey('demo_accounts')->exists())->toBeFalse()
        ->and(User::query()->whereKey($realUser->id)->exists())->toBeTrue()
        ->and(app(SettingsService::class)->enabled(PlatformSetting::DEMO_ACCOUNTS_VISIBLE))->toBeFalse()
        ->and($output)->toContain('Removed 6');
});

it('can be run again after a removal', function (): void {
    $this->runDemoAccountsCommand();
    $this->runDemoAccountsCommand('--remove');

    $this->runDemoAccountsCommand();

    expect(User::query()->where('is_demo', true)->count())->toBe(6)
        ->and(app(DemoAccountList::class)->entries())->toHaveCount(6);
});

it('refuses to take over a real account that uses a demo email', function (): void {
    User::factory()->create(['email' => DemoAccount::SUPPORT->email()]);

    $exit = Artisan::call('qbazaar:demo-accounts');

    expect($exit)->not->toBe(0)
        ->and(User::query()->where('is_demo', true)->count())->toBe(0)
        ->and(app(DemoAccountList::class)->entries())->toBe([]);
});

it('refuses when the staff roles are missing', function (): void {
    DB::table('roles')->whereIn('name', ['moderator', 'support'])->delete();

    expect(Artisan::call('qbazaar:demo-accounts'))->not->toBe(0)
        ->and(User::query()->where('is_demo', true)->count())->toBe(0);
});

it('refuses --remove together with --rotate', function (): void {
    $this->runDemoAccountsCommand();

    expect(Artisan::call('qbazaar:demo-accounts', ['--remove' => true, '--rotate' => true]))->not->toBe(0)
        ->and(User::query()->where('is_demo', true)->count())->toBe(6);
});
