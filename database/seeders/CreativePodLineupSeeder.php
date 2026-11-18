<?php

namespace Database\Seeders;

use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Models\CreativePodLineupPod;
use App\Models\TestCell;
use App\Support\CreativePodCsv;
use App\Support\CreativePodLineupCsv;
use App\Support\CreativePodLineupPodCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes Creative pod lineups match the committed CSVs (decision 0006, DEC-20261117T224401Z-pine-frame).
 * Runs after Creative pods are restored and before test cells, which name a lineup. Every row is checked before anything changes.
 */
class CreativePodLineupSeeder extends Seeder
{
    public function run(CreativePodLineupCsv $lineupCsv, CreativePodLineupPodCsv $podCsv): void
    {
        if (! is_file($lineupCsv->path()) && ! is_file($podCsv->path())) {
            $this->command?->warn('No Creative pod lineup seed files found; lineups were left unchanged.');

            return;
        }

        $lineups = $lineupCsv->read();
        $rows = $podCsv->read();
        $lineupKeys = array_fill_keys(array_column($lineups, 'key'), true);
        $podIds = CreativePod::query()
            ->whereIn('key', array_unique(array_column($rows, 'creative_pod_key')))
            ->pluck('id', 'key');

        foreach ($rows as $row) {
            $fail = $podCsv->failureAt($row['line']);

            if (! isset($lineupKeys[$row['creative_pod_lineup_key']])) {
                $fail("Creative pod lineup {$row['creative_pod_lineup_key']} is not in ".CreativePodLineupCsv::FileName.'.');
            }

            if (! $podIds->has($row['creative_pod_key'])) {
                $fail("Creative pod {$row['creative_pod_key']} is not in ".CreativePodCsv::FileName.'.');
            }
        }

        DB::transaction(function () use ($lineups, $rows, $podIds): void {
            // Test cells point at lineups by ID; TestCellSeeder restores them from their own CSV next.
            TestCell::query()->update(['creative_pod_lineup_id' => null]);
            CreativePodLineupPod::query()->delete();
            CreativePodLineup::query()->delete();

            $lineupIds = [];

            foreach ($lineups as $lineup) {
                $lineupIds[$lineup['key']] = CreativePodLineup::query()->create([
                    'key' => $lineup['key'],
                    'description' => $lineup['description'],
                ])->id;
            }

            foreach ($rows as $row) {
                CreativePodLineupPod::query()->create([
                    'creative_pod_lineup_id' => $lineupIds[$row['creative_pod_lineup_key']],
                    'break_position' => $row['break_position'],
                    'sort_order' => $row['sort_order'],
                    'creative_pod_id' => $podIds->get($row['creative_pod_key']),
                ]);
            }
        });

        $this->command?->info('Restored '.count($lineups).' Creative pod lineups with '.count($rows).' pod placements.');
    }
}
