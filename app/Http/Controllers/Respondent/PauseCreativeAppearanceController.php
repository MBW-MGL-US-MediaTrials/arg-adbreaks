<?php

namespace App\Http\Controllers\Respondent;

use App\Actions\ReservePauseCreativeAppearance;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePauseCreativeAppearanceRequest;
use App\Support\RespondentSession;
use Illuminate\Http\JsonResponse;

class PauseCreativeAppearanceController extends Controller
{
    public function __invoke(StorePauseCreativeAppearanceRequest $request, RespondentSession $respondentSession, ReservePauseCreativeAppearance $reserve): JsonResponse
    {
        $granted = $reserve->handle($respondentSession->experience($request), $request->validated('page_id'));

        return response()->json(['granted' => $granted])->header('Cache-Control', 'no-store');
    }
}
