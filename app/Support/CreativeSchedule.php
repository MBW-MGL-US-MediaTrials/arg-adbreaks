<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Everything a player needs to play one Content with one test cell: Content sources, Creative breaks in time order with the
 * Creatives of each break's pods, the pause Creative, and the Content details the composed pause Creative shows.
 *
 * @phpstan-type Source array{src: string, type: string}
 * @phpstan-type Creative array{id: int, title: string, duration_seconds: float|null, sources: list<Source>}
 * @phpstan-type Break array{position: int, at_seconds: float, creatives: list<Creative>}
 * @phpstan-type PauseImage array{key: string, label: string, image_url: string, fill_color: string}
 * @phpstan-type PauseContent array{title: string, thumbnail_url: string|null, duration_seconds: float|null}
 */
final readonly class CreativeSchedule
{
    /**
     * @param  list<Source>  $contentSources  Default source first.
     * @param  list<Break>  $breaks
     * @param  PauseImage|null  $pauseCreative
     * @param  PauseContent  $content  The Content being watched, shown in the pause Creative's thumbnail box.
     * @param  list<string>  $problems  Reasons the schedule cannot be played as configured.
     * @param  list<string>  $warnings  Setup that plays but may not be intended, such as a break without pods.
     */
    public function __construct(
        public array $contentSources,
        public array $breaks,
        public ?array $pauseCreative,
        public array $content,
        public array $problems,
        public array $warnings,
    ) {}

    public function isPlayable(): bool
    {
        return $this->problems === [];
    }

    /**
     * @return array{content_sources: list<Source>, breaks: list<Break>, pause_creative: PauseImage|null}
     */
    public function toPlayerConfig(): array
    {
        return [
            'content_sources' => $this->contentSources,
            'breaks' => $this->breaks,
            'pause_creative' => $this->pauseCreative,
        ];
    }
}
