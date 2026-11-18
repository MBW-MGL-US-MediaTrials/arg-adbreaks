<?php

namespace App\Models;

use Database\Factories\CreativePodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable, ordered sequence of Creatives that plays at a Creative break. The key is a ULID generated on creation.
 */
#[Fillable([
    'key',
    'description',
])]
class CreativePod extends Model
{
    /** @use HasFactory<CreativePodFactory> */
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
     * @return HasMany<CreativePodCreative, $this>
     */
    public function podCreatives(): HasMany
    {
        return $this->hasMany(CreativePodCreative::class)->orderBy('sort_order');
    }

    /**
     * Total play time of the pod's Creatives. Load podCreatives.creative first.
     */
    public function durationSeconds(): float
    {
        return (float) $this->podCreatives->sum(fn (CreativePodCreative $podCreative): float => (float) $podCreative->creative->duration_seconds);
    }

    /**
     * @return HasMany<CreativePodLineupPod, $this>
     */
    public function lineupPlacements(): HasMany
    {
        return $this->hasMany(CreativePodLineupPod::class);
    }
}
