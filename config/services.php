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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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


    'telegram' => [
        // Yangi ro'yxatdan o'tganlar haqida xabar boradigan kanal/guruh (bo'sh — o'chiq)
        'signup_chat_id' => env('TELEGRAM_SIGNUP_CHAT_ID'),
    ],

    'sms' => [
        'enabled' => (bool) env('SMS_ENABLED', false),
        'token' => env('SMS_TOKEN', ''),
        'url' => env('SMS_API_URL', 'https://devsms.uz/api/send_sms.php'),
        'from' => env('SMS_FROM', '4546'),
        'timeout' => (int) env('SMS_TIMEOUT', 10),
        'templates' => [
            'otp' => env('SMS_OTP_TEMPLATE', 'AVTO VODIY ilovasiga kirish uchun code: {code}'),
        ],
    ],

];
