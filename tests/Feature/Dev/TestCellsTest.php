<?php

namespace Tests\Feature\Dev;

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

    public function test_adding_a_test_cell_saves_its_pause_creative_to_the_database_and_csv(): void
    {
        $pause = PauseCreative::factory()->create(['key' => 'brand-a']);

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-a',
            'label' => 'Exposed',
            'pause_creative_id' => $pause->id,
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => TestCell::query()->sole()->id]));

        $this->assertDatabaseHas('test_cells', ['key' => 'cell-a', 'label' => 'Exposed', 'pause_creative_id' => $pause->id]);
        $this->assertSame(
            [['line' => 2, 'key' => 'cell-a', 'label' => 'Exposed', 'pause_creative_key' => 'brand-a']],
            app(TestCellCsv::class)->read(),
        );
    }

    public function test_page_lists_each_test_cell_with_its_pause_creative_and_points_to_break_pods(): void
    {
        TestCell::factory()->for(PauseCreative::factory()->create(['label' => 'Brand A banner']))->create(['key' => 'cell-a']);

        $this->get(route('dev.test-cells.index'))
            ->assertOk()
            ->assertSeeInOrder(['cell-a', 'Brand A banner'])
            ->assertSee(route('dev.break-pods.index'), false)
            ->assertDontSee('name="breaks', false);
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
        ];
    }

    public function test_updating_changes_the_pause_creative_and_keeps_the_key(): void
    {
        $cell = TestCell::factory()->create(['key' => 'cell-a']);
        $pause = PauseCreative::factory()->create(['key' => 'brand-b']);

        $this->put(route('dev.test-cells.update', $cell), [
            'key' => 'renamed',
            'label' => 'Revised',
            'pause_creative_id' => $pause->id,
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => $cell->id]));

        $cell->refresh();
        $this->assertSame(['cell-a', 'Revised', $pause->id], [$cell->key, $cell->label, $cell->pause_creative_id]);
        $this->assertSame('brand-b', app(TestCellCsv::class)->read()[0]['pause_creative_key']);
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
