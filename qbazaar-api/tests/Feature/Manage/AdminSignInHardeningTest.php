<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Account\StaffEmailChangedNotification;
use App\Support\DummyPasswordCheck;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function signInEntries(): Collection
{
    return Activity::query()->where('log_name', 'admin')->where('event', 'like', 'admin.log%')->orderBy('id')->get();
}

function signInFrom(object $test, string $ip, string $email, string $password): mixed
{
    return $test->withServerVariables(['REMOTE_ADDR' => $ip])->post('/admin/login', ['email' => $email, 'password' => $password]);
}

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    Cache::flush();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->staff = User::factory()->create([
        'email' => 'staff@qbazaar.qa',
        'password' => Hash::make('correct-horse'),
        'status' => UserStatus::ACTIVE,
    ])->assignRole('moderator');
});

describe('sign-in limits', function (): void {
    it('does not let guesses from one address lock the member out elsewhere', function (): void {
        config(['qbazaar.admin.login_max_attempts' => 3]);

        foreach (range(1, 3) as $ignored) {
            signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'wrong');
        }

        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'correct-horse')->assertSessionHasErrors('email');
        signInFrom($this, '10.0.0.2', 'staff@qbazaar.qa', 'correct-horse')->assertRedirect(route('admin.dashboard'));
    });

    it('slows guessing at one email spread over many addresses', function (): void {
        config(['qbazaar.admin.login_max_attempts_per_account' => 3]);

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            signInFrom($this, $ip, 'staff@qbazaar.qa', 'wrong');
        }

        signInFrom($this, '10.0.0.4', 'staff@qbazaar.qa', 'correct-horse')->assertSessionHasErrors('email');
        $this->assertGuest();
    });

    it('slows one address trying many emails', function (): void {
        config(['qbazaar.admin.login_max_attempts_per_ip' => 3]);

        foreach (['a', 'b', 'c'] as $name) {
            signInFrom($this, '10.0.0.1', $name . '@qbazaar.qa', 'wrong');
        }

        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'correct-horse')->assertSessionHasErrors('email');
        signInFrom($this, '10.0.0.2', 'staff@qbazaar.qa', 'correct-horse')->assertRedirect(route('admin.dashboard'));
    });

    it('still checks a password when the email is unknown', function (): void {
        $this->mock(DummyPasswordCheck::class)->shouldReceive('run')->once();

        signInFrom($this, '10.0.0.1', 'nobody@qbazaar.qa', 'whatever')->assertSessionHasErrors('email');
    });
});

describe('sign-in audit trail', function (): void {
    it('records a successful sign-in and the sign-out', function (): void {
        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'correct-horse');
        $this->post(route('admin.logout'));

        $entries = signInEntries();

        expect($entries->pluck('event')->all())->toBe(['admin.login.succeeded', 'admin.logout'])
            ->and($entries->first()->causer_id)->toBe($this->staff->id)
            ->and($entries->first()->properties['ip'])->toBe('10.0.0.1');
    });

    it('records failures with a masked address and no password', function (): void {
        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'wrong-guess');

        $entry = signInEntries()->sole();

        expect($entry->event)->toBe('admin.login.failed')
            ->and($entry->properties['email'])->toBe('st***@qbazaar.qa')
            ->and(json_encode($entry->properties))->not->toContain('wrong-guess');
    });

    it('records the lockout once, not for every refused try', function (): void {
        config(['qbazaar.admin.login_max_attempts' => 2]);

        foreach (range(1, 5) as $ignored) {
            signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'wrong');
        }

        expect(signInEntries()->pluck('event')->all())->toBe(['admin.login.failed', 'admin.login.failed', 'admin.login.locked_out']);
    });
});

describe('wider lockouts', function (): void {
    it('logs the per-email ceiling once', function (): void {
        config(['qbazaar.admin.login_max_attempts_per_account' => 3]);

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4', '10.0.0.5'] as $ip) {
            signInFrom($this, $ip, 'staff@qbazaar.qa', 'wrong');
        }

        $locked = signInEntries()->where('event', 'admin.login.locked_out');

        expect($locked)->toHaveCount(1)
            ->and($locked->sole()->properties['limit'])->toBe('account')
            ->and(signInEntries()->where('event', 'admin.login.failed'))->toHaveCount(3);
    });

    it('logs the per-address ceiling once and stops writing failures past it', function (): void {
        config(['qbazaar.admin.login_max_attempts_per_ip' => 3]);

        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            signInFrom($this, '10.0.0.1', $name . '@qbazaar.qa', 'wrong');
        }

        $locked = signInEntries()->where('event', 'admin.login.locked_out');

        expect($locked)->toHaveCount(1)
            ->and($locked->sole()->properties['limit'])->toBe('ip')
            ->and(signInEntries()->where('event', 'admin.login.failed'))->toHaveCount(3);
    });

    it('still checks a password for a staff account that has none', function (): void {
        $this->staff->forceFill(['password' => null])->save();
        $this->mock(DummyPasswordCheck::class)->shouldReceive('run')->once();

        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'whatever')->assertSessionHasErrors('email');
    });
});

describe('own profile', function (): void {
    beforeEach(function (): void {
        $this->actingAs($this->staff, 'web');
    });

    it('asks for the current password to change the email', function (): void {
        $this->put(route('admin.profile.update'), ['full_name' => 'Staff', 'email' => 'new@qbazaar.qa'])
            ->assertSessionHasErrors('current_password');

        expect($this->staff->fresh()->email)->toBe('staff@qbazaar.qa');
    });

    it('refuses a wrong current password for the email and the password', function (): void {
        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'new@qbazaar.qa',
            'current_password' => 'not-it',
            'password' => 'a-new-strong-pass',
            'password_confirmation' => 'a-new-strong-pass',
        ])->assertSessionHasErrors('current_password');

        $staff = $this->staff->fresh();

        expect($staff->email)->toBe('staff@qbazaar.qa')
            ->and(Hash::check('correct-horse', $staff->password))->toBeTrue();
    });

    it('changes the email with the current password', function (): void {
        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'new@qbazaar.qa',
            'current_password' => 'correct-horse',
        ])->assertSessionHasNoErrors();

        expect($this->staff->fresh()->email)->toBe('new@qbazaar.qa');
    });

    it('tells the old address when the email changes', function (): void {
        Notification::fake();

        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'new@qbazaar.qa',
            'current_password' => 'correct-horse',
        ])->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(
            StaffEmailChangedNotification::class,
            function (StaffEmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
                $mail = $notification->toMail($notifiable);
                $text = implode(' ', $mail->introLines);

                return $notifiable->routes['mail'] === 'staff@qbazaar.qa'
                    && ! str_contains($text, 'new@')
                    && str_contains($text, $notification->changedAt->setTimezone('Asia/Qatar')->format('Y-m-d H:i'));
            },
        );
    });

    it('keeps the saved change when the notice cannot be queued', function (): void {
        $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andThrow(new RuntimeException('queue down'));

        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'new@qbazaar.qa',
            'current_password' => 'correct-horse',
        ])->assertSessionHasNoErrors()->assertRedirect();

        expect($this->staff->fresh()->email)->toBe('new@qbazaar.qa');
    });

    it('does not announce a change of letter case only', function (): void {
        Notification::fake();

        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'Staff@qbazaar.qa',
            'current_password' => 'correct-horse',
        ]);

        Notification::assertNothingSent();
    });

    it('queues the old-address notice', function (): void {
        expect(new StaffEmailChangedNotification(CarbonImmutable::now()))->toBeInstanceOf(ShouldQueue::class);
    });

    it('stays quiet when the email is unchanged', function (): void {
        Notification::fake();

        $this->put(route('admin.profile.update'), ['full_name' => 'Renamed', 'email' => 'staff@qbazaar.qa'])
            ->assertSessionHasNoErrors();
        $this->put(route('admin.profile.update'), [
            'full_name' => 'Renamed',
            'email' => 'staff@qbazaar.qa',
            'current_password' => 'correct-horse',
            'password' => 'a-new-strong-pass',
            'password_confirmation' => 'a-new-strong-pass',
        ])->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    });

    it('lets the name change without the password', function (): void {
        $this->put(route('admin.profile.update'), ['full_name' => 'Renamed', 'email' => 'staff@qbazaar.qa'])
            ->assertSessionHasNoErrors();

        expect($this->staff->fresh()->full_name)->toBe('Renamed');
    });

    it('stops guessing the current password after a few misses', function (): void {
        $change = fn (string $current) => $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'new@qbazaar.qa',
            'current_password' => $current,
        ]);

        foreach (range(1, (int) config('qbazaar.auth.max_login_attempts')) as $ignored) {
            $change('not-it');
        }

        $change('correct-horse')->assertSessionHasErrors('current_password');
        expect($this->staff->fresh()->email)->toBe('staff@qbazaar.qa');
    });

    it('rotates the remember token when the password changes', function (): void {
        $before = $this->staff->fresh()->remember_token;

        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'staff@qbazaar.qa',
            'current_password' => 'correct-horse',
            'password' => 'a-new-strong-pass',
            'password_confirmation' => 'a-new-strong-pass',
        ])->assertSessionHasNoErrors();

        expect($this->staff->fresh()->remember_token)->not->toBe($before)->not->toBeNull();
    });
});

describe('other sessions', function (): void {
    it('ends a session that was open before the password changed', function (): void {
        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'correct-horse');
        $this->get(route('admin.dashboard'))->assertOk();

        $this->staff->forceFill(['password' => 'brand-new-password-1'])->save();
        // A real second request starts with no user loaded; the test app keeps one.
        $this->app['auth']->forgetGuards();

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    });

    it('keeps the session that made the change', function (): void {
        signInFrom($this, '10.0.0.1', 'staff@qbazaar.qa', 'correct-horse');
        $this->get(route('admin.dashboard'))->assertOk();

        $this->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'staff@qbazaar.qa',
            'current_password' => 'correct-horse',
            'password' => 'a-new-strong-pass',
            'password_confirmation' => 'a-new-strong-pass',
        ])->assertSessionHasNoErrors();

        $this->get(route('admin.dashboard'))->assertOk();
    });

    it('keeps the remember-me cookie of the session that made the change working', function (): void {
        $name = Auth::guard('web')->getRecallerName();
        $login = $this->post('/admin/login', ['email' => 'staff@qbazaar.qa', 'password' => 'correct-horse', 'remember' => '1']);
        $old = $login->getCookie($name);
        expect($old)->not->toBeNull();

        // Only the cookie, as a browser that lost its session would send it.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $change = $this->withCookie($name, (string) $old->getValue())->put(route('admin.profile.update'), [
            'full_name' => 'Staff',
            'email' => 'staff@qbazaar.qa',
            'current_password' => 'correct-horse',
            'password' => 'a-new-strong-pass',
            'password_confirmation' => 'a-new-strong-pass',
        ]);
        $change->assertSessionHasNoErrors();
        expect(Hash::check('a-new-strong-pass', $this->staff->fresh()->password))->toBeTrue();

        $fresh = $change->getCookie($name);
        expect($fresh)->not->toBeNull()
            ->and($fresh->getValue())->not->toBe($old->getValue());

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withCookie($name, (string) $fresh->getValue())->get(route('admin.dashboard'))->assertOk();
    });
});
