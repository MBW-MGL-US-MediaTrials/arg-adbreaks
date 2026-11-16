<?php

namespace App\Models;

use Database\Factories\PauseCreativeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Vite;

/**
 * A static image shown when a participant pauses the Content (decision 0001). The image file is committed seed data.
 * The fill colour fills the frame to the left of the artwork (decision 0010).
 */
#[Fillable([
    'key',
    'label',
    'image_file',
    'fill_color',
])]
class PauseCreative extends Model
{
    /** @use HasFactory<PauseCreativeFactory> */
    use HasFactory;

    /**
     * A lowercase six-digit hex colour, the format an HTML colour input submits.
     */
    public const string FillColorPattern = '/^#[0-9a-f]{6}$/';

    public function imageUrl(): string
    {
        return Vite::asset('resources/images/pause-creatives/'.$this->image_file);
    }

    /**
     * @return HasMany<TestCell, $this>
     */
    public function testCells(): HasMany
    {
        return $this->hasMany(TestCell::class);
    }
}
