<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Timecode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TimecodeTest extends TestCase
{
    /**
     * @return array<string, array{string, int|null}>
     */
    public static function timecodes(): array
    {
        return [
            'seconds from the player' => ['605.25', 605250],
            'whole seconds' => ['0', 0],
            'minutes and seconds' => ['10:05.250', 605250],
            'hours' => ['1:02:03.4', 3723400],
            'surrounding spaces' => [' 1:00 ', 60000],
            'seconds past 59 after minutes' => ['1:60', null],
            'minutes past 59 after hours' => ['1:60:00', null],
            'more than millisecond precision' => ['1.0001', null],
            'negative' => ['-1', null],
            'text' => ['soon', null],
        ];
    }

    #[DataProvider('timecodes')]
    public function test_parses_typed_and_player_times(string $timecode, ?int $milliseconds): void
    {
        $this->assertSame($milliseconds, Timecode::toMilliseconds($timecode));
    }

    public function test_formats_with_hours_only_when_needed(): void
    {
        $this->assertSame('0:05.007', Timecode::format(5007));
        $this->assertSame('10:05.250', Timecode::format(605250));
        $this->assertSame('1:02:03.400', Timecode::format(3723400));
    }
}
