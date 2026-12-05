<?php

return [
    'hourly_fee'         => (int) env('MARKET_HOURLY_FEE', 30),
    'default_state_rate' => 25,
    'state_rates'        => [
        'Lagos'  => 50,
        'Rivers' => 40,
        'FCT'    => 40,
    ],
    'durations'   => [24, 48, 72],
    'min_deposit' => 100,
    'paystack_secret' => env('PAYSTACK_SECRET_KEY'),

    'states' => [
        'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno',
        'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT', 'Gombe', 'Imo',
        'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa',
        'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba',
        'Yobe', 'Zamfara',
    ],
];