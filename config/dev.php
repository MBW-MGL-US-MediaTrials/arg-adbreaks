<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Development tools
    |--------------------------------------------------------------------------
    |
    | The single registry of pages under /dev. The navigation bar and the
    | /dev overview are both built from this list, in this order. When a tool
    | ships, set its "route" to the tool's route name; until then it is shown
    | as planned and links to its GitHub issue. Every parameterless GET route
    | named "dev.*" must appear here (DevNavigationTest enforces this).
    |
    */

    'admin' => [
        'username' => env('DEV_ADMIN_USERNAME', 'admin'),
        'email' => env('DEV_ADMIN_EMAIL', 'admin@example.test'),
        'password' => env('DEV_ADMIN_PASSWORD'),
    ],

    'tools' => [
        [
            'label' => 'Catalog',
            'description' => 'Browse the Content and Creative synced from Vimeo.',
            'route' => null,
            'issue' => 18,
        ],
        [
            'label' => 'Creative pods',
            'description' => 'Scrub each Content and mark where its Creative pods play.',
            'route' => null,
            'issue' => 25,
        ],
        [
            'label' => 'Test cells',
            'description' => 'Choose the Creatives for each pod position and the pause Creative.',
            'route' => null,
            'issue' => 30,
        ],
        [
            'label' => 'Preview',
            'description' => 'Play a Content with a test cell exactly as a participant sees it.',
            'route' => null,
            'issue' => 33,
        ],
    ],

    'issues_url' => 'https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues',

];
