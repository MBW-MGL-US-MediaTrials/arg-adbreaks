<?php

namespace App\Models;

use Database\Factories\TestCellFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A research condition chosen by the survey. Every test cell plays the same Creative rotation, so a cell sets only its pause Creative
 * (DEC-20261117T214511Z-cork-doorway).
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
}
