<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\ExperienceDefaultsCsv;
use App\Support\PlaybackOptions;
use App\Support\SurveyReturnSettingsCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExperienceDefaultsController extends Controller
{
    public function index(ExperienceDefaultsCsv $defaults, SurveyReturnSettingsCsv $surveyReturn): View
    {
        $configuredUrl = config('survey.return_url');

        return view('dev.index', [
            'options' => $defaults->values(),
            'surveyReturn' => $surveyReturn->saved() ?? [
                'enabled' => (int) filled($configuredUrl),
                'url' => filled($configuredUrl) ? $configuredUrl : config('survey.suggested_return_url'),
            ],
        ]);
    }

    public function update(Request $request, ExperienceDefaultsCsv $defaults): RedirectResponse
    {
        $defaults->save($request->validate(PlaybackOptions::rules('sometimes')));

        return redirect(route('dev.index').'#defaults')->with('status', 'Experience defaults saved.');
    }
}
