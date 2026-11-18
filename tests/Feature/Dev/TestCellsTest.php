<?php

namespace Tests\Feature\Dev;

use App\Models\CreativePodLineup;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\TestCellCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TestCellsTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_test_cell_saves_its_pause_creative_and_lineup_to_the_database_and_csv(): void
    {
        $pause = PauseCreative::factory()->create(['key' => 'brand-a']);
        $lineup = CreativePodLineup::factory()->create();

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-a',
            'label' => 'Exposed',
            'pause_creative_id' => $pause->id,
            'creative_pod_lineup_id' => $lineup->id,
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => TestCell::query()->sole()->id]));

        $this->assertDatabaseHas('test_cells', ['key' => 'cell-a', 'label' => 'Exposed', 'pause_creative_id' => $pause->id, 'creative_pod_lineup_id' => $lineup->id]);
        $this->assertSame(
            [['line' => 2, 'key' => 'cell-a', 'label' => 'Exposed', 'pause_creative_key' => 'brand-a', 'creative_pod_lineup_key' => $lineup->key]],
            app(TestCellCsv::class)->read(),
        );
    }

    public function test_page_lists_each_test_cell_with_its_pause_creative_and_lineup(): void
    {
        TestCell::factory()
            ->for(PauseCreative::factory()->create(['label' => 'Brand A banner']))
            ->for(CreativePodLineup::factory()->create(['description' => 'Study rotation']), 'lineup')
            ->create(['key' => 'cell-a']);

        $this->get(route('dev.test-cells.index'))
            ->assertOk()
            ->assertSeeInOrder(['cell-a', 'Brand A banner', 'Study rotation'])
            ->assertSee(route('dev.creative-pod-lineups.index'), false);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidTestCells')]
    public function test_adding_rejects_an_invalid_test_cell(array $input, string $field, ?string $message = null): void
    {
        TestCell::factory()->create(['key' => 'cell-a']);
        $pause = PauseCreative::factory()->create();

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-b',
            'label' => 'Exposed',
            'pause_creative_id' => $pause->id,
            'creative_pod_lineup_id' => CreativePodLineup::query()->value('id'),
            ...$input,
        ])->assertSessionHasErrors($message === null ? $field : [$field => $message]);

        $this->assertDatabaseCount('test_cells', 1);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2?: string}>
     */
    public static function invalidTestCells(): array
    {
        return [
            'key differing only in case' => [['key' => 'CELL-A'], 'key'],
            'key with a blocked word' => [['key' => 'ads-cell'], 'key'],
            'key with a space' => [['key' => 'cell b'], 'key'],
            'missing pause Creative' => [['pause_creative_id' => ''], 'pause_creative_id'],
            'unknown pause Creative' => [['pause_creative_id' => 999], 'pause_creative_id'],
            'missing lineup' => [['creative_pod_lineup_id' => ''], 'creative_pod_lineup_id', 'Choose the Creative pod lineup this test cell plays at breaks.'],
            'unknown lineup' => [['creative_pod_lineup_id' => 999], 'creative_pod_lineup_id'],
        ];
    }

    public function test_updating_changes_the_pause_creative_and_lineup_and_keeps_the_key(): void
    {
        $cell = TestCell::factory()->create(['key' => 'cell-a']);
        $pause = PauseCreative::factory()->create(['key' => 'brand-b']);
        $lineup = CreativePodLineup::factory()->create();

        $this->put(route('dev.test-cells.update', $cell), [
            'key' => 'renamed',
            'label' => 'Revised',
            'pause_creative_id' => $pause->id,
            'creative_pod_lineup_id' => $lineup->id,
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => $cell->id]));

        $cell->refresh();
        $this->assertSame(['cell-a', 'Revised', $pause->id, $lineup->id], [$cell->key, $cell->label, $cell->pause_creative_id, $cell->creative_pod_lineup_id]);
        $this->assertSame(['brand-b', $lineup->key], array_values(array_intersect_key(app(TestCellCsv::class)->read()[0], array_flip(['pause_creative_key', 'creative_pod_lineup_key']))));
    }

    public function test_existing_cells_without_lineups_can_be_assigned_individually(): void
    {
        $pause = PauseCreative::factory()->create();
        $lineup = CreativePodLineup::factory()->create();
        $first = TestCell::factory()->for($pause)->create(['key' => 'cell-a', 'creative_pod_lineup_id' => null]);
        $second = TestCell::factory()->for($pause)->create(['key' => 'cell-b', 'creative_pod_lineup_id' => null]);

        $this->put(route('dev.test-cells.update', $first), [
            'label' => $first->label,
            'pause_creative_id' => $pause->id,
            'creative_pod_lineup_id' => $lineup->id,
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => $first->id]));

        $this->assertSame($lineup->id, $first->refresh()->creative_pod_lineup_id);
        $this->assertNull($second->refresh()->creative_pod_lineup_id);
        $this->assertSame(
            [$lineup->key, ''],
            array_column(app(TestCellCsv::class)->read(), 'creative_pod_lineup_key'),
        );
    }

    public function test_a_save_that_does_not_read_back_restores_the_database_and_csv(): void
    {
        $cell = TestCell::factory()->create(['key' => 'cell-a', 'label' => 'Original']);
        app(TestCellCsv::class)->write();
        $savedCellCsv = File::get(app(TestCellCsv::class)->path());
        $this->partialMock(TestCellCsv::class)->shouldReceive('read')->andReturn([]);

        $this->put(route('dev.test-cells.update', $cell), [
            'label' => 'Revised',
            'pause_creative_id' => $cell->pause_creative_id,
            'creative_pod_lineup_id' => $cell->creative_pod_lineup_id,
        ])->assertServerError();

        $this->assertSame('Original', $cell->refresh()->label);
        $this->assertSame($savedCellCsv, File::get(app(TestCellCsv::class)->path()));
    }

    public function test_deleting_a_test_cell_removes_it_from_the_csv(): void
    {
        $cell = TestCell::factory()->create();
        app(TestCellCsv::class)->write();

        $this->delete(route('dev.test-cells.destroy', $cell))->assertRedirect(route('dev.test-cells.index'));

        $this->assertModelMissing($cell);
        $this->assertSame([], app(TestCellCsv::class)->read());
    }

    public function test_page_returns_not_found_for_an_unknown_test_cell(): void
    {
        $this->get(route('dev.test-cells.index', ['cell' => 999]))->assertNotFound();
        $this->get(route('dev.test-cells.index', ['cell' => 'abc']))->assertNotFound();
    }
}
