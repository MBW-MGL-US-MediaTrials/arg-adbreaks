<?php

namespace App\Models;

use Database\Factories\TestCellFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A research condition chosen by the survey: the pause Creative a participant sees and the Creative pod lineup that plays at the
 * Content's breaks (DEC-20261117T224401Z-pine-frame). Test cells may share a lineup.
 */
#[Fillable([
    'test_cell_id',
    'pause_creative_id',
    'creative_pod_lineup_id',
])]
class TestCell extends Model
{
    /** @use HasFactory<TestCellFactory> */
    use HasFactory;

    /**
     * The survey's test cell nomenclature, such as 1_loveisblind_loveisblind_loreal. The API accepts up to 100 characters.
     */
    public const string SurveyIdPattern = '/^[A-Za-z0-9_-]{1,100}$/';

    public const string SurveyIdRule = 'letters, digits, - and _, up to 100 characters';

    /**
     * @return BelongsTo<PauseCreative, $this>
     */
    public function pauseCreative(): BelongsTo
    {
        return $this->belongsTo(PauseCreative::class);
    }

    /**
     * Null only for a test cell saved before lineups existed; playback reports it.
     *
     * @return BelongsTo<CreativePodLineup, $this>
     */
    public function lineup(): BelongsTo
    {
        return $this->belongsTo(CreativePodLineup::class, 'creative_pod_lineup_id');
    }
}
