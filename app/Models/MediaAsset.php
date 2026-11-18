<?php

namespace App\Models;

use App\ApprovedContent;
use App\MediaAssetKind;
use Database\Factories\MediaAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Vite;

#[Fillable([
    'vimeo_video_id',
    'kind',
    'content_id',
    'title',
    'thumbnail_file',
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
     * The Content's 2:3 portrait thumbnail, a Vite source asset committed with the seed data (decision 0010).
     * Approved Content shows its assigned candidate (decision 0011); Content without a content_id keeps its own file.
     */
    public function thumbnailUrl(): ?string
    {
        if ($this->content_id !== null) {
            return $this->assignedThumbnail?->url();
        }

        return $this->thumbnail_file === null
            ? null
            : Vite::asset('resources/images/content-thumbnails/'.$this->thumbnail_file);
    }

    /**
     * @return HasOne<ContentThumbnail, $this>
     */
    public function assignedThumbnail(): HasOne
    {
        return $this->hasOne(ContentThumbnail::class, 'content_id', 'content_id')->where('is_assigned', true);
    }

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
     * @return HasMany<CreativeBreak, $this>
     */
    public function creativeBreaks(): HasMany
    {
        return $this->hasMany(CreativeBreak::class)->orderBy('position');
    }

    /**
     * The Creative pods assigned to this Content's break positions, in play order.
     *
     * @return HasMany<CreativeBreakPod, $this>
     */
    public function breakPods(): HasMany
    {
        return $this->hasMany(CreativeBreakPod::class)
            ->orderBy('break_position')
            ->orderBy('sort_order');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MediaAssetKind::class,
            'content_id' => ApprovedContent::class,
            'duration_seconds' => 'decimal:3',
            'frame_rate' => 'decimal:3',
            'vimeo_modified_at' => 'datetime',
            'is_active' => 'boolean',
            'is_missing_from_vimeo' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
