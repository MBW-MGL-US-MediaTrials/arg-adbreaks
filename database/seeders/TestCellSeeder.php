<?php

namespace Database\Seeders;

use App\Models\CreativePodLineup;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\CreativePodLineupCsv;
use App\Support\PauseCreativeCsv;
use App\Support\TestCellCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes pause Creatives and test cells match the committed CSVs (decision 0006).
 * Runs after Creative pod lineups are restored, because assigned test cells name one. Every row is checked before anything changes.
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
        $lineupIds = CreativePodLineup::query()
            ->whereIn('key', array_unique(array_column($cells, 'creative_pod_lineup_key')))
            ->pluck('id', 'key');

        foreach ($cells as $cell) {
            $fail = $cellCsv->failureAt($cell['line']);

            if (! isset($pauseKeys[$cell['pause_creative_key']])) {
                $fail("pause Creative {$cell['pause_creative_key']} is not in ".PauseCreativeCsv::FileName.'.');
            }

            if ($cell['creative_pod_lineup_key'] !== '' && ! $lineupIds->has($cell['creative_pod_lineup_key'])) {
                $fail("Creative pod lineup {$cell['creative_pod_lineup_key']} is not in ".CreativePodLineupCsv::FileName.'.');
            }
        }

        DB::transaction(function () use ($pauses, $cells, $lineupIds): void {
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
                    'creative_pod_lineup_id' => $lineupIds->get($cell['creative_pod_lineup_key']),
                ]);
            }
        });

        $this->command?->info('Restored '.count($pauses).' pause Creatives and '.count($cells).' test cells.');
    }
}
