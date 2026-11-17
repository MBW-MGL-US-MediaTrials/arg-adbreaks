<?php

namespace App\Models;

use Database\Factories\CreativeBreakPodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Creative pod at its place in play order for a Content's break position. A position with no pods plays nothing.
 */
#[Fillable([
    'media_asset_id',
    'break_position',
    'sort_order',
    'creative_pod_id',
])]
class CreativeBreakPod extends Model
{
    /** @use HasFactory<CreativeBreakPodFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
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
