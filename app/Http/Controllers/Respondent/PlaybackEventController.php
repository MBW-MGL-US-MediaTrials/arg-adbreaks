<?php

namespace App\Http\Controllers\Respondent;

use App\Actions\RecordPlaybackEvents;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePlaybackEventsRequest;
use App\Models\MediaExperience;
use Illuminate\Http\JsonResponse;

class PlaybackEventController extends Controller
{
    public function store(StorePlaybackEventsRequest $request, MediaExperience $experience, RecordPlaybackEvents $record): JsonResponse
    {
        $experience = $record->handle($experience, $request->validated());

        return response()->json([
            'last_sequence' => $experience->last_sequence,
            'redirect_url' => $experience->completed_at === null ? null : route('respondent.thank-you', $experience),
        ])->header('Cache-Control', 'no-store');
    }
}
