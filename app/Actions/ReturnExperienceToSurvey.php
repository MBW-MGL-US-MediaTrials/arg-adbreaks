<?php

namespace App\Actions;

use App\Models\MediaExperience;
use App\Support\SurveyReturnUrl;
use Illuminate\Support\Facades\DB;

/**
 * Marks a completed experience returned, once, and builds the survey resume URL from its stored state.
 */
class ReturnExperienceToSurvey
{
    public function __construct(private readonly SurveyReturnUrl $surveyReturnUrl) {}

    public function handle(MediaExperience $experience): string
    {
        return DB::transaction(function () use ($experience): string {
            $locked = MediaExperience::query()->lockForUpdate()->findOrFail($experience->getKey());
            abort_if($locked->returned_at !== null, 410, 'You have already returned to the survey.');
            abort_if($locked->completed_at === null, 409, 'Finish watching before returning to the survey.');
            abort_if(blank($locked->state), 409, 'Your survey return details are missing. Go back to the survey and open the video link again.');

            $destination = $this->surveyReturnUrl->for($locked->state);
            $locked->returned_at = now();
            $locked->save();

            return $destination;
        });
    }
}
