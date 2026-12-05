<?php

declare(strict_types=1);

use App\Enums\Language;
use App\Models\User;
use App\Notifications\Account\StepUpLockedNotification;
use App\Services\Auth\LoginAttemptLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'qbazaar.auth.max_login_attempts' => 3,
        'qbazaar.auth.login_lockout_minutes' => 15,
    ]);
    Notification::fake();

    $this->user = User::factory()->create([
        'password' => Hash::make('OldStr0ng!Pass'),
        'language' => Language::ENGLISH->value,
    ]);
    Sanctum::actingAs($this->user, ['*']);

    $this->changePassword = fn (string $current): TestResponse => putJson('/api/v1/account/password', [
        'current_password' => $current,
        'password' => 'NewStr0ng!Pass#1',
        'password_confirmation' => 'NewStr0ng!Pass#1',
    ]);
});

it('tells the owner once when confirming account changes gets locked', function (): void {
    foreach (range(1, 2) as $guess) {
        ($this->changePassword)("Wrong!Guess{$guess}")->assertStatus(422);
    }

    Notification::assertNotSentTo($this->user, StepUpLockedNotification::class);

    ($this->changePassword)('Wrong!Guess3')->assertStatus(422);

    Notification::assertSentTo(
        $this->user,
        StepUpLockedNotification::class,
        function (StepUpLockedNotification $notification, array $channels): bool {
            $data = $notification->toArray($this->user);
            $mail = $notification->toMail($this->user);

            return $channels === ['mail', 'database']
                && $data['category'] === StepUpLockedNotification::CATEGORY
                && str_contains((string) $data['body'], '15 minutes')
                && str_ends_with((string) $data['cta_url'], '/account/sessions')
                && $mail->subject === $data['title'];
        },
    );

    foreach (['OldStr0ng!Pass', 'Wrong!Guess4'] as $attempt) {
        ($this->changePassword)($attempt)->assertStatus(429)->assertJsonPath('error.code', 'AUTH_006');
    }

    Notification::assertSentToTimes($this->user, StepUpLockedNotification::class, 1);
});

it('does not say which change or which proof was tried', function (): void {
    $notification = new StepUpLockedNotification(15);

    foreach ([Language::ENGLISH, Language::ARABIC] as $language) {
        $this->user->language = $language;
        $data = $notification->toArray($this->user);
        $text = mb_strtolower($data['title'] . ' ' . $data['body']);

        foreach (['password', 'code', 'bank', 'iban', 'كلمة المرور', 'الرمز', 'بنكي'] as $hint) {
            expect($text)->not->toContain($hint);
        }
    }

    expect($data['body'])->toContain('15 دقيقة');
});

it('sends a new notice for a new lockout once the last one is over', function (): void {
    foreach (range(1, 3) as $guess) {
        ($this->changePassword)("Wrong!Guess{$guess}")->assertStatus(422);
    }

    $this->travel(16)->minutes();

    foreach (range(4, 6) as $guess) {
        ($this->changePassword)("Wrong!Guess{$guess}")->assertStatus(422);
    }

    Notification::assertSentToTimes($this->user, StepUpLockedNotification::class, 2);
});

it('sends the notice whichever account change was being confirmed', function (): void {
    foreach (range(1, 3) as $guess) {
        deleteJson('/api/v1/account/delete-request', ['password' => "Wrong!Guess{$guess}"])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'USER_005');
    }

    Notification::assertSentToTimes($this->user, StepUpLockedNotification::class, 1);
});

it('sends the in-app notice alone to an account without an email', function (): void {
    $this->user->setAttribute('email', null);

    expect((new StepUpLockedNotification(15))->via($this->user))->toBe(['database']);
});

it('reports the failure that starts a lockout', function (): void {
    $limiter = LoginAttemptLimiter::forStepUp();

    expect($limiter->recordFailure('someone'))->toBeFalse()
        ->and($limiter->recordFailure('someone'))->toBeFalse()
        ->and($limiter->recordFailure('someone'))->toBeTrue()
        ->and($limiter->lockedForSeconds('someone'))->toBeGreaterThan(14 * 60);
});
