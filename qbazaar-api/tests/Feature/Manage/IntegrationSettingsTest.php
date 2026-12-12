<?php

declare(strict_types=1);

use App\Enums\IntegrationGroup;
use App\Enums\IntegrationSetting;
use App\Enums\PlatformSetting;
use App\Enums\SmsStatus;
use App\Mail\IntegrationTestMail;
use App\Models\DeviceToken;
use App\Models\IntegrationSettingRow;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Push\PushConfiguration;
use App\Services\Settings\IntegrationConfigApplier;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\IntegrationTester;
use App\Services\Settings\WorkerRestarter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\actingAs;

use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

uses(RefreshDatabase::class);

const SECRET_KEY_VALUE = 're_live_SuperSecretKey1234';

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');

    // Workers are restarted through Horizon; never touch it from tests.
    $this->restarter = $this->mock(WorkerRestarter::class)->shouldIgnoreMissing();
});

/**
 * @param array<string, mixed> $integrations
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function settingsWith(array $integrations = [], array $overrides = []): array
{
    $platform = [];

    foreach (PlatformSetting::cases() as $setting) {
        $platform[$setting->value] = $setting->definition()->defaultValue();
    }

    return [...$platform, 'integrations' => $integrations, ...$overrides];
}

function integrations(): IntegrationSettings
{
    return app(IntegrationSettings::class);
}

it('shows every integration tab to a super admin', function (): void {
    $response = actingAs($this->admin)->get('/admin/settings')->assertOk();

    foreach (IntegrationGroup::cases() as $group) {
        $response->assertSee('id="settings-tab-' . $group->value . '"', false)
            ->assertSee(__('admin.integrations.groups.' . $group->value));
    }

    foreach (IntegrationSetting::cases() as $setting) {
        $response->assertSee('name="integrations[' . $setting->value . ']"', false);
    }
});

it('shows only the contact tab to staff granted settings.manage', function (): void {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');
    $moderator->givePermissionTo('settings.manage');

    $response = actingAs($moderator)->get('/admin/settings')->assertOk();

    $response->assertSee('id="settings-tab-contact"', false);

    foreach (IntegrationGroup::cases() as $group) {
        if ($group !== IntegrationGroup::CONTACT) {
            $response->assertDontSee('id="settings-tab-' . $group->value . '"', false);
        }
    }

    $response->assertDontSee('name="integrations[email_api_key]"', false);
});

it('ignores credential input from staff who lack integrations.manage', function (): void {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');
    $moderator->givePermissionTo('settings.manage');

    actingAs($moderator)->put('/admin/settings', settingsWith([
        'email_api_key' => SECRET_KEY_VALUE,
        'contact_phone' => '+97444000000',
    ]))->assertRedirect('/admin/settings');

    expect(integrations()->get(IntegrationSetting::EMAIL_API_KEY))->toBeNull()
        ->and(integrations()->get(IntegrationSetting::CONTACT_PHONE))->toBe('+97444000000');
});

it('forbids the test actions without integrations.manage', function (string $role): void {
    $staff = User::factory()->create();
    $staff->assignRole($role);
    $staff->givePermissionTo('settings.manage');

    actingAs($staff)->post('/admin/settings/test-email', ['test_email' => 'a@example.com'])->assertForbidden();
    actingAs($staff)->post('/admin/settings/test-sms', ['test_phone' => '+97455000000'])->assertForbidden();
    actingAs($staff)->post('/admin/settings/test-push')->assertForbidden();
})->with(['moderator', 'support']);

it('stores secrets encrypted at rest', function (): void {
    actingAs($this->admin)->put('/admin/settings', settingsWith(['email_api_key' => SECRET_KEY_VALUE]))
        ->assertRedirect('/admin/settings');

    $raw = DB::table('integration_settings')->where('key', 'email_api_key')->value('value');

    expect($raw)->not->toContain(SECRET_KEY_VALUE)
        ->and(Crypt::decryptString($raw))->toBe(SECRET_KEY_VALUE)
        ->and(integrations()->get(IntegrationSetting::EMAIL_API_KEY))->toBe(SECRET_KEY_VALUE);
});

it('never renders a stored secret and shows only a masked hint', function (): void {
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, SECRET_KEY_VALUE, $this->admin);
    integrations()->put(IntegrationSetting::PUSH_SERVICE_ACCOUNT, '{"project_id":"p","client_email":"x@p.iam"}', $this->admin);

    $html = actingAs($this->admin)->get('/admin/settings')->assertOk()->getContent();

    expect($html)->not->toContain(SECRET_KEY_VALUE)
        ->and($html)->not->toContain('x@p.iam')
        ->and($html)->toContain('•••• 1234');
});

it('keeps a secret on an empty submit and removes it only on an explicit clear', function (): void {
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, SECRET_KEY_VALUE, $this->admin);

    actingAs($this->admin)->put('/admin/settings', settingsWith(['email_api_key' => '']))->assertRedirect('/admin/settings');
    expect(integrations()->get(IntegrationSetting::EMAIL_API_KEY))->toBe(SECRET_KEY_VALUE);

    actingAs($this->admin)->put('/admin/settings', settingsWith(['email_api_key' => ''], ['integrations_clear' => ['email_api_key' => '1']]))
        ->assertRedirect('/admin/settings');
    expect(integrations()->get(IntegrationSetting::EMAIL_API_KEY))->toBeNull()
        ->and(IntegrationSettingRow::query()->count())->toBe(0);
});

it('does not flash submitted secrets back after a validation error', function (): void {
    actingAs($this->admin)->from('/admin/settings')->put('/admin/settings', settingsWith([
        'email_api_key' => SECRET_KEY_VALUE,
        'contact_phone' => 'not-a-phone',
    ]))->assertSessionHasErrors('integrations.contact_phone');

    expect(json_encode(session()->all()))->not->toContain(SECRET_KEY_VALUE);
});

it('audits integration changes by key without any value', function (): void {
    actingAs($this->admin)->put('/admin/settings', settingsWith([
        'email_api_key' => SECRET_KEY_VALUE,
        'contact_phone' => '+97444000000',
    ]));

    $logs = Activity::query()->where('description', 'Integration setting updated')->get();

    expect($logs->pluck('properties')->map->toArray()->all())->toContain(['key' => 'email_api_key', 'action' => 'set'], ['key' => 'contact_phone', 'action' => 'set']);
    expect(json_encode($logs->toArray()))->not->toContain(SECRET_KEY_VALUE)->not->toContain('97444000000');
});

it('keeps credential values out of the admin request log', function (): void {
    actingAs($this->admin)->put('/admin/settings', settingsWith(
        ['email_api_key' => SECRET_KEY_VALUE, 'contact_phone' => '+97444000000'],
        ['integrations_clear' => ['sms_auth_token' => '1']],
    ))->assertRedirect('/admin/settings');

    $input = Activity::query()->where('log_name', AdminAuditLogger::LOG_NAME)->sole()->properties['input'];

    expect($input)->not->toHaveKey('integrations')
        ->not->toHaveKey('integrations_clear')
        ->and(json_encode(Activity::query()->get()->toArray()))->not->toContain(SECRET_KEY_VALUE);
});

it('removes credential input from admin request log entries written before', function (): void {
    activity(AdminAuditLogger::LOG_NAME)->causedBy($this->admin)->event('admin.settings.update')->withProperties([
        'input' => ['site_name' => 'QBazaar', 'integrations' => ['email_api_key' => SECRET_KEY_VALUE], 'integrations_clear' => ['sms_auth_token' => '1']],
        'ip' => '127.0.0.1',
    ])->log('admin.settings.update');
    activity(AdminAuditLogger::LOG_NAME)->causedBy($this->admin)->withProperties(['input' => ['reason' => 'fraud']])->log('admin.users.suspend');

    $migration = require database_path('migrations/2026_12_04_3_000001_scrub_integration_input_from_admin_audit_log.php');
    $migration->up();

    expect(Activity::query()->where('description', 'admin.settings.update')->sole()->properties->toArray())
        ->toBe(['input' => ['site_name' => 'QBazaar'], 'ip' => '127.0.0.1'])
        ->and(Activity::query()->where('description', 'admin.users.suspend')->sole()->properties->toArray())
        ->toBe(['input' => ['reason' => 'fraud']]);
});

it('validates contact, key and credential formats', function (array $input, string $field): void {
    actingAs($this->admin)->from('/admin/settings')->put('/admin/settings', settingsWith($input))
        ->assertSessionHasErrors('integrations.' . $field);

    $html = actingAs($this->admin)->get('/admin/settings')->getContent();
    expect($html)->toContain('data-invalid');
})->with([
    'bad support email' => [['contact_support_email' => 'nope'], 'contact_support_email'],
    'phone without plus' => [['contact_phone' => '97444000000'], 'contact_phone'],
    'whatsapp too short' => [['contact_whatsapp' => '+123'], 'contact_whatsapp'],
    'http social link' => [['social_instagram' => 'http://instagram.com/q'], 'social_instagram'],
    'not a url' => [['social_x' => 'x.com/q'], 'social_x'],
    'bad ga4 id' => [['google_ga4_measurement_id' => 'UA-123'], 'google_ga4_measurement_id'],
    'service account without client_email' => [['push_service_account' => '{"project_id":"p"}'], 'push_service_account'],
    'service account without private_key' => [['push_service_account' => '{"type":"service_account","project_id":"p","client_email":"a@b.c"}'], 'push_service_account'],
    'service account wrong type' => [['push_service_account' => '{"type":"authorized_user","project_id":"p","client_email":"a@b.c","private_key":"k"}'], 'push_service_account'],
    'service account not json' => [['push_service_account' => 'hello'], 'push_service_account'],
    'apple key not pem' => [['apple_private_key' => 'abc'], 'apple_private_key'],
    'apns key not pem' => [['push_apns_private_key' => 'abc'], 'push_apns_private_key'],
    'apns key id too short' => [['push_apns_key_id' => 'ABC123'], 'push_apns_key_id'],
    'apns team id lowercase' => [['push_apns_team_id' => 'abcde12345'], 'push_apns_team_id'],
    'apns topic not a bundle id' => [['push_apns_topic' => 'qbazaar app'], 'push_apns_topic'],
    'unknown apns environment' => [['push_apns_environment' => 'staging'], 'push_apns_environment'],
    'unknown payment provider' => [['payment_provider' => 'bitcoin'], 'payment_provider'],
    'bad twilio sid' => [['sms_account_sid' => 'nope'], 'sms_account_sid'],
    'unknown sms provider' => [['sms_provider' => 'carrier-pigeon'], 'sms_provider'],
    'infobip url over http' => [['sms_infobip_base_url' => 'http://abc123.api.infobip.com'], 'sms_infobip_base_url'],
    'infobip url with a path' => [['sms_infobip_base_url' => 'https://abc123.api.infobip.com/sms/3/messages'], 'sms_infobip_base_url'],
    'infobip url not a url' => [['sms_infobip_base_url' => 'abc123.api.infobip.com'], 'sms_infobip_base_url'],
    'unknown infobip auth mode' => [['sms_infobip_auth_mode' => 'oauth'], 'sms_infobip_auth_mode'],
    'infobip sender too long' => [['sms_infobip_sender' => 'QBazaarQatar1'], 'sms_infobip_sender'],
    'infobip sender with spaces' => [['sms_infobip_sender' => 'QB azaar'], 'sms_infobip_sender'],
]);

it('accepts well-formed values for every group', function (): void {
    $pem = "-----BEGIN PRIVATE KEY-----\nMIGTAgEA\n-----END PRIVATE KEY-----";

    actingAs($this->admin)->put('/admin/settings', settingsWith([
        'contact_support_email' => 'help@qbazaar.qa',
        'social_youtube' => 'https://youtube.com/@qbazaar',
        'google_ga4_measurement_id' => 'G-ABCD123456',
        'apple_private_key' => $pem,
        'push_service_account' => '{"type":"service_account","project_id":"p","client_email":"x@p.iam.gserviceaccount.com","private_key":"k"}',
        'push_apns_key_id' => 'ABC123DEFG',
        'push_apns_team_id' => 'TEAM123456',
        'push_apns_private_key' => $pem,
        'push_apns_topic' => 'com.qbazaar.app',
        'push_apns_environment' => 'sandbox',
        'sms_account_sid' => 'AC' . str_repeat('a', 32),
        'sms_provider' => 'infobip',
        'sms_infobip_base_url' => 'https://abc123.api.infobip.com',
        'sms_infobip_auth_mode' => 'basic',
        'sms_infobip_sender' => 'QBazaar',
        'payment_provider' => 'tap',
        'payment_mode' => 'live',
    ]))->assertSessionHasNoErrors()->assertRedirect('/admin/settings');

    expect(integrations()->get(IntegrationSetting::PAYMENT_MODE))->toBe('live')
        ->and(integrations()->get(IntegrationSetting::APPLE_PRIVATE_KEY))->toBe($pem)
        ->and(integrations()->get(IntegrationSetting::PUSH_APNS_PRIVATE_KEY))->toBe($pem)
        ->and(integrations()->get(IntegrationSetting::PUSH_APNS_ENVIRONMENT))->toBe('sandbox');
});

it('restarts the workers only when a credential changed', function (): void {
    $this->restarter->shouldReceive('restart')->once();

    actingAs($this->admin)->put('/admin/settings', settingsWith(['contact_phone' => '+97444000000']));
    actingAs($this->admin)->put('/admin/settings', settingsWith(['sms_auth_token' => 'token-value-123456']));
});

it('serves only the public fields on the public endpoint', function (): void {
    foreach ([
        IntegrationSetting::CONTACT_SUPPORT_EMAIL->value => 'help@qbazaar.qa',
        IntegrationSetting::SOCIAL_INSTAGRAM->value => 'https://instagram.com/qbazaar',
        IntegrationSetting::GOOGLE_GA4_MEASUREMENT_ID->value => 'G-ABCD123456',
        IntegrationSetting::TURNSTILE_SITE_KEY->value => '0x4AAAAsite',
    ] as $key => $value) {
        integrations()->put(IntegrationSetting::from($key), $value, $this->admin);
    }
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, SECRET_KEY_VALUE, $this->admin);
    integrations()->put(IntegrationSetting::TURNSTILE_SECRET_KEY, 'turnstile-secret-9999', $this->admin);
    integrations()->put(IntegrationSetting::PAYMENT_MERCHANT_ID, 'merchant-77', $this->admin);

    $response = $this->getJson('/api/v1/settings/public')->assertOk();

    $response->assertJsonPath('data.contact.support_email', 'help@qbazaar.qa')
        ->assertJsonPath('data.social.instagram', 'https://instagram.com/qbazaar')
        ->assertJsonPath('data.analytics.ga4_measurement_id', 'G-ABCD123456')
        ->assertJsonPath('data.antibot.turnstile_site_key', '0x4AAAAsite');

    expect($response->headers->get('Cache-Control'))->toContain('max-age=300');

    $body = $response->getContent();
    expect($body)->not->toContain(SECRET_KEY_VALUE)
        ->not->toContain('turnstile-secret-9999')
        ->not->toContain('merchant-77');
});

it('refreshes the cached public payload after a save', function (): void {
    $this->getJson('/api/v1/settings/public')->assertJsonPath('data.contact.phone', null);

    actingAs($this->admin)->put('/admin/settings', settingsWith(['contact_phone' => '+97444000000']));

    $this->getJson('/api/v1/settings/public')->assertJsonPath('data.contact.phone', '+97444000000');
});

it('overrides config from stored settings and falls back to env when empty', function (): void {
    config([
        'services.twilio.sid' => 'ACenvfallback',
        'services.twilio.token' => 'env-token',
        'services.resend.key' => 'env-resend',
        'services.google.client_ids' => 'env-client.apps.googleusercontent.com',
        'mail.default' => 'log',
    ]);

    integrations()->put(IntegrationSetting::EMAIL_API_KEY, 'db-resend', $this->admin);
    integrations()->put(IntegrationSetting::EMAIL_ENABLED, '1', $this->admin);
    integrations()->put(IntegrationSetting::GOOGLE_CLIENT_ID, 'db-client.apps.googleusercontent.com', $this->admin);

    app(IntegrationConfigApplier::class)->apply();

    expect(config('services.resend.key'))->toBe('db-resend')
        ->and(config('mail.default'))->toBe('resend')
        ->and(config('services.twilio.sid'))->toBe('ACenvfallback')
        ->and(config('services.twilio.token'))->toBe('env-token')
        ->and(config('services.google.client_ids'))->toBe('env-client.apps.googleusercontent.com,db-client.apps.googleusercontent.com');
});

it('hands the stored service account and APNs key to the push providers', function (): void {
    $json = '{"type":"service_account","project_id":"qbazaar-push","client_email":"x@p.iam.gserviceaccount.com","private_key":"k"}';
    $pem = "-----BEGIN PRIVATE KEY-----\nMIGTAgEA\n-----END PRIVATE KEY-----";
    config(['firebase.projects.app.credentials' => null, 'services.apns.environment' => 'production']);

    integrations()->put(IntegrationSetting::PUSH_SERVICE_ACCOUNT, $json, $this->admin);
    integrations()->put(IntegrationSetting::PUSH_APNS_KEY_ID, 'ABC123DEFG', $this->admin);
    integrations()->put(IntegrationSetting::PUSH_APNS_TEAM_ID, 'TEAM123456', $this->admin);
    integrations()->put(IntegrationSetting::PUSH_APNS_PRIVATE_KEY, $pem, $this->admin);
    integrations()->put(IntegrationSetting::PUSH_APNS_ENVIRONMENT, 'sandbox', $this->admin);

    app(IntegrationConfigApplier::class)->apply();

    $push = app(PushConfiguration::class);
    expect(config('firebase.projects.app.credentials'))->toBe($json)
        ->and(config('services.fcm.project_id'))->toBe('qbazaar-push')
        ->and(config('services.apns.key_id'))->toBe('ABC123DEFG')
        ->and(config('services.apns.team_id'))->toBe('TEAM123456')
        ->and(config('services.apns.private_key'))->toBe($pem)
        ->and(config('services.apns.environment'))->toBe('sandbox')
        ->and($push->fcmConfigured())->toBeTrue()
        ->and($push->apnsConfigured())->toBeTrue();
});

it('never renders the stored APNs key', function (): void {
    $pem = "-----BEGIN PRIVATE KEY-----\nMIGTAgEAsecretApnsBody\n-----END PRIVATE KEY-----";
    integrations()->put(IntegrationSetting::PUSH_APNS_PRIVATE_KEY, $pem, $this->admin);

    $html = actingAs($this->admin)->get('/admin/settings')->assertOk()->getContent();

    expect($html)->not->toContain('secretApnsBody')
        ->and(integrations()->masked(IntegrationSetting::PUSH_APNS_PRIVATE_KEY))->toBe('••••');
});

it('does not change the mailer when email is not enabled', function (): void {
    config(['mail.default' => 'log']);
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, 'db-resend', $this->admin);

    app(IntegrationConfigApplier::class)->apply();

    expect(config('mail.default'))->toBe('log');
});

it('reads a changed value after the cache is busted by a save', function (): void {
    integrations()->put(IntegrationSetting::PAYMENT_MODE, 'test', $this->admin);
    expect(integrations()->get(IntegrationSetting::PAYMENT_MODE))->toBe('test');

    integrations()->put(IntegrationSetting::PAYMENT_MODE, 'live', $this->admin);

    expect(integrations()->get(IntegrationSetting::PAYMENT_MODE))->toBe('live');
    Cache::flush();
});

it('sends the test email to the typed address (own address by default) and rate limits the action', function (): void {
    Mail::fake();

    foreach (range(1, 3) as $_) {
        actingAs($this->admin)->post('/admin/settings/test-email', ['test_email' => 'victim@example.com'])
            ->assertRedirect('/admin/settings#email')
            ->assertSessionHas('status');
    }

    actingAs($this->admin)->post('/admin/settings/test-email')->assertStatus(429);

    Mail::assertSentCount(3);
    Mail::assertSent(IntegrationTestMail::class, fn (IntegrationTestMail $mail): bool => $mail->hasTo('victim@example.com') && ! $mail->hasTo($this->admin->email));
});

it('sends the test SMS to the number the admin types and rate limits the action', function (): void {
    $this->mock(IntegrationTester::class)->shouldReceive('sendSms')->with('+97455000001')
        ->andReturn(new SmsMessage(['status' => SmsStatus::SENT]))->times(3);

    foreach (range(1, 3) as $_) {
        actingAs($this->admin)->post('/admin/settings/test-sms', ['test_phone' => '+97455000001'])
            ->assertRedirect('/admin/settings#sms')
            ->assertSessionHas('status');
    }

    actingAs($this->admin)->post('/admin/settings/test-sms', ['test_phone' => '+97455000001'])->assertStatus(429);
});

it('refuses the test SMS without a valid international number', function (string $number): void {
    $this->mock(IntegrationTester::class)->shouldReceive('sendSms')->never();

    actingAs($this->admin)->post('/admin/settings/test-sms', ['test_phone' => $number])->assertSessionHasErrors('test_phone');
})->with(['', '55000001', '+0123456', 'not a number']);

it('sends the test push only to the admin\'s own devices and rate limits the action', function (): void {
    DeviceToken::factory()->create(['user_id' => $this->admin->id, 'platform' => 'android']);
    $this->mock(IntegrationTester::class)->shouldReceive('sendPush')
        ->withArgs(fn (User $user): bool => $user->is($this->admin))
        ->times(3)
        ->andReturn(1);

    foreach (range(1, 3) as $_) {
        actingAs($this->admin)->post('/admin/settings/test-push')
            ->assertRedirect('/admin/settings#push')
            ->assertSessionHas('status', __('admin.integrations.test_push_sent', ['count' => 1]));
    }

    actingAs($this->admin)->post('/admin/settings/test-push')->assertStatus(429);
});

it('refuses the test push when the admin has no signed-in device', function (): void {
    DeviceToken::factory()->create(['platform' => 'android']);
    $this->mock(IntegrationTester::class)->shouldReceive('sendPush')->never();

    actingAs($this->admin)->post('/admin/settings/test-push')
        ->assertRedirect('/admin/settings#push')
        ->assertSessionHasErrors('test_push');
});

it('reports a test push no device received as a failure', function (): void {
    config(['firebase.projects.app.credentials' => null]);
    DeviceToken::factory()->create(['user_id' => $this->admin->id, 'platform' => 'android']);

    actingAs($this->admin)->post('/admin/settings/test-push')
        ->assertRedirect('/admin/settings#push')
        ->assertSessionHasErrors(['test_push' => __('admin.integrations.test_failed')]);
});

it('reports a failed test send without leaking the provider message', function (): void {
    $this->mock(IntegrationTester::class)->shouldReceive('sendSms')->andThrow(new RuntimeException('auth failed for ' . SECRET_KEY_VALUE));

    $this->followingRedirects();
    $response = actingAs($this->admin)->post('/admin/settings/test-sms', ['test_phone' => '+97455000001']);

    expect($response->getContent())->not->toContain(SECRET_KEY_VALUE)
        ->and($response->getContent())->toContain(e(__('admin.integrations.test_failed')));
});

it('never marks a secret field as public', function (): void {
    foreach (IntegrationSetting::cases() as $setting) {
        $definition = $setting->definition();

        expect($definition->secret && $definition->public)->toBeFalse("{$setting->value} is secret and public");
        expect($definition->public)->toBe($setting->publicPath() !== null, "{$setting->value} public flag and path disagree");
    }
});

it('builds the public payload from exactly the fields flagged public', function (): void {
    $expected = collect(IntegrationSetting::cases())
        ->filter(fn (IntegrationSetting $s): bool => $s->definition()->public)
        ->map(fn (IntegrationSetting $s): string => $s->publicPath())
        ->sort()->values()->all();

    $actual = collect(Arr::dot(integrations()->publicPayload()))->keys()->sort()->values()->all();

    expect($actual)->toBe($expected);
});

it('masks multi-line secrets without revealing any characters', function (): void {
    $json = '{"type":"service_account","project_id":"p","client_email":"x@p.iam","private_key":"SECRETKEYEND"}';
    integrations()->put(IntegrationSetting::PUSH_SERVICE_ACCOUNT, $json, $this->admin);

    expect(integrations()->masked(IntegrationSetting::PUSH_SERVICE_ACCOUNT))->toBe('••••');
});

it('treats a secret that cannot be decrypted as unset and falls back to env', function (): void {
    config(['services.twilio.token' => 'env-token']);
    DB::table('integration_settings')->insert([
        'key' => 'sms_auth_token',
        'value' => Crypt::encryptString('old-token'),
        'is_secret' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('integration_settings')->where('key', 'sms_auth_token')->update(['value' => 'not-a-valid-ciphertext']);
    app()->forgetInstance(IntegrationSettings::class);
    Cache::flush();

    expect(integrations()->get(IntegrationSetting::SMS_AUTH_TOKEN))->toBeNull();

    app(IntegrationConfigApplier::class)->apply();

    expect(config('services.twilio.token'))->toBe('env-token');
});

it('logs only the exception class when the overlay fails', function (): void {
    Log::spy();
    $broken = Mockery::mock(IntegrationSettings::class);
    $broken->shouldReceive('get')->andThrow(new RuntimeException('leaked ' . SECRET_KEY_VALUE));

    (new IntegrationConfigApplier($broken, app('config')))->applySafely();

    Log::shouldHaveReceived('warning')->once()->with('integration_settings.overlay_failed', ['exception' => RuntimeException::class]);
});

it('reads the stored rows once however many settings the overlay reads', function (): void {
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, 'db-resend', $this->admin);
    Cache::flush();
    app()->forgetInstance(IntegrationSettings::class);

    DB::enableQueryLog();
    app(IntegrationConfigApplier::class)->apply();
    app(IntegrationConfigApplier::class)->apply();

    expect(DB::getQueryLog())->toHaveCount(1);
});

it('registers the integrations.manage permission through a migration for super_admin only', function (): void {
    Permission::query()->where('name', 'integrations.manage')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migration = require database_path('migrations/2026_10_12_000002_grant_integrations_manage_permission.php');
    $migration->up();
    $migration->up();

    expect(Permission::query()->where('name', 'integrations.manage')->count())->toBe(1)
        ->and(Role::findByName('super_admin', 'web')->hasPermissionTo('integrations.manage'))->toBeTrue()
        ->and(Role::findByName('moderator', 'web')->hasPermissionTo('integrations.manage'))->toBeFalse()
        ->and(Role::findByName('support', 'web')->hasPermissionTo('integrations.manage'))->toBeFalse();
});

it('lists the payment provider options and the read-only dashboard URLs', function (): void {
    $response = actingAs($this->admin)->get('/admin/settings')->assertOk();

    foreach (IntegrationSetting::PAYMENT_PROVIDERS as $provider) {
        $response->assertSee('value="' . $provider . '"', false);
    }

    config(['app.url' => 'https://api.example.test']);
    $response = actingAs($this->admin)->get('/admin/settings')->assertOk();

    $response->assertSee('https://api.example.test/api/v1/payments/webhook', false)->assertSee('readonly', false);
});

it('resolves the native resend mailer once a key is stored', function (): void {
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, 're_test_key_123456', $this->admin);
    app(IntegrationConfigApplier::class)->apply();

    expect(Mail::mailer('resend')->getSymfonyTransport()->__toString())->toStartWith('resend');
});

function saveSmtp(array $overrides = []): void
{
    integrations()->put(IntegrationSetting::EMAIL_PROVIDER, 'smtp', test()->admin);
    foreach (array_merge([
        'EMAIL_SMTP_HOST' => 'smtp-api.infobip.com',
        'EMAIL_SMTP_PORT' => '587',
        'EMAIL_SMTP_ENCRYPTION' => 'tls',
        'EMAIL_SMTP_USERNAME' => 'smtp-user-1234',
        'EMAIL_SMTP_PASSWORD' => 'smtp-pass-secret-9876',
    ], $overrides) as $case => $value) {
        integrations()->put(constant(IntegrationSetting::class . '::' . $case), $value, test()->admin);
    }
}

it('keeps the earlier mailer behaviour while the email provider is automatic', function (): void {
    config(['mail.default' => 'log']);
    app(IntegrationConfigApplier::class)->apply();
    expect(config('mail.default'))->toBe('log');

    integrations()->put(IntegrationSetting::EMAIL_PROVIDER, 'auto', $this->admin);
    integrations()->put(IntegrationSetting::EMAIL_API_KEY, 'db-resend', $this->admin);
    app(IntegrationConfigApplier::class)->apply();
    expect(config('mail.default'))->toBe('log');

    integrations()->put(IntegrationSetting::EMAIL_ENABLED, '1', $this->admin);
    app(IntegrationConfigApplier::class)->apply();
    expect(config('mail.default'))->toBe('resend');
});

it('applies the saved SMTP account to the smtp mailer at runtime', function (): void {
    config(['mail.default' => 'log']);
    saveSmtp();

    app(IntegrationConfigApplier::class)->apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp-api.infobip.com')
        ->and(config('mail.mailers.smtp.port'))->toBe(587)
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.username'))->toBe('smtp-user-1234')
        ->and(config('mail.mailers.smtp.password'))->toBe('smtp-pass-secret-9876')
        ->and(config('mail.mailers.smtp.timeout'))->toBe(10);
});

it('uses implicit TLS for SSL encryption and port 587 when no port is saved', function (): void {
    saveSmtp(['EMAIL_SMTP_ENCRYPTION' => 'ssl', 'EMAIL_SMTP_PORT' => '465']);
    app(IntegrationConfigApplier::class)->apply();
    expect(config('mail.mailers.smtp.scheme'))->toBe('smtps')->and(config('mail.mailers.smtp.port'))->toBe(465);

    integrations()->forget(IntegrationSetting::EMAIL_SMTP_PORT);
    app(IntegrationConfigApplier::class)->apply();
    expect(config('mail.mailers.smtp.port'))->toBe(587);
});

it('lets the owner pick log or resend explicitly', function (string $provider): void {
    integrations()->put(IntegrationSetting::EMAIL_PROVIDER, $provider, $this->admin);
    app(IntegrationConfigApplier::class)->apply();

    expect(config('mail.default'))->toBe($provider);
})->with(['log', 'resend']);

it('rejects invalid SMTP settings', function (array $input, string $field): void {
    actingAs($this->admin)->put('/admin/settings', settingsWith($input))->assertSessionHasErrors("integrations.{$field}");
})->with([
    'host with a scheme' => [['email_smtp_host' => 'https://smtp.example.com'], 'email_smtp_host'],
    'host with spaces' => [['email_smtp_host' => 'smtp example'], 'email_smtp_host'],
    'port zero' => [['email_smtp_port' => '0'], 'email_smtp_port'],
    'port too large' => [['email_smtp_port' => '70000'], 'email_smtp_port'],
    'port not a number' => [['email_smtp_port' => 'abc'], 'email_smtp_port'],
    'unknown encryption' => [['email_smtp_encryption' => 'magic'], 'email_smtp_encryption'],
    'unknown provider' => [['email_provider' => 'pigeon'], 'email_provider'],
    'from address not an email' => [['email_from_address' => 'not-an-email'], 'email_from_address'],
]);

it('saves SMTP settings from the admin, encrypts the password and restarts the workers', function (): void {
    $this->restarter->shouldReceive('restart')->once();

    actingAs($this->admin)->put('/admin/settings', settingsWith([
        'email_provider' => 'smtp',
        'email_smtp_host' => 'smtp-api.infobip.com',
        'email_smtp_port' => '587',
        'email_smtp_encryption' => 'tls',
        'email_smtp_username' => 'smtp-user-1234',
        'email_smtp_password' => 'smtp-pass-secret-9876',
    ]))->assertSessionHasNoErrors()->assertRedirect('/admin/settings');

    $raw = DB::table('integration_settings')->where('key', 'email_smtp_password')->value('value');
    expect($raw)->not->toContain('smtp-pass-secret-9876')
        ->and(integrations()->get(IntegrationSetting::EMAIL_SMTP_PASSWORD))->toBe('smtp-pass-secret-9876')
        ->and(integrations()->get(IntegrationSetting::EMAIL_SMTP_USERNAME))->toBe('smtp-user-1234');
});

it('asks the workers to restart when only the SMS provider changes', function (): void {
    $this->restarter->shouldReceive('restart')->once();

    actingAs($this->admin)->put('/admin/settings', settingsWith(['sms_provider' => 'infobip']))->assertSessionHasNoErrors();
});

it('never shows the stored SMTP username or password again', function (): void {
    saveSmtp();

    actingAs($this->admin)->get('/admin/settings')
        ->assertOk()
        ->assertDontSee('smtp-pass-secret-9876')
        ->assertDontSee('smtp-user-1234')
        ->assertSee('•••• 1234')
        ->assertSee('name="integrations[email_smtp_host]"', false)
        ->assertSee('name="integrations[email_smtp_port]"', false)
        ->assertSee('name="integrations[email_smtp_encryption]"', false)
        ->assertSee('name="integrations[email_provider]"', false);
});

it('shows the mail server reason, without credentials, when the test email fails over SMTP', function (): void {
    saveSmtp();
    app(IntegrationConfigApplier::class)->apply();
    $this->mock(IntegrationTester::class)->shouldReceive('sendEmail')->andThrow(
        new TransportException('Authentication failed for smtp-user-1234 / smtp-pass-secret-9876: 535 rejected'),
    );

    $this->followingRedirects();
    $content = actingAs($this->admin)->post('/admin/settings/test-email')->getContent();

    expect($content)->toContain('535 rejected')
        ->and($content)->not->toContain('smtp-pass-secret-9876')
        ->and($content)->not->toContain('smtp-user-1234');
});

it('sends the test email through the smtp mailer when SMTP is picked', function (): void {
    saveSmtp();
    app(IntegrationConfigApplier::class)->apply();
    config(['mail.mailers.smtp' => ['transport' => 'array']]);
    config(['mail.default' => 'smtp']);

    app(IntegrationTester::class)->sendEmail('admin@example.com');

    expect(Mail::mailer('smtp')->getSymfonyTransport()->messages())->toHaveCount(1);
});

function smtpTransportFor(string $encryption): EsmtpTransport
{
    saveSmtp(['EMAIL_SMTP_ENCRYPTION' => $encryption]);
    app(IntegrationConfigApplier::class)->apply();
    app('mail.manager')->purge('smtp');

    $transport = Mail::mailer('smtp')->getSymfonyTransport();
    assert($transport instanceof EsmtpTransport);

    return $transport;
}

it('refuses to continue without encryption when STARTTLS is chosen', function (): void {
    $transport = smtpTransportFor('tls');

    expect($transport->isTlsRequired())->toBeTrue()
        ->and($transport->isAutoTls())->toBeTrue();
});

it('requires STARTTLS when no encryption has been saved at all', function (): void {
    saveSmtp();
    integrations()->forget(IntegrationSetting::EMAIL_SMTP_ENCRYPTION);
    app(IntegrationConfigApplier::class)->apply();
    app('mail.manager')->purge('smtp');

    $transport = Mail::mailer('smtp')->getSymfonyTransport();

    expect($transport->isTlsRequired())->toBeTrue();
});

it('uses implicit TLS for SSL and does not need STARTTLS on top', function (): void {
    $transport = smtpTransportFor('ssl');

    expect($transport->isTlsRequired())->toBeFalse()
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps');
});

it('sends plain text only when the owner explicitly picks no encryption', function (): void {
    $transport = smtpTransportFor('none');

    expect($transport->isTlsRequired())->toBeFalse()
        ->and($transport->isAutoTls())->toBeFalse();
});

it('labels the no-encryption choice as not recommended in English and Arabic', function (): void {
    expect(__('admin.integrations.options.email_smtp_encryption.none', [], 'en'))->toBe('No encryption (not recommended)')
        ->and(__('admin.integrations.options.email_smtp_encryption.none', [], 'ar'))->toContain('غير موصى به');
});

it('refuses to save the SMTP provider without a host', function (): void {
    actingAs($this->admin)->put('/admin/settings', settingsWith(['email_provider' => 'smtp']))
        ->assertSessionHasErrors('integrations.email_smtp_host');

    expect(integrations()->get(IntegrationSetting::EMAIL_PROVIDER))->toBeNull();
});

it('refuses to clear the host while the SMTP provider is in use', function (): void {
    saveSmtp();

    actingAs($this->admin)->put('/admin/settings', settingsWith(['email_smtp_host' => '']))
        ->assertSessionHasErrors('integrations.email_smtp_host');

    expect(integrations()->get(IntegrationSetting::EMAIL_SMTP_HOST))->toBe('smtp-api.infobip.com');
});

it('accepts the SMTP provider when the host is already saved', function (): void {
    integrations()->put(IntegrationSetting::EMAIL_SMTP_HOST, 'smtp-api.infobip.com', $this->admin);
    $this->restarter->shouldReceive('restart')->once();

    actingAs($this->admin)->put('/admin/settings', settingsWith(['email_provider' => 'smtp']))
        ->assertSessionHasNoErrors();
});
