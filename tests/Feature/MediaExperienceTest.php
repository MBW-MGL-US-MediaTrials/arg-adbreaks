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
use App\Support\ExperienceDefaultsCsv;
use App\Support\RespondentSession;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MediaExperienceTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{MediaAsset, TestCell}|null */
    private ?array $assignment = null;

    #[TestWith(['local'])]
    #[TestWith(['production'])]
    public function test_intake_stores_the_surveys_assignment_and_returns_only_the_respondent_id(string $environment): void
    {
        $this->app->instance('env', $environment);
        [$content, $cell] = $this->playableAssignment();

        $response = $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'synthetic-person', 'list' => 'panel-a', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind',
        ])->assertCreated();
        $experience = MediaExperience::query()->sole();

        $this->assertDatabaseHas('media_experiences', [
            'id' => $experience->id, 'respondent_id' => 'synthetic-person', 'list' => 'panel-a',
            'content_vimeo_id' => $content->vimeo_video_id, 'test_cell_key' => $cell->test_cell_id, 'state' => null,
        ]);
        $response->assertExactJson(['respondent_id' => 'synthetic-person']);
    }

    public function test_the_survey_entry_link_keeps_the_state_and_opens_the_watch_page_without_ids_in_the_address(): void
    {
        [, $cell] = $this->playableAssignment();
        $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'synthetic-person', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind',
        ])->assertCreated();
        $experienceId = MediaExperience::query()->sole()->id;

        $this->get('/experience?uuid=synthetic-person&state=synthetic-resume-state')
            ->assertStatus(303)->assertRedirect(route('respondent.experience'));

        $this->assertSame('synthetic-resume-state', MediaExperience::findOrFail($experienceId)->state);
        $this->assertDatabaseMissing('media_experiences', ['state' => 'synthetic-resume-state']);
        config(['survey.auto_redirect' => false]);
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-respondent-playback', false)
            ->assertSee('data-pause-creative-resume', false)
            ->assertSee('class="pause-creative-artwork"', false)
            ->assertSee('https:\/\/player.test\/creative.mp4', false)
            ->assertSee('data-auto-redirect="false"', false)
            ->assertDontSee('synthetic-person')
            ->assertDontSee('synthetic-resume-state')
            ->assertDontSee($experienceId)
            ->assertDontSee('Dev tools');

        config(['survey.auto_redirect' => true]);
        $this->get(route('respondent.experience'))->assertOk()->assertSee('data-auto-redirect="true"', false);
    }

    public function test_entry_opens_the_respondents_newest_experience_that_has_not_returned(): void
    {
        $older = $this->openableExperience(['respondent_id' => 'synthetic-repeat']);
        $newer = $this->openableExperience(['respondent_id' => 'synthetic-repeat', 'returned_at' => now()]);
        $this->assertGreaterThan($older->id, $newer->id);

        $this->get('/experience?uuid=synthetic-repeat&state=synthetic-state')->assertRedirect(route('respondent.experience'));

        $this->assertSame($older->id, session(RespondentSession::Key));
        $this->assertNull($newer->refresh()->state);
    }

    public function test_entry_without_a_matching_experience_or_session_is_not_found(): void
    {
        $this->openableExperience(['respondent_id' => 'synthetic-returned', 'returned_at' => now()]);

        $this->get('/experience?uuid=synthetic-unknown&state=synthetic-state')->assertNotFound();
        $this->get('/experience?uuid=synthetic-returned&state=synthetic-state')->assertNotFound();
        $this->get(route('respondent.experience'))->assertNotFound();
    }

    #[TestWith(['uuid[]=synthetic-person&state=synthetic-state', 'The respondent ID in this link is invalid.'])]
    #[TestWith(['uuid=%20&state=synthetic-state', 'The respondent ID in this link is invalid.'])]
    #[TestWith(['uuid=synthetic-person&state[]=synthetic-state', 'The survey state in this link is invalid.'])]
    #[TestWith(['uuid=synthetic-person&state=', 'The survey state in this link is invalid.'])]
    #[TestWith(['uuid=synthetic-person&state=%20%20', 'The survey state in this link is invalid.'])]
    public function test_entry_rejects_malformed_link_values_without_changing_the_experience(string $query, string $message): void
    {
        $experience = $this->openableExperience(['respondent_id' => 'synthetic-person']);

        $this->get('/experience?'.$query)->assertUnprocessable()->assertSee($message);

        $this->assertNull($experience->refresh()->state);
        $this->assertFalse(session()->has(RespondentSession::Key));
    }

    public function test_entry_without_link_state_preserves_any_saved_survey_state(): void
    {
        $experience = $this->openableExperience();
        $entryUrl = '/experience?'.http_build_query(['uuid' => $experience->respondent_id]);

        $experience->update(['state' => 'saved-survey-state']);

        $this->get($entryUrl)->assertStatus(303)->assertRedirect(route('respondent.experience'));
        $this->get(route('respondent.experience'))->assertOk();
        $this->assertSame('saved-survey-state', $experience->refresh()->state);
    }

    public function test_continue_returns_to_the_survey_once_with_the_state_unchanged(): void
    {
        config(['survey.return_url' => 'https://survey.test/survey/selfserve/abc?list=1#resume']);
        $experience = $this->openExperience(' synthetic state&value ');
        $this->complete($experience);

        $this->post(route('respondent.return'))
            ->assertStatus(303)
            ->assertRedirect('https://survey.test/survey/selfserve/abc?list=1&state=%20synthetic%20state%26value%20#resume');

        $this->assertNotNull($experience->refresh()->returned_at);
        $this->assertFalse(session()->has(RespondentSession::Key));
        $this->post(route('respondent.return'))->assertNotFound();
        $this->get('/experience?uuid='.$experience->respondent_id.'&state=synthetic-state')->assertNotFound();
    }

    public function test_return_is_refused_before_completion(): void
    {
        $experience = $this->openExperience();

        $this->post(route('respondent.return'))->assertConflict()->assertSee('Finish watching before returning to the survey.');

        $this->assertNull($experience->refresh()->returned_at);
    }

    #[TestWith([null])]
    #[TestWith(['synthetic state&value'])]
    public function test_saved_external_destination_overrides_the_environment_and_appends_state_only_if_present(?string $state): void
    {
        config(['survey.return_url' => 'https://old-survey.test/']);
        $url = 'https://new-survey.test/resume';
        $this->patch(route('dev.survey-return.update'), ['enabled' => '1', 'url' => $url])->assertRedirect();
        $this->get(route('dev.index'))->assertOk()->assertSee($url);

        $experience = $this->openableExperience();
        $this->get(route('respondent.experience', array_filter(['uuid' => $experience->respondent_id, 'state' => $state])))
            ->assertStatus(303);
        $this->get(route('respondent.experience'))->assertOk();
        $this->complete($experience->refresh());

        $this->post(route('respondent.return'))->assertStatus(303)
            ->assertRedirect($state === null ? $url : $url.'?state=synthetic%20state%26value');
    }

    public function test_saved_internal_destination_overrides_a_configured_external_url(): void
    {
        config(['survey.return_url' => 'https://old-survey.test/']);
        $this->patch(route('dev.survey-return.update'), ['enabled' => '0'])->assertRedirect();
        $experience = $this->openExperience();
        $this->complete($experience);

        $this->post(route('respondent.return'))
            ->assertRedirect(route('dev.api-testing.index').'?state=synthetic-state');
    }

    public function test_saved_internal_destination_in_production_does_not_expose_state_or_dev_tools(): void
    {
        $this->patch(route('dev.survey-return.update'), ['enabled' => '0'])->assertRedirect();
        $experience = $this->openExperience();
        $this->complete($experience);
        $this->app['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->post(route('respondent.return'))->assertRedirect(route('respondent.complete'));
        $this->get(route('respondent.complete'))->assertOk()
            ->assertSee('You have finished watching.')
            ->assertDontSee(route('respondent.return'));
    }

    #[TestWith([null])]
    #[TestWith(['http://survey.test/resume'])]
    public function test_external_destination_requires_an_https_endpoint(?string $url): void
    {
        $this->from(route('dev.index'))
            ->patch(route('dev.survey-return.update'), ['enabled' => '1', 'url' => $url])
            ->assertRedirect(route('dev.index'))
            ->assertSessionHasErrorsIn('surveyReturn', ['url']);

        $this->assertDatabaseCount('survey_return_settings', 0);
    }

    public function test_without_a_return_url_outside_production_the_dev_respondents_page_receives_the_state(): void
    {
        config(['survey.return_url' => null]);
        $experience = $this->openExperience('synthetic-local-state');
        $this->complete($experience);

        $response = $this->post(route('respondent.return'))
            ->assertRedirect(route('dev.api-testing.index').'?state=synthetic-local-state');

        $this->get($response->headers->get('Location'))->assertOk()
            ->assertSee('Returned from the experience')
            ->assertSee('synthetic-local-state');
    }

    #[TestWith([null])]
    #[TestWith(['http://survey.test/survey/selfserve/abc'])]
    public function test_production_refuses_to_return_without_a_valid_https_return_url(?string $returnUrl): void
    {
        $experience = $this->openExperience();
        $this->complete($experience);
        config(['survey.return_url' => $returnUrl]);
        $this->app['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->post(route('respondent.return'))->assertServiceUnavailable();

        $this->assertNull($experience->refresh()->returned_at);
    }

    public function test_each_submission_creates_a_new_run_and_results_use_only_the_newest_experience(): void
    {
        [$content, $cell] = $this->playableAssignment();
        $payload = ['respondent_id' => 'synthetic-repeat', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind'];
        $this->postJson('/api/v1/store-media-experience-parameters', $payload)->assertCreated();
        $old = MediaExperience::query()->sole();
        $old->first_pause_creative_content_ms = 1000;
        $old->pause_creative_visible_ms = 2500;
        $old->save();

        $this->getJson('/api/v1/get-media-experience-results?respondent_id=synthetic-repeat')->assertOk()->assertExactJson([
            'pause_creative_appeared_in_time_window' => true, 'pause_creative_visible_seconds' => 2.5,
        ]);
        $this->postJson('/api/v1/store-media-experience-parameters', array_replace($payload, ['list' => 'different-panel']))->assertCreated();

        $this->assertDatabaseCount('media_experiences', 2);
        $this->getJson('/api/v1/get-media-experience-results?respondent_id=synthetic-repeat')->assertOk()->assertExactJson([
            'pause_creative_appeared_in_time_window' => false, 'pause_creative_visible_seconds' => 0,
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

        $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'synthetic-invalid', 'test_cell_id' => $cell->test_cell_id, 'content_id' => $contentId,
        ])->assertUnprocessable()->assertJsonPath('errors.content_id.0', $message);
        $this->assertDatabaseCount('media_experiences', 0);
    }

    public function test_intake_requires_the_assignment_fields(): void
    {
        $this->postJson('/api/v1/store-media-experience-parameters', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['respondent_id', 'test_cell_id', 'content_id']);
    }

    public function test_intake_rejects_local_database_ids_and_unknown_test_cell_ids(): void
    {
        [, $cell] = $this->playableAssignment();

        foreach ([(string) $cell->id, 'unknown-cell'] as $testCellId) {
            $this->postJson('/api/v1/store-media-experience-parameters', [
                'respondent_id' => 'synthetic-person', 'test_cell_id' => $testCellId, 'content_id' => 'love_is_blind',
            ])->assertUnprocessable()
                ->assertJsonPath('errors.test_cell_id.0', 'Choose a test_cell_id from the configured Test Cell IDs.');
        }

        $this->assertDatabaseEmpty('media_experiences');
    }

    public function test_intake_rejects_an_unplayable_schedule_without_storing_an_experience(): void
    {
        [$content, $cell] = $this->playableAssignment();
        $content->sources()->delete();

        $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'synthetic-unplayable', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind',
        ])->assertUnprocessable()->assertJsonValidationErrors('test_cell_id');
        $this->assertDatabaseCount('media_experiences', 0);
    }

    public function test_results_require_a_respondent_id_and_reject_internal_experience_ids(): void
    {
        $this->getJson('/api/v1/get-media-experience-results?respondent_id=unknown')->assertNotFound();
        $this->getJson('/api/v1/get-media-experience-results?experience_id='.Str::ulid())
            ->assertUnprocessable()->assertJsonValidationErrors(['respondent_id', 'experience_id']);
        $this->getJson('/api/v1/get-media-experience-results?respondent_id=unknown&experience_id='.Str::ulid())
            ->assertUnprocessable()->assertJsonValidationErrors('experience_id');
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

        $this->postJson(route('respondent.events'), $payload)->assertOk()->assertJsonPath('last_sequence', 4);
        $this->postJson(route('respondent.events'), $payload)->assertOk();

        $this->assertDatabaseCount('playback_events', 4);
        $this->assertDatabaseHas('media_experiences', [
            'id' => $experience->id, 'content_watched_ms' => 1000, 'pause_creative_visible_ms' => 4000,
        ]);
        $this->getJson(route('api.get-media-experience-results', ['respondent_id' => $experience->respondent_id]))->assertOk()->assertExactJson([
            'pause_creative_appeared_in_time_window' => true, 'pause_creative_visible_seconds' => 4,
        ]);
    }

    public function test_the_window_uses_cumulative_content_playback_across_pages_and_is_inclusive(): void
    {
        $this->patch(route('dev.experience-defaults.update'), ['pause_creative_window_seconds' => 2, 'skip' => 0, 'pause_delay' => 4.5, 'prompt_at' => 0])
            ->assertRedirect(route('dev.index').'#defaults');
        [, $cell] = $this->playableAssignment();
        $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'window-test', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind',
        ])->assertCreated();
        $id = MediaExperience::query()->sole()->id;
        $this->get(route('respondent.experience', ['uuid' => 'window-test', 'state' => 'test-state']))->assertStatus(303);
        $this->get(route('respondent.experience'))->assertOk();
        $this->postJson(route('respondent.events'), [
            'page_id' => MediaExperience::findOrFail($id)->active_page_id,
            'events' => [$this->event(1, 15000, 1000, 0)],
        ])->assertOk();

        app(ExperienceDefaultsCsv::class)->save(['pause_creative_window_seconds' => 1, 'skip' => 1, 'pause_delay' => 3, 'prompt_at' => 10]);
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-skip-after=""', false)
            ->assertSee('data-pause-delay="4.5"', false)
            ->assertSee('data-pause-prompt-at="0"', false);
        $this->postJson(route('respondent.events'), [
            'page_id' => MediaExperience::findOrFail($id)->active_page_id,
            'events' => [$this->event(1, 15000, 1000, 1500)],
        ])->assertOk();
        $this->getJson('/api/v1/get-media-experience-results?respondent_id=window-test')->assertOk()->assertExactJson([
            'pause_creative_appeared_in_time_window' => true, 'pause_creative_visible_seconds' => 1.5,
        ]);
    }

    public function test_a_run_keeps_its_pause_creative_limit_and_reserved_appearances_survive_reload(): void
    {
        app(ExperienceDefaultsCsv::class)->save(['pause_creative_limit' => 2]);
        [, $cell] = $this->playableAssignment();
        $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'limit-test', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind',
        ])->assertCreated();
        $this->get(route('respondent.experience', ['uuid' => 'limit-test', 'state' => 'test-state']))->assertStatus(303);

        app(ExperienceDefaultsCsv::class)->save(['pause_creative_limit' => 0]);
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-pause-creative-limit="2"', false);
        $this->postJson(route('respondent.pause-creative'), ['page_id' => MediaExperience::query()->sole()->active_page_id])
            ->assertOk()->assertExactJson(['granted' => true]);

        // Reload before any playback event is saved: the reserved appearance still counts.
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-pause-creative-limit="1"', false)
            ->assertSee('data-pause-prompt-at=""', false);
        $page = MediaExperience::query()->sole()->active_page_id;
        $this->postJson(route('respondent.pause-creative'), ['page_id' => $page])->assertExactJson(['granted' => true]);
        $this->postJson(route('respondent.pause-creative'), ['page_id' => $page])->assertExactJson(['granted' => false]);
        $this->assertDatabaseHas('media_experiences', ['respondent_id' => 'limit-test', 'pause_creative_limit' => 2, 'pause_creatives_shown' => 2]);
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-pause-creative-limit="0"', false)
            ->assertDontSee('data-pause-creative-resume', false);
    }

    public function test_a_replaced_page_cannot_reserve_a_pause_creative_appearance(): void
    {
        $experience = $this->openExperience();
        $oldPage = $experience->active_page_id;
        $this->get(route('respondent.experience'))->assertOk();

        $this->postJson(route('respondent.pause-creative'), ['page_id' => $oldPage])->assertConflict();
        $this->assertSame(0, $experience->refresh()->pause_creatives_shown);
    }

    public function test_upgrading_preserves_recorded_pause_appearances_and_existing_reservations(): void
    {
        $seen = $this->openExperience();
        $this->postJson(route('respondent.events'), [
            'page_id' => $seen->active_page_id,
            'events' => [$this->event(1, 2000, 1000, 500, 'pause_creative_shown')],
        ])->assertOk();
        $unseen = $this->openableExperience();
        $alreadyCounted = $this->openableExperience(['pause_creative_limit' => 3]);
        $alreadyCounted->forceFill(['pause_creative_appeared' => true, 'pause_creatives_shown' => 2])->save();

        // The test database already has the newer schema; replay only the data migration.
        $migration = require database_path('migrations/2026_11_19_143844_backfill_pause_creative_appearances.php');
        $migration->up();

        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-pause-creative-limit="0"', false)
            ->assertSee('data-pause-prompt-at=""', false)
            ->assertDontSee('data-pause-creative-resume', false);
        $this->assertSame(0, $unseen->refresh()->pause_creatives_shown);
        $this->assertSame(2, $alreadyCounted->refresh()->pause_creatives_shown);
    }

    public function test_a_late_pause_creative_counts_toward_visibility_but_not_the_window(): void
    {
        $experience = $this->openExperience();
        $experience->update(['pause_creative_window_seconds' => 1]);
        $this->postJson(route('respondent.events'), [
            'page_id' => $experience->active_page_id,
            'events' => [$this->event(1, 5000, 1001, 1500)],
        ])->assertOk();

        $this->getJson(route('api.get-media-experience-results', ['respondent_id' => $experience->respondent_id]))->assertOk()->assertExactJson([
            'pause_creative_appeared_in_time_window' => false, 'pause_creative_visible_seconds' => 1.5,
        ]);
    }

    public function test_reloading_retains_saved_totals_and_rejects_the_old_page(): void
    {
        $experience = $this->openExperience();
        $oldPage = $experience->active_page_id;
        $this->postJson(route('respondent.events'), [
            'page_id' => $oldPage, 'events' => [$this->event(1, 3000, 0, 2000)],
        ])->assertOk();
        $this->get(route('respondent.experience'))->assertOk();
        $experience->refresh();

        $this->postJson(route('respondent.events'), [
            'page_id' => $oldPage, 'events' => [$this->event(2, 4000, 0, 3000)],
        ])->assertConflict();
        $this->postJson(route('respondent.events'), [
            'page_id' => $experience->active_page_id, 'events' => [$this->event(1, 2000, 0, 1000)],
        ])->assertOk();
        $this->assertDatabaseHas('media_experiences', ['id' => $experience->id, 'pause_creative_visible_ms' => 3000]);
    }

    public function test_out_of_order_or_impossible_counters_roll_back_the_entire_batch(): void
    {
        $experience = $this->openExperience();

        $this->postJson(route('respondent.events'), [
            'page_id' => $experience->active_page_id,
            'events' => [$this->event(1, 1000, 1000, 0), $this->event(3, 2000, 1000, 0)],
        ])->assertUnprocessable()->assertJsonValidationErrors('events');
        $this->postJson(route('respondent.events'), [
            'page_id' => $experience->active_page_id, 'events' => [$this->event(1, 1000, 1001, 0)],
        ])->assertUnprocessable()->assertJsonValidationErrors('events');
        $this->assertDatabaseCount('playback_events', 0);
        $this->assertDatabaseHas('media_experiences', ['id' => $experience->id, 'content_watched_ms' => 0]);
    }

    public function test_continue_requires_five_seconds_and_saves_the_last_exposure_before_returning(): void
    {
        $experience = $this->openExperience();
        $url = route('respondent.events');
        $this->postJson($url, [
            'page_id' => $experience->active_page_id, 'complete' => true,
            'events' => [$this->event(1, 4999, 4999, 0, 'continue')],
        ])->assertUnprocessable()->assertJsonValidationErrors('complete');
        $this->assertDatabaseCount('playback_events', 0);

        $payload = [
            'page_id' => $experience->active_page_id, 'complete' => true,
            'events' => [$this->event(1, 8000, 5000, 3000, 'continue')],
        ];
        $this->postJson($url, $payload)->assertOk()->assertExactJson(['last_sequence' => 1, 'completed' => true]);
        $this->postJson($url, $payload)->assertOk();
        $this->assertDatabaseCount('playback_events', 1);
        $this->assertNotNull($experience->refresh()->completed_at);
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('You have finished watching.')
            ->assertSee(route('respondent.return'))
            ->assertDontSee('data-respondent-playback', false);
        $this->getJson(route('api.get-media-experience-results', ['respondent_id' => $experience->respondent_id]))->assertExactJson([
            'pause_creative_appeared_in_time_window' => true, 'pause_creative_visible_seconds' => 3,
        ]);
    }

    public function test_continue_uses_the_delay_saved_when_the_run_was_stored(): void
    {
        app(ExperienceDefaultsCsv::class)->save(['continue_after' => 8]);
        [, $cell] = $this->playableAssignment();
        $this->postJson('/api/v1/store-media-experience-parameters', [
            'respondent_id' => 'continue-test', 'test_cell_id' => $cell->test_cell_id, 'content_id' => 'love_is_blind',
        ])->assertCreated();
        app(ExperienceDefaultsCsv::class)->save(['continue_after' => 2]);

        $this->get(route('respondent.experience', ['uuid' => 'continue-test', 'state' => 'test-state']))->assertStatus(303);
        $this->get(route('respondent.experience'))->assertOk()
            ->assertSee('data-continue-after-ms="8000"', false);

        $payload = ['page_id' => MediaExperience::query()->sole()->active_page_id, 'complete' => true];
        $this->postJson(route('respondent.events'), $payload + [
            'events' => [$this->event(1, 7999, 7999, 0, 'continue')],
        ])->assertUnprocessable()->assertJsonPath('errors.complete.0', 'Watch 8 seconds of Content before continuing.');
        $this->postJson(route('respondent.events'), $payload + [
            'events' => [$this->event(1, 8000, 8000, 0, 'continue')],
        ])->assertOk()->assertExactJson(['last_sequence' => 1, 'completed' => true]);
    }

    public function test_completed_history_cannot_be_extended(): void
    {
        $experience = $this->openExperience();
        $experience->completed_at = now();
        $experience->save();

        $this->postJson(route('respondent.events'), [
            'page_id' => $experience->active_page_id, 'events' => [$this->event(1, 1000, 1000, 0)],
        ])->assertConflict();
        $this->assertDatabaseCount('playback_events', 0);
    }

    public function test_setup_rows_can_be_recreated_without_losing_the_stable_assignment(): void
    {
        $experience = $this->openExperience();
        $cell = $experience->testCell;
        $attributes = $cell->only(['test_cell_id', 'pause_creative_id', 'creative_pod_lineup_id']);
        $cell->delete();
        $this->get(route('respondent.experience'))->assertConflict();
        TestCell::query()->create($attributes);

        $this->get(route('respondent.experience'))->assertOk()->assertSee('data-respondent-playback', false);
        $this->assertDatabaseHas('media_experiences', ['id' => $experience->id, 'test_cell_key' => $attributes['test_cell_id']]);
    }

    public function test_watch_returns_unavailable_when_assigned_content_becomes_a_creative(): void
    {
        $experience = $this->openExperience();
        $experience->content->update(['kind' => MediaAssetKind::Creative]);
        $pageId = $experience->active_page_id;

        $this->get(route('respondent.experience'))->assertConflict();

        $this->assertSame($pageId, $experience->refresh()->active_page_id);
    }

    /** @param  array<string, mixed>  $attributes */
    private function openableExperience(array $attributes = []): MediaExperience
    {
        [$content, $cell] = $this->assignment ??= $this->playableAssignment();

        return MediaExperience::factory()->create([
            'content_vimeo_id' => (string) $content->vimeo_video_id, 'test_cell_key' => $cell->test_cell_id, ...$attributes,
        ]);
    }

    private function openExperience(string $state = 'synthetic-state'): MediaExperience
    {
        $experience = $this->openableExperience();
        $this->get('/experience?'.http_build_query(['uuid' => $experience->respondent_id, 'state' => $state], encoding_type: PHP_QUERY_RFC3986))->assertRedirect();
        $this->get(route('respondent.experience'))->assertOk();

        return $experience->refresh();
    }

    private function complete(MediaExperience $experience): void
    {
        $this->postJson(route('respondent.events'), [
            'page_id' => $experience->active_page_id, 'complete' => true,
            'events' => [$this->event(1, 6000, 5000, 0, 'continue')],
        ])->assertOk()->assertJsonPath('completed', true);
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
