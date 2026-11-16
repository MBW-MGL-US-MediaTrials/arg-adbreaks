<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Stable identifiers for study setup rows, such as the test cell key the survey sends (decision 0005).
 */
final class SetupKey
{
    public const string Pattern = '/^[A-Za-z0-9_-]{1,32}$/';

    public const string Rule = 'letters, digits, - and _, up to 32 characters';

    /**
     * Words that ad blockers match on. Values that become file names or URLs must not contain them as a word.
     */
    private const array BlockedWords = ['ad', 'ads', 'advert', 'adverts', 'advertisement', 'advertising'];

    public static function isValid(string $key): bool
    {
        return preg_match(self::Pattern, $key) === 1;
    }

    /**
     * Whether a word in the value, split on anything but letters and digits, is one that ad blockers match on.
     */
    public static function hasBlockedWord(string $value): bool
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower($value), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($words, self::BlockedWords) !== [];
    }
}
