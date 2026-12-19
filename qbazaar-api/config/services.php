<?php

declare(strict_types=1);

use App\Services\Sms\DemoRecipientGuard;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        'base_url' => env('RESEND_API_URL', 'https://api.resend.com'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS provider (OTP delivery)
    |--------------------------------------------------------------------------
    |
    | Every SMS goes through App\Services\Sms. An empty driver keeps Twilio
    | when it is configured and otherwise uses the log driver, which only
    | writes a masked entry to the local log (dev mode).
    */
    'sms' => [
        // log | twilio | infobip
        'driver' => env('SMS_DRIVER'),
    ],

    'infobip' => [
        'base_url' => env('INFOBIP_BASE_URL'),
        'auth_mode' => env('INFOBIP_AUTH_MODE', 'api_key'),
        'api_key' => env('INFOBIP_API_KEY'),
        'username' => env('INFOBIP_USERNAME'),
        'password' => env('INFOBIP_PASSWORD'),
        'sender' => env('INFOBIP_SENDER'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Twilio (SMS — OTP delivery)
    |--------------------------------------------------------------------------
    |
    | Used when the SMS provider resolves to Twilio.
    */
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        'from' => env('TWILIO_FROM'),
        'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile (bot protection on public email / SMS senders)
    |--------------------------------------------------------------------------
    |
    | Never enforced under APP_ENV=testing so the suite needs no tokens;
    | tests that cover the check turn it on explicitly with a fake verifier.
    */
    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', false) && env('APP_ENV') !== 'testing',
        'secret' => env('TURNSTILE_SECRET_KEY'),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        'timeout_seconds' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Google / Apple sign-in (id_token audiences)
    |--------------------------------------------------------------------------
    |
    | Comma-separated OAuth client ids whose id_tokens we accept: the web,
    | iOS and Android client ids for Google; the bundle id and Services ID
    | for Apple. An empty list turns that provider off (AUTH_015).
    */
    'google' => [
        'client_ids' => env('GOOGLE_CLIENT_IDS', ''),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // The web client id the browser starts the code flow with (public).
        'web_client_id' => env('GOOGLE_WEB_CLIENT_ID'),
        'ga4_measurement_id' => env('GA4_MEASUREMENT_ID'),
    ],

    'apple' => [
        'client_ids' => env('APPLE_CLIENT_IDS', ''),
        // The Services ID the browser starts Sign in with Apple JS with (public).
        'web_service_id' => env('APPLE_SERVICE_ID'),
        'team_id' => env('APPLE_TEAM_ID'),
        'key_id' => env('APPLE_KEY_ID'),
        'private_key' => env('APPLE_PRIVATE_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Facebook sign-in (access token checked against the Graph API)
    |--------------------------------------------------------------------------
    */
    'facebook' => [
        'app_id' => env('FACEBOOK_APP_ID'),
        'app_secret' => env('FACEBOOK_APP_SECRET'),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v21.0'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Push (FCM, APNs) and the payment gateway
    |--------------------------------------------------------------------------
    |
    | Web and Android pushes go through FCM: kreait reads the service account
    | from firebase.projects.app.credentials (FIREBASE_CREDENTIALS). iOS
    | pushes go straight to APNs with a .p8 token key. No payment integration
    | ships yet (checkout stays cash-only until milestone M7). The admin
    | integration settings (Admin -> Integrations) overlay these values.
    */
    'fcm' => [
        'service_account' => env('FCM_SERVICE_ACCOUNT_JSON'),
        'project_id' => env('FCM_PROJECT_ID'),
    ],

    'apns' => [
        'key_id' => env('APNS_KEY_ID'),
        'team_id' => env('APNS_TEAM_ID'),
        'private_key' => env('APNS_PRIVATE_KEY'),
        'topic' => env('APNS_TOPIC', 'com.qbazaar.app'),
        'environment' => env('APNS_ENVIRONMENT', 'production'),
    ],

    'payment' => [
        'enabled' => false,
        'provider' => env('PAYMENT_PROVIDER', 'generic'),
        'mode' => env('PAYMENT_MODE', 'test'),
        'merchant_id' => env('PAYMENT_MERCHANT_ID'),
        'public_key' => env('PAYMENT_PUBLIC_KEY'),
        'secret_key' => env('PAYMENT_SECRET_KEY'),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
    ],

    // Demo accounts carry made-up addresses and numbers: nothing real is ever
    // delivered to them. Keep this on in production.
    'demo_guard' => [
        'enabled' => DemoRecipientGuard::switchedOn(env('DEMO_DELIVERY_GUARD')),
        'email_domains' => ['demo.qbazaar.qa'],
    ],

];
