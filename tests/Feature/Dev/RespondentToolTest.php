<?php

namespace Tests\Feature\Dev;

use App\ApprovedContent;
use App\Models\MediaAsset;
use App\Models\TestCell;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RespondentToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_tool_offers_active_content_and_stable_survey_assignment_identifiers_without_creating_an_experience(): void
    {
        $content = MediaAsset::factory()->content()->create(['content_id' => ApprovedContent::LoveIsBlind]);
        MediaAsset::factory()->content()->create(['is_active' => false, 'content_id' => ApprovedContent::Bridgerton]);
        MediaAsset::factory()->content()->create();
        MediaAsset::factory()->creative()->create();
        $cell = TestCell::factory()->create();

        $this->get(route('dev.api-testing.index'))
            ->assertOk()
            ->assertViewHas('contents', fn (Collection $contents): bool => $contents->modelKeys() === [$content->id])
            ->assertViewHas('cells', fn (Collection $cells): bool => $cells->modelKeys() === [$cell->id])
            ->assertSee('value="love_is_blind"', false)
            ->assertSee('value="'.$cell->test_cell_id.'"', false)
            ->assertSee('Allowed Content and Test Cell IDs')
            ->assertSee('<code>bridgerton</code>', false)
            ->assertSee('<code>'.$cell->test_cell_id.'</code>', false)
            ->assertDontSee('value="experience_id"', false)
            ->assertSee(route('api.store-media-experience-parameters'))
            ->assertSee(route('api.get-media-experience-results'));

        $this->assertDatabaseEmpty('media_experiences');
    }

    public function test_missing_setup_explains_how_to_enable_intake_and_keeps_stats_lookup_available(): void
    {
        $this->get(route('dev.api-testing.index'))
            ->assertOk()
            ->assertSee('before creating an experience')
            ->assertSee(route('dev.catalog.index'))
            ->assertSee(route('dev.test-cells.index'))
            ->assertSee('Get Media Experience Results')
            ->assertSee('data-stats-form', false);
    }
}
