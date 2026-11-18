<?php

namespace Tests\Feature\Dev;

use App\MediaAssetKind;
use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativePodCreativeCsv;
use App\Support\CreativePodCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CreativePodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_pod_generates_its_key_and_saves_the_creatives_in_order_to_the_database_and_csvs(): void
    {
        $first = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 111]);
        $second = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 222]);

        $response = $this->post(route('dev.creative-pods.store'), [
            'description' => '  Pre-roll ',
            'creatives' => [$second->id, '', $first->id, $second->id],
        ]);

        $pod = CreativePod::query()->sole();
        $response->assertRedirect(route('dev.creative-pods.index', ['pod' => $pod->key]));
        $this->assertTrue(CreativePodCsv::isKey($pod->key));
        $this->assertSame('Pre-roll', $pod->description);
        $this->assertSame(
            [[1, $second->id], [2, $first->id], [3, $second->id]],
            $pod->podCreatives->map(fn ($row): array => [$row->sort_order, $row->creative_id])->all(),
        );
        $this->assertSame([['line' => 2, 'key' => $pod->key, 'description' => 'Pre-roll']], app(CreativePodCsv::class)->read());
        $this->assertSame(
            [[$pod->key, 1, 222], [$pod->key, 2, 111], [$pod->key, 3, 222]],
            array_map(fn (array $row): array => [$row['creative_pod_key'], $row['sort_order'], $row['vimeo_video_id']], app(CreativePodCreativeCsv::class)->read()),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidPods')]
    public function test_adding_rejects_an_invalid_pod(array $input, string $field, string $message): void
    {
        CreativePod::factory()->create(['description' => 'Pre-roll']);
        $creative = MediaAsset::factory()->creative()->create();
        $content = MediaAsset::factory()->content()->create();
        $replacements = ['creative' => $creative->id, 'content' => $content->id];

        $this->post(route('dev.creative-pods.store'), [
            'description' => $input['description'] ?? 'Mid-roll 1',
            'creatives' => array_map(fn (string $id): int|string => $replacements[$id] ?? $id, $input['creatives'] ?? ['creative']),
        ])->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('creative_pods', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPods(): array
    {
        return [
            'blank description' => [['description' => '   '], 'description', 'The description field is required.'],
            'description differing only in case' => [['description' => 'PRE-ROLL'], 'description', 'A Creative pod called PRE-ROLL already exists.'],
            'no Creatives' => [['creatives' => ['', '']], 'creatives', 'Add at least one Creative.'],
            'Content in place of a Creative' => [['creatives' => ['creative', 'content']], 'creatives.1', 'Choose a Creative from the list.'],
        ];
    }

    public function test_updating_replaces_the_creatives_and_keeps_the_key(): void
    {
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        $key = $pod->key;
        $kept = MediaAsset::factory()->creative()->create();
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => MediaAsset::factory()->creative()->create()->id]);
        $pod->podCreatives()->create(['sort_order' => 2, 'creative_id' => $kept->id]);

        $this->put(route('dev.creative-pods.update', $pod), [
            'key' => Str::lower((string) Str::ulid()),
            'description' => 'pre-roll',
            'creatives' => [$kept->id],
        ])->assertRedirect(route('dev.creative-pods.index', ['pod' => $key]));

        $pod->refresh();
        $this->assertSame([$key, 'pre-roll'], [$pod->key, $pod->description]);
        $this->assertSame([[1, $kept->id]], $pod->podCreatives->map(fn ($row): array => [$row->sort_order, $row->creative_id])->all());
        $this->assertCount(1, app(CreativePodCreativeCsv::class)->read());
    }

    public function test_a_save_that_fails_after_writing_the_pod_csv_restores_it(): void
    {
        $creative = MediaAsset::factory()->creative()->create();
        $pod = CreativePod::factory()->create(['description' => 'Original']);
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        app(CreativePodCsv::class)->write();
        $savedPodCsv = File::get(app(CreativePodCsv::class)->path());
        $this->partialMock(CreativePodCreativeCsv::class)->shouldReceive('write')->andThrow(new RuntimeException('Disk full.'));

        $this->put(route('dev.creative-pods.update', $pod), [
            'description' => 'Revised',
            'creatives' => [$creative->id],
        ])->assertServerError();

        $this->assertSame('Original', $pod->refresh()->description);
        $this->assertSame($savedPodCsv, File::get(app(CreativePodCsv::class)->path()));
    }

    public function test_deleting_a_pod_removes_it_and_its_creatives_from_the_csvs(): void
    {
        $pod = CreativePod::factory()->create();
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => MediaAsset::factory()->creative()->create()->id]);

        $this->delete(route('dev.creative-pods.destroy', $pod))->assertRedirect(route('dev.creative-pods.index'));

        $this->assertModelMissing($pod);
        $this->assertDatabaseCount('creative_pod_creatives', 0);
        $this->assertSame([], app(CreativePodCsv::class)->read());
        $this->assertSame([], app(CreativePodCreativeCsv::class)->read());
    }

    public function test_deleting_a_pod_that_plays_in_a_break_is_refused(): void
    {
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        CreativeBreakPod::factory()->count(2)->sequence(['break_position' => 1], ['break_position' => 2])->create([
            'media_asset_id' => MediaAsset::factory()->content(),
            'creative_pod_id' => $pod->id,
        ]);

        $this->delete(route('dev.creative-pods.destroy', $pod))
            ->assertRedirect(route('dev.creative-pods.index', ['pod' => $pod->key]))
            ->assertSessionHasErrors(['delete' => 'Pre-roll plays in breaks on 2 Content. Remove it on the Break pods page first.']);

        $this->assertModelExists($pod);
    }

    public function test_page_lists_each_pod_with_its_creative_count_and_length_and_edits_the_chosen_one(): void
    {
        $airbnb = MediaAsset::factory()->creative()->create(['title' => 'Filler_Airbnb_30', 'duration_seconds' => '30.000']);
        $salesforce = MediaAsset::factory()->creative()->create(['title' => 'Filler_Salesforce_30', 'duration_seconds' => '30.000']);
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $airbnb->id]);
        $pod->podCreatives()->create(['sort_order' => 2, 'creative_id' => $salesforce->id]);

        $this->get(route('dev.creative-pods.index', ['pod' => strtoupper($pod->key)]))
            ->assertOk()
            ->assertSeeInOrder(['Pre-roll', '2 Creatives · 1:00.000', 'Filler_Airbnb_30, Filler_Salesforce_30'])
            ->assertSee('value="Pre-roll"', false)
            ->assertSeeInOrder(['selected>Filler_Airbnb_30', 'selected>Filler_Salesforce_30'], false);
    }

    public function test_page_returns_not_found_for_an_unknown_pod(): void
    {
        $this->get(route('dev.creative-pods.index', ['pod' => Str::lower((string) Str::ulid())]))->assertNotFound();
        $this->put(route('dev.creative-pods.update', ['creativePod' => 'not-a-ulid']), ['description' => 'Pre-roll'])->assertNotFound();
    }

    public function test_reclassified_creative_stays_selected_until_explicitly_removed(): void
    {
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        $moved = MediaAsset::factory()->creative()->create(['title' => 'Moved Creative']);
        $kept = MediaAsset::factory()->creative()->create();
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $moved->id]);
        $pod->podCreatives()->create(['sort_order' => 2, 'creative_id' => $kept->id]);
        $moved->update(['kind' => MediaAssetKind::Content]);

        $editUrl = route('dev.creative-pods.index', ['pod' => $pod->key]);
        $updateUrl = route('dev.creative-pods.update', $pod);
        $unavailableOption = "value=\"{$moved->id}\" selected>Moved Creative · unavailable";

        $this->get($editUrl)->assertOk()->assertSee($unavailableOption, false);

        $this->from($editUrl)->put($updateUrl, [
            'description' => 'Revised',
            'creatives' => [$moved->id, $kept->id],
        ])->assertRedirect($editUrl)->assertSessionHasErrors('creatives.0');

        $this->assertSame('Pre-roll', $pod->refresh()->description);
        $this->assertSame([$moved->id, $kept->id], $pod->podCreatives()->pluck('creative_id')->all());
        $this->get($editUrl)->assertOk()
            ->assertSee($unavailableOption, false)
            ->assertSee('value="Revised"', false);

        $this->put($updateUrl, [
            'description' => 'Revised',
            'creatives' => [$kept->id],
        ])->assertRedirect($editUrl)->assertSessionHasNoErrors();

        $this->assertSame([$kept->id], $pod->podCreatives()->pluck('creative_id')->all());
        $this->get($editUrl)->assertOk()->assertDontSee($unavailableOption, false);
    }
}
