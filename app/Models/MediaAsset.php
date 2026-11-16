<?php

namespace App\Models;

use App\MediaAssetKind;
use Database\Factories\MediaAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'vimeo_video_id',
    'kind',
    'title',
    'vimeo_name',
    'vimeo_folder_path',
    'duration_seconds',
    'frame_rate',
    'vimeo_status',
    'vimeo_modified_at',
    'is_active',
    'is_missing_from_vimeo',
    'synced_at',
])]
class MediaAsset extends Model
{
    /** @use HasFactory<MediaAssetFactory> */
    use HasFactory;

    protected $attributes = [
        'is_active' => true,
        'is_missing_from_vimeo' => false,
    ];

    /**
     * @return HasMany<MediaSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(MediaSource::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @return HasMany<CreativePod, $this>
     */
    public function creativePods(): HasMany
    {
        return $this->hasMany(CreativePod::class)->orderBy('position');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MediaAssetKind::class,
            'duration_seconds' => 'decimal:3',
            'frame_rate' => 'decimal:3',
            'vimeo_modified_at' => 'datetime',
            'is_active' => 'boolean',
            'is_missing_from_vimeo' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
