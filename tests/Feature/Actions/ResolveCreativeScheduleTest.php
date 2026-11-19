<?php

namespace Tests\Feature\Actions;

use App\Actions\ResolveCreativeSchedule;
use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Models\CreativePodLineupPod;
use App\Models\MediaAsset;
use App\Models\PauseCreative;
use App\Models\TestCell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResolveCreativeScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_plays_the_test_cells_lineup_pods_at_each_break_with_its_pause_creative(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'title' => 'Episode One', 'thumbnail_file' => '200.jpg', 'duration_seconds' => 635.5]);
        $this->addSource($content, 'progressive', 'https://player.test/content.mp4', 'video/mp4', isDefault: false);
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL', isDefault: true);
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 12.5]);
        CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => 90]);
        CreativeBreak::factory()->for($content)->create(['position' => 3, 'at_seconds' => 300]);

        $pause = PauseCreative::factory()->create(['key' => 'brand-a', 'label' => 'Brand A', 'image_file' => 'brand-a.png', 'fill_color' => '#1f214b']);
        $lineup = CreativePodLineup::factory()->create(['description' => 'Study rotation']);
        $cell = TestCell::factory()->for($pause)->for($lineup, 'lineup')->create();
        $first = $this->creativeWithSource('https://player.test/first.mp4');
        $second = $this->creativeWithSource('https://player.test/second.mp4');
        $preRoll = $this->pod($second, $first);
        $midRoll = $this->pod($first);
        $this->assign($cell, 1, 1, $preRoll);
        $this->assign($cell, 1, 2, $midRoll);
        $this->assign($cell, 2, 1, $midRoll);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertTrue($schedule->isPlayable());
        $this->assertSame(['Break 3 has no pods in Study rotation, so it plays nothing.'], $schedule->warnings);
        $this->assertSame(['https://player.test/content.m3u8', 'https://player.test/content.mp4'], array_column($schedule->contentSources, 'src'));
        $this->assertSame(
            [[1, 12.5, [$second->id, $first->id, $first->id]], [2, 90.0, [$first->id]], [3, 300.0, []]],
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

    public function test_it_reports_a_pod_creative_that_a_sync_moved_into_content(): void
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create();
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL');
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $moved = $this->creativeWithSource('https://player.test/moved.mp4');
        $moved->update(['title' => 'Moved spot', 'kind' => MediaAssetKind::Content]);
        $cell = TestCell::factory()->create();
        $this->assign($cell, 1, 1, $this->pod($moved));

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertFalse($schedule->isPlayable());
        $this->assertSame(['Moved spot is in a Creative pod but is no longer a Creative. Edit the pod.'], $schedule->problems);
    }

    public function test_a_differing_break_count_and_lineup_pods_beyond_the_contents_breaks_warn_without_blocking_playback(): void
    {
        foreach (range(1, 2) as $index) {
            $other = MediaAsset::factory()->content()->create();
            CreativeBreak::factory()->for($other)->create(['position' => 1, 'at_seconds' => 10]);
            CreativeBreak::factory()->for($other)->create(['position' => 2, 'at_seconds' => 20]);
        }

        $content = MediaAsset::factory()->content()->withThumbnail()->create(['title' => 'Episode One']);
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL');
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $cell = TestCell::factory()->for(CreativePodLineup::factory()->state(['description' => 'Study rotation']), 'lineup')->create();
        $pod = $this->pod($this->creativeWithSource('https://player.test/creative.mp4'));
        $this->assign($cell, 1, 1, $pod);
        $this->assign($cell, 2, 1, $pod);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertTrue($schedule->isPlayable());
        $this->assertSame([
            'Episode One has 1 break, but most study Content has 2.',
            'Study rotation has pods for break 2, but Episode One has only 1 break, so they do not play.',
        ], $schedule->warnings);
        $this->assertSame([1], array_column($schedule->breaks, 'position'));
    }

    public function test_it_reports_content_and_creatives_without_a_playable_source(): void
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create(['title' => 'Episode One']);
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $removed = $this->creativeWithSource('https://player.test/removed.mp4');
        $removed->update(['title' => 'Removed spot', 'is_missing_from_vimeo' => true]);
        $unsynced = MediaAsset::factory()->creative()->create(['title' => 'Unsynced spot']);
        $cell = TestCell::factory()->create();
        $this->assign($cell, 1, 1, $this->pod($removed, $unsynced, $unsynced));

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertSame([
            'Episode One has no playback source. Sync the catalog.',
            'The Creative Removed spot has no playback source. Sync the catalog.',
            'The Creative Unsynced spot has no playback source. Sync the catalog.',
        ], $schedule->problems);
    }

    public function test_a_test_cell_without_a_lineup_cannot_play(): void
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create();
        $this->addSource($content, 'hls', 'https://player.test/content.m3u8', 'application/x-mpegURL');
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
        $cell = TestCell::factory()->create(['test_cell_id' => 'cell-a', 'creative_pod_lineup_id' => null]);

        $schedule = app(ResolveCreativeSchedule::class)->handle($content, $cell);

        $this->assertFalse($schedule->isPlayable());
        $this->assertSame(['Test cell cell-a has no Creative pod lineup. Choose one on Test cells.'], $schedule->problems);
        $this->assertSame([], $schedule->warnings);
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

    private function pod(MediaAsset ...$creatives): CreativePod
    {
        $pod = CreativePod::factory()->create();

        foreach (array_values($creatives) as $index => $creative) {
            $pod->podCreatives()->create(['sort_order' => $index + 1, 'creative_id' => $creative->id]);
        }

        return $pod;
    }

    private function assign(TestCell $cell, int $position, int $order, CreativePod $pod): void
    {
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $cell->creative_pod_lineup_id, 'break_position' => $position, 'sort_order' => $order, 'creative_pod_id' => $pod->id]);
    }
}
