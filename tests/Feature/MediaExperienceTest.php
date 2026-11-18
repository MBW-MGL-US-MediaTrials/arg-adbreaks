<?php

namespace Tests\Feature;

use App\ApprovedContent;
use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\CreativePod;
use App\Models\CreativePodLineupPod;
use App\Models\MediaAsset;
use App\Models\MediaExperience;
use App\Models\TestCell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_intake_stores_the_surveys_assignment_and_returns_a_watch_url_without_exposing_the_survey_id(): void
    {
        [$content, $cell] = $this->playableAssignment();

        $response = $this->postJson('/api/v1/media-experiences', [
            'id' => 'synthetic-person', 'list' => 'panel-a', 'test_cell' => $cell->key, 'content_id' => 'love_is_blind',
        ])->assertCreated();
        $experience = MediaExperience::query()->sole();

        $this->assertDatabaseHas('media_experiences', [
            'id' => $experience->id, 'survey_id' => 'synthetic-person', 'list' => 'panel-a',
            'content_vimeo_id' => $content->vimeo_video_id, 'test_cell_key' => $cell->key,
        ]);
        $response->assertExactJson(['experience' => $experience->id, 'watch_url' => route('respondent.watch', $experience)]);
        $this->get($response->json('watch_url'))->assertOk()
            ->assertSee('data-respondent-playback', false)
            ->assertSee('data-pause-creative-resume', false)
            ->assertSee('class="pause-creative-artwork"', false)
            ->assertSee('https:\/\/player.test\/creative.mp4', false)
            ->assertDontSee('synthetic-person')
            ->assertDontSee('Dev tools');
    }

    public function test_each_submission_creates_a_new_ulid_and_stats_by_id_use_only_the_newest_experience(): void
    {
        [$content, $cell] = $this->playableAssignment();
        $payload = ['id' => 'synthetic-repeat', 'test_cell' => $cell->key, 'content_id' => 'love_is_blind'];
        $first = $this->postJson('/api/v1/media-experiences', $payload)->assertCreated()->json('experience');
        $old = MediaExperience::findOrFail($first);
        $old->pause_creative_appeared = true;
        $old->pause_creative_visible_ms = 2500;
        $old->save();

        $second = $this->postJson('/api/v1/media-experiences', $payload)->assertCreated()->json('experience');

        $this->assertNotSame($first, $second);
        $this->assertDatabaseCount('media_experiences', 2);
        $this->getJson('/api/v1/pause-creative-stats?id=synthetic-repeat')->assertOk()->assertExactJson([
            'pause_creative_appeared' => false, 'pause_creative_visible_seconds' => 0,
        ]);
        $this->getJson('/api/v1/pause-creative-stats?experience='.$first)->assertOk()->assertExactJson([
            'pause_creative_appeared' => true, 'pause_creative_visible_seconds' => 2.5,
        ]);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function rejectedContentIds(): array
    {
        return [
            'numeric Vimeo ID' => ['1246723172', 'Choose a content_id from the approved Content list.'],
            'not approved' => ['stranger_things', 'Choose a content_id from the approved Content list.'],
            'approved but unmapped' => ['the_ultimatum', 'the_ultimatum is approved but not yet mapped to an active Vimeo Content video.'],
            'mapped to inactive Content' => ['bridgerton', 'bridgerton is approved but not yet mapped to an active Vimeo Content video.'],
        ];
    }

    #[DataProvider('rejectedContentIds')]
    public function test_intake_accepts_only_approved_content_ids_mapped_to_active_content(mixed $contentId, string $message): void
    {
        [, $cell] = $this->playableAssignment();
        MediaAsset::factory()->content()->create(['content_id' => ApprovedContent::Bridgerton, 'is_active' => false]);

        $this->postJson('/api/v1/media-experiences', [
            'id' => 'synthetic-invalid', 'test_cell' => $cell->key, 'content_id' => $contentId,
        ])->assertUnprocessable()->assertJsonPath('errors.content_id.0', $message);
        $this->assertDatabaseCount('media_experiences', 0);
    }

    public function test_intake_requires_the_assignment_fields(): void
    {
        $this->postJson('/api/v1/media-experiences', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['id', 'test_cell', 'content_id']);
    }

    public function test_intake_rejects_an_unplayable_schedule_without_storing_an_experience(): void
    {
        [$content, $cell] = $this->playableAssignment();
        $content->sources()->delete();

        $this->postJson('/api/v1/media-experiences', [
            'id' => 'synthetic-unplayable', 'test_cell' => $cell->key, 'content_id' => 'love_is_blind',
        ])->assertUnprocessable()->assertJsonValidationErrors('test_cell');
        $this->assertDatabaseCount('media_experiences', 0);
    }

    public function test_unknown_stats_are_not_found_and_an_ambiguous_lookup_is_rejected(): void
    {
        $this->getJson('/api/v1/pause-creative-stats?id=unknown')->assertNotFound();
        $this->getJson('/api/v1/pause-creative-stats')->assertUnprocessable()->assertJsonValidationErrors(['id', 'experience']);
        $this->getJson('/api/v1/pause-creative-stats?id=unknown&experience='.Str::ulid())
            ->assertUnprocessable()->assertJsonValidationErrors(['id', 'experience']);
    }

    public function test_events_are_saved_once_and_pause_exposure_accumulates_across_appearances(): void
    {
        $experience = $this->openExperience();
        $events = [
            $this->event(1, 2000, 1000, 0),
            $this->event(2, 5000, 1000, 2500, 'pause_creative_hidden'),
            $this->event(3, 9000, 1000, 2500, 'visibility'),
            $this->event(4, 11000, 1000, 4000, 'pause_creative_hidden'),
        ];
        $payload = ['page_id' => $experience->active_page_id, 'events' => $events];

        $this->postJson(route('respondent.events', $experience), $payload)->assertOk()->assertJsonPath('last_sequence', 4);
        $this->postJson(route('respondent.events', $experience), $payload)->assertOk();

        $this->assertDatabaseCount('playback_events', 4);
        $this->assertDatabaseHas('media_experiences', [
            'id' => $experience->id, 'content_watched_ms' => 1000, 'pause_creative_visible_ms' => 4000,
        ]);
        $this->getJson('/api/v1/pause-creative-stats?experience='.$experience->id)->assertOk()->assertExactJson([
            'pause_creative_appeared' => true, 'pause_creative_visible_seconds' => 4,
        ]);
    }

    public function test_reloading_retains_saved_totals_and_rejects_the_old_page(): void
    {
        $experience = $this->openExperience();
        $oldPage = $experience->active_page_id;
        $this->postJson(route('respondent.events', $experience), [
            'page_id' => $oldPage, 'events' => [$this->event(1, 3000, 0, 2000)],
        ])->assertOk();
        $this->get(route('respondent.watch', $experience))->assertOk();
        $experience->refresh();

        $this->postJson(route('respondent.events', $experience), [
            'page_id' => $oldPage, 'events' => [$this->event(2, 4000, 0, 3000)],
        ])->assertConflict();
        $this->postJson(route('respondent.events', $experience), [
            'page_id' => $experience->active_page_id, 'events' => [$this->event(1, 2000, 0, 1000)],
        ])->assertOk();
        $this->assertDatabaseHas('media_experiences', ['id' => $experience->id, 'pause_creative_visible_ms' => 3000]);
    }

    public function test_out_of_order_or_impossible_counters_roll_back_the_entire_batch(): void
    {
        $experience = $this->openExperience();

        $this->postJson(route('respondent.events', $experience), [
            'page_id' => $experience->active_page_id,
            'events' => [$this->event(1, 1000, 1000, 0), $this->event(3, 2000, 1000, 0)],
        ])->assertUnprocessable()->assertJsonValidationErrors('events');
        $this->postJson(route('respondent.events', $experience), [
            'page_id' => $experience->active_page_id, 'events' => [$this->event(1, 1000, 1001, 0)],
        ])->assertUnprocessable()->assertJsonValidationErrors('events');
        $this->assertDatabaseCount('playback_events', 0);
        $this->assertDatabaseHas('media_experiences', ['id' => $experience->id, 'content_watched_ms' => 0]);
    }

    public function test_continue_requires_five_seconds_and_saves_the_last_exposure_before_redirecting(): void
    {
        $experience = $this->openExperience();
        $url = route('respondent.events', $experience);
        $this->postJson($url, [
            'page_id' => $experience->active_page_id, 'complete' => true,
            'events' => [$this->event(1, 4999, 4999, 0, 'continue')],
        ])->assertUnprocessable()->assertJsonValidationErrors('complete');
        $this->assertDatabaseCount('playback_events', 0);

        $payload = [
            'page_id' => $experience->active_page_id, 'complete' => true,
            'events' => [$this->event(1, 8000, 5000, 3000, 'continue')],
        ];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('redirect_url', route('respondent.thank-you', $experience));
        $this->postJson($url, $payload)->assertOk();
        $this->assertDatabaseCount('playback_events', 1);
        $this->assertNotNull($experience->refresh()->completed_at);
        $this->get(route('respondent.thank-you', $experience))->assertOk()
            ->assertSee('data-experience-results', false)
            ->assertSee(route('api.pause-creative-stats', ['experience' => $experience->id]));
        $this->get(route('respondent.watch', $experience))->assertRedirect(route('respondent.thank-you', $experience));
        $this->getJson('/api/v1/pause-creative-stats?experience='.$experience->id)->assertExactJson([
            'pause_creative_appeared' => true, 'pause_creative_visible_seconds' => 3,
        ]);
    }

    public function test_results_cannot_be_opened_before_completion_and_completed_history_cannot_be_extended(): void
    {
        $experience = $this->openExperience();
        $this->get(route('respondent.thank-you', $experience))->assertConflict();
        $experience->completed_at = now();
        $experience->save();

        $this->postJson(route('respondent.events', $experience), [
            'page_id' => $experience->active_page_id, 'events' => [$this->event(1, 1000, 1000, 0)],
        ])->assertConflict();
        $this->assertDatabaseCount('playback_events', 0);
    }

    public function test_setup_rows_can_be_recreated_without_losing_the_stable_assignment(): void
    {
        $experience = $this->openExperience();
        $cell = $experience->testCell;
        $attributes = $cell->only(['key', 'label', 'pause_creative_id', 'creative_pod_lineup_id']);
        $cell->delete();
        $this->get(route('respondent.watch', $experience))->assertConflict();
        TestCell::query()->create($attributes);

        $this->get(route('respondent.watch', $experience))->assertOk()->assertSee('data-respondent-playback', false);
        $this->assertDatabaseHas('media_experiences', ['id' => $experience->id, 'test_cell_key' => $attributes['key']]);
    }

    public function test_watch_returns_unavailable_when_assigned_content_becomes_a_creative(): void
    {
        $experience = $this->openExperience();
        $experience->content->update(['kind' => MediaAssetKind::Creative]);
        $pageId = $experience->active_page_id;

        $this->get(route('respondent.watch', $experience))->assertConflict();

        $this->assertSame($pageId, $experience->refresh()->active_page_id);
    }

    private function openExperience(): MediaExperience
    {
        [$content, $cell] = $this->playableAssignment();
        $experience = MediaExperience::factory()->create(['content_vimeo_id' => (string) $content->vimeo_video_id, 'test_cell_key' => $cell->key]);
        $this->get(route('respondent.watch', $experience))->assertOk();

        return $experience->refresh();
    }

    /** @return array{MediaAsset, TestCell} */
    private function playableAssignment(): array
    {
        $content = MediaAsset::factory()->content()->withThumbnail()->create(['content_id' => ApprovedContent::LoveIsBlind]);
        $content->sources()->create(['source_key' => 'progressive', 'url' => 'https://player.test/content.mp4', 'mime_type' => 'video/mp4', 'is_default' => true, 'sort_order' => 0]);
        CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 12]);
        $creative = MediaAsset::factory()->creative()->create();
        $creative->sources()->create(['source_key' => 'progressive', 'url' => 'https://player.test/creative.mp4', 'mime_type' => 'video/mp4', 'is_default' => true, 'sort_order' => 0]);
        $cell = TestCell::factory()->create();
        $pod = CreativePod::factory()->create();
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $cell->creative_pod_lineup_id, 'break_position' => 1, 'sort_order' => 1, 'creative_pod_id' => $pod->id]);

        return [$content, $cell];
    }

    /** @return array<string, mixed> */
    private function event(int $sequence, int $elapsed, int $content, int $pause, string $event = 'heartbeat'): array
    {
        return [
            'sequence' => $sequence, 'event' => $event, 'elapsed_ms' => $elapsed, 'content_ms' => $content,
            'pause_visible_ms' => $pause, 'pause_creative_appeared' => $pause > 0, 'position_seconds' => 12.5,
            'creative_id' => null, 'document_visible' => true, 'focused' => true, 'fullscreen' => false,
            'intersection_ratio' => 1, 'player_width' => 1280, 'player_height' => 720,
            'viewport_width' => 1440, 'viewport_height' => 900,
        ];
    }
}
