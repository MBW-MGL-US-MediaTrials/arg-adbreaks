<?php

namespace Tests\Feature\Actions;

use App\Actions\ResolveCreativeSchedule;
use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Models\TestCellBreakCreative;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResolveCreativeScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_pairs_each_break_time_with_the_test_cell_lineup_for_that_position(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'title' => 'Episode One', 'thumbnail_file' => '200.jpg', 'duration_seconds' => 635.5]);
        $this->addSource($content, 'progressive', 'https://player.test/content.mp4', 'video/mp4', isDefault: false);
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL', isDefault: true);
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 12.5]);
        CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => 90]);

        $pause = PauseCreative::factory()->create(['key' => 'brand-a', 'label' => 'Brand A', 'image_file' => 'brand-a.png', 'fill_color' => '#1f214b']);
        $cell = TestCell::factory()->for($pause)->create();
        $first = $this->creativeWithSource('https://player.test/first.mp4');
        $second = $this->creativeWithSource('https://player.test/second.mp4');
        $this->lineup($cell, 1, 1, $second);
        $this->lineup($cell, 1, 2, $first);
        $this->lineup($cell, 2, 1, $first);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertTrue($schedule->isPlayable());
        $this->assertSame(['https://player.test/content.m3u8', 'https://player.test/content.mp4'], array_column($schedule->contentSources, 'src'));
        $this->assertSame(
            [[1, 12.5, [$second->id, $first->id]], [2, 90.0, [$first->id]]],
            array_map(fn (array $creativeBreak): array => [$creativeBreak['position'], $creativeBreak['at_seconds'], array_column($creativeBreak['creatives'], 'id')], $schedule->breaks),
        );
        $this->assertSame([['src' => 'https://player.test/first.mp4', 'type' => 'video/mp4']], $schedule->breaks[1]['creatives'][0]['sources']);
        $this->assertSame('http://vite.test:5173/resources/images/pause-creatives/brand-a.png', $schedule->pauseCreative['image_url']);
        $this->assertSame('#1f214b', $schedule->pauseCreative['fill_color']);
        $this->assertSame(
            ['title' => 'Episode One', 'thumbnail_url' => 'http://vite.test:5173/resources/images/content-thumbnails/200.jpg', 'duration_seconds' => 635.5],
            $schedule->content,
        );
    }

    public function test_it_reports_content_without_a_thumbnail_for_the_pause_creative(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Episode One']);
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL', isDefault: true);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, TestCell::factory()->create());

        $this->assertSame(['Episode One has no thumbnail for the pause Creative. Upload one in the Content catalog.'], $schedule->problems);
    }

    public function test_it_reports_an_assigned_creative_that_a_sync_moved_into_content(): void
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create();
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL');
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $cell = TestCell::factory()->create(['key' => 'cell-a']);
        $moved = $this->creativeWithSource('https://player.test/moved.mp4');
        $moved->update(['title' => 'Moved spot', 'kind' => MediaAssetKind::Content]);
        $this->lineup($cell, 1, 1, $moved);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertFalse($schedule->isPlayable());
        $this->assertSame(['Moved spot is assigned to cell-a but is no longer a Creative. Edit the test cell.'], $schedule->problems);
    }

    public function test_it_reports_a_break_count_that_differs_from_the_test_cell_positions(): void
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create(['title' => 'Episode One']);
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL');
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $cell = TestCell::factory()->create(['key' => 'cell-a']);
        $creative = $this->creativeWithSource('https://player.test/creative.mp4');
        $this->lineup($cell, 1, 1, $creative);
        $this->lineup($cell, 2, 1, $creative);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertFalse($schedule->isPlayable());
        $this->assertSame(['Episode One has 1 break but cell-a fills 2 positions.'], $schedule->problems);
    }

    public function test_it_reports_content_and_creatives_without_a_playable_source(): void
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create(['title' => 'Episode One']);
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $cell = TestCell::factory()->create();
        $removed = $this->creativeWithSource('https://player.test/removed.mp4');
        $removed->update(['title' => 'Removed spot', 'is_missing_from_vimeo' => true]);
        $unsynced = MediaAsset::factory()->creative()->create(['title' => 'Unsynced spot']);
        $this->lineup($cell, 1, 1, $removed);
        $this->lineup($cell, 1, 2, $unsynced);
        $this->lineup($cell, 1, 3, $unsynced);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertSame([
            'Episode One has no playback source. Sync the catalog.',
            'The Creative Removed spot has no playback source. Sync the catalog.',
            'The Creative Unsynced spot has no playback source. Sync the catalog.',
        ], $schedule->problems);
    }

    private function creativeWithSource(string $url): MediaAsset
    {
        $creative = MediaAsset::factory()->creative()->create();
        $this->addSource($creative, 'progressive', $url, 'video/mp4');

        return $creative;
    }

    private function addSource(MediaAsset $asset, string $key, string $url, string $type, bool $isDefault = true): void
    {
        $asset->sources()->create([
            'source_key' => $key,
            'url' => $url,
            'mime_type' => $type,
            'is_default' => $isDefault,
            'sort_order' => $asset->sources()->count(),
        ]);
    }

    private function lineup(TestCell $cell, int $position, int $order, MediaAsset $creative): void
    {
        TestCellBreakCreative::factory()->for($cell)->create(['break_position' => $position, 'sort_order' => $order, 'creative_id' => $creative->id]);
    }
}
