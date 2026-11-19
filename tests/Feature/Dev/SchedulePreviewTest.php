<?php

namespace Tests\Feature\Dev;

use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\CreativePod;
use App\Models\CreativePodLineupPod;
use App\Models\MediaAsset;
use App\Models\TestCell;
use App\Support\ExperienceDefaultsCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_playable_combination_hands_the_schedule_and_preview_options_to_the_player(): void
    {
        [$content, $cell] = $this->contentWithCell();

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id, 'skip_after' => 5, 'pause_delay' => 2.5, 'prompt_at' => 45.5]))
            ->assertOk()
            ->assertSee('data-skip-after="5"', false)
            ->assertSee('data-pause-delay="2.5"', false)
            ->assertSee('data-pause-prompt-at="45.5"', false)
            ->assertSee('https:\/\/player.test\/creative.mp4', false)
            ->assertSee('Test cell cell-a')
            ->assertDontSee("This combination can't play yet.", false);
    }

    public function test_the_composed_pause_creative_shows_the_test_cell_artwork_with_the_watched_content(): void
    {
        [$content, $cell] = $this->contentWithCell();
        $cell->pauseCreative->update(['image_file' => 'brand-a.png', 'fill_color' => '#7e3c76']);

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id]))
            ->assertOk()
            ->assertSee('data-content-duration="635.5"', false)
            ->assertSee('--pause-creative-fill: #7e3c76', false)
            ->assertSee('http://vite.test:5173/resources/images/pause-creatives/brand-a.png', false)
            ->assertSee('http://vite.test:5173/resources/images/content-thumbnails/200.jpg', false)
            ->assertSee('Resume Episode One');
    }

    public function test_content_without_a_thumbnail_cannot_be_previewed(): void
    {
        [$content, $cell] = $this->contentWithCell();
        $content->update(['thumbnail_file' => null]);

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id]))
            ->assertOk()
            ->assertSee('Episode One has no thumbnail for the pause Creative. Upload one in the Content catalog.')
            ->assertDontSee('data-pause-creative', false);
    }

    public function test_the_defaults_turn_the_skip_button_and_pause_prompt_on(): void
    {
        [$content, $cell] = $this->contentWithCell();

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id]))
            ->assertOk()
            ->assertSee('data-skip-after="1"', false)
            ->assertSee('data-pause-delay="3"', false)
            ->assertSee('data-pause-prompt-at="10"', false)
            ->assertSee('data-continue-after-ms="5000"', false)
            ->assertSee('Continue available after 5.0 s more Content playback.');
    }

    public function test_the_skip_button_and_pause_prompt_can_be_turned_off(): void
    {
        [$content, $cell] = $this->contentWithCell();

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id, 'skip' => 0, 'prompt' => 0]))
            ->assertOk()
            ->assertDontSee('data-skip-after', false)
            ->assertDontSee('data-pause-prompt-at', false);
    }

    public function test_preview_uses_the_saved_window_unless_overridden(): void
    {
        [$content, $cell] = $this->contentWithCell();
        $selection = ['content' => $content->id, 'cell' => $cell->id];

        $this->patch(route('dev.experience-defaults.update'), [
            'pause_creative_window_seconds' => 60, 'skip' => 0, 'skip_after' => 7, 'pause_delay' => 2.5, 'prompt' => 1, 'prompt_at' => 30, 'continue_after' => 12,
        ])
            ->assertRedirect(route('dev.index').'#defaults');
        $this->assertSame("pause_creative_window_seconds,skip,skip_after,pause_delay,prompt,prompt_at,pause_creative_limit,continue_after\n60,0,7,2.5,1,30,1,12\n", file_get_contents(app(ExperienceDefaultsCsv::class)->path()));
        $this->from(route('dev.index'))->patch(route('dev.experience-defaults.update'), ['pause_creative_window_seconds' => 0])
            ->assertSessionHasErrors('pause_creative_window_seconds');

        $this->get(route('dev.schedule-preview.index', $selection + ['pause_creative_window_seconds' => 5, 'skip' => 1, 'skip_after' => 0, 'pause_delay' => 0, 'prompt' => 0, 'continue_after' => 0]))
            ->assertOk()->assertSee('data-pause-creative-window-seconds="5"', false)
            ->assertSee('data-continue-after-ms="0"', false)
            ->assertSee('data-skip-after="0"', false)->assertSee('data-pause-delay="0"', false)->assertDontSee('data-pause-prompt-at=', false);
        $this->get(route('dev.schedule-preview.index', $selection + ['continue_after' => '']))
            ->assertOk()->assertSee('data-pause-creative-window-seconds="60"', false)
            ->assertSee('data-continue-after-ms="12000"', false)
            ->assertSee('Default: Off')->assertSee('placeholder="7"', false)
            ->assertDontSee('data-skip-after=', false)->assertSee('data-pause-delay="2.5"', false)->assertSee('data-pause-prompt-at="30"', false);
        $this->from(route('dev.schedule-preview.index'))->get(route('dev.schedule-preview.index', $selection + ['pause_creative_window_seconds' => 14401]))
            ->assertSessionHasErrors('pause_creative_window_seconds');
    }

    public function test_preview_can_override_the_saved_pause_creative_limit_without_changing_it(): void
    {
        [$content, $cell] = $this->contentWithCell();
        $selection = ['content' => $content->id, 'cell' => $cell->id];

        $this->get(route('dev.schedule-preview.index', $selection))
            ->assertOk()->assertSee('data-pause-creative-limit="1"', false);
        $this->patch(route('dev.experience-defaults.update'), ['pause_creative_limit' => 3])
            ->assertRedirect(route('dev.index').'#defaults');
        $this->get(route('dev.index'))->assertOk()
            ->assertSee('name="pause_creative_limit" type="number" min="0" max="65535" step="1" value="3"', false);

        $this->get(route('dev.schedule-preview.index', $selection + ['pause_creative_limit' => 0]))
            ->assertOk()->assertSee('data-pause-creative-limit="0"', false)
            ->assertDontSee('data-pause-prompt-at=', false);
        $this->get(route('dev.schedule-preview.index', $selection + ['pause_creative_limit' => '']))
            ->assertOk()->assertSee('data-pause-creative-limit="3"', false);
        $this->from(route('dev.index'))->patch(route('dev.experience-defaults.update'), ['pause_creative_limit' => -1])
            ->assertSessionHasErrors('pause_creative_limit');
        $this->from(route('dev.schedule-preview.index'))->get(route('dev.schedule-preview.index', $selection + ['pause_creative_limit' => 1.5]))
            ->assertSessionHasErrors('pause_creative_limit');
    }

    public function test_negative_continue_delay_is_rejected_in_defaults_and_preview(): void
    {
        $this->from(route('dev.index'))->patch(route('dev.experience-defaults.update'), ['continue_after' => -1])
            ->assertSessionHasErrors('continue_after');
        $this->from(route('dev.schedule-preview.index'))->get(route('dev.schedule-preview.index', ['continue_after' => -1]))
            ->assertSessionHasErrors('continue_after');
    }

    public function test_a_break_without_pods_warns_but_still_plays(): void
    {
        [$content, $cell] = $this->contentWithCell();
        CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => 60]);

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id]))
            ->assertOk()
            ->assertSee('This plays, but check the setup.')
            ->assertSee('Break 2 has no pods in ')
            ->assertSee('data-creative-schedule', false);
    }

    public function test_an_unplayable_combination_lists_its_problems_instead_of_the_player(): void
    {
        [$content, $cell] = $this->contentWithCell();
        MediaAsset::query()->where('kind', MediaAssetKind::Creative)->sole()->sources()->delete();

        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id]))
            ->assertOk()
            ->assertSee("This combination can't play yet.", false)
            ->assertSee('has no playback source. Sync the catalog.')
            ->assertDontSee('data-creative-schedule', false);
    }

    public function test_unknown_content_or_test_cell_is_not_found(): void
    {
        [$content, $cell] = $this->contentWithCell();
        $creative = MediaAsset::factory()->creative()->create();

        $this->get(route('dev.schedule-preview.index', ['content' => $creative->id, 'cell' => $cell->id]))->assertNotFound();
        $this->get(route('dev.schedule-preview.index', ['content' => $content->id, 'cell' => $cell->id + 1]))->assertNotFound();
    }

    /**
     * @return array{MediaAsset, TestCell}
     */
    private function contentWithCell(): array
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'title' => 'Episode One', 'thumbnail_file' => '200.jpg', 'duration_seconds' => 635.5]);
        $content->sources()->create(['source_key' => 'hls', 'url' => 'https://player.test/content.m3u8', 'mime_type' => 'application/x-mpegURL', 'is_default' => true, 'sort_order' => 0]);
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 12.5]);

        $creative = MediaAsset::factory()->creative()->create();
        $creative->sources()->create(['source_key' => 'progressive', 'url' => 'https://player.test/creative.mp4', 'mime_type' => 'video/mp4', 'is_default' => true, 'sort_order' => 0]);

        $cell = TestCell::factory()->create(['test_cell_id' => 'cell-a']);
        $pod = CreativePod::factory()->create();
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $cell->creative_pod_lineup_id, 'break_position' => 1, 'sort_order' => 1, 'creative_pod_id' => $pod->id]);

        return [$content, $cell];
    }
}
