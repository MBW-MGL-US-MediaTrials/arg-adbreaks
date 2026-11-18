<?php

namespace App\Http\Controllers\Respondent;

use App\Actions\ReturnExperienceToSurvey;
use App\Http\Controllers\Controller;
use App\Support\RespondentSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SurveyReturnController extends Controller
{
    /**
     * Send the respondent whose experience is in the session back to the survey, once.
     */
    public function __invoke(Request $request, RespondentSession $respondentSession, ReturnExperienceToSurvey $returnToSurvey): RedirectResponse
    {
        $destination = $returnToSurvey->handle($respondentSession->experience($request));
        $respondentSession->end($request);

        return redirect()->away($destination, 303)->header('Cache-Control', 'no-store');
    }
}
