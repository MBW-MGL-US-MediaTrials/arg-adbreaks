<?php

namespace App\Models;

use Database\Factories\MediaExperienceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['respondent_id', 'list', 'content_vimeo_id', 'test_cell_key', 'state', 'pause_creative_window_seconds', 'skip', 'skip_after', 'pause_delay', 'prompt', 'prompt_at', 'pause_creative_limit', 'continue_after'])]
#[Hidden(['state'])]
class MediaExperience extends Model
{
    /** @use HasFactory<MediaExperienceFactory> */
    use HasFactory;

    use HasUlids;

    /** @return BelongsTo<MediaAsset, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'content_vimeo_id', 'vimeo_video_id');
    }

    /** @return BelongsTo<TestCell, $this> */
    public function testCell(): BelongsTo
    {
        return $this->belongsTo(TestCell::class, 'test_cell_key', 'test_cell_id');
    }

    /** @return HasMany<PlaybackEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PlaybackEvent::class);
    }

    public function continueAfterMs(): int
    {
        return $this->continue_after * 1000;
    }

    /** @return array{pause_creative_appeared_in_time_window: bool, pause_creative_visible_seconds: float} */
    public function pauseCreativeStats(): array
    {
        return [
            'pause_creative_appeared_in_time_window' => $this->first_pause_creative_content_ms !== null
                && $this->first_pause_creative_content_ms <= $this->pause_creative_window_seconds * 1000,
            'pause_creative_visible_seconds' => $this->pause_creative_visible_ms / 1000,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_sequence' => 'integer',
            'page_elapsed_ms' => 'integer',
            'page_content_ms' => 'integer',
            'page_pause_visible_ms' => 'integer',
            'content_watched_ms' => 'integer',
            'pause_creative_visible_ms' => 'integer',
            'pause_creative_appeared' => 'boolean',
            'pause_creative_window_seconds' => 'integer',
            'skip' => 'boolean',
            'skip_after' => 'integer',
            'pause_delay' => 'float',
            'pause_creative_limit' => 'integer',
            'pause_creatives_shown' => 'integer',
            'prompt' => 'boolean',
            'prompt_at' => 'float',
            'continue_after' => 'integer',
            'first_pause_creative_content_ms' => 'integer',
            'completed_at' => 'datetime',
            'returned_at' => 'datetime',
            'state' => 'encrypted',
        ];
    }
}
