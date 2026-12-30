<?php

return [
    // "sandbox" or "production"
    'environment' => env('MPESA_ENV', 'sandbox'),

    'consumer_key' => env('MPESA_CONSUMER_KEY'),
    'consumer_secret' => env('MPESA_CONSUMER_SECRET'),

    'stk' => [
        // Paybill number, or the store number when collecting to a till.
        'shortcode' => env('MPESA_SHORTCODE'),
        'passkey' => env('MPESA_PASSKEY'),
        // "paybill" or "till"
        'type' => env('MPESA_TYPE', 'paybill'),
        // Only for tills: the till number that receives the money.
        'till' => env('MPESA_TILL'),
    ],

    'c2b' => [
        'shortcode' => env('MPESA_C2B_SHORTCODE', env('MPESA_SHORTCODE')),
        // Applied by Safaricom when your validation URL is unreachable: "Completed" or "Cancelled".
        'response_type' => env('MPESA_C2B_RESPONSE_TYPE', 'Completed'),
        // A class implementing Contracts\C2bValidator, or null to accept every payment.
        'validator' => null,
    ],

    // Signs callback URLs. Use a long random string and do not change it while payments are pending.
    'callback_secret' => env('MPESA_CALLBACK_SECRET'),

    // Public HTTPS address of your app, without a trailing slash.
    'callback_base_url' => env('MPESA_CALLBACK_BASE_URL', env('APP_URL')),

    // Safaricom rejects some callback URLs containing words such as "mpesa", so avoid them here.
    'route_prefix' => env('MPESA_ROUTE_PREFIX', 'payments/callback'),

    'timeout' => 20,

    'reconcile' => [
        // Give the callback this long to arrive before asking Daraja.
        'after_seconds' => 90,
        // Flag a payment for a person to check if it is still unresolved after this long.
        'review_after_minutes' => 60,
    ],
];
