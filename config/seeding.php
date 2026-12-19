<?php

// Seeder er jonno admin info .env theke ashe (config:cache chalu thakleo kaj kore).
return [
    'admin' => [
        'name'     => env('ADMIN_NAME'),
        'email'    => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
        'role'     => env('ADMIN_ROLE', 'admin'),
    ],
];
