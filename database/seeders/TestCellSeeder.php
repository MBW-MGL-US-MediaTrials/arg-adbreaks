<?php

namespace Database\Seeders;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Models\TestCellBreakCreative;
use App\Support\PauseCreativeCsv;
use App\Support\TestCellBreakCreativeCsv;
use App\Support\TestCellCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes pause Creatives, test cells, and their break Creatives match the committed CSVs (decision 0006).
 * Runs after the catalog is restored. Every row is checked before anything changes.
 */
class TestCellSeeder extends Seeder
{
    public function run(PauseCreativeCsv $pauseCsv, TestCellCsv $cellCsv, TestCellBreakCreativeCsv $breakCreativeCsv): void
    {
        if (! is_file($pauseCsv->path()) && ! is_file($cellCsv->path()) && ! is_file($breakCreativeCsv->path())) {
            $this->command?->warn('No test cell seed files found; pause Creatives and test cells were left unchanged.');

            return;
        }

        $pauses = $pauseCsv->read();
        $cells = $cellCsv->read();
        $breakCreatives = $breakCreativeCsv->read();

        foreach ($pauses as $pause) {
            if (! is_file($pauseCsv->imagePath($pause['image_file']))) {
                $pauseCsv->failureAt($pause['line'])("image {$pause['image_file']} is not in the ".PauseCreativeCsv::ImageFolder.' folder.');
            }
        }

        $pauseKeys = array_fill_keys(array_column($pauses, 'key'), true);

        foreach ($cells as $cell) {
            if (! isset($pauseKeys[$cell['pause_creative_key']])) {
                $cellCsv->failureAt($cell['line'])("pause Creative {$cell['pause_creative_key']} is not in ".PauseCreativeCsv::FileName.'.');
            }
        }

        $cellKeys = array_fill_keys(array_column($cells, 'key'), true);
        $creatives = MediaAsset::query()
            ->whereIn('vimeo_video_id', array_unique(array_column($breakCreatives, 'vimeo_video_id')))
            ->get()
            ->keyBy('vimeo_video_id');

        foreach ($breakCreatives as $row) {
            $fail = $breakCreativeCsv->failureAt($row['line']);

            if (! isset($cellKeys[$row['test_cell_key']])) {
                $fail("test cell {$row['test_cell_key']} is not in ".TestCellCsv::FileName.'.');
            }

            $creative = $creatives->get($row['vimeo_video_id']) ?? $fail("Vimeo video {$row['vimeo_video_id']} is not in the catalog.");

            if ($creative->kind !== MediaAssetKind::Creative) {
                $fail("Vimeo video {$row['vimeo_video_id']} is not Creative.");
            }
        }

        DB::transaction(function () use ($pauses, $cells, $breakCreatives, $creatives): void {
            TestCellBreakCreative::query()->delete();
            TestCell::query()->delete();
            PauseCreative::query()->delete();

            $pauseIds = [];

            foreach ($pauses as $pause) {
                $pauseIds[$pause['key']] = PauseCreative::query()->create([
                    'key' => $pause['key'],
                    'label' => $pause['label'],
                    'image_file' => $pause['image_file'],
                    'fill_color' => $pause['fill_color'],
                ])->id;
            }

            $cellIds = [];

            foreach ($cells as $cell) {
                $cellIds[$cell['key']] = TestCell::query()->create([
                    'key' => $cell['key'],
                    'label' => $cell['label'],
                    'pause_creative_id' => $pauseIds[$cell['pause_creative_key']],
                ])->id;
            }

            foreach ($breakCreatives as $row) {
                TestCellBreakCreative::query()->create([
                    'test_cell_id' => $cellIds[$row['test_cell_key']],
                    'break_position' => $row['break_position'],
                    'sort_order' => $row['sort_order'],
                    'creative_id' => $creatives->get($row['vimeo_video_id'])->id,
                ]);
            }
        });

        $this->command?->info('Restored '.count($pauses).' pause Creatives, '.count($cells).' test cells, and '.count($breakCreatives).' break Creatives.');
    }
}
