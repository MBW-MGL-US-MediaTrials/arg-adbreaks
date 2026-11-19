<?php

namespace App\Support;

class PlaybackOptions
{
    public const int MaxPauseCreativeLimit = 65535;

    public const array Defaults = [
        'pause_creative_window_seconds' => 600,
        'skip' => 1,
        'skip_after' => 1,
        'pause_delay' => 3,
        'prompt' => 1,
        'prompt_at' => 10,
        'pause_creative_limit' => 1,
        'continue_after' => 5,
    ];

    /** @return array<string, list<string>> */
    public static function rules(string $presence): array
    {
        return [
            'pause_creative_window_seconds' => [$presence, 'integer', 'min:1', 'max:14400'],
            'skip' => [$presence, 'boolean'],
            'skip_after' => [$presence, 'integer', 'min:0', 'max:60'],
            'pause_delay' => [$presence, 'numeric', 'min:0', 'max:120'],
            'prompt' => [$presence, 'boolean'],
            'prompt_at' => [$presence, 'numeric', 'min:0', 'max:14400'],
            'pause_creative_limit' => [$presence, 'integer', 'min:0', 'max:'.self::MaxPauseCreativeLimit],
            'continue_after' => [$presence, 'integer', 'min:0', 'max:14400'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, int|float>
     */
    public static function normalize(array $values): array
    {
        $normalized = [];
        foreach ($values as $key => $value) {
            $normalized[$key] = in_array($key, ['pause_delay', 'prompt_at'], true) ? (float) $value : (int) $value;
        }

        return $normalized;
    }
}
