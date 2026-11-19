<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\SurveyReturnSettingsCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SurveyReturnSettingsController extends Controller
{
    public function __invoke(Request $request, SurveyReturnSettingsCsv $settings): RedirectResponse
    {
        $values = $request->validateWithBag('surveyReturn', SurveyReturnSettingsCsv::rules());
        $settings->save((int) $values['enabled'], $values['url'] ?? null);

        return redirect(route('dev.index').'#survey-return')->with('survey-return-status', 'Survey return settings saved.');
    }
}
