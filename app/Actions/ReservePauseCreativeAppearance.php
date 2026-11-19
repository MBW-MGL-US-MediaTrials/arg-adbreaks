<?php

namespace App\Actions;

use App\Models\MediaExperience;
use Illuminate\Support\Facades\DB;

/**
 * Durably counts a pause Creative appearance before the page shows it, so reloading cannot exceed the run's limit.
 */
class ReservePauseCreativeAppearance
{
    public function handle(MediaExperience $experience, string $pageId): bool
    {
        return DB::transaction(function () use ($experience, $pageId): bool {
            $experience = MediaExperience::query()->lockForUpdate()->findOrFail($experience->id);
            abort_unless($experience->active_page_id === $pageId, 409, 'Playback moved to another page. Reload this page to continue.');
            abort_if($experience->completed_at !== null, 409, 'This experience has already finished.');

            if ($experience->pause_creatives_shown >= $experience->pause_creative_limit) {
                return false;
            }

            $experience->increment('pause_creatives_shown');

            return true;
        });
    }
}
