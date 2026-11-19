<?php

declare(strict_types=1);

namespace Tests\Feature\Dev;

use App\ApprovedContent;
use App\Http\Requests\Dev\UpdateMediaAssetRequest;
use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Support\MediaAssetCatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_lists_each_asset_with_its_vimeo_details(): void
    {
        MediaAsset::factory()->creative()->create([
            'title' => 'Pause Creative A',
            'vimeo_name' => 'pause_a_v3.mp4',
            'vimeo_video_id' => 123456789,
            'vimeo_folder_path' => 'Creative / Pause',
            'duration_seconds' => '75.000',
            'is_missing_from_vimeo' => true,
        ]);

        $response = $this->get(route('dev.catalog.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['Pause Creative A', 'Vimeo: pause_a_v3.mp4', 'Creative', '1:15', 'available', 'Creative / Pause', '123456789', 'Missing']);
        $response->assertSee('https://vimeo.com/123456789', false);
    }

    public function test_catalog_flags_active_content_whose_break_count_differs_from_the_rest(): void
    {
        MediaAsset::factory()->content()->has(CreativeBreak::factory()->count(2)->sequence(['position' => 1], ['position' => 2]))->create(['title' => 'Agrees A']);
        MediaAsset::factory()->content()->has(CreativeBreak::factory()->count(2)->sequence(['position' => 1], ['position' => 2]))->create(['title' => 'Agrees B']);
        MediaAsset::factory()->content()->has(CreativeBreak::factory())->create(['title' => 'Short of breaks']);
        MediaAsset::factory()->content()->create(['title' => 'Retired', 'is_active' => false]);

        $this->get(route('dev.catalog.index', ['sort' => 'title']))
            ->assertOk()
            ->assertSee('Active Content does not share one break count')
            ->assertSeeInOrder(['1 break: 1 Content', '2 breaks: 2 Content', 'Most Content has 2'])
            ->assertSeeInOrder(['Short of breaks', '1 · differs'])
            ->assertDontSee('2 · differs')
            ->assertDontSee('0 · differs');
    }

    public function test_catalog_has_no_break_count_warning_when_active_content_agrees_or_is_tied(): void
    {
        MediaAsset::factory()->content()->has(CreativeBreak::factory())->create();
        MediaAsset::factory()->content()->has(CreativeBreak::factory())->create();

        $this->get(route('dev.catalog.index'))
            ->assertOk()
            ->assertDontSee('does not share one break count');

        MediaAsset::factory()->content()->create();
        MediaAsset::factory()->content()->create();

        $this->get(route('dev.catalog.index'))
            ->assertOk()
            ->assertSee('No count is most common yet.')
            ->assertSee('1 · differs')
            ->assertSee('0 · differs');
    }

    public function test_empty_catalog_explains_how_to_import(): void
    {
        $this->get(route('dev.catalog.index'))
            ->assertOk()
            ->assertSee('The catalog is empty.');
    }

    public function test_catalog_sorts_by_a_whitelisted_column_and_direction(): void
    {
        MediaAsset::factory()->create(['title' => 'Short', 'duration_seconds' => 30]);
        MediaAsset::factory()->create(['title' => 'Long', 'duration_seconds' => 3000]);
        MediaAsset::factory()->create(['title' => 'Medium', 'duration_seconds' => 600]);

        $this->get(route('dev.catalog.index', ['sort' => 'duration', 'direction' => 'desc']))
            ->assertSeeInOrder(['Long', 'Medium', 'Short']);
    }

    public function test_catalog_defaults_to_content_id_order_with_unmapped_assets_last(): void
    {
        MediaAsset::factory()->content()->create(['title' => 'First by title', 'content_id' => ApprovedContent::VirginRiver]);
        MediaAsset::factory()->content()->create(['title' => 'Unmapped title', 'content_id' => null]);
        MediaAsset::factory()->content()->create(['title' => 'Last by title', 'content_id' => ApprovedContent::Bridgerton]);

        $this->get(route('dev.catalog.index'))
            ->assertOk()
            ->assertSeeInOrder(['Last by title', 'First by title', 'Unmapped title']);
    }

    public function test_unknown_sort_column_falls_back_to_the_default_order(): void
    {
        MediaAsset::factory()->creative()->create(['title' => 'A Creative']);
        MediaAsset::factory()->content()->create(['title' => 'B Content']);

        $this->get(route('dev.catalog.index', ['sort' => 'id; drop table media_assets', 'direction' => 'sideways']))
            ->assertOk()
            ->assertSeeInOrder(['B Content', 'A Creative']);
    }

    public function test_catalog_filters_by_kind(): void
    {
        MediaAsset::factory()->content()->create(['title' => 'Episode One']);
        MediaAsset::factory()->creative()->create(['title' => 'Pause Creative']);

        $this->get(route('dev.catalog.index', ['kind' => 'creative']))
            ->assertSee('Pause Creative')
            ->assertDontSee('Episode One');
    }

    public function test_saving_a_row_updates_title_and_active_and_rewrites_the_seed_csv(): void
    {
        $asset = MediaAsset::factory()->create(['title' => 'Old title', 'is_active' => true]);

        $this->from(route('dev.catalog.index', ['sort' => 'title']))
            ->patch(route('dev.catalog.update', $asset), ['title' => '  Episode One  ', 'is_active' => '0'])
            ->assertRedirect(route('dev.catalog.index', ['sort' => 'title']))
            ->assertSessionHas('status', 'Saved Episode One.');

        $asset->refresh();
        $this->assertSame('Episode One', $asset->title);
        $this->assertFalse($asset->is_active);

        $rows = app(MediaAssetCatalogCsv::class)->read();
        $this->assertCount(1, $rows);
        $this->assertSame('Episode One', $rows[0]['title']);
        $this->assertFalse($rows[0]['is_active']);
    }

    public function test_saving_a_content_id_maps_it_in_the_seed_csv_and_clears_it_from_the_unmapped_list(): void
    {
        $asset = MediaAsset::factory()->content()->create(['title' => 'Bridgerton']);
        $this->get(route('dev.catalog.index'))->assertSeeInOrder(['Not mapped to an active Content yet (10 of 10)', 'bridgerton']);

        $this->patch(route('dev.catalog.update', $asset), ['title' => 'Bridgerton', 'is_active' => '1', 'content_id' => 'bridgerton'])
            ->assertSessionHasNoErrors();

        $this->assertSame(ApprovedContent::Bridgerton, $asset->refresh()->content_id);
        $this->assertSame(ApprovedContent::Bridgerton, app(MediaAssetCatalogCsv::class)->read()[0]['content_id']);
        $this->get(route('dev.catalog.index'))->assertSee('Not mapped to an active Content yet (9 of 10)')
            ->assertViewHas('unmappedContentIds', fn (array $ids): bool => ! in_array('bridgerton', $ids, true));
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function rejectedContentIds(): array
    {
        return [
            'not approved' => ['content', ['content_id' => 'stranger_things']],
            'on a Creative' => ['creative', ['content_id' => 'bridgerton']],
            'already mapped' => ['content', ['content_id' => 'love_is_blind']],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('rejectedContentIds')]
    public function test_a_content_id_that_is_not_approved_on_a_creative_or_already_mapped_is_rejected(string $kind, array $input): void
    {
        MediaAsset::factory()->content()->create(['content_id' => ApprovedContent::LoveIsBlind]);
        $asset = MediaAsset::factory()->{$kind}()->create();

        $this->patch(route('dev.catalog.update', $asset), ['title' => 'Renamed', 'is_active' => '1', ...$input])
            ->assertSessionHasErrors(['content_id'], errorBag: "asset{$asset->id}");

        $this->assertNull($asset->refresh()->content_id);
        $this->assertFileDoesNotExist(app(MediaAssetCatalogCsv::class)->path());
    }

    public function test_a_content_id_is_not_saved_when_a_sync_made_the_asset_a_creative_after_validation(): void
    {
        $asset = MediaAsset::factory()->content()->create(['title' => 'Bridgerton']);
        $this->app->afterResolving(UpdateMediaAssetRequest::class, fn () => MediaAsset::query()->whereKey($asset->id)->update(['kind' => MediaAssetKind::Creative]));

        $this->patch(route('dev.catalog.update', $asset), ['title' => 'Bridgerton', 'is_active' => '1', 'content_id' => 'bridgerton'])
            ->assertSessionHasErrors(['content_id'], errorBag: "asset{$asset->id}");

        $this->assertNull($asset->refresh()->content_id);
        $this->assertFileDoesNotExist(app(MediaAssetCatalogCsv::class)->path());
    }

    public function test_invalid_row_is_not_saved_and_the_error_is_scoped_to_that_row(): void
    {
        $asset = MediaAsset::factory()->create(['title' => 'Keep me']);

        $this->from(route('dev.catalog.index'))
            ->patch(route('dev.catalog.update', $asset), ['title' => '', 'is_active' => '1'])
            ->assertRedirect(route('dev.catalog.index'))
            ->assertSessionHasErrors(['title'], errorBag: "asset{$asset->id}");

        $this->assertSame('Keep me', $asset->refresh()->title);
        $this->assertFileDoesNotExist(app(MediaAssetCatalogCsv::class)->path());
    }

    public function test_kind_cannot_be_changed_from_the_catalog(): void
    {
        $asset = MediaAsset::factory()->content()->create();

        $this->patch(route('dev.catalog.update', $asset), ['title' => 'Renamed', 'is_active' => '1', 'kind' => 'creative']);

        $this->assertSame('content', $asset->refresh()->kind->value);
    }
}
