<?php

namespace App\Models;

use App\ApprovedContent;
use App\Support\StudyImage;
use Database\Factories\ContentThumbnailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A candidate 2:3 thumbnail for an approved Content (decision 0011). Each Content has at most one assigned candidate,
 * which the pause Creative shows. The image file is committed seed data.
 */
#[Fillable([
    'content_id',
    'file',
    'source_url',
    'is_assigned',
])]
class ContentThumbnail extends Model
{
    /** @use HasFactory<ContentThumbnailFactory> */
    use HasFactory;

    protected $attributes = [
        'is_assigned' => false,
    ];

    public function url(): string
    {
        return StudyImage::url(StudyImage::ContentThumbnails, $this->file);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content_id' => ApprovedContent::class,
            'is_assigned' => 'boolean',
        ];
    }
}
