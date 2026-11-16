<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativePodCsv;
use App\Support\SeedFiles;
use App\Support\Timecode;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;

/**
 * Saves a Content's complete set of pod times, numbered by time, to the database and the committed CSV together.
 */
class ReplaceCreativePods
{
    public function __construct(private CreativePodCsv $podCsv) {}

    /**
     * @param  Closure(Collection<int, CreativePod>): list<int>  $change  Receives the pods as saved once the Content is locked, and returns the new pod times in milliseconds.
     * @return Collection<int, CreativePod> The pods as read back from the database after saving.
     *
     * @throws RuntimeException When the database or the CSV does not read back as saved.
     */
    public function handle(MediaAsset $content, Closure $change): Collection
    {
        return SeedFiles::transaction([$this->podCsv->path()], function () use ($content, $change): Collection {
            MediaAsset::query()->whereKey($content->getKey())->lockForUpdate()->sole();

            // Read under the lock so an overlapping save cannot be overwritten with an older set of pods.
            $expected = array_values(array_unique($change($content->creativePods()->get())));
            sort($expected);

            $content->creativePods()->delete();

            foreach ($expected as $index => $atMilliseconds) {
                $content->creativePods()->create([
                    'position' => $index + 1,
                    'at_seconds' => Timecode::toSeconds($atMilliseconds),
                ]);
            }

            $this->podCsv->write();

            $saved = $content->creativePods()->get();

            if ($this->times($saved->all()) !== $expected) {
                throw new RuntimeException("Creative pods for {$content->title} did not read back from the database as saved.");
            }

            $inFile = array_values(array_filter(
                $this->podCsv->read(),
                fn (array $row): bool => $row['vimeo_video_id'] === $content->vimeo_video_id,
            ));

            if (array_map(fn (array $row): int => Timecode::fromSeconds($row['at_seconds']), $inFile) !== $expected) {
                throw new RuntimeException('Creative pods for '.$content->title.' did not read back from '.CreativePodCsv::FileName.' as saved.');
            }

            return $saved;
        });
    }

    /**
     * @param  list<CreativePod>  $pods
     * @return list<int>
     */
    private function times(array $pods): array
    {
        return array_map(fn (CreativePod $pod): int => Timecode::fromSeconds($pod->at_seconds), $pods);
    }
}
