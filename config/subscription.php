<?php

use App\Modules\Subscription\Providers\MidtransSubscriptionPaymentProvider;

return [
    'provider' => env('SUBSCRIPTION_PAYMENT_PROVIDER', 'midtrans'),
    'providers' => [
        'midtrans' => MidtransSubscriptionPaymentProvider::class,
    ],
    'midtrans' => [
        'environment' => env('MIDTRANS_ENVIRONMENT', 'sandbox'),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'signature_secret_key' => env('MIDTRANS_SIGNATURE_SECRET_KEY'),
        'timeout' => (int) env('MIDTRANS_TIMEOUT', 10),
    ],
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 0),
];
