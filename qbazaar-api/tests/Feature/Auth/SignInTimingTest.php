<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\DummyPasswordCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
});

it('still spends a password check on an unknown account', function (): void {
    $this->mock(DummyPasswordCheck::class)->shouldReceive('run')->once()->with('whatever-pass');

    postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.qa', 'password' => 'whatever-pass'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_001');
});

it('still spends a password check on an account that has no password', function (): void {
    User::factory()->create(['email' => 'codes@example.qa', 'password' => null]);
    $this->mock(DummyPasswordCheck::class)->shouldReceive('run')->once();

    postJson('/api/v1/auth/login', ['identifier' => 'codes@example.qa', 'password' => 'whatever-pass'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_001');
});

it('skips the extra check when the account has a password', function (): void {
    User::factory()->create(['email' => 'real@example.qa', 'password' => Hash::make('Str0ng!Pass')]);
    $this->mock(DummyPasswordCheck::class)->shouldNotReceive('run');

    postJson('/api/v1/auth/login', ['identifier' => 'real@example.qa', 'password' => 'wrong-guess'])->assertStatus(401);
});

it('checks once against a fixed hash and never hashes on the dummy path', function (): void {
    Hash::spy();

    (new DummyPasswordCheck)->run('whatever-pass');

    Hash::shouldHaveReceived('check')->once();
    Hash::shouldNotHaveReceived('make');
});

it('does exactly one password check for an unknown account, with no hashing', function (): void {
    Hash::spy();

    postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.qa', 'password' => 'whatever-pass'])
        ->assertStatus(401);

    Hash::shouldHaveReceived('check')->once();
    Hash::shouldNotHaveReceived('make');
});

it('uses a hash at the production bcrypt cost', function (): void {
    $hash = (new ReflectionClassConstant(DummyPasswordCheck::class, 'HASH'))->getValue();

    expect(password_get_info($hash)['options']['cost'])->toBe(12);
});
