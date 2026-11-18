<?php

namespace Database\Seeders;

use App\MediaAssetKind;
use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\CreativePodCreative;
use App\Models\MediaAsset;
use App\Support\CreativeBreakPodCsv;
use App\Support\CreativePodCreativeCsv;
use App\Support\CreativePodCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Makes Creative pods and their Creatives match the committed CSVs (decision 0006).
 * Runs after the catalog is restored. Every row is checked before anything changes.
 */
class CreativePodSeeder extends Seeder
{
    public function run(CreativePodCsv $podCsv, CreativePodCreativeCsv $podCreativeCsv, CreativeBreakPodCsv $breakPodCsv): void
    {
        if (! is_file($podCsv->path()) && ! is_file($podCreativeCsv->path())) {
            $this->command?->warn('No Creative pod seed files found; Creative pods were left unchanged.');

            return;
        }

        $pods = $podCsv->read();
        $podCreatives = $podCreativeCsv->read();
        $podKeys = array_fill_keys(array_column($pods, 'key'), true);
        $creatives = MediaAsset::query()
            ->whereIn('vimeo_video_id', array_unique(array_column($podCreatives, 'vimeo_video_id')))
            ->get()
            ->keyBy('vimeo_video_id');

        foreach ($podCreatives as $row) {
            $fail = $podCreativeCsv->failureAt($row['line']);

            if (! isset($podKeys[$row['creative_pod_key']])) {
                $fail("Creative pod {$row['creative_pod_key']} is not in ".CreativePodCsv::FileName.'.');
            }

            $creative = $creatives->get($row['vimeo_video_id']) ?? $fail("Vimeo video {$row['vimeo_video_id']} is not in the catalog.");

            if ($creative->kind !== MediaAssetKind::Creative) {
                $fail("Vimeo video {$row['vimeo_video_id']} is not Creative.");
            }
        }

        $podsWithCreatives = array_fill_keys(array_column($podCreatives, 'creative_pod_key'), true);

        foreach ($pods as $pod) {
            if (! isset($podsWithCreatives[$pod['key']])) {
                $podCsv->failureAt($pod['line'])("Creative pod {$pod['key']} has no Creatives in ".CreativePodCreativeCsv::FileName.'.');
            }
        }

        $breakAssignments = $this->validatedBreakAssignmentsForPodRebuild($breakPodCsv, $podKeys);

        DB::transaction(function () use ($pods, $podCreatives, $creatives, $breakAssignments): void {
            if ($breakAssignments !== null) {
                CreativeBreakPod::query()->delete();
            }

            CreativePodCreative::query()->delete();
            CreativePod::query()->delete();

            $podIds = [];

            foreach ($pods as $pod) {
                $podIds[$pod['key']] = CreativePod::query()->create([
                    'key' => $pod['key'],
                    'description' => $pod['description'],
                ])->id;
            }

            foreach ($podCreatives as $row) {
                CreativePodCreative::query()->create([
                    'creative_pod_id' => $podIds[$row['creative_pod_key']],
                    'sort_order' => $row['sort_order'],
                    'creative_id' => $creatives->get($row['vimeo_video_id'])->id,
                ]);
            }

            if ($breakAssignments === null) {
                return;
            }

            foreach ($breakAssignments as $row) {
                CreativeBreakPod::query()->create([
                    'media_asset_id' => $row['media_asset_id'],
                    'break_position' => $row['break_position'],
                    'sort_order' => $row['sort_order'],
                    'creative_pod_id' => $podIds[$row['creative_pod_key']],
                ]);
            }
        });

        $this->command?->info('Restored '.count($pods).' Creative pods with '.count($podCreatives).' Creatives.');
    }

    /**
     * @param  array<string, bool>  $podKeys
     * @return list<array{media_asset_id: int, break_position: int, sort_order: int, creative_pod_key: string}>|null
     */
    private function validatedBreakAssignmentsForPodRebuild(CreativeBreakPodCsv $breakPodCsv, array $podKeys): ?array
    {
        if (! is_file($breakPodCsv->path())) {
            if (CreativeBreakPod::query()->exists()) {
                throw new RuntimeException('Cannot rebuild Creative pods while break pod assignments exist: missing '.CreativeBreakPodCsv::FileName.'.');
            }

            return null;
        }

        $rows = $breakPodCsv->read();
        $contents = MediaAsset::query()
            ->whereIn('vimeo_video_id', array_unique(array_column($rows, 'vimeo_video_id')))
            ->get()
            ->keyBy('vimeo_video_id');

        foreach ($rows as $row) {
            $fail = $breakPodCsv->failureAt($row['line']);
            $content = $contents->get($row['vimeo_video_id']) ?? $fail("Vimeo video {$row['vimeo_video_id']} is not in the catalog.");

            if ($content->kind !== MediaAssetKind::Content) {
                $fail("Vimeo video {$row['vimeo_video_id']} is not Content.");
            }

            if (! isset($podKeys[$row['creative_pod_key']])) {
                $fail("Creative pod {$row['creative_pod_key']} is not in ".CreativePodCsv::FileName.'.');
            }
        }

        return array_values(array_map(
            fn (array $row): array => [
                'media_asset_id' => $contents->get($row['vimeo_video_id'])->id,
                'break_position' => $row['break_position'],
                'sort_order' => $row['sort_order'],
                'creative_pod_key' => $row['creative_pod_key'],
            ],
            $rows,
        ));
    }
}
