<?php

namespace Tests\Feature\Dev;

use App\Models\CreativeBreak;
use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativeBreakPodCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class BreakPodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_writes_each_breaks_pods_in_order_to_the_database_and_csv(): void
    {
        $content = $this->contentWithBreaks(3, ['vimeo_video_id' => 500]);
        $preRoll = CreativePod::factory()->create(['key' => '01m7nr164hzey0dze45637s3nh']);
        $midRoll = CreativePod::factory()->create(['key' => '01m7nr164m77phfgphx08avvc9']);

        $this->put(route('dev.break-pods.update', $content), [
            'breaks' => [
                0 => [$preRoll->id, ''],
                1 => [''],
                2 => [$midRoll->id, $preRoll->id, ''],
            ],
        ])->assertRedirect(route('dev.break-pods.index', ['asset' => $content->id]));

        $this->assertSame(
            [[1, 1, $preRoll->id], [3, 1, $midRoll->id], [3, 2, $preRoll->id]],
            $content->breakPods()->get()->map(fn (CreativeBreakPod $row): array => [$row->break_position, $row->sort_order, $row->creative_pod_id])->all(),
        );
        $this->assertSame(
            "vimeo_video_id,break_position,sort_order,creative_pod_key\n500,1,1,{$preRoll->key}\n500,3,1,{$midRoll->key}\n500,3,2,{$preRoll->key}\n",
            File::get(app(CreativeBreakPodCsv::class)->path()),
        );
    }

    public function test_saving_replaces_only_the_chosen_contents_pods(): void
    {
        $content = $this->contentWithBreaks(1);
        $other = CreativeBreakPod::factory()->create(['media_asset_id' => $this->contentWithBreaks(1)->id]);
        CreativeBreakPod::factory()->create(['media_asset_id' => $content->id]);

        $this->put(route('dev.break-pods.update', $content), ['breaks' => [0 => ['']]])->assertRedirect();

        $this->assertSame(0, $content->breakPods()->count());
        $this->assertModelExists($other);
    }

    public function test_saving_drops_pods_kept_for_a_break_the_content_no_longer_has(): void
    {
        $content = $this->contentWithBreaks(1);
        $pod = CreativePod::factory()->create(['description' => 'Mid-roll 4']);
        CreativeBreakPod::factory()->create(['media_asset_id' => $content->id, 'break_position' => 5, 'creative_pod_id' => $pod->id]);

        $this->get(route('dev.break-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('Break 5: Mid-roll 4');

        $this->put(route('dev.break-pods.update', $content), ['breaks' => [0 => [$pod->id]]])->assertRedirect();

        $this->assertSame([1], $content->breakPods()->pluck('break_position')->all());
    }

    public function test_saving_rejects_a_break_the_content_does_not_have(): void
    {
        $content = $this->contentWithBreaks(2);
        $pod = CreativePod::factory()->create();

        $this->put(route('dev.break-pods.update', $content), ['breaks' => [0 => [$pod->id], 2 => [$pod->id]]])
            ->assertSessionHasErrors(['breaks' => 'This Content has fewer breaks than were submitted. Reload the page and try again.']);

        $this->assertDatabaseCount('creative_break_pods', 0);
    }

    public function test_saving_rejects_a_pod_that_no_longer_exists(): void
    {
        $content = $this->contentWithBreaks(1);

        $this->put(route('dev.break-pods.update', $content), ['breaks' => [0 => [999]]])
            ->assertSessionHasErrors(['breaks.0.0' => 'That pod no longer exists. Reload the page and choose again.']);

        $this->assertDatabaseCount('creative_break_pods', 0);
    }

    public function test_a_save_that_fails_writing_the_csv_leaves_the_database_unchanged(): void
    {
        $content = $this->contentWithBreaks(1);
        $saved = CreativeBreakPod::factory()->create(['media_asset_id' => $content->id]);
        $this->partialMock(CreativeBreakPodCsv::class)->shouldReceive('write')->andThrow(new RuntimeException('Disk full.'));

        $this->put(route('dev.break-pods.update', $content), ['breaks' => [0 => ['']]])->assertServerError();

        $this->assertModelExists($saved);
    }

    public function test_page_lists_content_with_its_breaks_and_shows_the_chosen_contents_pods(): void
    {
        $content = $this->contentWithBreaks(2, ['title' => 'Bluey']);
        $creative = MediaAsset::factory()->creative()->create(['duration_seconds' => '15.000']);
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        CreativeBreakPod::factory()->create(['media_asset_id' => $content->id, 'creative_pod_id' => $pod->id]);

        $this->get(route('dev.break-pods.index'))
            ->assertOk()
            ->assertSeeInOrder(['Bluey', '2 breaks', 'Pods at 1 of 2']);

        $this->get(route('dev.break-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSeeInOrder(['Break 1', '1 pod · 0:15.000', 'selected>Pre-roll · 1 Creative · 0:15.000', 'Break 2', '0 pods'], false);
    }

    public function test_creatives_are_not_content_for_break_pods(): void
    {
        $creative = MediaAsset::factory()->creative()->create();

        $this->get(route('dev.break-pods.index', ['asset' => $creative->id]))->assertNotFound();
        $this->get(route('dev.break-pods.index', ['asset' => 'abc']))->assertNotFound();
        $this->put(route('dev.break-pods.update', $creative), ['breaks' => []])->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function contentWithBreaks(int $count, array $attributes = []): MediaAsset
    {
        $content = MediaAsset::factory()->content()->create($attributes);

        for ($position = 1; $position <= $count; $position++) {
            CreativeBreak::factory()->create(['media_asset_id' => $content->id, 'position' => $position, 'at_seconds' => $position * 10]);
        }

        return $content;
    }
}
