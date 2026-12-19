<?php

declare(strict_types=1);

use App\Enums\IntegrationSetting;
use App\Enums\PlatformSetting;
use App\Models\User;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\WorkerRestarter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
    $this->mock(WorkerRestarter::class)->shouldIgnoreMissing();
});

function visibleWhenAttribute(array $rule): string
{
    return 'data-visible-when="' . e(json_encode($rule)) . '"';
}

it('marks provider specific fields with their visibility rule', function (): void {
    $html = actingAs($this->admin)->get('/admin/settings')->assertOk()->getContent();

    expect($html)
        ->toContain(visibleWhenAttribute(['sms_provider' => ['auto', 'twilio']]))
        ->toContain(visibleWhenAttribute(['sms_provider' => ['infobip']]))
        ->toContain(visibleWhenAttribute(['sms_provider' => ['infobip'], 'sms_infobip_auth_mode' => ['api_key']]))
        ->toContain(visibleWhenAttribute(['sms_provider' => ['infobip'], 'sms_infobip_auth_mode' => ['basic']]))
        ->toContain(visibleWhenAttribute(['email_provider' => ['smtp']]))
        ->toContain(visibleWhenAttribute(['email_provider' => ['auto', 'resend']]));
});

it('declares rules only on provider specific fields', function (): void {
    expect(IntegrationSetting::SMS_PROVIDER->definition()->visibleWhen)->toBe([])
        ->and(IntegrationSetting::EMAIL_FROM_ADDRESS->definition()->visibleWhen)->toBe([])
        ->and(IntegrationSetting::SMS_AUTH_TOKEN->definition()->visibleWhen)->toBe(['sms_provider' => ['auto', 'twilio']])
        ->and(IntegrationSetting::EMAIL_SMTP_HOST->definition()->visibleWhen)->toBe(['email_provider' => ['smtp']]);
});

it('keeps stored Twilio values when saved with Infobip selected', function (): void {
    $settings = app(IntegrationSettings::class);
    $settings->put(IntegrationSetting::SMS_ACCOUNT_SID, 'AC' . str_repeat('a', 32), $this->admin);
    $settings->put(IntegrationSetting::SMS_AUTH_TOKEN, 'twilio-token-value', $this->admin);
    $settings->put(IntegrationSetting::SMS_FROM_NUMBER, '+97444000000', $this->admin);

    $platform = [];
    foreach (PlatformSetting::cases() as $setting) {
        $platform[$setting->value] = $setting->definition()->defaultValue();
    }

    actingAs($this->admin)->put('/admin/settings', [
        ...$platform,
        'integrations' => [
            'sms_provider' => 'infobip',
            'sms_from_number' => '+97444000000',
            'sms_account_sid' => '',
            'sms_auth_token' => '',
        ],
    ])->assertSessionHasNoErrors();

    $fresh = app(IntegrationSettings::class);
    expect($fresh->get(IntegrationSetting::SMS_PROVIDER))->toBe('infobip')
        ->and($fresh->get(IntegrationSetting::SMS_ACCOUNT_SID))->toBe('AC' . str_repeat('a', 32))
        ->and($fresh->get(IntegrationSetting::SMS_AUTH_TOKEN))->toBe('twilio-token-value')
        ->and($fresh->get(IntegrationSetting::SMS_FROM_NUMBER))->toBe('+97444000000');
});
