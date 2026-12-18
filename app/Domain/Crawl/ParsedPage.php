<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Typed result of parsing one HTML page. Only what the analysis engine needs
 * is retained; no raw HTML is carried.
 */
final readonly class ParsedPage
{
    /**
     * @param list<string> $metaRobots
     * @param array<string, string> $hreflang
     * @param list<array{level: int, text: string}> $headings
     * @param list<array{src: string, alt: ?string, has_alt: bool, width: ?int, height: ?int, loading: ?string}> $images
     * @param list<array{href: string, text: string, rel: list<string>, aria_label: ?string, internal: bool}> $links
     * @param list<array{type: string, valid: bool, data: mixed}> $jsonLd
     * @param list<string> $schemaTypes
     * @param list<array{tag: string, id: ?string, has_label: bool, has_aria: bool}> $formInputs
     * @param array<string, string> $openGraph
     * @param array<string, string> $twitter
     */
    public function __construct(
        public string $url,
        public ?string $title,
        public ?string $metaDescription,
        public ?string $canonical,
        public ?string $lang,
        public ?string $charset,
        public bool $viewport,
        public array $metaRobots,
        public array $hreflang,
        public array $headings,
        public array $images,
        public array $links,
        public array $jsonLd,
        public array $schemaTypes,
        public array $formInputs,
        public int $buttonsWithoutName,
        public string $bodyText,
        public int $wordCount,
        public string $first150Words,
        public array $openGraph,
        public array $twitter,
        public bool $hasMain,
        public bool $hasNav,
        public int $domNodes,
        public string $contentHash,
    ) {
    }

    /** @return list<string> */
    public function internalLinks(): array
    {
        return array_values(array_unique(array_column(
            array_filter($this->links, static fn (array $l): bool => $l['internal']),
            'href',
        )));
    }

    /** @return list<string> */
    public function externalLinks(): array
    {
        return array_values(array_unique(array_column(
            array_filter($this->links, static fn (array $l): bool => !$l['internal']),
            'href',
        )));
    }

    public function isNoindex(): bool
    {
        return in_array('noindex', $this->metaRobots, true);
    }

    public function isNofollow(): bool
    {
        return in_array('nofollow', $this->metaRobots, true);
    }

    /** @return list<string> */
    public function headingTexts(int $level): array
    {
        $texts = [];
        foreach ($this->headings as $heading) {
            if ($heading['level'] === $level) {
                $texts[] = $heading['text'];
            }
        }

        return $texts;
    }
}
