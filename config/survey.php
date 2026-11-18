<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Survey return
    |--------------------------------------------------------------------------
    |
    | The HTTPS survey link a respondent returns to after the experience. The
    | survey's opaque state is appended unchanged as ?state=. Outside
    | production an empty value returns to /dev/respondents instead.
    |
    */

    'return_url' => env('SURVEY_RETURN_URL'),

];
