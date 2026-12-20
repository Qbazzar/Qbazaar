<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Authentication Language Lines
|--------------------------------------------------------------------------
|
| Keys mirror the ErrorCode::messageKey() output (errors.<lowercased.dotted.case>)
| plus a few cross-cutting validation / not_found keys used by the global
| exception handler.
|
*/

return [
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    // Used by Laravel's Password broker; mapped to status codes returned by
    // Password::reset() — must match the constant strings on Password::*.
    'reset' => 'Your password has been reset.',
    'sent' => 'We have emailed your password reset link.',
    'token' => 'This password reset token is invalid.',
    'user' => 'We can\'t find a user with that email address.',

    'mail' => [
        'salutation' => 'Best regards, the Q Bazaar team',
    ],

    'otp' => [
        'sms' => [
            'body' => 'Q Bazaar code: :code. Valid for :minutes min.',
            'device_body' => 'Q Bazaar new-device code: :code. Valid for :minutes min.',
        ],
    ],

    'email_code' => [
        'mail' => [
            'subject' => ':code is your Q Bazaar code',
            'greeting' => 'Hello!',
            'line_code' => 'Your Q Bazaar sign-in code is :code.',
            'line_expires' => 'It expires in :minutes minutes. Never share it with anyone.',
            'line_ignore' => 'If you did not ask for this code, you can ignore this email.',
        ],
    ],

    'device_code' => [
        'mail' => [
            'subject' => ':code is your Q Bazaar new-device code',
            'greeting' => 'Hello!',
            'line_code' => 'Someone is signing in to your Q Bazaar account from a new device. Your code is :code.',
            'line_expires' => 'It expires in :minutes minutes. Never share it with anyone.',
            'line_ignore' => 'If this was not you, do not share the code and change your password.',
        ],
        'channel_unavailable' => 'That way of receiving the code is not available for this account.',
    ],

    'password_reset' => [
        'mail' => [
            'subject' => 'Reset your Q Bazaar password',
            'greeting' => 'Hello!',
            'line_intro' => 'You are receiving this email because we received a password reset request for your account.',
            'action' => 'Reset Password',
            'line_expires' => 'This password reset link will expire in :minutes minutes.',
            'line_ignore' => 'If you did not request a password reset, no further action is required.',
        ],
    ],

    'email_verification' => [
        'mail' => [
            'subject' => 'Verify your Q Bazaar email address',
            'greeting' => 'Hello!',
            'line_intro' => 'Please click the button below to verify your email address.',
            'action' => 'Verify Email Address',
            'line_ignore' => 'If you did not create an account, no further action is required.',
        ],
    ],

    'welcome' => [
        'mail' => [
            'subject' => 'Welcome to Q Bazaar',
            'greeting' => 'Welcome, :name!',
            'line_intro' => 'Thanks for joining Q Bazaar — Qatar\'s classifieds marketplace.',
            'line_verify' => 'Verify your email to unlock the full experience.',
            'action' => 'Verify Email Address',
            'line_ignore' => 'If you did not create this account, you can safely ignore this message.',
        ],
    ],

    'security_alert' => [
        'mail' => [
            'subject' => 'New sign-in to your Q Bazaar account',
            'greeting' => 'Hello :name,',
            'line_intro' => 'We noticed a sign-in to your Q Bazaar account from a new device.',
            'line_device' => 'Device: :device',
            'line_ip' => 'IP address: :ip',
            'line_time' => 'When: :time',
            'line_if_you' => 'If this was you, no action is needed.',
            'line_if_not_you' => 'If this was not you, please reset your password immediately.',
            'action' => 'Reset Password',
        ],
    ],
];
