<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Survey return
    |--------------------------------------------------------------------------
    |
    | The HTTPS survey link a respondent returns to after the experience. The
    | survey's opaque state is appended unchanged as ?state=. Outside
    | production an empty value returns to /dev/api-testing instead.
    |
    */

    'return_url' => env('SURVEY_RETURN_URL'),

    /*
    |--------------------------------------------------------------------------
    | Automatic return
    |--------------------------------------------------------------------------
    |
    | As in VideoAmp: false shows Continue once the completion trigger is
    | reached; true saves the final playback data and returns to the survey
    | through the same protected form without a click.
    |
    */

    'auto_redirect' => (bool) env('SURVEY_AUTO_REDIRECT', false),

];
