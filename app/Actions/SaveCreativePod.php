<?php

declare(strict_types=1);

namespace App\Actions;

use App\MediaAssetKind;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativePodCreativeCsv;
use App\Support\CreativePodCsv;
use App\Support\SeedFiles;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Saves a Creative pod and its Creatives in play order to the database and the committed CSVs together.
 */
class SaveCreativePod
{
    public function __construct(
        private CreativePodCsv $podCsv,
        private CreativePodCreativeCsv $podCreativeCsv,
    ) {}

    /**
     * @param  list<int>  $creativeIds  Creative IDs in play order.
     *
     * @throws RuntimeException When the database or the CSVs do not read back as saved.
     */
    public function handle(CreativePod $pod, string $description, array $creativeIds): CreativePod
    {
        return SeedFiles::transaction([$this->podCsv->path(), $this->podCreativeCsv->path()], function () use ($pod, $description, $creativeIds): CreativePod {
            $validCreativeCount = MediaAsset::query()
                ->whereKey($creativeIds)
                ->where('kind', MediaAssetKind::Creative->value)
                ->count();

            if ($validCreativeCount !== count(array_unique($creativeIds))) {
                throw ValidationException::withMessages([
                    'creatives' => 'A selected asset is no longer a Creative. Reload the pod and choose its Creatives again.',
                ]);
            }

            $pod->fill(['description' => $description])->save();
            $pod->podCreatives()->delete();

            foreach ($creativeIds as $order => $creativeId) {
                $pod->podCreatives()->create([
                    'sort_order' => $order + 1,
                    'creative_id' => $creativeId,
                ]);
            }

            $this->podCsv->write();
            $this->podCreativeCsv->write();

            $savedPod = CreativePod::query()->with('podCreatives')->findOrFail($pod->id);

            if ($savedPod->description !== $description || $savedPod->podCreatives->pluck('creative_id')->all() !== $creativeIds) {
                throw new RuntimeException("Creative pod {$pod->description} did not read back from the database as saved.");
            }

            $videoIds = MediaAsset::query()->whereIn('id', $creativeIds)->pluck('vimeo_video_id', 'id');
            $expectedRows = array_map(fn (int $creativeId): int => (int) $videoIds[$creativeId], $creativeIds);

            $rowsInFile = array_values(array_map(
                fn (array $row): int => $row['vimeo_video_id'],
                array_filter($this->podCreativeCsv->read(), fn (array $row): bool => $row['creative_pod_key'] === $pod->key),
            ));

            $podInFile = collect($this->podCsv->read())->firstWhere('key', $pod->key);

            if ($rowsInFile !== $expectedRows || $podInFile === null || $podInFile['description'] !== $description) {
                throw new RuntimeException("Creative pod {$pod->description} did not read back from the committed CSVs as saved.");
            }

            return $savedPod;
        });
    }
}
