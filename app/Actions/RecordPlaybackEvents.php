<?php

namespace App\Actions;

use App\Models\MediaExperience;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPlaybackEvents
{
    /** @param array{page_id: string, complete?: bool, events: list<array<string, mixed>>} $data */
    public function handle(MediaExperience $experience, array $data): MediaExperience
    {
        return DB::transaction(function () use ($experience, $data): MediaExperience {
            $experience = MediaExperience::query()->lockForUpdate()->findOrFail($experience->id);
            abort_unless($experience->active_page_id === $data['page_id'], 409, 'Playback moved to another page. Reload this page to continue.');

            foreach ($data['events'] as $event) {
                if ($event['sequence'] <= $experience->last_sequence) {
                    continue;
                }

                abort_if($experience->completed_at !== null, 409, 'This experience has already finished.');
                $elapsedDelta = $event['elapsed_ms'] - $experience->page_elapsed_ms;
                $contentDelta = $event['content_ms'] - $experience->page_content_ms;
                $pauseDelta = $event['pause_visible_ms'] - $experience->page_pause_visible_ms;

                if ($event['sequence'] !== $experience->last_sequence + 1
                    || $elapsedDelta < 0 || $contentDelta < 0 || $pauseDelta < 0
                    || $contentDelta + $pauseDelta > $elapsedDelta
                    || ($event['pause_visible_ms'] > 0 && ! $event['pause_creative_appeared'])) {
                    throw ValidationException::withMessages(['events' => 'Playback events must be ordered with consistent cumulative timing. Retry the pending events or reload.']);
                }

                $experience->events()->create([
                    'page_id' => $data['page_id'],
                    'sequence' => $event['sequence'],
                    'event' => $event['event'],
                    'properties' => $event,
                ]);
                $experience->last_sequence = $event['sequence'];
                $experience->page_elapsed_ms = $event['elapsed_ms'];
                $experience->page_content_ms = $event['content_ms'];
                $experience->page_pause_visible_ms = $event['pause_visible_ms'];
                $experience->content_watched_ms += $contentDelta;
                $experience->pause_creative_visible_ms += $pauseDelta;
                if ($event['pause_creative_appeared'] && ! $experience->pause_creative_appeared) {
                    $experience->first_pause_creative_content_ms = $experience->content_watched_ms;
                    $experience->pause_creative_appeared = true;
                }
            }

            if ($data['complete'] ?? false) {
                if ($experience->content_watched_ms < $experience->continueAfterMs()) {
                    $seconds = trans_choice(':count second|:count seconds', $experience->continue_after);

                    throw ValidationException::withMessages(['complete' => "Watch {$seconds} of Content before continuing."]);
                }

                $experience->completed_at ??= now();
            }

            $experience->save();

            return $experience->refresh();
        });
    }
}
