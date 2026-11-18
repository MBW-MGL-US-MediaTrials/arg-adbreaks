<?php

namespace App\Support;

use App\Models\MediaExperience;
use Illuminate\Http\Request;

/**
 * Keeps the respondent's current experience in the browser session, so participant URLs carry no IDs.
 */
class RespondentSession
{
    public const string Key = 'respondent_experience_id';

    public function start(Request $request, MediaExperience $experience): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::Key, $experience->getKey());
    }

    public function experience(Request $request): MediaExperience
    {
        $experienceId = $request->session()->get(self::Key);
        $experience = is_string($experienceId) ? MediaExperience::query()->find($experienceId) : null;
        abort_if($experience === null || $experience->returned_at !== null, 404, 'Open the video link from your survey to start.');

        return $experience;
    }

    public function end(Request $request): void
    {
        $request->session()->forget(self::Key);
    }
}
