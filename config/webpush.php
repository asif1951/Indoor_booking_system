<?php

return [
    /*
    | Web Push (VAPID). Keys .env e thake (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY).
    | php artisan webpush:keys diye notun key banano jay.
    */
    'public_key'  => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    // https URL ba mailto: — personal email dewar dorkar nai
    'subject'     => env('VAPID_SUBJECT', env('APP_URL', 'https://localhost')),
];
