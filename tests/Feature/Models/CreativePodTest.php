<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\CreativePod;
use App\Models\MediaAsset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreativePodTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array{position: int, at_seconds: string}}>
     */
    public static function duplicatePods(): array
    {
        return [
            'same position' => [['position' => 1, 'at_seconds' => '20.000']],
            'same time' => [['position' => 2, 'at_seconds' => '10.000']],
        ];
    }

    /**
     * @param  array{position: int, at_seconds: string}  $duplicate
     */
    #[DataProvider('duplicatePods')]
    public function test_content_cannot_have_two_pods_at_the_same_position_or_time(array $duplicate): void
    {
        $content = MediaAsset::factory()->content()->create();
        CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '10.000']);

        $this->expectException(UniqueConstraintViolationException::class);

        CreativePod::factory()->for($content)->create($duplicate);
    }

    public function test_other_content_may_reuse_a_position_and_time(): void
    {
        CreativePod::factory()->create(['position' => 1, 'at_seconds' => '10.000']);

        CreativePod::factory()->create(['position' => 1, 'at_seconds' => '10.000']);

        $this->assertDatabaseCount('creative_pods', 2);
    }

    public function test_deleting_content_deletes_its_pods(): void
    {
        $pod = CreativePod::factory()->create();

        $pod->mediaAsset->delete();

        $this->assertModelMissing($pod);
    }

    public function test_pods_are_listed_in_position_order_with_millisecond_times(): void
    {
        $content = MediaAsset::factory()->content()->create();
        CreativePod::factory()->for($content)->create(['position' => 2, 'at_seconds' => 300.25]);
        CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => 120.0005]);

        $this->assertSame(
            [[1, '120.001'], [2, '300.250']],
            $content->creativePods->map(fn (CreativePod $pod): array => [$pod->position, $pod->at_seconds])->all(),
        );
    }
}
