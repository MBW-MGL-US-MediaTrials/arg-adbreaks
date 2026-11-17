<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\RecordIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RecordIdentifierTest extends TestCase
{
    public function test_word_lists_match_the_scheme_v1_fingerprint(): void
    {
        $wordLists = RecordIdentifier::WORD_LISTS;
        ksort($wordLists);

        // The fingerprint pinned by LuthData's tests (json.dumps with sorted keys and compact separators).
        $this->assertSame(
            '43a3fad8993fce913d325267a655de508e8a61372c17aa5fb45397a4e5884f57',
            hash('sha256', json_encode($wordLists, JSON_UNESCAPED_SLASHES)),
        );
    }

    /**
     * IDs produced by the original LuthData tool, including three real records.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function referenceIdentifiers(): array
    {
        return [
            'request' => ['REQ', '20260923T013000Z', 'REQ-20260923T013000Z-bronze-ibis'],
            'decision' => ['DEC', '20260923T013000Z', 'DEC-20260923T013000Z-cobble-bridge'],
            'run' => ['RUN', '20260923T013000Z', 'RUN-20260923T013000Z-curly-hare'],
            'handoff' => ['REL', '20260923T013000Z', 'REL-20260923T013000Z-vernal-reed'],
            'document' => ['DOC', '20260923T013000Z', 'DOC-20260923T013000Z-etched-chest'],
            'decision with milliseconds' => ['DEC', '20261009T172340.846Z', 'DEC-20261009T172340.846Z-limestone-platform'],
            'recorded run' => ['RUN', '20260925T132710Z', 'RUN-20260925T132710Z-shaggy-hedgehog'],
            'document with milliseconds' => ['DOC', '20261009T172339.944Z', 'DOC-20261009T172339.944Z-bronze-kettle'],
        ];
    }

    #[DataProvider('referenceIdentifiers')]
    public function test_makes_and_validates_the_same_ids_as_the_original_tool(string $kind, string $timestamp, string $identifier): void
    {
        $this->assertSame($identifier, RecordIdentifier::make($kind, $timestamp));
        $this->assertSame($timestamp, RecordIdentifier::validate($identifier, $kind)->format(str_contains($timestamp, '.') ? 'Ymd\THis.v\Z' : 'Ymd\THis\Z'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'nonexistent date' => ['RUN', '20260230T120000Z'],
            'nonexistent hour' => ['RUN', '20260923T250000Z'],
            'date only' => ['RUN', '20260923'],
            'offset instead of UTC' => ['RUN', '20260923T120000+0100'],
            'unknown type' => ['UNKNOWN', '20260923T013000Z'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_rejects_invalid_types_and_times(string $kind, string $timestamp): void
    {
        $this->expectException(InvalidArgumentException::class);

        RecordIdentifier::make($kind, $timestamp);
    }

    public function test_rejects_an_invented_alias(): void
    {
        $this->expectExceptionMessage('Identifier alias does not match scheme v1');

        RecordIdentifier::validate('RUN-20260923T013000Z-curly-invented');
    }

    public function test_rejects_the_wrong_type(): void
    {
        $this->expectExceptionMessage('Expected DEC identifier, got RUN');

        RecordIdentifier::validate('RUN-20260923T013000Z-curly-hare', 'DEC');
    }

    public function test_rejects_an_existing_timestamp_of_the_same_type(): void
    {
        $this->expectExceptionMessage('Identifier collision: RUN-20260923T013000.123Z');

        RecordIdentifier::make('RUN', '20260923T013000.123Z', ['RUN-20260923T013000.123Z-anything-here']);
    }

    public function test_requires_milliseconds_when_a_same_type_record_shares_the_second(): void
    {
        $this->expectExceptionMessage('use the event\'s actual recorded milliseconds');

        RecordIdentifier::make('RUN', '20260923T013000Z', ['RUN-20260923T013000.500Z-anything-here']);
    }

    public function test_allows_recorded_milliseconds_and_other_types_in_the_same_second(): void
    {
        $existing = ['RUN-20260923T013000Z-curly-hare', 'DEC-20260923T013000.123Z-cobble-bridge'];

        $this->assertStringStartsWith('RUN-20260923T013000.123Z-', RecordIdentifier::make('RUN', '20260923T013000.123Z', $existing));
        $this->assertSame('DEC-20260923T013000Z-cobble-bridge', RecordIdentifier::make('DEC', '20260923T013000Z', ['RUN-20260923T013000Z-curly-hare']));
    }
}
