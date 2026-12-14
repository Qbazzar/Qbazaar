<?php

declare(strict_types=1);

use App\Actions\Auth\LoginUserAction;
use App\Actions\Auth\SendEmailSignInCodeAction;
use App\Actions\Auth\SendOtpAction;
use App\Actions\Auth\SendPasswordResetLinkAction;
use App\Actions\Auth\VerifyEmailSignInCodeAction;
use App\Enums\OtpPurpose;
use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\OtpCode;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\EmailSignInCodeNotification;
use App\Notifications\OtpNotification;
use App\Notifications\PasswordResetNotification;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\DeviceContext;
use App\Services\Auth\LoginAttemptLimiter;
use App\Services\Auth\OtpService;
use App\Services\Auth\Social\SocialIdentity;
use App\Services\Auth\Social\SocialTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

// What the database collation reads as the real address or number.
const EXACT_LOOKALIKE_EMAILS = [
    'accent' => 'lógin@example.qa',
    'zero-width character' => "lo\u{200B}gin@example.qa",
    'full-width letter' => "\u{FF4C}ogin@example.qa",
];

const EXACT_LOOKALIKE_PHONE = "+\u{FF19}\u{FF17}\u{FF14}55222333";

function exactDevice(): DeviceContext
{
    return new DeviceContext(hash: str_repeat('c', 64), label: 'ios', ip: '127.0.0.1');
}

function exactErrorCode(Closure $call): ?ErrorCode
{
    try {
        $call();
    } catch (DomainException $e) {
        return $e->errorCode;
    }

    return null;
}

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();

    $this->user = User::factory()->create([
        'email' => 'login@example.qa',
        'phone' => '+97455222333',
        'password' => Hash::make('Str0ng!Pass'),
    ]);
});

describe('password sign-in', function (): void {
    it('answers a look-alike email exactly like an unknown one', function (string $typed): void {
        $unknown = postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.qa', 'password' => 'Str0ng!Pass']);
        $lookalike = postJson('/api/v1/auth/login', ['identifier' => $typed, 'password' => 'Str0ng!Pass']);

        expect($lookalike->getStatusCode())->toBe($unknown->getStatusCode())
            ->and($lookalike->json('error.code'))->toBe('AUTH_001')
            ->and($lookalike->json('data'))->toBeNull();
        expect($this->user->tokens()->count())->toBe(0);
    })->with(EXACT_LOOKALIKE_EMAILS);

    it('answers a look-alike phone exactly like an unknown one', function (): void {
        $lookalike = postJson('/api/v1/auth/login', ['identifier' => EXACT_LOOKALIKE_PHONE, 'password' => 'Str0ng!Pass']);

        $lookalike->assertStatus(401)->assertJsonPath('error.code', 'AUTH_001');
        expect($this->user->tokens()->count())->toBe(0);
    });

    it('does not add failed guesses against the real account', function (string $typed): void {
        $login = app(LoginUserAction::class);
        $attempts = (int) config('qbazaar.auth.max_login_attempts') + 2;

        foreach (range(1, $attempts) as $ignored) {
            exactErrorCode(fn () => $login->execute($typed, 'wrong', exactDevice()));
        }

        $result = $login->execute('login@example.qa', 'Str0ng!Pass', exactDevice());

        expect($result->user->is($this->user))->toBeTrue();
    })->with(EXACT_LOOKALIKE_EMAILS);

    it('still signs in a mixed-case email', function (): void {
        postJson('/api/v1/auth/login', ['identifier' => ' Login@Example.QA ', 'password' => 'Str0ng!Pass'])->assertOk();
        postJson('/api/v1/auth/login', ['identifier' => '+97455222333', 'password' => 'Str0ng!Pass'])->assertOk();
    });

    // SQLite compares text bytewise, so only the MariaDB column can hold and match such a row.
    it('still signs in a stored mixed-case email', function (): void {
        DB::table('users')->where('id', $this->user->id)->update(['email' => 'Login@Example.qa']);

        postJson('/api/v1/auth/login', ['identifier' => 'login@example.qa', 'password' => 'Str0ng!Pass'])->assertOk();
    })->skip(fn (): bool => DB::getDriverName() !== 'mysql', 'Only the MariaDB collation matches a stored mixed-case address.');
});

describe('keys and lookups share one normaliser', function (): void {
    it('counts spellings of the same typed address as one lock', function (): void {
        $limiter = app(LoginAttemptLimiter::class);

        foreach (range(1, (int) config('qbazaar.auth.max_login_attempts')) as $ignored) {
            $limiter->recordFailure(' Login@Example.qa');
        }

        expect(exactErrorCode(fn () => $limiter->ensureNotLockedOut('login@example.qa')))->toBe(ErrorCode::AUTH_RATE_LIMITED);
    });

    it('keeps a look-alike on its own lock', function (): void {
        $limiter = app(LoginAttemptLimiter::class);

        foreach (range(1, (int) config('qbazaar.auth.max_login_attempts')) as $ignored) {
            $limiter->recordFailure('lógin@example.qa');
        }

        expect(exactErrorCode(fn () => $limiter->ensureNotLockedOut('login@example.qa')))->toBeNull();
    });

    it('finds only the exact account', function (): void {
        $finder = app(AccountFinder::class);

        expect($finder->byEmail('LOGIN@example.qa')?->is($this->user))->toBeTrue()
            ->and($finder->byPhone('+97455222333')?->is($this->user))->toBeTrue()
            ->and($finder->byIdentifier('+97455222333')?->is($this->user))->toBeTrue()
            ->and($finder->byEmail('lógin@example.qa'))->toBeNull()
            ->and($finder->byPhone(EXACT_LOOKALIKE_PHONE))->toBeNull()
            ->and($finder->byIdentifier(EXACT_LOOKALIKE_PHONE))->toBeNull();
    });
});

describe('email code', function (): void {
    it('mails nothing to the real member for a look-alike address', function (string $typed): void {
        app(SendEmailSignInCodeAction::class)->execute($typed);

        Notification::assertNotSentTo($this->user, EmailSignInCodeNotification::class);
    })->with(EXACT_LOOKALIKE_EMAILS);

    it('mails a mixed-case address to the member', function (): void {
        app(SendEmailSignInCodeAction::class)->execute('Login@Example.qa');

        Notification::assertSentTo($this->user, EmailSignInCodeNotification::class);
    });

    it('treats a look-alike as an unknown address and opens no session', function (string $typed): void {
        $code = app(OtpService::class)->issue($typed, OtpPurpose::EMAIL_SIGN_IN)->rawCode;

        $error = exactErrorCode(fn () => app(VerifyEmailSignInCodeAction::class)->execute($typed, $code, null, exactDevice()));

        expect($error)->toBe(ErrorCode::AUTH_REGISTRATION_REQUIRED)
            ->and($this->user->tokens()->count())->toBe(0);
    })->with(EXACT_LOOKALIKE_EMAILS);

    it('does not spend the real code attempts or burn it for a look-alike', function (): void {
        $code = app(OtpService::class)->issue('login@example.qa', OtpPurpose::EMAIL_SIGN_IN)->rawCode;

        foreach (range(1, 6) as $ignored) {
            exactErrorCode(fn () => app(VerifyEmailSignInCodeAction::class)->execute('lógin@example.qa', '000000', null, exactDevice()));
        }
        app(SendEmailSignInCodeAction::class)->execute('lógin@example.qa');

        $row = OtpCode::query()->get()->firstWhere('recipient', 'login@example.qa');
        expect($row->attempts)->toBe(0)->and($row->used_at)->toBeNull();

        $result = app(VerifyEmailSignInCodeAction::class)->execute('login@example.qa', $code, null, exactDevice());
        expect($result->user->is($this->user))->toBeTrue();
    });

    it('ends a look-alike sign-up in a clean answer', function (): void {
        $typed = 'lógin@example.qa';
        $code = app(OtpService::class)->issue($typed, OtpPurpose::EMAIL_SIGN_IN)->rawCode;
        $details = ['full_name' => 'Other Person', 'phone' => '+97455999888', 'account_type' => 'private'];

        $error = exactErrorCode(fn () => app(VerifyEmailSignInCodeAction::class)->execute($typed, $code, $details, exactDevice()));

        // The unique index only folds the two on MariaDB; SQLite keeps them apart.
        expect($error)->toBe(DB::getDriverName() === 'mysql' ? ErrorCode::AUTH_EMAIL_EXISTS : null)
            ->and($this->user->fresh()->email)->toBe('login@example.qa');
    });
});

describe('password reset link', function (): void {
    it('sends nothing to the real member for a look-alike address', function (string $typed): void {
        app(SendPasswordResetLinkAction::class)->execute($typed);

        Notification::assertNothingSent();
    })->with(EXACT_LOOKALIKE_EMAILS);

    it('still mails a mixed-case address', function (): void {
        app(SendPasswordResetLinkAction::class)->execute('Login@Example.qa');

        Notification::assertSentTo($this->user, PasswordResetNotification::class);
    });
});

describe('phone code', function (): void {
    it('does not reach the real member for a look-alike number', function (): void {
        app(SendOtpAction::class)->execute(EXACT_LOOKALIKE_PHONE);

        Notification::assertNotSentTo($this->user, OtpNotification::class);
    });
});

describe('social sign-in', function (): void {
    beforeEach(function (): void {
        $verifier = new class implements SocialTokenVerifier
        {
            public string $email = '';

            public function verify(SocialProvider $provider, string $idToken): SocialIdentity
            {
                return new SocialIdentity($provider, 'google-sub-9', $this->email, 'Someone');
            }
        };
        app()->instance(SocialTokenVerifier::class, $verifier);
        $this->verifier = $verifier;
    });

    it('does not link or sign in the real account for a look-alike address', function (string $typed): void {
        $this->verifier->email = $typed;

        $response = postJson('/api/v1/auth/social/google', ['id_token' => 'any']);

        expect($response->getStatusCode())->toBeLessThan(500)
            ->and(SocialAccount::query()->where('user_id', $this->user->id)->exists())->toBeFalse()
            ->and($response->json('data.user.id'))->not->toBe($this->user->id);
    })->with(EXACT_LOOKALIKE_EMAILS);

    it('answers a look-alike sign-up with the already-exists error where the index folds it', function (): void {
        $this->verifier->email = 'lógin@example.qa';

        $response = postJson('/api/v1/auth/social/google', [
            'id_token' => 'any',
            'full_name' => 'Other Person',
            'phone' => '+97455999888',
            'account_type' => 'private',
            'language' => 'en',
            'accepted_terms' => true,
        ]);

        if (DB::getDriverName() === 'mysql') {
            $response->assertJsonPath('error.code', 'AUTH_007');
        }
        expect($response->getStatusCode())->toBeLessThan(500)
            ->and(SocialAccount::query()->where('user_id', $this->user->id)->exists())->toBeFalse();
    });

    it('links a mixed-case provider address to the member', function (): void {
        $this->verifier->email = 'Login@Example.qa';

        postJson('/api/v1/auth/social/google', ['id_token' => 'any'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $this->user->id);
    });
});
