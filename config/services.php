<?php

return [

    'postmark' => ['token' => env('POSTMARK_TOKEN')],

    'resend' => ['key' => env('RESEND_KEY')],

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

    'paystack' => [
        // Test key (sk_test_...) for the project; never commit it.
        'secret' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        // When true, checkout is refused unless every body has a subaccount code,
        // so money can never silently settle to the main account.
        'require_split' => (bool) env('PAYSTACK_REQUIRE_SPLIT', true),
    ],

];
