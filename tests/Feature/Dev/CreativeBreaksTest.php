<?php

namespace Tests\Feature\Dev;

use App\Actions\ReplaceCreativeBreaks;
use App\ApprovedContent;
use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Support\CreativeBreakCsv;
use App\Support\Timecode;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreativeBreaksTest extends TestCase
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

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('Big Buck Bunny')
            ->assertSee('value="hls" selected', false)
            ->assertSee('<source src="https://media.example.test/bunny.m3u8" type="application/x-mpegURL">', false)
            ->assertDontSee('Brand Creative');
    }

    public function test_picker_distinguishes_duplicate_titles_by_content_id_or_vimeo_id(): void
    {
        MediaAsset::factory()->content()->create(['title' => 'Episode 1', 'content_id' => ApprovedContent::VirginRiver]);
        MediaAsset::factory()->content()->create(['title' => 'Episode 1', 'content_id' => ApprovedContent::FoolMeOnce]);
        MediaAsset::factory()->content()->create(['title' => 'Episode 1', 'content_id' => null, 'vimeo_video_id' => 123456789]);

        $this->get(route('dev.creative-breaks.index'))
            ->assertOk()
            ->assertSeeText('Episode 1 · virgin_river (0 breaks)')
            ->assertSeeText('Episode 1 · fool_me_once (0 breaks)')
            ->assertSeeText('Episode 1 · Vimeo 123456789 (0 breaks)');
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

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id, 'source' => 'mp4']))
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

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id]))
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

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertDontSee('data-step-frames', false)
            ->assertSee('Frame stepping needs the frame rate from Vimeo. Sync the catalog to load it.');
    }

    public function test_page_does_not_allow_a_creative_asset_to_be_selected(): void
    {
        $creative = MediaAsset::factory()->creative()->create();

        $this->get(route('dev.creative-breaks.index', ['asset' => $creative->id]))
            ->assertNotFound();
    }

    public function test_page_reports_when_selected_content_has_no_playback_source(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Unlinked Content', 'content_id' => ApprovedContent::Bridgerton]);

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSeeText('No playback source is available for Unlinked Content · bridgerton.')
            ->assertDontSee('id="content-player"', false);
    }

    public function test_page_explains_when_there_is_no_content_in_the_catalog(): void
    {
        $this->get(route('dev.creative-breaks.index'))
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

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id, 'source' => 'mp4']))
            ->assertNotFound();
    }

    public function test_page_lists_the_saved_breaks_of_the_selected_content(): void
    {
        $content = $this->playableContent();
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '65.25']);
        CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => '3725']);

        $this->get(route('dev.creative-breaks.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSeeInOrder(['2 breaks', 'Break 1', 'Go to 1:05.250', 'Break 2', 'Go to 1:02:05.000'])
            ->assertSee('data-break-seconds="65.250"', false);
    }

    public function test_marking_a_break_saves_it_numbered_by_time_and_writes_the_csv(): void
    {
        $content = $this->playableContent();
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '600']);

        $this->post(route('dev.creative-breaks.store', $content), ['time' => '120.5', 'source' => 'hls'])
            ->assertRedirect(route('dev.creative-breaks.index', ['asset' => $content->id, 'source' => 'hls', 'at' => '120.500']))
            ->assertSessionHas('status', 'Saved break 1 at 2:00.500. 2 breaks saved.');

        $this->assertSame([[1, '120.500'], [2, '600.000']], $this->breaks($content));
        $this->assertSame(
            "vimeo_video_id,position,at_seconds\n{$content->vimeo_video_id},1,120.500\n{$content->vimeo_video_id},2,600.000\n",
            File::get(app(CreativeBreakCsv::class)->path()),
        );
    }

    public function test_marking_keeps_a_break_another_window_saved_after_the_page_loaded(): void
    {
        $content = $this->playableContent();
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        $this->saveAnotherBreakFirst(200_000);

        $this->post(route('dev.creative-breaks.store', $content), ['time' => '300'])
            ->assertSessionHas('status', 'Saved break 3 at 5:00.000. 3 breaks saved.');

        $this->assertSame([[1, '100.000'], [2, '200.000'], [3, '300.000']], $this->breaks($content));
    }

    public function test_editing_a_break_that_another_window_changed_is_rejected(): void
    {
        $content = $this->playableContent();
        $creativeBreak = CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        $this->saveAnotherBreakFirst(200_000);

        $this->patch(route('dev.creative-breaks.update', [$content, $creativeBreak]), ['time' => '5:00'])
            ->assertSessionHasErrors(['time' => 'That break was changed in another window, so nothing was saved. Check the breaks below and try again.'], errorBag: 'mark');

        $this->assertSame([[1, '100.000'], [2, '200.000']], $this->breaks($content));
    }

    public function test_a_break_may_be_marked_at_the_start_as_a_pre_roll(): void
    {
        $content = $this->playableContent();

        $this->post(route('dev.creative-breaks.store', $content), ['time' => '0'])
            ->assertSessionHas('status', 'Saved break 1 at 0:00.000. 1 break saved.');

        $this->assertSame([[1, '0.000']], $this->breaks($content));
    }

    public function test_moving_a_break_past_another_renumbers_them(): void
    {
        $content = $this->playableContent();
        $first = CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => '200']);

        $this->patch(route('dev.creative-breaks.update', [$content, $first]), ['time' => '5:00'])
            ->assertSessionHas('status', 'Saved break 2 at 5:00.000. 2 breaks saved.');

        $this->assertSame([[1, '200.000'], [2, '300.000']], $this->breaks($content));
    }

    public function test_deleting_a_break_renumbers_the_rest(): void
    {
        $content = $this->playableContent();
        $first = CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);
        CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => '200']);

        $this->delete(route('dev.creative-breaks.destroy', [$content, $first]))
            ->assertSessionHas('status', 'Deleted the break at 1:40.000. 1 break saved.');

        $this->assertSame([[1, '200.000']], $this->breaks($content));
        $this->assertStringEndsWith("{$content->vimeo_video_id},1,200.000\n", File::get(app(CreativeBreakCsv::class)->path()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidTimes(): array
    {
        return [
            'not a time' => ['soon', 'Enter a time such as 10:05.250 or 605.25.'],
            'at the end' => ['10:00', 'The break must be before the end of the Content (10:00.000).'],
            'same time as another break' => ['1:40', 'Break 1 is already at 1:40.000.'],
        ];
    }

    #[DataProvider('invalidTimes')]
    public function test_an_invalid_mark_is_rejected_without_saving(string $time, string $message): void
    {
        $content = $this->playableContent();
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);

        $this->post(route('dev.creative-breaks.store', $content), ['time' => $time])
            ->assertSessionHasErrors(['time' => $message], errorBag: 'mark');

        $this->assertSame([[1, '100.000']], $this->breaks($content));
        $this->assertFileDoesNotExist(app(CreativeBreakCsv::class)->path());
    }

    public function test_an_edit_may_keep_its_own_time_and_reports_errors_against_that_break(): void
    {
        $content = $this->playableContent();
        $creativeBreak = CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => '100']);

        $this->patch(route('dev.creative-breaks.update', [$content, $creativeBreak]), ['time' => '1:40'])
            ->assertSessionHasNoErrors();
        $creativeBreak = $content->creativeBreaks()->sole();

        $this->patch(route('dev.creative-breaks.update', [$content, $creativeBreak]), ['time' => 'soon'])
            ->assertSessionHasErrors('time', errorBag: "break{$creativeBreak->id}");
    }

    public function test_breaks_cannot_be_changed_through_another_asset(): void
    {
        $content = $this->playableContent();
        $otherBreak = CreativeBreak::factory()->create();
        $creative = MediaAsset::factory()->creative()->create();

        $this->patch(route('dev.creative-breaks.update', [$content, $otherBreak]), ['time' => '1'])->assertNotFound();
        $this->delete(route('dev.creative-breaks.destroy', [$content, $otherBreak]))->assertNotFound();
        $this->post(route('dev.creative-breaks.store', $creative), ['time' => '1'])->assertNotFound();

        $this->assertModelExists($otherBreak);
    }

    public function test_a_failed_csv_write_leaves_the_database_unchanged(): void
    {
        $content = $this->playableContent();
        File::put($this->seedDataPath, 'a file where the seed directory should be');

        $this->withoutExceptionHandling();

        try {
            $this->post(route('dev.creative-breaks.store', $content), ['time' => '30']);
            $this->fail('A save whose CSV cannot be written must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(CreativeBreakCsv::FileName, $exception->getMessage());
        }

        $this->assertDatabaseCount('creative_breaks', 0);
    }

    /**
     * Simulates another window saving a break after this request loaded its breaks but before it takes the lock.
     */
    private function saveAnotherBreakFirst(int $atMilliseconds): void
    {
        $this->app->bind(ReplaceCreativeBreaks::class, fn (): ReplaceCreativeBreaks => new class(app(CreativeBreakCsv::class), $atMilliseconds) extends ReplaceCreativeBreaks
        {
            private bool $competed = false;

            public function __construct(CreativeBreakCsv $breakCsv, private int $atMilliseconds)
            {
                parent::__construct($breakCsv);
            }

            public function handle(MediaAsset $content, Closure $change): Collection
            {
                if (! $this->competed) {
                    $this->competed = true;
                    parent::handle($content, fn (Collection $creativeBreaks): array => [...$creativeBreaks->map(fn (CreativeBreak $creativeBreak): int => Timecode::fromSeconds($creativeBreak->at_seconds))->all(), $this->atMilliseconds]);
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
    private function breaks(MediaAsset $content): array
    {
        return $content->creativeBreaks()->get()->map(fn (CreativeBreak $creativeBreak): array => [$creativeBreak->position, $creativeBreak->at_seconds])->all();
    }
}
