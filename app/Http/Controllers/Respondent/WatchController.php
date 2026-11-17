<?php

namespace App\Http\Controllers\Respondent;

use App\Actions\ResolveCreativeSchedule;
use App\Http\Controllers\Controller;
use App\MediaAssetKind;
use App\Models\MediaExperience;
use App\Support\PlaybackOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WatchController extends Controller
{
    public function show(MediaExperience $experience, ResolveCreativeSchedule $resolveSchedule): Response|RedirectResponse
    {
        if ($experience->completed_at !== null) {
            return redirect()->route('respondent.thank-you', $experience);
        }

        abort_if($experience->content === null || $experience->content->kind !== MediaAssetKind::Content || $experience->testCell === null, 409, 'This experience is no longer configured. Please contact the study team.');
        $schedule = $resolveSchedule->handle($experience->content, $experience->testCell);
        $experience = DB::transaction(function () use ($experience): MediaExperience {
            $locked = MediaExperience::query()->lockForUpdate()->findOrFail($experience->id);
            abort_if($locked->completed_at !== null, 409, 'This experience has already finished. Reload the page.');
            $locked->active_page_id = (string) Str::ulid();
            $locked->last_sequence = 0;
            $locked->page_elapsed_ms = 0;
            $locked->page_content_ms = 0;
            $locked->page_pause_visible_ms = 0;
            $locked->save();

            return $locked->refresh();
        });

        return response()->view('respondent.watch', [
            'experience' => $experience,
            'schedule' => $schedule,
            'continueAfterMs' => PlaybackOptions::ContinueAfterMs,
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function thankYou(MediaExperience $experience): Response
    {
        abort_if($experience->completed_at === null, 409, 'Finish playback with Continue before opening the results.');

        return response()->view('respondent.thank-you', [
            'experience' => $experience,
            'eventCount' => $experience->events()->count(),
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
