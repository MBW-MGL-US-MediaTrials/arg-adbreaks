<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'source_key',
    'url',
    'expires_at',
    'mime_type',
    'resolution',
    'is_default',
    'sort_order',
])]
class MediaSource extends Model
{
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
            'is_default' => 'boolean',
            'expires_at' => 'immutable_datetime',
            'sort_order' => 'integer',
        ];
    }
}
