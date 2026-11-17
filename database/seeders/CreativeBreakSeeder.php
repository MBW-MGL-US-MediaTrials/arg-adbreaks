<?php

namespace Database\Seeders;

use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Support\CreativeBreakCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes the Creative break table match the committed CSV (decision 0006). Runs after the catalog is restored.
 */
class CreativeBreakSeeder extends Seeder
{
    public function run(CreativeBreakCsv $breakCsv): void
    {
        if (! is_file($breakCsv->path())) {
            $this->command?->warn('No '.CreativeBreakCsv::FileName.' found; Creative breaks were left unchanged.');

            return;
        }

        $rows = $breakCsv->read();
        $assets = MediaAsset::query()
            ->whereIn('vimeo_video_id', array_unique(array_column($rows, 'vimeo_video_id')))
            ->get()
            ->keyBy('vimeo_video_id');

        foreach ($rows as $row) {
            $fail = $breakCsv->failureAt($row['line']);
            $asset = $assets->get($row['vimeo_video_id']) ?? $fail("Vimeo video {$row['vimeo_video_id']} is not in the catalog.");

            if ($asset->kind !== MediaAssetKind::Content) {
                $fail("Vimeo video {$row['vimeo_video_id']} is not Content.");
            }

            if ($asset->duration_seconds !== null && (float) $row['at_seconds'] >= (float) $asset->duration_seconds) {
                $fail("at_seconds {$row['at_seconds']} must be before the end of Vimeo video {$row['vimeo_video_id']} ({$asset->duration_seconds} s).");
            }
        }

        DB::transaction(function () use ($rows, $assets): void {
            CreativeBreak::query()->delete();

            foreach ($rows as $row) {
                CreativeBreak::query()->create([
                    'media_asset_id' => $assets->get($row['vimeo_video_id'])->id,
                    'position' => $row['position'],
                    'at_seconds' => $row['at_seconds'],
                ]);
            }
        });

        $this->command?->info('Restored '.count($rows).' Creative breaks from '.CreativeBreakCsv::FileName.'.');
    }
}
