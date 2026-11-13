<?php

namespace Tests\Feature\Dev;

use App\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_lists_only_content_and_uses_the_default_source(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Big Buck Bunny']);
        $creative = MediaAsset::factory()->creative()->create(['title' => 'Pause Creative']);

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

        $this->get(route('dev.player.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('Big Buck Bunny')
            ->assertSee('value="hls" selected', false)
            ->assertSee('<source src="https://media.example.test/bunny.m3u8" type="application/x-mpegURL">', false)
            ->assertDontSee('Pause Creative');
    }

    public function test_player_can_select_an_alternate_source_for_the_content(): void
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

        $this->get(route('dev.player.index', ['asset' => $content->id, 'source' => 'mp4']))
            ->assertOk()
            ->assertSee('value="mp4" selected', false)
            ->assertSee('<source src="https://media.example.test/bunny.mp4" type="video/mp4">', false)
            ->assertDontSee('<source src="https://media.example.test/bunny.m3u8"', false);
    }

    public function test_player_does_not_allow_a_creative_asset_to_be_selected(): void
    {
        $creative = MediaAsset::factory()->creative()->create();

        $this->get(route('dev.player.index', ['asset' => $creative->id]))
            ->assertNotFound();
    }

    public function test_player_reports_when_selected_content_has_no_playback_source(): void
    {
        $content = MediaAsset::factory()->content()->create(['title' => 'Unlinked Content']);

        $this->get(route('dev.player.index', ['asset' => $content->id]))
            ->assertOk()
            ->assertSee('No playback source is available for Unlinked Content.')
            ->assertDontSee('id="content-player"', false);
    }

    public function test_player_explains_when_there_is_no_content_in_the_catalog(): void
    {
        $this->get(route('dev.player.index'))
            ->assertOk()
            ->assertSee('There is no Content in the catalog yet.')
            ->assertSee(route('dev.catalog.index'), false);
    }

    public function test_player_rejects_a_source_not_belonging_to_the_selected_content(): void
    {
        $content = MediaAsset::factory()->content()->create();
        $content->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://media.example.test/bunny.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'is_default' => true,
        ]);

        $this->get(route('dev.player.index', ['asset' => $content->id, 'source' => 'mp4']))
            ->assertNotFound();
    }
}
