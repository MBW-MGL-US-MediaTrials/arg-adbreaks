<?php

namespace Database\Seeders;

use App\MediaAssetKind;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativePodCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes the Creative pod table match the committed CSV (decision 0006). Runs after the catalog is restored.
 */
class CreativePodSeeder extends Seeder
{
    public function run(CreativePodCsv $podCsv): void
    {
        if (! is_file($podCsv->path())) {
            $this->command?->warn('No '.CreativePodCsv::FileName.' found; Creative pods were left unchanged.');

            return;
        }

        $rows = $podCsv->read();
        $assets = MediaAsset::query()
            ->whereIn('vimeo_video_id', array_unique(array_column($rows, 'vimeo_video_id')))
            ->get()
            ->keyBy('vimeo_video_id');

        foreach ($rows as $row) {
            $fail = $podCsv->failureAt($row['line']);
            $asset = $assets->get($row['vimeo_video_id']) ?? $fail("Vimeo video {$row['vimeo_video_id']} is not in the catalog.");

            if ($asset->kind !== MediaAssetKind::Content) {
                $fail("Vimeo video {$row['vimeo_video_id']} is not Content.");
            }

            if ($asset->duration_seconds !== null && (float) $row['at_seconds'] >= (float) $asset->duration_seconds) {
                $fail("at_seconds {$row['at_seconds']} must be before the end of Vimeo video {$row['vimeo_video_id']} ({$asset->duration_seconds} s).");
            }
        }

        DB::transaction(function () use ($rows, $assets): void {
            CreativePod::query()->delete();

            foreach ($rows as $row) {
                CreativePod::query()->create([
                    'media_asset_id' => $assets->get($row['vimeo_video_id'])->id,
                    'position' => $row['position'],
                    'at_seconds' => $row['at_seconds'],
                ]);
            }
        });

        $this->command?->info('Restored '.count($rows).' Creative pods from '.CreativePodCsv::FileName.'.');
    }
}
