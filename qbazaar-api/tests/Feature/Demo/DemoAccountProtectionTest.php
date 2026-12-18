<?php

declare(strict_types=1);

use App\Enums\DemoAccount;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

use Tests\Concerns\ProvisionsDemoAccounts;

// The demo accounts publish their password, so the API refuses (ACCOUNT_007)
// everything that would lock another visitor out or hand the account over.
uses(RefreshDatabase::class, ProvisionsDemoAccounts::class);

beforeEach(function (): void {
    $this->provisionDemoAccounts();
    $this->buyer = $this->demoUser(DemoAccount::BUYER_1);
    $this->password = $this->demoPassword(DemoAccount::BUYER_1);
    Sanctum::actingAs($this->buyer, ['*']);
});

it('refuses a password change', function (): void {
    $new = Str::password(16) . 'aA1!';

    putJson('/api/v1/account/password', [
        'current_password' => $this->password,
        'password' => $new,
        'password_confirmation' => $new,
    ])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    expect($this->buyer->fresh()->passwordMatches($this->password))->toBeTrue();
});

it('refuses the step-up code that every account change starts with', function (): void {
    postJson('/api/v1/account/reauth-code')->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_007');
});

it('refuses an email change', function (): void {
    postJson('/api/v1/account/email', ['email' => 'someone-else@example.qa', 'reauth_code' => '123456'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');
});

it('refuses a phone change', function (): void {
    postJson('/api/v1/account/phone', ['phone' => '+97455123456', 'reauth_code' => '123456'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    expect($this->buyer->fresh()->phone)->toBe(DemoAccount::BUYER_1->phone());
});

it('refuses account deletion', function (): void {
    deleteJson('/api/v1/account/delete-request', ['password' => $this->password])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    expect($this->buyer->fresh()->status)->toBe(UserStatus::ACTIVE);
});

it('refuses deactivation even with the right password', function (): void {
    postJson('/api/v1/account/deactivate', ['password' => $this->password])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    expect($this->buyer->fresh()->status)->toBe(UserStatus::ACTIVE);
});

it('refuses to revoke a session, so nobody signs the others out', function (): void {
    deleteJson('/api/v1/account/sessions/1')->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_007');
});

it('refuses a password reset link and a password reset', function (): void {
    Notification::fake();
    $new = Str::password(16) . 'aA1!';

    postJson('/api/v1/auth/forgot-password', ['email' => $this->buyer->email])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    postJson('/api/v1/auth/reset-password', [
        'email' => $this->buyer->email,
        'token' => Password::broker()->createToken($this->buyer),
        'password' => $new,
        'password_confirmation' => $new,
    ])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    Notification::assertNothingSent();
    expect($this->buyer->fresh()->passwordMatches($this->password))->toBeTrue();
});

it('answers in the language of the request', function (string $locale): void {
    $new = Str::password(16) . 'aA1!';

    putJson('/api/v1/account/password?lang=' . $locale, [
        'current_password' => $this->password,
        'password' => $new,
        'password_confirmation' => $new,
    ])
        ->assertJsonPath('error.message', trans('errors.account.demo.protected', [], $locale));
})->with(['ar', 'en']);

it('does not touch accounts that are not demo accounts', function (): void {
    Notification::fake();
    $real = User::factory()->create();
    Sanctum::actingAs($real, ['*']);

    postJson('/api/v1/account/reauth-code')->assertSuccessful();
});

it('refuses a name change but still lets the page save the language', function (): void {
    patchJson('/api/v1/account/profile', ['full_name' => 'Somebody Else'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');

    patchJson('/api/v1/account/profile', ['language' => 'en'])->assertOk();

    expect($this->buyer->fresh()->full_name)->toBe(DemoAccount::BUYER_1->fullName());
});

it('refuses avatar changes', function (): void {
    postJson('/api/v1/uploads/avatar')->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_007');
    deleteJson('/api/v1/uploads/avatar')->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_007');
});

it('refuses company profile edits', function (): void {
    Sanctum::actingAs($this->demoUser(DemoAccount::SELLER_BUSINESS), ['*']);

    putJson('/api/v1/account/business-profile', ['legal_name' => 'Hijacked'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_007');
    postJson('/api/v1/account/business-profile/cover')->assertForbidden();
    deleteJson('/api/v1/account/business-profile/cover')->assertForbidden();
});
