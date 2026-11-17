<?php

namespace Tests\Feature\Dev;

use App\Models\CreativeBreak;
use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Models\CreativePodLineupPod;
use App\Models\MediaAsset;
use App\Models\TestCell;
use App\Support\CreativePodLineupCsv;
use App\Support\CreativePodLineupPodCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CreativePodLineupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_lineup_saves_each_breaks_pods_in_order_to_the_database_and_csvs(): void
    {
        $preRoll = CreativePod::factory()->create(['key' => '01m7nr164hzey0dze45637s3nh']);
        $midRoll = CreativePod::factory()->create(['key' => '01m7nr164m77phfgphx08avvc9']);

        $response = $this->post(route('dev.creative-pod-lineups.store'), [
            'description' => '  Study rotation ',
            'breaks' => [
                0 => [$preRoll->id, ''],
                1 => [''],
                2 => [$midRoll->id, $preRoll->id, ''],
                3 => [''],
            ],
        ]);

        $lineup = CreativePodLineup::query()->sole();
        $response->assertRedirect(route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key]));
        $this->assertSame('Study rotation', $lineup->description);
        $this->assertSame(
            [[1, 1, $preRoll->id], [3, 1, $midRoll->id], [3, 2, $preRoll->id]],
            $lineup->lineupPods->map(fn (CreativePodLineupPod $row): array => [$row->break_position, $row->sort_order, $row->creative_pod_id])->all(),
        );
        $this->assertSame("key,description\n{$lineup->key},\"Study rotation\"\n", File::get(app(CreativePodLineupCsv::class)->path()));
        $this->assertSame(
            "creative_pod_lineup_key,break_position,sort_order,creative_pod_key\n{$lineup->key},1,1,{$preRoll->key}\n{$lineup->key},3,1,{$midRoll->key}\n{$lineup->key},3,2,{$preRoll->key}\n",
            File::get(app(CreativePodLineupPodCsv::class)->path()),
        );
    }

    public function test_updating_replaces_only_the_chosen_lineups_pods(): void
    {
        $lineup = CreativePodLineup::factory()->create();
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id, 'break_position' => 4]);
        $other = CreativePodLineupPod::factory()->create();
        $pod = CreativePod::factory()->create();

        $this->put(route('dev.creative-pod-lineups.update', $lineup), ['description' => 'Revised', 'breaks' => [0 => [$pod->id]]])
            ->assertRedirect(route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key]));

        $this->assertSame([[1, $pod->id]], $lineup->lineupPods()->get()->map(fn (CreativePodLineupPod $row): array => [$row->break_position, $row->creative_pod_id])->all());
        $this->assertSame('Revised', $lineup->refresh()->description);
        $this->assertModelExists($other);
    }

    public function test_saving_rejects_an_invalid_lineup(): void
    {
        CreativePodLineup::factory()->create(['description' => 'Study rotation']);

        $this->post(route('dev.creative-pod-lineups.store'), ['description' => 'study ROTATION', 'breaks' => [0 => [999]]])
            ->assertSessionHasErrors([
                'description' => 'A Creative pod lineup called study ROTATION already exists.',
                'breaks.0.0' => 'That pod no longer exists. Reload the page and choose again.',
            ]);

        $this->post(route('dev.creative-pod-lineups.store'), ['description' => 'Other', 'breaks' => [99 => ['']]])
            ->assertSessionHasErrors(['breaks' => 'A lineup can have at most 99 breaks.']);

        $this->assertDatabaseCount('creative_pod_lineups', 1);
    }

    public function test_a_save_that_fails_writing_a_csv_restores_the_database_and_files(): void
    {
        $lineup = CreativePodLineup::factory()->create(['description' => 'Original']);
        $saved = CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id]);
        app(CreativePodLineupCsv::class)->write();
        $savedCsv = File::get(app(CreativePodLineupCsv::class)->path());
        $this->partialMock(CreativePodLineupPodCsv::class)->shouldReceive('write')->andThrow(new RuntimeException('Disk full.'));

        $this->put(route('dev.creative-pod-lineups.update', $lineup), ['description' => 'Revised', 'breaks' => []])->assertServerError();

        $this->assertModelExists($saved);
        $this->assertSame('Original', $lineup->refresh()->description);
        $this->assertSame($savedCsv, File::get(app(CreativePodLineupCsv::class)->path()));
    }

    public function test_deleting_a_lineup_used_by_a_test_cell_is_refused(): void
    {
        $lineup = CreativePodLineup::factory()->create(['description' => 'Study rotation']);
        TestCell::factory()->count(2)->for($lineup, 'lineup')->create();

        $this->delete(route('dev.creative-pod-lineups.destroy', $lineup))
            ->assertRedirect(route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key]))
            ->assertSessionHasErrors(['delete' => 'Study rotation is used by 2 test cells. Choose another lineup on Test cells first.']);

        $this->assertModelExists($lineup);
    }

    public function test_deleting_an_unused_lineup_removes_it_and_its_pods_from_the_csvs(): void
    {
        $lineup = CreativePodLineup::factory()->create();
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id]);
        app(CreativePodLineupCsv::class)->write();
        app(CreativePodLineupPodCsv::class)->write();

        $this->delete(route('dev.creative-pod-lineups.destroy', $lineup))->assertRedirect(route('dev.creative-pod-lineups.index'));

        $this->assertModelMissing($lineup);
        $this->assertDatabaseCount('creative_pod_lineup_pods', 0);
        $this->assertSame([], app(CreativePodLineupCsv::class)->read());
        $this->assertSame([], app(CreativePodLineupPodCsv::class)->read());
    }

    public function test_page_lists_lineups_and_shows_the_chosen_one_with_a_spare_break(): void
    {
        foreach (range(1, 2) as $index) {
            $content = MediaAsset::factory()->content()->create();
            CreativeBreak::factory()->for($content)->create(['position' => 1, 'at_seconds' => 10]);
            CreativeBreak::factory()->for($content)->create(['position' => 2, 'at_seconds' => 20]);
        }

        $creative = MediaAsset::factory()->creative()->create(['duration_seconds' => '15.000']);
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        $lineup = CreativePodLineup::factory()->create(['description' => 'Study rotation']);
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id, 'creative_pod_id' => $pod->id]);
        TestCell::factory()->for($lineup, 'lineup')->create();

        $this->get(route('dev.creative-pod-lineups.index'))
            ->assertOk()
            ->assertSeeInOrder(['Study rotation', '1 break · differs', 'Used by 1 test cell']);

        $this->get(route('dev.creative-pod-lineups.index', ['lineup' => strtoupper($lineup->key)]))
            ->assertOk()
            ->assertSeeInOrder(['Break 1', '1 pod · 0:15.000', 'selected>Pre-roll · 1 Creative · 0:15.000', 'Break 2', '0 pods', 'Break 3', '0 pods'], false)
            ->assertDontSee('Break 4');
    }

    #[DataProvider('invalidBreakIndexes')]
    public function test_rejected_break_indexes_render_errors_and_preserve_valid_choices(int|string $invalidIndex): void
    {
        $pod = CreativePod::factory()->create(['description' => 'Pre-roll']);
        $url = route('dev.creative-pod-lineups.index', ['lineup' => 'new']);

        $this->followingRedirects()->from($url)->post(route('dev.creative-pod-lineups.store'), [
            'description' => 'Rotation',
            'breaks' => [1 => [$pod->id], $invalidIndex => [$pod->id]],
        ])
            ->assertOk()
            ->assertSee('A lineup can have at most 99 breaks.')
            ->assertSee('selected>Pre-roll', false)
            ->assertSee('name="breaks[1][]"', false)
            ->assertDontSee('name="breaks[99][]"', false);
    }

    public static function invalidBreakIndexes(): array
    {
        return [
            'string key' => ['foo'],
            'negative key' => [-1],
            'large key' => [150],
        ];
    }

    public function test_a_lineup_with_99_breaks_can_be_edited_and_saved(): void
    {
        $pod = CreativePod::factory()->create();
        $lineup = CreativePodLineup::factory()->create();
        CreativePodLineupPod::factory()->create([
            'creative_pod_lineup_id' => $lineup->id,
            'creative_pod_id' => $pod->id,
            'break_position' => 99,
        ]);
        $breaks = array_fill(0, 99, ['']);
        $breaks[98] = [$pod->id, ''];

        $this->get(route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key]))
            ->assertOk()
            ->assertSee('name="breaks[98][]"', false)
            ->assertDontSee('name="breaks[99][]"', false);

        $this->put(route('dev.creative-pod-lineups.update', $lineup), [
            'description' => $lineup->description,
            'breaks' => $breaks,
        ])->assertSessionHasNoErrors()->assertRedirect(route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key]));

        $this->assertDatabaseHas('creative_pod_lineup_pods', [
            'creative_pod_lineup_id' => $lineup->id,
            'break_position' => 99,
            'creative_pod_id' => $pod->id,
        ]);
    }

    public function test_page_returns_not_found_for_an_unknown_lineup(): void
    {
        $this->get(route('dev.creative-pod-lineups.index', ['lineup' => 'missing']))->assertNotFound();
    }
}
