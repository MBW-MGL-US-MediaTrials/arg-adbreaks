<?php

namespace Tests\Feature\Dev;

use App\Actions\ReplaceCreativePods;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativePodCsv;
use App\Support\Timecode;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreativePodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_lists_only_content_and_uses_the_default_source(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Big Buck Bunny']);
        $creative = MediaAsset::factory()->creative()->create(['title' => 'Brand Creative']);

        $content->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://media.example.test/bunny.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'is_default' => true,
        ]);
        $creative->sources()->create([
            'source_key' => 'mp4',
            'url' => 'https://media.example.test/creative.mp4',
            'mime_type' => 'video/mp4',
        ]);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('Big Buck Bunny')
            ->assertSee('value="hls" selected', false)
            ->assertSee('<source src="https://media.example.test/bunny.m3u8" type="application/x-mpegURL">', false)
            ->assertDontSee('Brand Creative');
    }

    public function test_page_can_select_an_alternate_source_for_the_content(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Big Buck Bunny']);
        $content->sources()->createMany([
            [
                'source_key' => 'hls',
                'url' => 'https://media.example.test/bunny.m3u8',
                'mime_type' => 'application/x-mpegURL',
                'is_default' => true,
            ],
            [
                'source_key' => 'mp4',
                'url' => 'https://media.example.test/bunny.mp4',
                'mime_type' => 'video/mp4',
            ],
        ]);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id, 'source' => 'mp4']))
            ->assertOk()
            ->assertSee('value="mp4" selected', false)
            ->assertSee('<source src="https://media.example.test/bunny.mp4" type="video/mp4">', false)
            ->assertDontSee('<source src="https://media.example.test/bunny.m3u8"', false);
    }

    public function test_page_offers_frame_steps_at_the_frame_rate_stored_from_vimeo(): void
    {
        $content = MediaAsset::factory()->content()->create(['frame_rate' => '29.970']);
        $content->sources()->create([
            'source_key' => 'mp4',
            'url' => 'https://media.example.test/bunny.mp4',
            'mime_type' => 'video/mp4',
            'is_default' => true,
        ]);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('data-frame-rate="29.970"', false)
            ->assertSee('data-step-frames="1"', false)
            ->assertSee('29.97 fps')
            ->assertDontSee('Frame stepping needs the frame rate from Vimeo.');
    }

    public function test_page_withholds_frame_steps_until_the_frame_rate_is_synced(): void
    {
        $content = MediaAsset::factory()->content()->create(['frame_rate' => null]);
        $content->sources()->create([
            'source_key' => 'mp4',
            'url' => 'https://media.example.test/bunny.mp4',
            'mime_type' => 'video/mp4',
            'is_default' => true,
        ]);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertDontSee('data-step-frames', false)
            ->assertSee('Frame stepping needs the frame rate from Vimeo. Sync the catalog to load it.');
    }

    public function test_page_does_not_allow_a_creative_asset_to_be_selected(): void
    {
        $creative = MediaAsset::factory()->creative()->create();

        $this->get(route('dev.creative-pods.index', ['asset' => $creative->id]))
            ->assertNotFound();
    }

    public function test_page_reports_when_selected_content_has_no_playback_source(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Unlinked Content']);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('No playback source is available for Unlinked Content.')
            ->assertDontSee('id="content-player"', false);
    }

    public function test_page_explains_when_there_is_no_content_in_the_catalog(): void
    {
        $this->get(route('dev.creative-pods.index'))
            ->assertOk()
            ->assertSee('There is no Content in the catalog yet.')
            ->assertSee(route('dev.catalog.index'), false);
    }

    public function test_page_rejects_a_source_not_belonging_to_the_selected_content(): void
    {
        $content = MediaAsset::factory()->content()->create();
        $content->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://media.example.test/bunny.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'is_default' => true,
        ]);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id, 'source' => 'mp4']))
            ->assertNotFound();
    }

    public function test_page_lists_the_saved_pods_of_the_selected_content(): void
    {
        $content = $this->playableContent();
        CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '65.25']);
        CreativePod::factory()->for($content)->create(['position' => 2, 'at_seconds' => '3725']);

        $this->get(route('dev.creative-pods.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSeeInOrder(['2 pods', 'Pod 1', 'Go to 1:05.250', 'Pod 2', 'Go to 1:02:05.000'])
            ->assertSee('data-pod-seconds="65.250"', false);
    }

    public function test_marking_a_pod_saves_it_numbered_by_time_and_writes_the_csv(): void
    {
        $content = $this->playableContent();
        CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '600']);

        $this->post(route('dev.creative-pods.store', $content), ['time' => '120.5', 'source' => 'hls'])
            ->assertRedirect(route('dev.creative-pods.index', ['asset' => $content->id, 'source' => 'hls', 'at' => '120.500']))
            ->assertSessionHas('status', 'Saved pod 1 at 2:00.500. 2 pods saved.');

        $this->assertSame([[1, '120.500'], [2, '600.000']], $this->pods($content));
        $this->assertSame(
            "vimeo_video_id,position,at_seconds\n{$content->vimeo_video_id},1,120.500\n{$content->vimeo_video_id},2,600.000\n",
            File::get(app(CreativePodCsv::class)->path()),
        );
    }

    public function test_marking_keeps_a_pod_another_window_saved_after_the_page_loaded(): void
    {
        $content = $this->playableContent();
        CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        $this->saveAnotherPodFirst(200_000);

        $this->post(route('dev.creative-pods.store', $content), ['time' => '300'])
            ->assertSessionHas('status', 'Saved pod 3 at 5:00.000. 3 pods saved.');

        $this->assertSame([[1, '100.000'], [2, '200.000'], [3, '300.000']], $this->pods($content));
    }

    public function test_editing_a_pod_that_another_window_changed_is_rejected(): void
    {
        $content = $this->playableContent();
        $pod = CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        $this->saveAnotherPodFirst(200_000);

        $this->patch(route('dev.creative-pods.update', [$content, $pod]), ['time' => '5:00'])
            ->assertSessionHasErrors(['time' => 'That pod was changed in another window, so nothing was saved. Check the pods below and try again.'], errorBag: 'mark');

        $this->assertSame([[1, '100.000'], [2, '200.000']], $this->pods($content));
    }

    public function test_a_pod_may_be_marked_at_the_start_as_a_pre_roll(): void
    {
        $content = $this->playableContent();

        $this->post(route('dev.creative-pods.store', $content), ['time' => '0'])
            ->assertSessionHas('status', 'Saved pod 1 at 0:00.000. 1 pod saved.');

        $this->assertSame([[1, '0.000']], $this->pods($content));
    }

    public function test_moving_a_pod_past_another_renumbers_them(): void
    {
        $content = $this->playableContent();
        $first = CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        CreativePod::factory()->for($content)->create(['position' => 2, 'at_seconds' => '200']);

        $this->patch(route('dev.creative-pods.update', [$content, $first]), ['time' => '5:00'])
            ->assertSessionHas('status', 'Saved pod 2 at 5:00.000. 2 pods saved.');

        $this->assertSame([[1, '200.000'], [2, '300.000']], $this->pods($content));
    }

    public function test_deleting_a_pod_renumbers_the_rest(): void
    {
        $content = $this->playableContent();
        $first = CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        CreativePod::factory()->for($content)->create(['position' => 2, 'at_seconds' => '200']);

        $this->delete(route('dev.creative-pods.destroy', [$content, $first]))
            ->assertSessionHas('status', 'Deleted the pod at 1:40.000. 1 pod saved.');

        $this->assertSame([[1, '200.000']], $this->pods($content));
        $this->assertStringEndsWith("{$content->vimeo_video_id},1,200.000\n", File::get(app(CreativePodCsv::class)->path()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidTimes(): array
    {
        return [
            'not a time' => ['soon', 'Enter a time such as 10:05.250 or 605.25.'],
            'at the end' => ['10:00', 'The pod must be before the end of the Content (10:00.000).'],
            'same time as another pod' => ['1:40', 'Pod 1 is already at 1:40.000.'],
        ];
    }

    #[DataProvider('invalidTimes')]
    public function test_an_invalid_mark_is_rejected_without_saving(string $time, string $message): void
    {
        $content = $this->playableContent();
        CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);

        $this->post(route('dev.creative-pods.store', $content), ['time' => $time])
            ->assertSessionHasErrors(['time' => $message], errorBag: 'mark');

        $this->assertSame([[1, '100.000']], $this->pods($content));
        $this->assertFileDoesNotExist(app(CreativePodCsv::class)->path());
    }

    public function test_an_edit_may_keep_its_own_time_and_reports_errors_against_that_pod(): void
    {
        $content = $this->playableContent();
        $pod = CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);

        $this->patch(route('dev.creative-pods.update', [$content, $pod]), ['time' => '1:40'])
            ->assertSessionHasNoErrors();
        $pod = $content->creativePods()->sole();

        $this->patch(route('dev.creative-pods.update', [$content, $pod]), ['time' => 'soon'])
            ->assertSessionHasErrors('time', errorBag: "pod{$pod->id}");
    }

    public function test_pods_cannot_be_changed_through_another_asset(): void
    {
        $content = $this->playableContent();
        $otherPod = CreativePod::factory()->create();
        $creative = MediaAsset::factory()->creative()->create();

        $this->patch(route('dev.creative-pods.update', [$content, $otherPod]), ['time' => '1'])->assertNotFound();
        $this->delete(route('dev.creative-pods.destroy', [$content, $otherPod]))->assertNotFound();
        $this->post(route('dev.creative-pods.store', $creative), ['time' => '1'])->assertNotFound();

        $this->assertModelExists($otherPod);
    }

    public function test_a_failed_csv_write_leaves_the_database_unchanged(): void
    {
        $content = $this->playableContent();
        File::put($this->seedDataPath, 'a file where the seed directory should be');

        $this->withoutExceptionHandling();

        try {
            $this->post(route('dev.creative-pods.store', $content), ['time' => '30']);
            $this->fail('A save whose CSV cannot be written must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(CreativePodCsv::FileName, $exception->getMessage());
        }

        $this->assertDatabaseCount('creative_pods', 0);
    }

    /**
     * Simulates another window saving a pod after this request loaded its pods but before it takes the lock.
     */
    private function saveAnotherPodFirst(int $atMilliseconds): void
    {
        $this->app->bind(ReplaceCreativePods::class, fn (): ReplaceCreativePods => new class(app(CreativePodCsv::class), $atMilliseconds) extends ReplaceCreativePods
        {
            private bool $competed = false;

            public function __construct(CreativePodCsv $podCsv, private int $atMilliseconds)
            {
                parent::__construct($podCsv);
            }

            public function handle(MediaAsset $content, Closure $change): Collection
            {
                if (! $this->competed) {
                    $this->competed = true;
                    parent::handle($content, fn (Collection $pods): array => [...$pods->map(fn (CreativePod $pod): int => Timecode::fromSeconds($pod->at_seconds))->all(), $this->atMilliseconds]);
                }

                return parent::handle($content, $change);
            }
        });
    }

    private function playableContent(): MediaAsset
    {
        $content = MediaAsset::factory()->content()->create(['duration_seconds' => '600.000']);
        $content->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://media.example.test/content.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'is_default' => true,
        ]);

        return $content;
    }

    /**
     * @return list<array{int, string}>
     */
    private function pods(MediaAsset $content): array
    {
        return $content->creativePods()->get()->map(fn (CreativePod $pod): array => [$pod->position, $pod->at_seconds])->all();
    }
}
