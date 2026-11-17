<?php

namespace Database\Seeders;

use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\PauseCreativeCsv;
use App\Support\TestCellCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes pause Creatives and test cells match the committed CSVs (decision 0006).
 * Runs after the catalog is restored. Every row is checked before anything changes.
 */
class TestCellSeeder extends Seeder
{
    public function run(PauseCreativeCsv $pauseCsv, TestCellCsv $cellCsv): void
    {
        if (! is_file($pauseCsv->path()) && ! is_file($cellCsv->path())) {
            $this->command?->warn('No test cell seed files found; pause Creatives and test cells were left unchanged.');

            return;
        }

        $pauses = $pauseCsv->read();
        $cells = $cellCsv->read();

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

        DB::transaction(function () use ($pauses, $cells): void {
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

            foreach ($cells as $cell) {
                TestCell::query()->create([
                    'key' => $cell['key'],
                    'label' => $cell['label'],
                    'pause_creative_id' => $pauseIds[$cell['pause_creative_key']],
                ]);
            }
        });

        $this->command?->info('Restored '.count($pauses).' pause Creatives and '.count($cells).' test cells.');
    }
}
