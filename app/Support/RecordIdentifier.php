<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Record IDs (scheme v1): TYPE-YYYYMMDDTHHMMSSZ-adjective-noun.
 *
 * A PHP port of make_identifier and validate_identifier in
 * MBW-MGL-US-MediaTrials/LuthData scripts/research_framework.py (commit 97feefa).
 * The alias words are derived from the SHA-256 hash of "TYPE-TIMESTAMP", so the
 * same type and time always give the same ID, and IDs match those made there.
 */
final class RecordIdentifier
{
    public const int SCHEME_VERSION = 1;

    public const string TIMESTAMP_PATTERN = '\d{8}T\d{6}(?:\.\d{3})?Z';

    public const string PATTERN = '(?:REQ|DEC|RUN|REL|DOC)-'.self::TIMESTAMP_PATTERN.'-[a-z]+-[a-z]+';

    /**
     * The adjective and noun list for each record type. Word order is part of
     * the scheme: never edit, reorder or extend these lists.
     *
     * @var array<string, array{string, string}>
     */
    public const array WORD_LISTS = [
        'REQ' => [
            'amber azure blue bronze burgundy cerulean charcoal coral crimson cyan emerald gold '
            .'green grey indigo ivory jade lavender lemon lilac magenta maroon ochre olive '
            .'orange pink red rose scarlet silver teal violet',
            'albatross avocet blackbird bunting cardinal chickadee cormorant crane curlew dove '
            .'duck eagle egret falcon finch gull hawk heron ibis jay kestrel kingfisher lark '
            .'loon magpie osprey owl pelican plover robin swallow wren',
        ],
        'DEC' => [
            'aluminum bamboo basalt birch brass brick bronze cedar ceramic chalk clay cobble '
            .'concrete copper cork flint glass granite gravel iron limestone marble oak pine '
            .'quartz sandstone shale slate steel stone timber zinc',
            'arch arcade atrium balcony beam bridge buttress canopy causeway colonnade column '
            .'courtyard dome doorway fence footbridge foundation frame gallery gate hall lintel '
            .'pavilion pier pillar platform porch ramp staircase terrace tower walkway',
        ],
        'RUN' => [
            'banded barred brindled checkered crested curly dappled dotted flecked freckled '
            .'fringed furry grizzled herringbone hoary marbled mottled patchy pied plumed '
            .'ringed roan shaggy speckled spotted stippled streaked striped tufted wavy '
            .'whiskered woolly',
            'antelope badger beaver bison camel caribou cat cheetah deer dolphin elephant elk '
            .'fox gazelle giraffe hare hedgehog horse ibex jaguar koala lemur lynx marmot '
            .'marten mink moose otter panda seal tapir zebra',
        ],
        'REL' => [
            'autumn breezy brumal cloudy coastal damp dewy drizzly dusky equinoctial foggy '
            .'frosty gusty hazy humid misty monsoon nocturnal overcast polar rainy seasonal '
            .'snowy spring summer temperate tidal tropical vernal windblown windy winter',
            'acacia alder ash aspen aster bamboo beech birch cedar clover cypress dahlia elm '
            .'fern fir hazel heather holly iris juniper larch laurel linden maple moss oak '
            .'pine poplar reed spruce willow yew',
        ],
        'DOC' => [
            'aluminum bamboo birch brass bronze brushed cast cedar ceramic chiseled clay '
            .'copper cork cotton embossed enamel etched felt fluted glass hammered iron '
            .'linen matte oak paper pewter ribbed satin steel stone woven',
            'basket bell book bottle bowl box button cabinet candle chest clock compass cup '
            .'disk drum flask frame jar kettle key lamp lantern mirror needle notebook plate '
            .'ribbon spool tile tray vase vessel',
        ],
    ];

    /**
     * Make the ID for a record type and UTC event time.
     *
     * Existing IDs of the same type block the same timestamp. A timestamp without
     * milliseconds is also blocked by any record from the same UTC second, so the
     * caller must supply the event's actual recorded milliseconds instead.
     *
     * @param  iterable<string>  $existingIdentifiers
     *
     * @throws InvalidArgumentException
     */
    public static function make(string $kind, string $timestamp, iterable $existingIdentifiers = []): string
    {
        if (! array_key_exists($kind, self::WORD_LISTS)) {
            throw new InvalidArgumentException("Unknown record type: {$kind}");
        }

        self::parseTimestamp($timestamp);

        $canonical = "{$kind}-{$timestamp}";
        $digest = hash('sha256', $canonical, true);
        [$adjectives, $nouns] = array_map(fn (string $words): array => explode(' ', $words), self::WORD_LISTS[$kind]);

        foreach ($existingIdentifiers as $existingIdentifier) {
            if (! preg_match('/^'.self::PATTERN.'$/', $existingIdentifier)) {
                continue;
            }

            [$existingKind, $existingTimestamp] = explode('-', $existingIdentifier, 3);

            if ($existingKind !== $kind) {
                continue;
            }

            if ($existingTimestamp === $timestamp) {
                throw new InvalidArgumentException("Identifier collision: {$canonical}; do not overwrite or invent an event time");
            }

            if (! str_contains($timestamp, '.') && substr($existingTimestamp, 0, 15) === substr($timestamp, 0, 15)) {
                throw new InvalidArgumentException("Identifier collision: {$existingIdentifier} is in the same second; use the event's actual recorded milliseconds, or stop and ask");
            }
        }

        return $canonical.'-'.$adjectives[ord($digest[0]) % 32].'-'.$nouns[ord($digest[1]) % 32];
    }

    /**
     * Check an ID's format, type and alias, and return its UTC event time.
     *
     * @throws InvalidArgumentException
     */
    public static function validate(string $identifier, ?string $expectedKind = null): DateTimeImmutable
    {
        if (! preg_match('/^'.self::PATTERN.'$/', $identifier)) {
            throw new InvalidArgumentException("Invalid framework identifier: {$identifier}");
        }

        [$kind, $timestamp] = explode('-', $identifier, 3);

        if ($expectedKind !== null && $kind !== $expectedKind) {
            throw new InvalidArgumentException("Expected {$expectedKind} identifier, got {$kind}");
        }

        if ($identifier !== self::make($kind, $timestamp)) {
            throw new InvalidArgumentException('Identifier alias does not match scheme v'.self::SCHEME_VERSION.": {$identifier}");
        }

        return self::parseTimestamp($timestamp);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function parseTimestamp(string $timestamp): DateTimeImmutable
    {
        if (! preg_match('/^'.self::TIMESTAMP_PATTERN.'$/', $timestamp)) {
            throw new InvalidArgumentException('Use UTC YYYYMMDDTHHMMSSZ (or actual .mmm milliseconds for a collision)');
        }

        $format = str_contains($timestamp, '.') ? '!Ymd\THis.v\Z' : '!Ymd\THis\Z';
        $parsed = DateTimeImmutable::createFromFormat($format, $timestamp, new DateTimeZone('UTC'));

        if ($parsed === false || $parsed->format(substr($format, 1)) !== $timestamp) {
            throw new InvalidArgumentException("Not a real UTC date and time: {$timestamp}");
        }

        return $parsed;
    }
}
