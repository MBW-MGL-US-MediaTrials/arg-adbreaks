<?php

namespace App\Models;

use Database\Factories\CreativePodCreativeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Creative in a Creative pod, at its place in play order.
 */
#[Fillable([
    'creative_pod_id',
    'sort_order',
    'creative_id',
])]
class CreativePodCreative extends Model
{
    /** @use HasFactory<CreativePodCreativeFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<CreativePod, $this>
     */
    public function creativePod(): BelongsTo
    {
        return $this->belongsTo(CreativePod::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function creative(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'creative_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
