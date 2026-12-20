<?php

declare(strict_types=1);

namespace App\Enums;

use App\Rules\ValidQatarIban;
use App\Services\Settings\IntegrationField;
use App\Services\Settings\ServiceAccountJsonRule;

/**
 * Registry of the admin-editable integration settings (contact details and
 * third-party credentials, including the SMTP account). Infrastructure
 * secrets (APP_KEY, DB, Redis, storage, search) deliberately stay in .env and
 * are not listed.
 */
enum IntegrationSetting: string
{
    case CONTACT_SUPPORT_EMAIL = 'contact_support_email';
    case CONTACT_PHONE = 'contact_phone';
    case CONTACT_WHATSAPP = 'contact_whatsapp';
    case CONTACT_ADDRESS_AR = 'contact_address_ar';
    case CONTACT_ADDRESS_EN = 'contact_address_en';
    case CONTACT_HOURS_AR = 'contact_hours_ar';
    case CONTACT_HOURS_EN = 'contact_hours_en';
    case SOCIAL_INSTAGRAM = 'social_instagram';
    case SOCIAL_X = 'social_x';
    case SOCIAL_FACEBOOK = 'social_facebook';
    case SOCIAL_TIKTOK = 'social_tiktok';
    case SOCIAL_SNAPCHAT = 'social_snapchat';
    case SOCIAL_YOUTUBE = 'social_youtube';
    case SOCIAL_LINKEDIN = 'social_linkedin';

    case EMAIL_PROVIDER = 'email_provider';
    case EMAIL_ENABLED = 'email_enabled';
    case EMAIL_API_KEY = 'email_api_key';
    case EMAIL_FROM_ADDRESS = 'email_from_address';
    case EMAIL_FROM_NAME = 'email_from_name';
    case EMAIL_REPLY_TO = 'email_reply_to';
    case EMAIL_SMTP_HOST = 'email_smtp_host';
    case EMAIL_SMTP_PORT = 'email_smtp_port';
    case EMAIL_SMTP_ENCRYPTION = 'email_smtp_encryption';
    case EMAIL_SMTP_USERNAME = 'email_smtp_username';
    case EMAIL_SMTP_PASSWORD = 'email_smtp_password';
    case RESEND_INBOX_ID = 'resend_inbox_id';
    case RESEND_WEBHOOK_SECRET = 'resend_webhook_secret';

    case SMS_PROVIDER = 'sms_provider';
    case SMS_ACCOUNT_SID = 'sms_account_sid';
    case SMS_AUTH_TOKEN = 'sms_auth_token';
    case SMS_MESSAGING_SERVICE_SID = 'sms_messaging_service_sid';
    case SMS_FROM_NUMBER = 'sms_from_number';
    case SMS_INFOBIP_BASE_URL = 'sms_infobip_base_url';
    case SMS_INFOBIP_AUTH_MODE = 'sms_infobip_auth_mode';
    case SMS_INFOBIP_API_KEY = 'sms_infobip_api_key';
    case SMS_INFOBIP_USERNAME = 'sms_infobip_username';
    case SMS_INFOBIP_PASSWORD = 'sms_infobip_password';
    case SMS_INFOBIP_SENDER = 'sms_infobip_sender';

    case GOOGLE_CLIENT_ID = 'google_client_id';
    case GOOGLE_CLIENT_SECRET = 'google_client_secret';
    case GOOGLE_GA4_MEASUREMENT_ID = 'google_ga4_measurement_id';

    case APPLE_SERVICE_ID = 'apple_service_id';
    case APPLE_TEAM_ID = 'apple_team_id';
    case APPLE_KEY_ID = 'apple_key_id';
    case APPLE_PRIVATE_KEY = 'apple_private_key';

    case FACEBOOK_APP_ID = 'facebook_app_id';
    case FACEBOOK_APP_SECRET = 'facebook_app_secret';

    case PUSH_SERVICE_ACCOUNT = 'push_service_account';
    case PUSH_APNS_KEY_ID = 'push_apns_key_id';
    case PUSH_APNS_TEAM_ID = 'push_apns_team_id';
    case PUSH_APNS_PRIVATE_KEY = 'push_apns_private_key';
    case PUSH_APNS_TOPIC = 'push_apns_topic';
    case PUSH_APNS_ENVIRONMENT = 'push_apns_environment';

    case TURNSTILE_ENABLED = 'turnstile_enabled';
    case TURNSTILE_SITE_KEY = 'turnstile_site_key';
    case TURNSTILE_SECRET_KEY = 'turnstile_secret_key';

    case PAYMENT_ENABLED = 'payment_enabled';
    case PAYMENT_PROVIDER = 'payment_provider';
    case PAYMENT_MODE = 'payment_mode';
    case PAYMENT_MERCHANT_ID = 'payment_merchant_id';
    case PAYMENT_PUBLIC_KEY = 'payment_public_key';
    case PAYMENT_SECRET_KEY = 'payment_secret_key';
    case PAYMENT_WEBHOOK_SECRET = 'payment_webhook_secret';

    case BANK_NAME = 'bank_name';
    case BANK_BENEFICIARY = 'bank_beneficiary';
    case BANK_IBAN = 'bank_iban';
    case BANK_SWIFT = 'bank_swift';
    case BANK_NOTE_AR = 'bank_note_ar';
    case BANK_NOTE_EN = 'bank_note_en';

    /** Production for App Store and TestFlight builds, sandbox for development builds. */
    public const array APNS_ENVIRONMENTS = ['production', 'sandbox'];

    /** "auto" keeps the current behaviour: Resend when switched on, otherwise the .env mailer. */
    public const array EMAIL_PROVIDERS = ['auto', 'resend', 'smtp', 'log'];

    public const array SMTP_ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /** "auto" keeps Twilio when it is configured and logs otherwise. */
    public const array SMS_PROVIDERS = ['auto', 'twilio', 'infobip', 'log'];

    public const array INFOBIP_AUTH_MODES = ['api_key', 'basic'];

    public const array PAYMENT_PROVIDERS = ['generic', 'skipcash', 'dibsy', 'tap', 'qpay', 'paytabs', 'other'];

    public function definition(): IntegrationField
    {
        $text = IntegrationFieldKind::TEXT;

        return match ($this) {
            self::CONTACT_SUPPORT_EMAIL => IntegrationField::plain(IntegrationGroup::CONTACT, IntegrationFieldKind::EMAIL, public: true),
            self::CONTACT_PHONE, self::CONTACT_WHATSAPP => IntegrationField::plain(IntegrationGroup::CONTACT, IntegrationFieldKind::PHONE, public: true),
            self::CONTACT_ADDRESS_AR, self::CONTACT_ADDRESS_EN, self::CONTACT_HOURS_AR, self::CONTACT_HOURS_EN => IntegrationField::plain(IntegrationGroup::CONTACT, $text, public: true),
            self::SOCIAL_INSTAGRAM, self::SOCIAL_X, self::SOCIAL_FACEBOOK, self::SOCIAL_TIKTOK,
            self::SOCIAL_SNAPCHAT, self::SOCIAL_YOUTUBE, self::SOCIAL_LINKEDIN => IntegrationField::plain(IntegrationGroup::CONTACT, IntegrationFieldKind::URL, public: true),

            self::EMAIL_PROVIDER => IntegrationField::select(IntegrationGroup::EMAIL, self::EMAIL_PROVIDERS),
            self::EMAIL_ENABLED => IntegrationField::toggle(IntegrationGroup::EMAIL)->visibleWhen(['email_provider' => ['auto', 'resend']]),
            self::EMAIL_API_KEY => IntegrationField::secret(IntegrationGroup::EMAIL)->visibleWhen(['email_provider' => ['auto', 'resend']]),
            self::EMAIL_FROM_ADDRESS, self::EMAIL_REPLY_TO => IntegrationField::plain(IntegrationGroup::EMAIL, IntegrationFieldKind::EMAIL),
            self::EMAIL_SMTP_HOST => IntegrationField::plain(IntegrationGroup::EMAIL, $text, rules: ['regex:/^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/'])->visibleWhen(['email_provider' => ['smtp']]),
            self::EMAIL_SMTP_PORT => IntegrationField::plain(IntegrationGroup::EMAIL, $text, rules: ['regex:/^([1-9]\d{0,3}|[1-5]\d{4}|6[0-4]\d{3}|65[0-4]\d{2}|655[0-2]\d|6553[0-5])$/'])->visibleWhen(['email_provider' => ['smtp']]),
            self::EMAIL_SMTP_ENCRYPTION => IntegrationField::select(IntegrationGroup::EMAIL, self::SMTP_ENCRYPTIONS)->visibleWhen(['email_provider' => ['smtp']]),
            self::EMAIL_SMTP_USERNAME, self::EMAIL_SMTP_PASSWORD => IntegrationField::secret(IntegrationGroup::EMAIL)->visibleWhen(['email_provider' => ['smtp']]),
            self::EMAIL_FROM_NAME => IntegrationField::plain(IntegrationGroup::EMAIL, $text),
            // The Inbox ID (or the inbox address) shown in Resend; not a secret.
            self::RESEND_INBOX_ID => IntegrationField::plain(IntegrationGroup::EMAIL, $text, rules: ['regex:/^[A-Za-z0-9@._+-]{1,255}$/'])->visibleWhen(['email_provider' => ['auto', 'resend']]),
            // Svix signing secret of the inbox webhook; without it the webhook route stays closed.
            self::RESEND_WEBHOOK_SECRET => IntegrationField::secret(IntegrationGroup::EMAIL)->visibleWhen(['email_provider' => ['auto', 'resend']]),

            self::SMS_PROVIDER => IntegrationField::select(IntegrationGroup::SMS, self::SMS_PROVIDERS),
            self::SMS_ACCOUNT_SID => IntegrationField::secret(IntegrationGroup::SMS, rules: ['regex:/^AC[0-9a-fA-F]{32}$/'])->visibleWhen(['sms_provider' => ['auto', 'twilio']]),
            self::SMS_AUTH_TOKEN => IntegrationField::secret(IntegrationGroup::SMS)->visibleWhen(['sms_provider' => ['auto', 'twilio']]),
            self::SMS_MESSAGING_SERVICE_SID => IntegrationField::plain(IntegrationGroup::SMS, $text, rules: ['regex:/^MG[0-9a-fA-F]{32}$/'])->visibleWhen(['sms_provider' => ['auto', 'twilio']]),
            self::SMS_FROM_NUMBER => IntegrationField::plain(IntegrationGroup::SMS, IntegrationFieldKind::PHONE)->visibleWhen(['sms_provider' => ['auto', 'twilio']]),
            // The account's own API host (https://xxxxx.api.infobip.com): scheme and host only.
            self::SMS_INFOBIP_BASE_URL => IntegrationField::plain(IntegrationGroup::SMS, IntegrationFieldKind::URL, rules: ['regex:#^https://[A-Za-z0-9.-]+(:\d+)?/?$#'])->visibleWhen(['sms_provider' => ['infobip']]),
            self::SMS_INFOBIP_AUTH_MODE => IntegrationField::select(IntegrationGroup::SMS, self::INFOBIP_AUTH_MODES)->visibleWhen(['sms_provider' => ['infobip']]),
            self::SMS_INFOBIP_API_KEY => IntegrationField::secret(IntegrationGroup::SMS)->visibleWhen(['sms_provider' => ['infobip'], 'sms_infobip_auth_mode' => ['api_key']]),
            self::SMS_INFOBIP_USERNAME, self::SMS_INFOBIP_PASSWORD => IntegrationField::secret(IntegrationGroup::SMS)->visibleWhen(['sms_provider' => ['infobip'], 'sms_infobip_auth_mode' => ['basic']]),
            // Alphanumeric sender ID (max 11) or a number.
            self::SMS_INFOBIP_SENDER => IntegrationField::plain(IntegrationGroup::SMS, $text, rules: ['regex:/^([A-Za-z0-9]{1,11}|\+?[1-9]\d{6,14})$/'])->visibleWhen(['sms_provider' => ['infobip']]),

            self::GOOGLE_CLIENT_ID => IntegrationField::plain(IntegrationGroup::GOOGLE, $text),
            self::GOOGLE_CLIENT_SECRET => IntegrationField::secret(IntegrationGroup::GOOGLE),
            self::GOOGLE_GA4_MEASUREMENT_ID => IntegrationField::plain(IntegrationGroup::GOOGLE, $text, public: true, rules: ['regex:/^G-[A-Z0-9]{4,20}$/']),

            self::APPLE_SERVICE_ID, self::APPLE_TEAM_ID, self::APPLE_KEY_ID => IntegrationField::plain(IntegrationGroup::APPLE, $text),
            self::FACEBOOK_APP_ID => IntegrationField::plain(IntegrationGroup::FACEBOOK, $text),
            self::FACEBOOK_APP_SECRET => IntegrationField::secret(IntegrationGroup::FACEBOOK),
            self::APPLE_PRIVATE_KEY => IntegrationField::secret(IntegrationGroup::APPLE, IntegrationFieldKind::TEXTAREA, ['regex:/-----BEGIN PRIVATE KEY-----.+-----END PRIVATE KEY-----/s']),

            self::PUSH_SERVICE_ACCOUNT => IntegrationField::secret(IntegrationGroup::PUSH, IntegrationFieldKind::TEXTAREA, [new ServiceAccountJsonRule]),
            self::PUSH_APNS_KEY_ID, self::PUSH_APNS_TEAM_ID => IntegrationField::plain(IntegrationGroup::PUSH, $text, rules: ['regex:/^[A-Z0-9]{10}$/']),
            self::PUSH_APNS_PRIVATE_KEY => IntegrationField::secret(IntegrationGroup::PUSH, IntegrationFieldKind::TEXTAREA, ['regex:/-----BEGIN PRIVATE KEY-----.+-----END PRIVATE KEY-----/s']),
            self::PUSH_APNS_TOPIC => IntegrationField::plain(IntegrationGroup::PUSH, $text, rules: ['regex:/^[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/']),
            self::PUSH_APNS_ENVIRONMENT => IntegrationField::select(IntegrationGroup::PUSH, self::APNS_ENVIRONMENTS),

            self::TURNSTILE_ENABLED => IntegrationField::toggle(IntegrationGroup::ANTIBOT, public: true),
            self::TURNSTILE_SITE_KEY => IntegrationField::plain(IntegrationGroup::ANTIBOT, $text, public: true),
            self::TURNSTILE_SECRET_KEY => IntegrationField::secret(IntegrationGroup::ANTIBOT),

            self::PAYMENT_ENABLED => IntegrationField::toggle(IntegrationGroup::PAYMENT),
            self::PAYMENT_PROVIDER => IntegrationField::select(IntegrationGroup::PAYMENT, self::PAYMENT_PROVIDERS),
            self::PAYMENT_MODE => IntegrationField::select(IntegrationGroup::PAYMENT, ['test', 'live']),
            self::PAYMENT_MERCHANT_ID, self::PAYMENT_PUBLIC_KEY => IntegrationField::plain(IntegrationGroup::PAYMENT, $text),
            self::PAYMENT_SECRET_KEY, self::PAYMENT_WEBHOOK_SECRET => IntegrationField::secret(IntegrationGroup::PAYMENT),

            // Plain on purpose: sellers see these. The group is restricted and every change is audited instead.
            self::BANK_NAME, self::BANK_BENEFICIARY, self::BANK_NOTE_AR, self::BANK_NOTE_EN => IntegrationField::plain(IntegrationGroup::BANK, $text),
            self::BANK_IBAN => IntegrationField::plain(IntegrationGroup::BANK, $text, rules: [new ValidQatarIban]),
            self::BANK_SWIFT => IntegrationField::plain(IntegrationGroup::BANK, $text, rules: ['regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/']),
        };
    }

    /**
     * Where a public setting sits in the public API payload. Null for any
     * setting that is not public.
     */
    public function publicPath(): ?string
    {
        return match ($this) {
            self::CONTACT_SUPPORT_EMAIL => 'contact.support_email',
            self::CONTACT_PHONE => 'contact.phone',
            self::CONTACT_WHATSAPP => 'contact.whatsapp',
            self::CONTACT_ADDRESS_AR => 'contact.address.ar',
            self::CONTACT_ADDRESS_EN => 'contact.address.en',
            self::CONTACT_HOURS_AR => 'contact.working_hours.ar',
            self::CONTACT_HOURS_EN => 'contact.working_hours.en',
            self::SOCIAL_INSTAGRAM => 'social.instagram',
            self::SOCIAL_X => 'social.x',
            self::SOCIAL_FACEBOOK => 'social.facebook',
            self::SOCIAL_TIKTOK => 'social.tiktok',
            self::SOCIAL_SNAPCHAT => 'social.snapchat',
            self::SOCIAL_YOUTUBE => 'social.youtube',
            self::SOCIAL_LINKEDIN => 'social.linkedin',
            self::GOOGLE_GA4_MEASUREMENT_ID => 'analytics.ga4_measurement_id',
            self::TURNSTILE_ENABLED => 'antibot.turnstile_enabled',
            self::TURNSTILE_SITE_KEY => 'antibot.turnstile_site_key',
            default => null,
        };
    }

    /**
     * @return list<self>
     */
    public static function forGroup(IntegrationGroup $group): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $setting): bool => $setting->definition()->group === $group,
        ));
    }
}
