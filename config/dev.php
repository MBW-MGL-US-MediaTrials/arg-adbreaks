<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Development tools
    |--------------------------------------------------------------------------
    |
    | The single registry of pages under /dev. The portal, navigation bar, and
    | /dev overview are built from this list, in this order. When a tool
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
            'label' => 'Content catalog',
            'description' => 'Browse the Content and Creative synced from Vimeo, and upload each Content thumbnail.',
            'route' => 'dev.catalog.index',
            'issue' => 18,
        ],
        [
            'label' => 'Creative breaks',
            'description' => 'Scrub each Content and mark where its Creative breaks play.',
            'route' => 'dev.creative-breaks.index',
            'issue' => 25,
        ],
        [
            'label' => 'Creative pods',
            'description' => 'Build the ordered runs of Creatives that play together at a Creative break.',
            'route' => 'dev.creative-pods.index',
            'issue' => null,
        ],
        [
            'label' => 'Creative pod lineups',
            'description' => 'Order the Creative pods that play at each break; each test cell chooses one.',
            'route' => 'dev.creative-pod-lineups.index',
            'issue' => null,
        ],
        [
            'label' => 'Pause Creatives',
            'description' => 'Upload the image each test cell shows when a participant pauses.',
            'route' => 'dev.pause-creatives.index',
            'issue' => 29,
        ],
        [
            'label' => 'Standard Pause Creatives for Approval',
            'description' => 'Compare the proposed Ulta Beauty and L\'Oréal Paris pause Creatives and make the approved one live.',
            'route' => 'dev.pause-creative-approval.index',
            'issue' => null,
        ],
        [
            'label' => 'Test cells',
            'description' => 'Choose each test cell\'s pause Creative and Creative pod lineup.',
            'route' => 'dev.test-cells.index',
            'issue' => 30,
        ],
        [
            'label' => 'Preview Content + Test Cell combination',
            'description' => 'Play a Content with its break pods and a test cell\'s pause Creative.',
            'route' => 'dev.schedule-preview.index',
            'issue' => 33,
        ],
        [
            'label' => 'API testing',
            'description' => 'Act as the survey: call Store Media Experience Parameters, follow the entry link, then call Get Media Experience Results.',
            'route' => 'dev.api-testing.index',
            'issue' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Seed data
    |--------------------------------------------------------------------------
    |
    | Approved study setup is committed as ordered CSV files in this directory
    | (decisions 0005 and 0006). Setup tools write these files on every save,
    | and DatabaseSeeder restores them.
    |
    */

    'seed_data_path' => database_path('seeders/data'),

    'pause_creative_image_path' => resource_path('images/pause-creatives'),

    'pause_creative_option_path' => resource_path('images/pause-creative-options'),

    'content_thumbnail_path' => resource_path('images/content-thumbnails'),

    // How long a setup save waits for another save to finish before giving up.
    'seed_lock_timeout_seconds' => 30,

    'issues_url' => 'https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues',

];
