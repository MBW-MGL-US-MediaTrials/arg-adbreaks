<?php

namespace Database\Factories;

use App\Models\MediaAsset;
use App\Models\TestCell;
use App\Models\TestCellBreakCreative;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestCellBreakCreative>
 */
class TestCellBreakCreativeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'test_cell_id' => TestCell::factory(),
            'break_position' => 1,
            'sort_order' => 1,
            'creative_id' => MediaAsset::factory()->creative(),
        ];
    }
}
