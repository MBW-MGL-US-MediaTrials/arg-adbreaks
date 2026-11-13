<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Converts between whole milliseconds and the timecode engineers type and read: H:MM:SS.mmm, M:SS.mmm or seconds.
 */
final class Timecode
{
    private const string Pattern = '/^(?:(?:(?<hours>\d+):)?(?<minutes>\d+):)?(?<seconds>\d+)(?:\.(?<fraction>\d{1,3}))?$/';

    public static function toMilliseconds(string $timecode): ?int
    {
        if (preg_match(self::Pattern, trim($timecode), $parts) !== 1) {
            return null;
        }

        $hasMinutes = ($parts['minutes'] ?? '') !== '';

        if ($hasMinutes && (int) $parts['seconds'] > 59) {
            return null;
        }

        if (($parts['hours'] ?? '') !== '' && (int) $parts['minutes'] > 59) {
            return null;
        }

        return (((int) ($parts['hours'] ?? 0) * 60 + (int) ($parts['minutes'] ?? 0)) * 60 + (int) $parts['seconds']) * 1000
            + (int) str_pad($parts['fraction'] ?? '', 3, '0');
    }

    public static function fromSeconds(string|float|int $seconds): int
    {
        return (int) round((float) $seconds * 1000);
    }

    public static function format(int $milliseconds): string
    {
        $seconds = intdiv($milliseconds, 1000);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $fraction = sprintf('%02d.%03d', $seconds % 60, $milliseconds % 1000);

        return $hours > 0
            ? sprintf('%d:%02d:%s', $hours, $minutes, $fraction)
            : sprintf('%d:%s', $minutes, $fraction);
    }

    public static function toSeconds(int $milliseconds): string
    {
        return number_format($milliseconds / 1000, 3, '.', '');
    }
}
