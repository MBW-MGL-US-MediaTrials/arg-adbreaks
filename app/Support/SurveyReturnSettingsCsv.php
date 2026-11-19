<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** @extends SeedCsv<array{enabled: int, url: ?string}> */
class SurveyReturnSettingsCsv extends SeedCsv
{
    public function fileName(): string
    {
        return '120_survey_return_settings.csv';
    }

    public function columns(): array
    {
        return ['enabled', 'url'];
    }

    /** @return array{enabled: int, url: ?string}|null */
    public function saved(): ?array
    {
        $row = DB::table('survey_return_settings')->where('id', 1)->first($this->columns());

        return $row ? ['enabled' => (int) $row->enabled, 'url' => $row->url] : null;
    }

    public static function isHttpsUrl(mixed $url): bool
    {
        return is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }

    /** @return array<string, list<string|Closure>> */
    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'url' => ['required_if_accepted:enabled', 'nullable', 'string', 'max:2048',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! self::isHttpsUrl($value)) {
                        $fail('Enter a valid HTTPS survey endpoint.');
                    }
                },
            ],
        ];
    }

    public function save(int $enabled, ?string $url): void
    {
        $values = ['enabled' => $enabled, 'url' => $url];
        SeedFiles::transaction([$this->path()], function () use ($values): void {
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
                $fail('expected exactly one settings row.');
            }

            $row['url'] = $row['url'] === '' ? null : $row['url'];
            $validator = Validator::make($row, self::rules());
            if ($validator->fails()) {
                $fail($validator->errors()->first());
            }

            return ['enabled' => (int) $row['enabled'], 'url' => $row['url']];
        });
        if ($rows === []) {
            throw new RuntimeException($this->fileName().' line 2: expected a settings row.');
        }

        $this->persist($rows[0]);
    }

    /** @param array{enabled: int, url: ?string} $values */
    private function persist(array $values): void
    {
        DB::table('survey_return_settings')->upsert(['id' => 1, ...$values], ['id'], $this->columns());

        if ($this->saved() !== $values) {
            throw new RuntimeException('The saved survey return settings did not match the requested values.');
        }
    }
}
