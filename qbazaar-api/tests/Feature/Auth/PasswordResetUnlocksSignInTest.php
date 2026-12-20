<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Auth\LoginAttemptLimiter;
use App\Services\Auth\MemberSignInThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function lockOut(string $identifier): void
{
    $throttle = app(MemberSignInThrottle::class);

    foreach (range(1, (int) config('qbazaar.auth.max_login_attempts')) as $ignored) {
        $throttle->recordFailure($identifier, '127.0.0.1');
    }
}

function resetPasswordFor(User $user, ?string $token = null): void
{
    postJson('/api/v1/auth/reset-password', [
        'email' => $user->email,
        'token' => $token ?? Password::broker()->createToken($user),
        'password' => 'New!Pass5678',
        'password_confirmation' => 'New!Pass5678',
    ]);
}

beforeEach(function (): void {
    Cache::flush();

    $this->user = User::factory()->create([
        'email' => 'locked@example.qa',
        'phone' => '+97455111222',
        'password' => Hash::make('Old!Pass1234'),
    ]);
});

it('lets a member locked out by email sign in right after resetting', function (): void {
    lockOut('locked@example.qa');

    postJson('/api/v1/auth/login', ['identifier' => 'locked@example.qa', 'password' => 'New!Pass5678'])->assertStatus(429);

    resetPasswordFor($this->user);

    postJson('/api/v1/auth/login', ['identifier' => 'locked@example.qa', 'password' => 'New!Pass5678'])->assertOk();
});

it('lifts a lock built up under the phone number too', function (): void {
    lockOut('+97455111222');

    resetPasswordFor($this->user);

    postJson('/api/v1/auth/login', ['identifier' => '+97455111222', 'password' => 'New!Pass5678'])->assertOk();
});

it('keeps the lock when the reset fails', function (): void {
    lockOut('locked@example.qa');

    resetPasswordFor($this->user, 'not-a-real-token');

    postJson('/api/v1/auth/login', ['identifier' => 'locked@example.qa', 'password' => 'Old!Pass1234'])->assertStatus(429);
});

it('leaves other accounts locked', function (): void {
    lockOut('other@example.qa');

    resetPasswordFor($this->user);

    postJson('/api/v1/auth/login', ['identifier' => 'other@example.qa', 'password' => 'whatever'])->assertStatus(429);
});

it('lifts a locked step-up password check as well', function (): void {
    $stepUp = LoginAttemptLimiter::forStepUp();

    foreach (range(1, (int) config('qbazaar.auth.max_login_attempts')) as $ignored) {
        $stepUp->recordFailure($this->user->id);
    }

    resetPasswordFor($this->user);

    $stepUp->ensureNotLockedOut($this->user->id);
    expect($stepUp->lockedForSeconds($this->user->id))->toBe(0);
});

it('retires remember-me cookies minted before the reset', function (): void {
    $before = $this->user->fresh()->remember_token;

    resetPasswordFor($this->user);

    expect($this->user->fresh()->remember_token)->not->toBe($before)->not->toBeNull();
});
