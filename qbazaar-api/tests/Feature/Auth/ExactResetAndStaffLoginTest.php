<?php

declare(strict_types=1);

use App\Actions\Auth\ResetPasswordAction;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\Auth\MemberSignInThrottle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

function exactStaffVariant(): string
{
    return "st\u{E1}ff@qbazaar.qa";
}

function exactResetAnswer(string $email, string $token): array
{
    try {
        app(ResetPasswordAction::class)->execute($email, $token, 'New!Pass5678');
    } catch (DomainException $e) {
        return [$e->errorCode, $e->details];
    }

    return [null, null];
}

dataset('exact reset variants', [
    'variant 1' => "r\u{E9}set@example.qa",
    'variant 2' => "res\u{E9}t@example.qa",
]);

describe('password reset', function (): void {
    beforeEach(function (): void {
        Cache::flush();
        $this->user = User::factory()->create([
            'email' => 'reset@example.qa',
            'password' => Hash::make('Old!Pass1234'),
        ]);
        $this->token = Password::broker()->createToken($this->user);
    });

    it('answers an alternate spelling like an unknown address and changes nothing', function (string $typed): void {
        $unknown = exactResetAnswer('nobody@example.qa', $this->token);

        expect($unknown[0])->not->toBeNull()
            ->and(exactResetAnswer($typed, $this->token))->toBe($unknown)
            ->and(Hash::check('Old!Pass1234', $this->user->fresh()->password))->toBeTrue();
    })->with('exact reset variants');

    it('resets for a mixed-case address and lifts the lock', function (): void {
        $throttle = app(MemberSignInThrottle::class);
        foreach (range(1, (int) config('qbazaar.auth.max_login_attempts')) as $ignored) {
            $throttle->recordFailure('reset@example.qa', '127.0.0.1');
        }

        expect(exactResetAnswer(' Reset@Example.qa ', $this->token))->toBe([null, null])
            ->and(Hash::check('New!Pass5678', $this->user->fresh()->password))->toBeTrue()
            ->and($throttle->lockedForSeconds('reset@example.qa', '127.0.0.1'))->toBeNull();
    });
});

describe('admin sign-in', function (): void {
    beforeEach(function (): void {
        $this->withoutVite();
        config(['scout.driver' => null, 'qbazaar.admin.login_max_attempts' => 3]);
        Cache::flush();
        $this->seed(RolesAndPermissionsSeeder::class);

        User::factory()->create([
            'email' => 'staff@qbazaar.qa',
            'password' => Hash::make('correct-horse'),
            'status' => UserStatus::ACTIVE,
        ])->assignRole('moderator');
    });

    it('answers an alternate spelling like a wrong password and signs nobody in', function (): void {
        $unknown = $this->post('/admin/login', ['email' => 'nobody@qbazaar.qa', 'password' => 'correct-horse']);
        $variant = $this->post('/admin/login', ['email' => exactStaffVariant(), 'password' => 'correct-horse']);

        $variant->assertSessionHasErrors(['email' => __('auth.failed')]);
        expect($variant->getStatusCode())->toBe($unknown->getStatusCode());
        $this->assertGuest();
    });

    it('does not add failed attempts against the real address', function (): void {
        foreach (range(1, 5) as $ignored) {
            $this->post('/admin/login', ['email' => exactStaffVariant(), 'password' => 'wrong']);
        }

        $this->post('/admin/login', ['email' => 'Staff@Qbazaar.qa', 'password' => 'correct-horse'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    });
});
