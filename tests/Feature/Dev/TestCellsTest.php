<?php

namespace Tests\Feature\Dev;

use App\Models\MediaAsset;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\TestCellBreakCreativeCsv;
use App\Support\TestCellCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class TestCellsTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_test_cell_saves_the_lineup_in_order_to_the_database_and_csvs(): void
    {
        $pause = PauseCreative::factory()->create(['key' => 'brand-a']);
        $first = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 111]);
        $second = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 222]);

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-a',
            'label' => 'Exposed',
            'pause_creative_id' => $pause->id,
            'breaks' => [[$second->id, $first->id], [$second->id]],
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => TestCell::query()->sole()->id]));

        $cell = TestCell::query()->sole();
        $this->assertSame(
            [[1, 1, $second->id], [1, 2, $first->id], [2, 1, $second->id]],
            $cell->breakCreatives->map(fn ($row): array => [$row->break_position, $row->sort_order, $row->creative_id])->all(),
        );
        $this->assertSame(
            [['line' => 2, 'key' => 'cell-a', 'label' => 'Exposed', 'pause_creative_key' => 'brand-a']],
            app(TestCellCsv::class)->read(),
        );
        $this->assertSame(
            [['cell-a', 1, 1, 222], ['cell-a', 1, 2, 111], ['cell-a', 2, 1, 222]],
            array_map(fn (array $row): array => [$row['test_cell_key'], $row['break_position'], $row['sort_order'], $row['vimeo_video_id']], app(TestCellBreakCreativeCsv::class)->read()),
        );
    }

    public function test_blank_choices_and_unused_trailing_positions_from_the_plain_form_are_ignored(): void
    {
        $pause = PauseCreative::factory()->create();
        $creative = MediaAsset::factory()->creative()->create();

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-a',
            'label' => 'Control',
            'pause_creative_id' => $pause->id,
            'breaks' => [[$creative->id, ''], [''], ['']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([[1, 1]], TestCell::query()->sole()->breakCreatives->map(fn ($row): array => [$row->break_position, $row->sort_order])->all());
    }

    public function test_an_inactive_creative_is_labelled_in_the_editor_and_can_still_be_saved(): void
    {
        $pause = PauseCreative::factory()->create();
        $creative = MediaAsset::factory()->creative()->create(['title' => 'Retired spot', 'is_active' => false]);

        $this->get(route('dev.test-cells.index', ['cell' => 'new']))
            ->assertOk()
            ->assertSee('Retired spot', false)
            ->assertSee('· inactive', false);

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-a',
            'label' => 'Control',
            'pause_creative_id' => $pause->id,
            'breaks' => [[$creative->id]],
        ])->assertSessionHasNoErrors();

        $this->assertSame($creative->id, TestCell::query()->sole()->breakCreatives->sole()->creative_id);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidTestCells')]
    public function test_adding_rejects_an_invalid_test_cell(array $input, string $field, ?string $message = null): void
    {
        TestCell::factory()->create(['key' => 'cell-a']);
        $pause = PauseCreative::factory()->create();
        $creative = MediaAsset::factory()->creative()->create();
        $content = MediaAsset::factory()->content()->create();

        $replacements = ['creative' => $creative->id, 'content' => $content->id];
        $creativeBreaks = array_map(fn (array $ids): array => array_map(fn (string $id): int|string => $replacements[$id] ?? $id, $ids), $input['breaks'] ?? [['creative']]);

        $this->post(route('dev.test-cells.store'), [
            'key' => 'cell-b',
            'label' => 'Exposed',
            'pause_creative_id' => $pause->id,
            ...$input,
            'breaks' => $creativeBreaks,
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
            'no Creatives at all' => [['breaks' => [['']]], 'breaks'],
            'empty position between filled ones' => [['breaks' => [['creative'], [''], ['creative']]], 'breaks.1', 'Position 2 needs at least one Creative. Control cells use filler.'],
            'Content in place of a Creative' => [['breaks' => [['creative'], ['creative', 'content']]], 'breaks.1.1', 'Choose a Creative from the list for position 2.'],
        ];
    }

    public function test_updating_replaces_the_lineup_and_keeps_the_key(): void
    {
        $cell = TestCell::factory()->create(['key' => 'cell-a']);
        $kept = MediaAsset::factory()->creative()->create();
        $cell->breakCreatives()->create(['break_position' => 1, 'sort_order' => 1, 'creative_id' => MediaAsset::factory()->creative()->create()->id]);
        $cell->breakCreatives()->create(['break_position' => 2, 'sort_order' => 1, 'creative_id' => $kept->id]);
        $pause = PauseCreative::factory()->create();

        $this->put(route('dev.test-cells.update', $cell), [
            'key' => 'renamed',
            'label' => 'Revised',
            'pause_creative_id' => $pause->id,
            'breaks' => [[$kept->id]],
        ])->assertRedirect(route('dev.test-cells.index', ['cell' => $cell->id]));

        $cell->refresh();
        $this->assertSame(['cell-a', 'Revised', $pause->id], [$cell->key, $cell->label, $cell->pause_creative_id]);
        $this->assertSame([[1, 1, $kept->id]], $cell->breakCreatives->map(fn ($row): array => [$row->break_position, $row->sort_order, $row->creative_id])->all());
        $this->assertCount(1, app(TestCellBreakCreativeCsv::class)->read());
    }

    public function test_a_save_that_fails_after_writing_the_cell_csv_restores_it(): void
    {
        $pause = PauseCreative::factory()->create();
        $creative = MediaAsset::factory()->creative()->create();
        $cell = TestCell::factory()->for($pause)->create(['key' => 'cell-a', 'label' => 'Original']);
        $cell->breakCreatives()->create(['break_position' => 1, 'sort_order' => 1, 'creative_id' => $creative->id]);
        app(TestCellCsv::class)->write();
        $savedCellCsv = File::get(app(TestCellCsv::class)->path());
        $this->partialMock(TestCellBreakCreativeCsv::class)->shouldReceive('write')->andThrow(new RuntimeException('Disk full.'));

        $this->put(route('dev.test-cells.update', $cell), [
            'label' => 'Revised',
            'pause_creative_id' => $pause->id,
            'breaks' => [[$creative->id]],
        ])->assertServerError();

        $this->assertSame('Original', $cell->refresh()->label);
        $this->assertSame($savedCellCsv, File::get(app(TestCellCsv::class)->path()));
    }

    public function test_deleting_a_test_cell_removes_it_and_its_lineup_from_the_csvs(): void
    {
        $cell = TestCell::factory()->create();
        $cell->breakCreatives()->create(['break_position' => 1, 'sort_order' => 1, 'creative_id' => MediaAsset::factory()->creative()->create()->id]);

        $this->delete(route('dev.test-cells.destroy', $cell))->assertRedirect(route('dev.test-cells.index'));

        $this->assertModelMissing($cell);
        $this->assertDatabaseCount('test_cell_break_creatives', 0);
        $this->assertSame([], app(TestCellCsv::class)->read());
        $this->assertSame([], app(TestCellBreakCreativeCsv::class)->read());
    }

    public function test_page_flags_a_test_cell_whose_positions_differ_from_the_study_break_count(): void
    {
        $content = MediaAsset::factory()->content()->create();
        $content->creativeBreaks()->createMany([['position' => 1, 'at_seconds' => '10.000'], ['position' => 2, 'at_seconds' => '20.000']]);
        $creative = MediaAsset::factory()->creative()->create(['title' => 'Coffee']);
        $matching = TestCell::factory()->create(['key' => 'cell-a']);
        $short = TestCell::factory()->create(['key' => 'cell-b']);

        foreach ([1, 2] as $position) {
            $matching->breakCreatives()->create(['break_position' => $position, 'sort_order' => 1, 'creative_id' => $creative->id]);
        }
        $short->breakCreatives()->create(['break_position' => 1, 'sort_order' => 1, 'creative_id' => $creative->id]);

        $this->get(route('dev.test-cells.index', ['cell' => $short->id]))
            ->assertOk()
            ->assertSeeInOrder(['cell-a', '2 positions', 'cell-b', '1 position · differs'])
            ->assertSee('This cell has <span data-position-count>1</span> positions, but study Content has 2 breaks.', false)
            ->assertSee('selected>Coffee ·', false);
    }

    public function test_page_returns_not_found_for_an_unknown_test_cell(): void
    {
        $this->get(route('dev.test-cells.index', ['cell' => 999]))->assertNotFound();
        $this->get(route('dev.test-cells.index', ['cell' => 'abc']))->assertNotFound();
    }
}
