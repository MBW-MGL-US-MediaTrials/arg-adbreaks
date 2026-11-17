<?php

namespace App\Models;

use Database\Factories\CreativePodLineupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The Creative pods that play at each break number, in order. A test cell chooses one, and it applies to every Content
 * (DEC-20261117T224401Z-pine-frame). The key is a ULID generated on creation.
 */
#[Fillable([
    'key',
    'description',
])]
class CreativePodLineup extends Model
{
    /** @use HasFactory<CreativePodLineupFactory> */
    use HasFactory, HasUlids;

    /**
     * The ULID goes in the key column; the integer primary key stays local to each database.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['key'];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /**
     * @return HasMany<CreativePodLineupPod, $this>
     */
    public function lineupPods(): HasMany
    {
        return $this->hasMany(CreativePodLineupPod::class)
            ->orderBy('break_position')
            ->orderBy('sort_order');
    }

    /**
     * @return HasMany<TestCell, $this>
     */
    public function testCells(): HasMany
    {
        return $this->hasMany(TestCell::class);
    }

    /**
     * The highest break number that has pods, or 0 when the lineup is empty. Load lineupPods first.
     */
    public function breakCount(): int
    {
        return (int) $this->lineupPods->max('break_position');
    }
}
