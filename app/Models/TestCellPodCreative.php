<?php

namespace App\Models;

use Database\Factories\TestCellPodCreativeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Creative in a test cell's ordered lineup for a pod position.
 */
#[Fillable([
    'test_cell_id',
    'pod_position',
    'sort_order',
    'creative_id',
])]
class TestCellPodCreative extends Model
{
    /** @use HasFactory<TestCellPodCreativeFactory> */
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
            'pod_position' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
