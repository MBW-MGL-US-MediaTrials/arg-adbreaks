<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** @extends SeedCsv<array<string, int|float>> */
class ExperienceDefaultsCsv extends SeedCsv
{
    public function fileName(): string
    {
        return '110_experience_defaults.csv';
    }

    public function columns(): array
    {
        return array_keys(PlaybackOptions::Defaults);
    }

    /** @return array<string, int|float> */
    public function values(): array
    {
        $row = DB::table('experience_defaults')->where('id', 1)->first($this->columns());

        return PlaybackOptions::normalize($row ? (array) $row : PlaybackOptions::Defaults);
    }

    /** @param array<string, mixed> $options */
    public function save(array $options): void
    {
        SeedFiles::transaction([$this->path()], function () use ($options): void {
            $values = array_replace($this->values(), PlaybackOptions::normalize($options));
            $this->persist($values);
            $this->writeRows([array_values($values)]);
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

            $validator = Validator::make($row, PlaybackOptions::rules('required'));
            if ($validator->fails()) {
                $fail($validator->errors()->first());
            }

            return PlaybackOptions::normalize($row);
        });
        if ($rows === []) {
            throw new RuntimeException($this->fileName().' line 2: expected a defaults row.');
        }

        $this->persist($rows[0]);
    }

    /** @param array<string, int|float> $values */
    private function persist(array $values): void
    {
        DB::table('experience_defaults')->upsert(
            ['id' => 1, ...$values],
            ['id'],
            $this->columns(),
        );

        if ($this->values() !== $values) {
            throw new RuntimeException('The saved experience defaults did not match the requested values.');
        }
    }
}
