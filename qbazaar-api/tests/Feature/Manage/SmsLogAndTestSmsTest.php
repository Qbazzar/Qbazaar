<?php

declare(strict_types=1);

use App\Enums\IntegrationSetting;
use App\Enums\SmsProvider;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Settings\IntegrationSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
});

function logRow(SmsStatus $status, string $masked = '+974******56', array $extra = []): SmsMessage
{
    $row = new SmsMessage;
    $row->forceFill(array_merge([
        'provider' => SmsProvider::INFOBIP,
        'purpose' => SmsPurpose::OTP,
        'recipient_masked' => $masked,
        'recipient_hash' => str_repeat('b', 64),
        'status' => $status,
    ], $extra))->save();

    return $row;
}

it('lists recent SMS with masked recipients for the super admin', function (): void {
    logRow(SmsStatus::DELIVERED);
    logRow(SmsStatus::FAILED, '+974******11', ['error_code' => 'http_401:UNAUTHORIZED']);

    actingAs($this->admin)->get('/admin/settings/sms-log')
        ->assertOk()
        ->assertSee('+974******56')
        ->assertSee('+974******11')
        ->assertSee('http_401:UNAUTHORIZED');
});

it('filters the SMS log by status', function (): void {
    logRow(SmsStatus::DELIVERED, '+974******56');
    logRow(SmsStatus::FAILED, '+974******11');

    actingAs($this->admin)->get('/admin/settings/sms-log?status=failed')
        ->assertOk()
        ->assertSee('+974******11')
        ->assertDontSee('+974******56');
});

it('shows the newest SMS first and pages the list', function (): void {
    foreach (range(1, 31) as $i) {
        logRow(SmsStatus::SENT, '+974*****' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), ['created_at' => now()->subMinutes(40 - $i)]);
    }

    actingAs($this->admin)->get('/admin/settings/sms-log')->assertOk()->assertSee('+974*****31')->assertDontSee('+974*****01');
});

it('keeps the SMS log away from staff without integrations.manage and from guests', function (string $role): void {
    $staff = User::factory()->create();
    $staff->assignRole($role);
    $staff->givePermissionTo('settings.manage');

    actingAs($staff)->get('/admin/settings/sms-log')->assertForbidden();
})->with(['moderator', 'support']);

it('sends guests to the sign-in page for the SMS log', function (): void {
    get('/admin/settings/sms-log')->assertRedirect();
});

it('sends the test SMS through Infobip and shows the provider status', function (): void {
    useInfobip();
    fakeInfobipAccepts();

    actingAs($this->admin)->post('/admin/settings/test-sms', ['test_phone' => '+97455000009'])
        ->assertRedirect('/admin/settings#sms')
        ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '+974******09') && str_contains($status, __('admin.sms_log.status.sent')));

    Http::assertSent(fn ($request): bool => $request['messages'][0]['destinations'][0]['to'] === '97455000009'
        && $request['messages'][0]['content']['text'] === 'QBazaar test SMS.');
    expect(SmsMessage::query()->sole()->purpose)->toBe(SmsPurpose::TEST);
});

it('shows the provider error code when the test SMS fails', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response(['requestError' => ['serviceException' => ['messageId' => 'UNAUTHORIZED', 'text' => 'Invalid login details']]], 401)]);

    actingAs($this->admin)->post('/admin/settings/test-sms', ['test_phone' => '+97455000009'])
        ->assertSessionHasErrors(['test_phone' => __('admin.integrations.test_sms_failed', ['code' => 'http_401:UNAUTHORIZED', 'description' => 'Invalid login details'])]);
});

it('offers the Infobip fields, a test number box and the SMS log link on the SMS tab', function (): void {
    actingAs($this->admin)->get('/admin/settings')
        ->assertOk()
        ->assertSee('name="integrations[sms_provider]"', false)
        ->assertSee('name="integrations[sms_infobip_base_url]"', false)
        ->assertSee('name="integrations[sms_infobip_auth_mode]"', false)
        ->assertSee('name="integrations[sms_infobip_api_key]"', false)
        ->assertSee('name="integrations[sms_infobip_username]"', false)
        ->assertSee('name="integrations[sms_infobip_password]"', false)
        ->assertSee('name="integrations[sms_infobip_sender]"', false)
        ->assertSee('name="test_phone"', false)
        ->assertSee(route('admin.settings.sms-log'), false);
});

it('never shows a stored Infobip secret again, only that it is set with its last four characters', function (): void {
    $secret = 'ib-api-key-9f8e7d6c5b4a';
    app(IntegrationSettings::class)->put(IntegrationSetting::SMS_INFOBIP_API_KEY, $secret, $this->admin);
    app(IntegrationSettings::class)->put(IntegrationSetting::SMS_INFOBIP_PASSWORD, 'short', $this->admin);

    actingAs($this->admin)->get('/admin/settings')
        ->assertOk()
        ->assertDontSee($secret)
        ->assertDontSee('value="short"', false)
        ->assertSee('•••• 5b4a');
});

it('labels the SMS settings in English and Arabic', function (): void {
    foreach (['en', 'ar'] as $locale) {
        foreach ([IntegrationSetting::SMS_PROVIDER, IntegrationSetting::SMS_INFOBIP_BASE_URL, IntegrationSetting::SMS_INFOBIP_AUTH_MODE, IntegrationSetting::SMS_INFOBIP_API_KEY, IntegrationSetting::SMS_INFOBIP_USERNAME, IntegrationSetting::SMS_INFOBIP_PASSWORD, IntegrationSetting::SMS_INFOBIP_SENDER] as $setting) {
            expect(trans('admin.integrations.fields.' . $setting->value . '.label', [], $locale))->not->toBe('admin.integrations.fields.' . $setting->value . '.label');
        }
    }
});
