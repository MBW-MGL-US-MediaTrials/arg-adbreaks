<?php

namespace App\Models;

use Database\Factories\TestCellBreakCreativeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Creative in a test cell's ordered lineup for a break position.
 */
#[Fillable([
    'test_cell_id',
    'break_position',
    'sort_order',
    'creative_id',
])]
class TestCellBreakCreative extends Model
{
    /** @use HasFactory<TestCellBreakCreativeFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<TestCell, $this>
     */
    public function testCell(): BelongsTo
    {
        return $this->belongsTo(TestCell::class);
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
            'break_position' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
