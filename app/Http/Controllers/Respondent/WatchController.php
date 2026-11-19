<?php

namespace App\Http\Controllers\Respondent;

use App\Actions\ResolveCreativeSchedule;
use App\Http\Controllers\Controller;
use App\MediaAssetKind;
use App\Models\MediaExperience;
use App\Support\PlaybackOptions;
use App\Support\RespondentSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WatchController extends Controller
{
    /**
     * The survey's respondent ID parameter in the entry link: /experience?uuid={respondent_id}&state={state}.
     */
    public const string RespondentParameter = 'uuid';

    public function __construct(private readonly RespondentSession $respondentSession) {}

    public function show(Request $request, ResolveCreativeSchedule $resolveSchedule): Response|RedirectResponse
    {
        if ($request->query->has(self::RespondentParameter)) {
            return $this->enter($request);
        }

        $experience = $this->respondentSession->experience($request);

        if ($experience->completed_at !== null) {
            return response()->view('respondent.finished')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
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
            'pauseCreativeRemaining' => max(0, $experience->pause_creative_limit - $experience->pause_creatives_shown),
            'pausePromptEnabled' => $experience->prompt && $experience->pause_creatives_shown === 0,
            'continueAfterMs' => PlaybackOptions::ContinueAfterMs,
            'autoRedirect' => (bool) config('survey.auto_redirect'),
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Matches the survey's respondent to their newest experience that has not returned, keeps the survey
     * state for the return, and redirects to the same page without IDs in the address.
     */
    private function enter(Request $request): RedirectResponse
    {
        $respondentId = $request->query(self::RespondentParameter);
        $state = $request->query('state');
        abort_unless(is_string($respondentId) && trim($respondentId) !== '' && mb_strlen($respondentId) <= 200, 422, 'The respondent ID in this link is invalid.');
        if ($request->query->has('state')) {
            abort_unless(is_string($state) && filled($state) && mb_strlen($state) <= 2048, 422, 'The survey state in this link is invalid.');
        }

        $this->respondentSession->end($request);
        $experience = MediaExperience::query()
            ->where('respondent_id', $respondentId)
            ->whereNull('returned_at')
            ->orderByDesc('id')
            ->first();
        abort_if($experience === null, 404, 'We could not find your video. Go back to the survey and try again.');
        if ($state !== null) {
            $experience->update(['state' => $state]);
        }

        $this->respondentSession->start($request, $experience);

        return redirect()->route('respondent.experience', status: 303)->header('Cache-Control', 'no-store');
    }
}
