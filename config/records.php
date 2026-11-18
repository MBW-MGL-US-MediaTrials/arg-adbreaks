<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Record folders
    |--------------------------------------------------------------------------
    |
    | Folders that `php artisan record:id` searches, recursively, for existing
    | record IDs before it makes a new one. Both file names and file contents
    | count, so a DOC ID written in a document header is found too.
    |
    */

    'paths' => [
        base_path('docs'),
    ],

];
