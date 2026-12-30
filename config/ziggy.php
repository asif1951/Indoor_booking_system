<?php

return [
    // Customer er page e shudhu ei route gulo jay: page chhoto thake ar login / admin URL fash hoy na.
    // Public page e notun route() use korle ekhane naam ta add koro.
    'groups' => [
        'public' => ['home', 'about', 'gallery', 'contact'],
        'app'    => ['!super.*', '*'],   // client er panel e super admin er URL jay na
        'super'  => ['super.*'],
    ],

    // route() function app.js er bhitorei ache, HTML e abar pathai na
    'skip-route-function' => true,
];
