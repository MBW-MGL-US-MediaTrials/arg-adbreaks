<?php

namespace App\Support;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * Builds the survey resume URL: SURVEY_RETURN_URL with the survey's opaque state appended as ?state=.
 * Outside production an empty SURVEY_RETURN_URL returns to /dev/respondents, which stands in for the survey.
 */
class SurveyReturnUrl
{
    public const string StateParameter = 'state';

    public function for(string $state): string
    {
        $returnUrl = $this->baseUrl();
        $fragment = parse_url($returnUrl, PHP_URL_FRAGMENT);
        $baseUrl = Str::before($returnUrl, '#');
        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        $destination = $baseUrl.$separator.http_build_query([self::StateParameter => $state], '', '&', PHP_QUERY_RFC3986);

        return is_string($fragment) && $fragment !== '' ? "{$destination}#{$fragment}" : $destination;
    }

    private function baseUrl(): string
    {
        $returnUrl = config('survey.return_url');

        if (blank($returnUrl)) {
            abort_if(App::isProduction(), 503, 'The survey return address is not configured. Please contact the study team.');

            return route('dev.respondents.index');
        }

        abort_unless(
            is_string($returnUrl) && filter_var($returnUrl, FILTER_VALIDATE_URL) !== false && parse_url($returnUrl, PHP_URL_SCHEME) === 'https',
            503,
            'The survey return address is invalid. Please contact the study team.',
        );

        return $returnUrl;
    }
}
