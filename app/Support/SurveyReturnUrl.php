<?php

namespace App\Support;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

class SurveyReturnUrl
{
    public const string StateParameter = 'state';

    public function __construct(private readonly SurveyReturnSettingsCsv $settings) {}

    public function for(?string $state): string
    {
        $returnUrl = $this->baseUrl();
        if (blank($state) || $returnUrl === route('respondent.complete')) {
            return $returnUrl;
        }

        $fragment = parse_url($returnUrl, PHP_URL_FRAGMENT);
        $baseUrl = Str::before($returnUrl, '#');
        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        $destination = $baseUrl.$separator.http_build_query([self::StateParameter => $state], '', '&', PHP_QUERY_RFC3986);

        return is_string($fragment) && $fragment !== '' ? "{$destination}#{$fragment}" : $destination;
    }

    private function baseUrl(): string
    {
        $saved = $this->settings->saved();
        if ($saved !== null && ! $saved['enabled']) {
            return route(App::isProduction() ? 'respondent.complete' : 'dev.api-testing.index');
        }

        $returnUrl = $saved === null ? config('survey.return_url') : $saved['url'];
        if ($saved === null && blank($returnUrl)) {
            abort_if(App::isProduction(), 503, 'The survey return address is not configured. Please contact the study team.');

            return route('dev.api-testing.index');
        }

        abort_unless(
            SurveyReturnSettingsCsv::isHttpsUrl($returnUrl),
            503,
            'The survey return address is invalid. Please contact the study team.',
        );

        return $returnUrl;
    }
}
