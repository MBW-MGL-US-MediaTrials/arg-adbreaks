<?php

namespace App\Http\Controllers\Respondent;

use App\Actions\RecordPlaybackEvents;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePlaybackEventsRequest;
use App\Support\RespondentSession;
use Illuminate\Http\JsonResponse;

class PlaybackEventController extends Controller
{
    public function store(StorePlaybackEventsRequest $request, RespondentSession $respondentSession, RecordPlaybackEvents $record): JsonResponse
    {
        $experience = $record->handle($respondentSession->experience($request), $request->validated());

        return response()->json([
            'last_sequence' => $experience->last_sequence,
            'completed' => $experience->completed_at !== null,
        ])->header('Cache-Control', 'no-store');
    }
}
