<?php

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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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
    | Meta WhatsApp Cloud API (official). OTPs are delivered with an approved
    | "Authentication" category template that has a one-tap / copy-code button.
    | driver: "meta" sends for real; "log" writes the code to the log and is
    | refused in production.
    */
    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'meta'),
        // Full base incl. version, e.g. https://graph.facebook.com/v21.0
        'api_url' => env('WHATSAPP_API_URL', 'https://graph.facebook.com/v21.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'otp_template' => env('WHATSAPP_OTP_TEMPLATE'),
        'otp_language' => env('WHATSAPP_OTP_TEMPLATE_LANG', 'en_US'),
        // true when the template has a copy-code / one-tap button (Authentication templates do)
        'otp_has_button' => filter_var(env('WHATSAPP_OTP_HAS_BUTTON', true), FILTER_VALIDATE_BOOL),
        // Utility template for "activate your account" (zwork_billing_account_activate): body {{1}} = name,
        // {{2}} = who added them, {{3}} = role, {{4}} = days the link works (number only),
        // URL button = <APP_URL>/activate/{{1}} (the app fills in the one-time token).
        'activation_template' => env('WHATSAPP_ACTIVATION_TEMPLATE'),
        'activation_language' => env('WHATSAPP_ACTIVATION_TEMPLATE_LANG', 'en_US'),
        'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '91'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 10),
    ],

];
