<?php

namespace Database\Seeders;

use App\MediaAssetKind;
use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativeBreakPodCsv;
use App\Support\CreativePodCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes each Content's break pod assignments match the committed CSV (decision 0006).
 * Runs after the catalog and Creative pods are restored. Every row is checked before anything changes.
 */
class CreativeBreakPodSeeder extends Seeder
{
    public function run(CreativeBreakPodCsv $csv): void
    {
        if (! is_file($csv->path())) {
            $this->command?->warn('No break pod seed file found; break pods were left unchanged.');

            return;
        }

        $rows = $csv->read();
        $contents = MediaAsset::query()
            ->whereIn('vimeo_video_id', array_unique(array_column($rows, 'vimeo_video_id')))
            ->get()
            ->keyBy('vimeo_video_id');
        $podIds = CreativePod::query()
            ->whereIn('key', array_unique(array_column($rows, 'creative_pod_key')))
            ->pluck('id', 'key');

        foreach ($rows as $row) {
            $fail = $csv->failureAt($row['line']);
            $content = $contents->get($row['vimeo_video_id']) ?? $fail("Vimeo video {$row['vimeo_video_id']} is not in the catalog.");

            if ($content->kind !== MediaAssetKind::Content) {
                $fail("Vimeo video {$row['vimeo_video_id']} is not Content.");
            }

            if (! $podIds->has($row['creative_pod_key'])) {
                $fail("Creative pod {$row['creative_pod_key']} is not in ".CreativePodCsv::FileName.'.');
            }
        }

        DB::transaction(function () use ($rows, $contents, $podIds): void {
            CreativeBreakPod::query()->delete();

            foreach ($rows as $row) {
                CreativeBreakPod::query()->create([
                    'media_asset_id' => $contents->get($row['vimeo_video_id'])->id,
                    'break_position' => $row['break_position'],
                    'sort_order' => $row['sort_order'],
                    'creative_pod_id' => $podIds->get($row['creative_pod_key']),
                ]);
            }
        });

        $this->command?->info('Restored '.count($rows).' break pod assignments for '.count(array_unique(array_column($rows, 'vimeo_video_id'))).' Content.');
    }
}
