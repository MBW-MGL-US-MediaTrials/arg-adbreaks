<?php

namespace App\Models;

use Database\Factories\CreativePodLineupPodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Creative pod at its place in play order for a break number in a lineup. A break number with no pods plays nothing.
 */
#[Fillable([
    'creative_pod_lineup_id',
    'break_position',
    'sort_order',
    'creative_pod_id',
])]
class CreativePodLineupPod extends Model
{
    /** @use HasFactory<CreativePodLineupPodFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<CreativePodLineup, $this>
     */
    public function lineup(): BelongsTo
    {
        return $this->belongsTo(CreativePodLineup::class, 'creative_pod_lineup_id');
    }

    /**
     * @return BelongsTo<CreativePod, $this>
     */
    public function creativePod(): BelongsTo
    {
        return $this->belongsTo(CreativePod::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'break_position' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
