<?php

namespace App\Models;

use Database\Factories\TestCellFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A research condition chosen by the survey: the Creatives for each break position and one pause Creative (decision 0001).
 */
#[Fillable([
    'key',
    'label',
    'pause_creative_id',
])]
class TestCell extends Model
{
    /** @use HasFactory<TestCellFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<PauseCreative, $this>
     */
    public function pauseCreative(): BelongsTo
    {
        return $this->belongsTo(PauseCreative::class);
    }

    /**
     * @return HasMany<TestCellBreakCreative, $this>
     */
    public function breakCreatives(): HasMany
    {
        return $this->hasMany(TestCellBreakCreative::class)
            ->orderBy('break_position')
            ->orderBy('sort_order');
    }
}
