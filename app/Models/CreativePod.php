<?php

namespace App\Models;

use Database\Factories\CreativePodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A point in a Content timeline where Creative interrupts playback (decision 0001).
 */
#[Fillable([
    'media_asset_id',
    'position',
    'at_seconds',
])]
class CreativePod extends Model
{
    /** @use HasFactory<CreativePodFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'at_seconds' => 'decimal:3',
        ];
    }
}
