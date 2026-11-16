<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['page_id', 'sequence', 'event', 'properties'])]
class PlaybackEvent extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['properties' => 'array'];
    }
}
