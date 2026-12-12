<?php

declare(strict_types=1);

use App\Enums\IntegrationSetting;
use App\Enums\PlatformSetting;
use App\Models\User;
use App\Notifications\Admin\PlatformBankAccountChangedNotification;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\StaffDirectory;
use App\Services\Settings\BankAccountChangeAlert;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\WorkerRestarter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// A documented sample Qatari IBAN; it passes mod-97 and belongs to nobody.
const SAMPLE_QA_IBAN = 'QA58DOHB00001234567890ABCDEFG';
const BAD_CHECK_DIGITS_IBAN = 'QA59DOHB00001234567890ABCDEFG';

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
    $this->mock(WorkerRestarter::class)->shouldIgnoreMissing();
});

/**
 * @param array<string, string> $bank
 * @return array<string, mixed>
 */
function bankSettingsPayload(array $bank): array
{
    $platform = [];

    foreach (PlatformSetting::cases() as $setting) {
        $platform[$setting->value] = $setting->definition()->defaultValue();
    }

    return [...$platform, 'integrations' => $bank];
}

/**
 * @return array<string, string>
 */
function fullBankAccount(): array
{
    return [
        'bank_name' => 'Example Bank',
        'bank_beneficiary' => 'QBazaar W.L.L.',
        'bank_iban' => 'QA58 DOHB 0000 1234 5678 90AB CDEF G',
        'bank_swift' => 'dohbqaqa',
        'bank_note_ar' => 'اكتب رقم المرجع',
        'bank_note_en' => 'Write the reference',
    ];
}

function configureBankAccount(User $admin): void
{
    actingAs($admin)->put('/admin/settings', bankSettingsPayload(fullBankAccount()))->assertRedirect('/admin/settings');
}

it('stores the account normalised and shows it to a signed-in seller in the wallet payload', function (): void {
    configureBankAccount($this->admin);

    $seller = User::factory()->create();

    actingAs($seller, 'sanctum')->getJson('/api/v1/account/wallet')
        ->assertOk()
        ->assertJsonPath('data.platform_bank_account', [
            'bank_name' => 'Example Bank',
            'beneficiary_name' => 'QBazaar W.L.L.',
            'iban' => SAMPLE_QA_IBAN,
            'swift' => 'DOHBQAQA',
            'note' => ['ar' => 'اكتب رقم المرجع', 'en' => 'Write the reference'],
        ]);
});

it('returns null until the bank, beneficiary and IBAN are all set', function (): void {
    $seller = User::factory()->create();

    actingAs($seller, 'sanctum')->getJson('/api/v1/account/wallet')->assertJsonPath('data.platform_bank_account', null);

    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_name' => 'Example Bank', 'bank_iban' => SAMPLE_QA_IBAN]));

    actingAs($seller, 'sanctum')->getJson('/api/v1/account/wallet')->assertJsonPath('data.platform_bank_account', null);
});

it('keeps the account away from guests', function (): void {
    // Stored directly: acting as the admin first would leave that session signed in for the guest requests.
    app(IntegrationSettings::class)->put(IntegrationSetting::BANK_IBAN, SAMPLE_QA_IBAN, $this->admin);

    $this->getJson('/api/v1/account/wallet')->assertUnauthorized();
    $this->getJson('/api/v1/promotions')->assertOk()->assertDontSee('QA58');
    $this->getJson('/api/v1/settings/public')->assertDontSee('QA58');
});

it('rejects an IBAN with wrong check digits, the wrong country or the wrong length', function (string $iban): void {
    actingAs($this->admin)->from('/admin/settings')
        ->put('/admin/settings', bankSettingsPayload(['bank_iban' => $iban]))
        ->assertSessionHasErrors('integrations.bank_iban');

    expect(app(IntegrationSettings::class)->get(IntegrationSetting::BANK_IBAN))->toBeNull();
})->with([
    'check digits' => BAD_CHECK_DIGITS_IBAN,
    'not Qatar' => 'SA0380000000608010167519',
    'too short' => 'QA58DOHB00001234567890ABCDEF',
]);

it('rejects a malformed SWIFT code', function (): void {
    actingAs($this->admin)->from('/admin/settings')
        ->put('/admin/settings', bankSettingsPayload(['bank_swift' => 'NOPE']))
        ->assertSessionHasErrors('integrations.bank_swift');
});

it('lets only the highest admin role change the account', function (): void {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');
    $moderator->givePermissionTo('settings.manage');

    actingAs($moderator)->put('/admin/settings', bankSettingsPayload(fullBankAccount()))->assertRedirect();

    expect(app(IntegrationSettings::class)->get(IntegrationSetting::BANK_IBAN))->toBeNull();

    actingAs($moderator)->get('/admin/settings')->assertOk()->assertDontSee('name="integrations[bank_iban]"', false);
    actingAs($this->admin)->get('/admin/settings')->assertOk()->assertSee('name="integrations[bank_iban]"', false);
});

it('forbids staff without settings.manage from the settings form', function (): void {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    actingAs($moderator)->put('/admin/settings', bankSettingsPayload(fullBankAccount()))->assertForbidden();
});

it('audits the full old and new values, so a change that keeps the last four characters is visible', function (): void {
    configureBankAccount($this->admin);

    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_iban' => 'QA82DOHB00001234567891ABCDEFG', 'bank_beneficiary' => 'Someone Else']));

    $entries = Activity::query()
        ->where('log_name', AdminAuditLogger::LOG_NAME)
        ->where('event', 'admin.settings.bank_account')
        ->orderBy('id')->get()
        ->keyBy(fn (Activity $a): string => $a->properties['key']);

    expect($entries['bank_iban']->causer_id)->toBe($this->admin->id)
        ->and($entries['bank_iban']->properties['old'])->toBe(SAMPLE_QA_IBAN)
        ->and($entries['bank_iban']->properties['new'])->toBe('QA82DOHB00001234567891ABCDEFG')
        ->and(substr(SAMPLE_QA_IBAN, -4))->toBe(substr('QA82DOHB00001234567891ABCDEFG', -4))
        ->and($entries['bank_beneficiary']->properties['old'])->toBe('QBazaar W.L.L.')
        ->and($entries['bank_beneficiary']->properties['new'])->toBe('Someone Else');
});

it('keeps the notes truncated in the audit entry', function (): void {
    configureBankAccount($this->admin);
    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_note_en' => str_repeat('x', 200)]));

    $entry = Activity::query()->where('properties->key', 'bank_note_en')->latest('id')->firstOrFail();

    expect($entry->properties['new'])->toEndWith('...')->and(mb_strlen($entry->properties['new']))->toBeLessThan(200);
});

function secondSuperAdmin(): User
{
    $other = User::factory()->create();
    $other->assignRole('super_admin');

    return $other;
}

it('alerts the other super admins, not the actor or moderators, when the IBAN or beneficiary changes', function (): void {
    configureBankAccount($this->admin);
    $other = secondSuperAdmin();
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');
    $moderator->givePermissionTo('settings.manage');
    $support = User::factory()->create();
    $support->assignRole('support');

    // The roles seeder provisions the canonical admin account, which is a third super admin.
    $seeded = User::role('super_admin')->whereNotIn('id', [$this->admin->id, $other->id])->sole();

    expect(app(StaffDirectory::class)->idsWithPermission('integrations.manage'))
        ->toEqualCanonicalizing([(string) $this->admin->id, (string) $other->id, (string) $seeded->id]);

    Notification::fake();

    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_iban' => 'QA94QNBA000000000012345678901']));

    Notification::assertSentToTimes($other, PlatformBankAccountChangedNotification::class, 1);
    Notification::assertSentToTimes($seeded, PlatformBankAccountChangedNotification::class, 1);
    Notification::assertSentTo($other, PlatformBankAccountChangedNotification::class, function (PlatformBankAccountChangedNotification $n): bool {
        return $n->iban === ['old' => SAMPLE_QA_IBAN, 'new' => 'QA94QNBA000000000012345678901']
            && $n->beneficiary === ['old' => 'QBazaar W.L.L.', 'new' => 'QBazaar W.L.L.']
            && $n->actorName === $this->admin->full_name
            && in_array('mail', $n->via($this), true)
            && in_array('database', $n->via($this), true);
    });
    Notification::assertNotSentTo($this->admin, PlatformBankAccountChangedNotification::class);
    Notification::assertNotSentTo($moderator, PlatformBankAccountChangedNotification::class);
    Notification::assertNotSentTo($support, PlatformBankAccountChangedNotification::class);
});

it('writes the values inside Unicode isolates so Arabic text keeps their order', function (): void {
    config(['app.admin_locale' => 'ar']);
    $notification = new PlatformBankAccountChangedNotification('Ali', '2026-12-12T10:00:00+00:00', ['old' => 'QA58OLD', 'new' => 'QA94NEW'], ['old' => null, 'new' => 'Acme']);

    expect($notification->toArray($this->admin)['body'])
        ->toContain("\u{2068}QA58OLD\u{2069}")
        ->toContain("\u{2068}QA94NEW\u{2069}")
        ->toContain("\u{2068}-\u{2069}");
});

it('writes the values plain, without invisible characters, when the alert is in English', function (): void {
    config(['app.admin_locale' => 'en']);
    $notification = new PlatformBankAccountChangedNotification('Ali', '2026-12-12T10:00:00+00:00', ['old' => 'QA58OLD', 'new' => 'QA94NEW'], ['old' => null, 'new' => 'Acme']);

    $body = $notification->toArray($this->admin)['body'];
    $mail = implode(' ', $notification->toMail($this->admin)->introLines);

    expect($body)->toContain('QA58OLD')->toContain('QA94NEW')->not->toContain("\u{2068}")->not->toContain("\u{2069}")
        ->and($mail)->toContain('QA94NEW')->not->toContain("\u{2068}");
});

it('still saves, audits and reports when the alert cannot be dispatched', function (): void {
    configureBankAccount($this->admin);
    secondSuperAdmin();
    Exceptions::fake();
    $this->mock(BankAccountChangeAlert::class)->shouldReceive('send')->once()->andThrow(new RuntimeException('queue down'));

    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_iban' => 'QA94QNBA000000000012345678901']))
        ->assertRedirect('/admin/settings')
        ->assertSessionHas('status');

    expect(app(IntegrationSettings::class)->get(IntegrationSetting::BANK_IBAN))->toBe('QA94QNBA000000000012345678901')
        ->and(Activity::query()->where('event', 'admin.settings.bank_account')->where('properties->new', 'QA94QNBA000000000012345678901')->exists())->toBeTrue();
    Exceptions::assertReported(RuntimeException::class);
});

it('alerts on a beneficiary change too', function (): void {
    configureBankAccount($this->admin);
    $other = secondSuperAdmin();
    Notification::fake();

    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_beneficiary' => 'Someone Else']));

    Notification::assertSentToTimes($other, PlatformBankAccountChangedNotification::class, 1);
});

it('sends nothing on a save that changes nothing or only the notes, SWIFT or bank name', function (): void {
    configureBankAccount($this->admin);
    secondSuperAdmin();
    Notification::fake();

    configureBankAccount($this->admin);
    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_note_en' => 'New note', 'bank_swift' => 'QNBAQAQA', 'bank_name' => 'Other Bank']));

    Notification::assertNothingSent();
});

it('builds the alert without a query per recipient', function (): void {
    configureBankAccount($this->admin);
    foreach (range(1, 4) as $i) {
        secondSuperAdmin();
    }
    Notification::fake();

    DB::enableQueryLog();
    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_iban' => 'QA94QNBA000000000012345678901']));
    $userQueries = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_starts_with($q['query'], 'select * from "users" where "id" in') || str_starts_with($q['query'], 'select * from `users` where `id` in'));

    expect($userQueries)->toHaveCount(1);
});

it('does not audit a save that changes nothing', function (): void {
    configureBankAccount($this->admin);
    $before = Activity::query()->where('event', 'admin.settings.bank_account')->count();

    configureBankAccount($this->admin);

    expect(Activity::query()->where('event', 'admin.settings.bank_account')->count())->toBe($before);
});

it('reads the account from the cached settings without a query and serves the new value after a save', function (): void {
    configureBankAccount($this->admin);
    $seller = User::factory()->create();
    actingAs($seller, 'sanctum')->getJson('/api/v1/account/wallet')->assertOk();
    expect(Cache::has('integration_settings_rows'))->toBeTrue();

    DB::enableQueryLog();
    actingAs($seller, 'sanctum')->getJson('/api/v1/account/wallet')->assertOk();
    $settingsQueries = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'integration_settings'));
    expect($settingsQueries)->toHaveCount(0);

    actingAs($this->admin)->put('/admin/settings', bankSettingsPayload(['bank_name' => 'Other Bank']));

    actingAs($seller, 'sanctum')->getJson('/api/v1/account/wallet')->assertJsonPath('data.platform_bank_account.bank_name', 'Other Bank');
});
