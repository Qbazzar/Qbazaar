<?php

declare(strict_types=1);

use App\Exceptions\ErrorCode;
use App\Models\BankAccount;
use App\Models\User;
use App\Notifications\Finance\PayoutAccountAddedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ManagesMoney;
use Tests\Concerns\RequestsReauthCodes;

uses(RefreshDatabase::class, ManagesMoney::class, RequestsReauthCodes::class);

beforeEach(function (): void {
    $this->seller = User::factory()->create();
});

it('saves the first account as the default and only ever returns the IBAN masked', function (): void {
    $response = $this->addBankAccount($this->seller, 'QA58 DOHB 0000 1234 5678 90AB CDEF G', ['bank_name' => 'Doha Bank'])
        ->assertCreated()
        ->assertJsonPath('data.holder_name', 'Ahmed Al-Ali')
        ->assertJsonPath('data.iban_masked', 'QA** **** DEFG')
        ->assertJsonPath('data.bank_name', 'Doha Bank')
        ->assertJsonPath('data.is_default', true)
        ->assertJsonMissingPath('data.iban');

    expect($response->getContent())->not->toContain('DOHB0000');

    $stored = DB::table('bank_accounts')->value('iban');
    expect($stored)->not->toContain('QA58')
        ->and(BankAccount::query()->sole()->iban)->toBe('QA58DOHB00001234567890ABCDEFG');
});

it('keeps exactly one default account', function (): void {
    $this->addBankAccount($this->seller)->assertCreated();
    $this->addBankAccount($this->seller, 'SA0380000000608010167519', ['is_default' => true])->assertCreated();

    $this->actingAs($this->seller, 'sanctum')->getJson('/api/v1/account/bank-accounts')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.iban_masked', 'SA** **** 7519')
        ->assertJsonPath('data.0.is_default', true)
        ->assertJsonPath('data.1.is_default', false);
});

it('promotes the remaining account when the default is deleted', function (): void {
    $first = $this->addBankAccount($this->seller)->json('data.id');
    $this->addBankAccount($this->seller, 'SA0380000000608010167519')->assertCreated();

    $this->deleteBankAccount($this->seller, $first)->assertNoContent();

    expect(BankAccount::query()->sole()->is_default)->toBeTrue();
});

it('rejects an IBAN with a wrong checksum', function (): void {
    $this->addBankAccount($this->seller, 'QA58DOHB00001234567890ABCDEFH')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');
});

it('refuses the same IBAN twice for one user', function (): void {
    $this->addBankAccount($this->seller)->assertCreated();

    $this->addBankAccount($this->seller, 'qa58dohb00001234567890abcdefg')
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::BANK_ACCOUNT_DUPLICATE->value);
});

it('caps the number of accounts', function (): void {
    config(['qbazaar.wallet.max_bank_accounts' => 1]);
    $this->addBankAccount($this->seller)->assertCreated();

    $this->addBankAccount($this->seller, 'SA0380000000608010167519')
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::BANK_ACCOUNT_LIMIT_REACHED->value);
});

it('hides other users\' accounts', function (): void {
    $id = $this->addBankAccount($this->seller)->json('data.id');
    $stranger = User::factory()->create();

    $this->actingAs($stranger, 'sanctum')->getJson('/api/v1/account/bank-accounts')->assertOk()->assertJsonCount(0, 'data');
    $this->deleteBankAccount($stranger, $id)
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::BANK_ACCOUNT_NOT_FOUND->value);

    expect(BankAccount::query()->count())->toBe(1);
});

it('tells the owner each time a payout account is added, showing only the last four characters', function (): void {
    Notification::fake();

    $this->addBankAccount($this->seller)->assertCreated();

    Notification::assertSentTo(
        $this->seller,
        PayoutAccountAddedNotification::class,
        function (PayoutAccountAddedNotification $notification, array $channels): bool {
            $data = $notification->toArray($this->seller);

            return in_array('mail', $channels, true)
                && in_array('database', $channels, true)
                && $data['category'] === 'security.payout_account_added'
                && $data['record_id'] === BankAccount::query()->sole()->id
                && str_contains((string) $data['body'], 'DEFG')
                && ! str_contains((string) $data['body'], 'DOHB');
        },
    );

    $this->addBankAccount($this->seller)->assertStatus(422);

    Notification::assertSentToTimes($this->seller, PayoutAccountAddedNotification::class, 1);
});

it('asks for the password or the emailed code before adding a payout account', function (): void {
    $this->addBankAccount($this->seller, extra: ['password' => null])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonValidationErrors(['password', 'reauth_code'], 'error.details');

    $this->addBankAccount($this->seller, extra: ['password' => 'not-the-password'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::USER_PASSWORD_CURRENT_REQUIRED->value);

    expect(BankAccount::query()->count())->toBe(0);
});

it('adds a payout account to an account without a password with the emailed code', function (): void {
    Notification::fake();
    $passwordless = User::factory()->create(['password' => null]);
    $this->actingAs($passwordless, 'sanctum');

    $this->addBankAccount($passwordless)
        ->assertStatus(422)
        ->assertJsonPath('error.details.password.0', __('users.step_up.no_password'));

    $code = $this->requestReauthCode($passwordless);

    $this->addBankAccount($passwordless, extra: ['password' => null, 'reauth_code' => $this->wrongReauthCode($code)])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::ACCOUNT_REAUTH_INVALID->value);

    $this->addBankAccount($passwordless, extra: ['password' => null, 'reauth_code' => $code])->assertCreated();

    expect(BankAccount::query()->where('user_id', $passwordless->id)->count())->toBe(1);
});

it('keeps the code when the add is refused, so it works for the next try', function (): void {
    Notification::fake();
    $this->actingAs($this->seller, 'sanctum');
    $this->addBankAccount($this->seller)->assertCreated();
    $code = $this->requestReauthCode($this->seller);

    $this->addBankAccount($this->seller, extra: ['password' => null, 'reauth_code' => $code])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::BANK_ACCOUNT_DUPLICATE->value);

    $this->addBankAccount($this->seller, 'SA0380000000608010167519', ['password' => null, 'reauth_code' => $code])->assertCreated();
});

it('locks the password check of payout accounts after repeated wrong guesses', function (): void {
    config(['qbazaar.auth.max_login_attempts' => 2]);

    foreach (range(1, 2) as $guess) {
        $this->addBankAccount($this->seller, extra: ['password' => "wrong-{$guess}"])
            ->assertStatus(422)
            ->assertJsonPath('error.code', ErrorCode::USER_PASSWORD_CURRENT_REQUIRED->value);
    }

    $this->addBankAccount($this->seller)
        ->assertStatus(429)
        ->assertJsonPath('error.code', ErrorCode::AUTH_RATE_LIMITED->value);

    expect(BankAccount::query()->count())->toBe(0);
});

it('asks for the proof before removing a payout account', function (): void {
    $id = $this->addBankAccount($this->seller)->json('data.id');

    $this->deleteBankAccount($this->seller, $id, [])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    $this->deleteBankAccount($this->seller, $id, ['password' => 'not-the-password'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::USER_PASSWORD_CURRENT_REQUIRED->value);

    expect(BankAccount::query()->count())->toBe(1);

    $this->deleteBankAccount($this->seller, $id)->assertNoContent();

    expect(BankAccount::query()->count())->toBe(0);
});
