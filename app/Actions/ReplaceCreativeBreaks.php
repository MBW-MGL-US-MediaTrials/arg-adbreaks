<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Support\CreativeBreakCsv;
use App\Support\SeedFiles;
use App\Support\Timecode;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;

/**
 * Saves a Content's complete set of break times, numbered by time, to the database and the committed CSV together.
 */
class ReplaceCreativeBreaks
{
    public function __construct(private CreativeBreakCsv $breakCsv) {}

    /**
     * @param  Closure(Collection<int, CreativeBreak>): list<int>  $change  Receives the breaks as saved once the Content is locked, and returns the new break times in milliseconds.
     * @return Collection<int, CreativeBreak> The breaks as read back from the database after saving.
     *
     * @throws RuntimeException When the database or the CSV does not read back as saved.
     */
    public function handle(MediaAsset $content, Closure $change): Collection
    {
        return SeedFiles::transaction([$this->breakCsv->path()], function () use ($content, $change): Collection {
            MediaAsset::query()->whereKey($content->getKey())->lockForUpdate()->sole();

            // Read under the lock so an overlapping save cannot be overwritten with an older set of breaks.
            $expected = array_values(array_unique($change($content->creativeBreaks()->get())));
            sort($expected);

            $content->creativeBreaks()->delete();

            foreach ($expected as $index => $atMilliseconds) {
                $content->creativeBreaks()->create([
                    'position' => $index + 1,
                    'at_seconds' => Timecode::toSeconds($atMilliseconds),
                ]);
            }

            $this->breakCsv->write();

            $saved = $content->creativeBreaks()->get();

            if ($this->times($saved->all()) !== $expected) {
                throw new RuntimeException("Creative breaks for {$content->title} did not read back from the database as saved.");
            }

            $inFile = array_values(array_filter(
                $this->breakCsv->read(),
                fn (array $row): bool => $row['vimeo_video_id'] === $content->vimeo_video_id,
            ));

            if (array_map(fn (array $row): int => Timecode::fromSeconds($row['at_seconds']), $inFile) !== $expected) {
                throw new RuntimeException('Creative breaks for '.$content->title.' did not read back from '.CreativeBreakCsv::FileName.' as saved.');
            }

            return $saved;
        });
    }

    /**
     * @param  list<CreativeBreak>  $creativeBreaks
     * @return list<int>
     */
    private function times(array $creativeBreaks): array
    {
        return array_map(fn (CreativeBreak $creativeBreak): int => Timecode::fromSeconds($creativeBreak->at_seconds), $creativeBreaks);
    }
}
