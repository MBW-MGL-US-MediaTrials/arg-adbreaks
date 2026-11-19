<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Survey return
    |--------------------------------------------------------------------------
    |
    | The HTTPS survey link a respondent returns to after the experience. The
    | survey's opaque state is appended unchanged as ?state=. Outside
    | production an empty value returns to /dev/api-testing instead. Saved
    | survey return settings from /dev take precedence over this value.
    |
    */

    'return_url' => env('SURVEY_RETURN_URL'),
    'suggested_return_url' => 'https://selfserve.decipherinc.com/survey/selfserve/909/261112',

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
