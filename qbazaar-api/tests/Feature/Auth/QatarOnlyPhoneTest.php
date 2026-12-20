<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

use Tests\Concerns\RequestsReauthCodes;

uses(RefreshDatabase::class, RequestsReauthCodes::class);

beforeEach(function (): void {
    Notification::fake();
});

dataset('non-Qatar numbers', ['+9745512345', '+974551234567', '+96279123456', '+96891234567', '+4915112345678', '+970599123456']);

it('refuses a non-Qatar number when sending a sign-up code', function (string $phone): void {
    postJson('/api/v1/auth/send-otp', ['phone' => $phone])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['phone'], 'error.details');
})->with('non-Qatar numbers');

it('accepts a Qatar number when sending a sign-up code', function (): void {
    postJson('/api/v1/auth/send-otp', ['phone' => '+97455123456'])->assertStatus(202);
});

it('refuses a non-Qatar number on a phone change', function (string $phone): void {
    $user = User::factory()->create(['phone' => '+97455000001', 'phone_verified' => true]);
    Sanctum::actingAs($user, ['*']);

    postJson('/api/v1/account/phone', ['phone' => $phone, 'reauth_code' => $this->requestReauthCode($user)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['phone'], 'error.details');

    expect($user->fresh()->phone)->toBe('+97455000001');
})->with('non-Qatar numbers');
