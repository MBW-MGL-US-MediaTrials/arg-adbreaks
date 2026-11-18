<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** @extends SeedCsv<array{seconds: int}> */
class ExperienceDefaultsCsv extends SeedCsv
{
    public const int DefaultSeconds = 600;

    public const int MaxSeconds = 14400;

    public function fileName(): string
    {
        return '110_experience_defaults.csv';
    }

    public function columns(): array
    {
        return ['pause_creative_window_seconds'];
    }

    public function seconds(): int
    {
        return (int) (DB::table('experience_defaults')->where('id', 1)->value('pause_creative_window_seconds') ?? self::DefaultSeconds);
    }

    public function save(int $seconds): void
    {
        SeedFiles::transaction([$this->path()], function () use ($seconds): void {
            $this->persist($seconds);
            $this->writeRows([[$seconds]]);
        });
    }

    public function restore(): void
    {
        if (! is_file($this->path())) {
            return;
        }

        $rows = $this->readRows(function (array $row, int $line, Closure $fail): array {
            if ($line !== 2) {
                $fail('expected exactly one defaults row.');
            }

            $seconds = filter_var($row['pause_creative_window_seconds'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => self::MaxSeconds],
            ]);
            if ($seconds === false) {
                $fail('pause_creative_window_seconds must be a whole number between 1 and '.self::MaxSeconds.'.');
            }

            return ['seconds' => $seconds];
        });
        if ($rows === []) {
            throw new RuntimeException($this->fileName().' line 2: expected a defaults row.');
        }

        $this->persist($rows[0]['seconds']);
    }

    private function persist(int $seconds): void
    {
        DB::table('experience_defaults')->upsert(
            ['id' => 1, 'pause_creative_window_seconds' => $seconds],
            ['id'],
            ['pause_creative_window_seconds'],
        );

        if ($this->seconds() !== $seconds) {
            throw new RuntimeException('The saved pause Creative window did not match the requested value.');
        }
    }
}
