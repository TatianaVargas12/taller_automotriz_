<?php

declare(strict_types=1);

return [
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o'),
        'timeout' => (int) env('AI_TIMEOUT_SECONDS', 30),
    ],

    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
    ],
];
