<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

use Masterminds\HTML5;

/**
 * HTML5 parser producing a typed ParsedPage (replaces the DOMDocument +
 * HTML-ENTITIES legacy parser, blueprint D-19).
 *
 * - No XPath string interpolation of page data.
 * - Charset is converted to UTF-8 before parsing (no deprecated entities hack).
 * - Relative links resolve against <base href> when present.
 * - Text fields and link counts are capped to bound memory.
 */
final class HtmlParser
{
    public const MAX_LINKS_PER_PAGE = 5000;
    public const MAX_JSONLD_SCRIPTS = 100;
    private const MAX_TEXT_LENGTH = 2_000_000;

    public function parse(string $html, string $pageUrl): ParsedPage
    {
        if (trim($html) === '') {
            return $this->empty($pageUrl);
        }

        $html = $this->toUtf8($html);

        $document = (new HTML5())->loadHTML($html);
        $baseHref = $this->firstAttribute($document, 'base', 'href');
        $pageHost = strtolower((string) (parse_url($pageUrl, PHP_URL_HOST) ?: ''));
        $pageDomain = (string) preg_replace('/^www\./i', '', $pageHost);

        $title = $this->text($document->getElementsByTagName('title')->item(0));

        $metaDescription = null;
        $canonical = null;
        $charset = null;
        $viewport = false;
        $metaRobots = [];
        $hreflang = [];
        $openGraph = [];
        $twitter = [];

        foreach ($document->getElementsByTagName('meta') as $meta) {
            $name = strtolower(trim($meta->getAttribute('name')));
            $property = strtolower(trim($meta->getAttribute('property')));
            $content = trim($meta->getAttribute('content'));
            $charsetAttr = $meta->getAttribute('charset');

            if ($charsetAttr !== '') {
                $charset = $charsetAttr;
            }
            if (strtolower($meta->getAttribute('http-equiv')) === 'content-type'
                && preg_match('/charset=([^\s;]+)/i', $content, $m) === 1) {
                $charset = $m[1];
            }

            match (true) {
                $name === 'description' => $metaDescription = $content,
                $name === 'viewport'    => $viewport = true,
                $name === 'robots', $name === 'googlebot' => array_push(
                    $metaRobots,
                    ...array_filter(array_map('trim', explode(',', strtolower($content)))),
                ),
                default                 => null,
            };

            if ($property !== '' && str_starts_with($property, 'og:')) {
                $openGraph[$property] = $content;
            }
            if ($name !== '' && str_starts_with($name, 'twitter:')) {
                $twitter[$name] = $content;
            }
        }

        foreach ($document->getElementsByTagName('link') as $link) {
            $rel = strtolower($link->getAttribute('rel'));
            if ($rel === 'canonical' && $canonical === null) {
                $canonical = trim($link->getAttribute('href')) ?: null;
            }
            if ($rel === 'alternate' && $link->getAttribute('hreflang') !== '') {
                $hreflang[strtolower($link->getAttribute('hreflang'))] = trim($link->getAttribute('href'));
            }
        }

        $lang = null;
        $htmlNodes = $document->getElementsByTagName('html');
        if ($htmlNodes->length > 0) {
            $lang = $htmlNodes->item(0)->getAttribute('lang') ?: null;
        }

        $headings = [];
        for ($level = 1; $level <= 6; $level++) {
            foreach ($document->getElementsByTagName('h' . $level) as $node) {
                $headings[] = ['level' => $level, 'text' => $this->text($node) ?? ''];
            }
        }

        $images = [];
        foreach ($document->getElementsByTagName('img') as $img) {
            $alt = $img->hasAttribute('alt') ? $img->getAttribute('alt') : null;
            $images[] = [
                'src'     => $this->absolute(trim($img->getAttribute('src')), $pageUrl, $baseHref),
                'alt'     => $alt,
                'has_alt' => $alt !== null && trim($alt) !== '',
                'width'   => ctype_digit($img->getAttribute('width')) ? (int) $img->getAttribute('width') : null,
                'height'  => ctype_digit($img->getAttribute('height')) ? (int) $img->getAttribute('height') : null,
                'loading' => $img->getAttribute('loading') ?: null,
            ];
        }

        $labelFor = [];
        foreach ($document->getElementsByTagName('label') as $label) {
            $for = $label->getAttribute('for');
            if ($for !== '') {
                $labelFor[$for] = true;
            }
        }

        $formInputs = [];
        foreach ($document->getElementsByTagName('input') as $input) {
            $type = strtolower($input->getAttribute('type'));
            if (in_array($type, ['hidden', 'submit', 'button', 'image', 'reset'], true)) {
                continue;
            }
            $formInputs[] = $this->inputDescriptor('input', $input, $labelFor);
        }
        foreach (['select', 'textarea'] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $input) {
                $formInputs[] = $this->inputDescriptor($tag, $input, $labelFor);
            }
        }

        $links = [];
        $buttonsWithoutName = 0;
        foreach ($document->getElementsByTagName('a') as $anchor) {
            if (count($links) >= self::MAX_LINKS_PER_PAGE) {
                break;
            }
            $href = trim($anchor->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#')
                || preg_match('#^(javascript|mailto|tel|data):#i', $href) === 1) {
                continue;
            }
            $absolute = $this->absolute($href, $pageUrl, $baseHref);
            if ($absolute === '') {
                continue;
            }
            $rel = array_values(array_filter(array_map('trim', explode(' ', strtolower($anchor->getAttribute('rel'))))));
            $text = $this->text($anchor) ?? '';
            $aria = trim($anchor->getAttribute('aria-label')) ?: null;
            if ($text === '' && $aria === null && $anchor->getElementsByTagName('img')->length === 0) {
                $buttonsWithoutName++;
            }
            $host = strtolower((string) (parse_url($absolute, PHP_URL_HOST) ?: ''));
            $links[] = [
                'href'       => $absolute,
                'text'       => mb_substr($text, 0, 200),
                'rel'        => $rel,
                'aria_label' => $aria,
                'internal'   => preg_replace('/^www\./i', '', $host) === $pageDomain,
            ];
        }

        foreach ($document->getElementsByTagName('button') as $button) {
            $text = $this->text($button) ?? '';
            if ($text === '' && trim($button->getAttribute('aria-label')) === '') {
                $buttonsWithoutName++;
            }
        }

        [$jsonLd, $schemaTypes] = $this->jsonLd($document);

        $bodyText = $this->bodyText($document);
        $words = preg_split('/\s+/', $bodyText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wordCount = count($words);
        $first150 = implode(' ', array_slice($words, 0, 150));

        $all = $document->getElementsByTagName('*');

        return new ParsedPage(
            url: $pageUrl,
            title: $title !== null && $title !== '' ? mb_substr($title, 0, 500) : null,
            metaDescription: $metaDescription !== null ? mb_substr($metaDescription, 0, 2000) : null,
            canonical: $canonical,
            lang: $lang,
            charset: $charset,
            viewport: $viewport,
            metaRobots: array_values(array_unique($metaRobots)),
            hreflang: $hreflang,
            headings: array_slice($headings, 0, 2000),
            images: array_slice($images, 0, self::MAX_LINKS_PER_PAGE),
            links: $links,
            jsonLd: $jsonLd,
            schemaTypes: $schemaTypes,
            formInputs: $formInputs,
            buttonsWithoutName: $buttonsWithoutName,
            bodyText: mb_substr($bodyText, 0, self::MAX_TEXT_LENGTH),
            wordCount: $wordCount,
            first150Words: $first150,
            openGraph: $openGraph,
            twitter: $twitter,
            hasMain: $document->getElementsByTagName('main')->length > 0,
            hasNav: $document->getElementsByTagName('nav')->length > 0,
            domNodes: $all->length,
            contentHash: hash('sha256', $bodyText),
        );
    }

    private function empty(string $pageUrl): ParsedPage
    {
        return new ParsedPage(
            url: $pageUrl,
            title: null,
            metaDescription: null,
            canonical: null,
            lang: null,
            charset: null,
            viewport: false,
            metaRobots: [],
            hreflang: [],
            headings: [],
            images: [],
            links: [],
            jsonLd: [],
            schemaTypes: [],
            formInputs: [],
            buttonsWithoutName: 0,
            bodyText: '',
            wordCount: 0,
            first150Words: '',
            openGraph: [],
            twitter: [],
            hasMain: false,
            hasNav: false,
            domNodes: 0,
            contentHash: hash('sha256', ''),
        );
    }

    /**
     * @param array<string, true> $labelFor
     * @return array{tag: string, id: ?string, has_label: bool, has_aria: bool}
     */
    private function inputDescriptor(string $tag, \DOMElement $input, array $labelFor): array
    {
        $id = trim($input->getAttribute('id')) ?: null;
        $aria = trim($input->getAttribute('aria-label')) !== ''
            || trim($input->getAttribute('aria-labelledby')) !== '';

        $hasLabel = $id !== null && isset($labelFor[$id]);
        if (!$hasLabel) {
            $parent = $input->parentNode;
            while ($parent instanceof \DOMElement) {
                if ($parent->tagName === 'label') {
                    $hasLabel = true;
                    break;
                }
                $parent = $parent->parentNode;
            }
        }

        return ['tag' => $tag, 'id' => $id, 'has_label' => $hasLabel, 'has_aria' => $aria];
    }

    /**
     * @return array{0: list<array{type: string, valid: bool, data: mixed}>, 1: list<string>}
     */
    private function jsonLd(\DOMDocument $document): array
    {
        $blocks = [];
        $types = [];
        $count = 0;

        foreach ($document->getElementsByTagName('script') as $script) {
            if (strtolower($script->getAttribute('type')) !== 'application/ld+json') {
                continue;
            }
            if (++$count > self::MAX_JSONLD_SCRIPTS) {
                break;
            }
            $raw = trim((string) $script->textContent);
            $decoded = json_decode($raw, true);
            $valid = json_last_error() === JSON_ERROR_NONE && is_array($decoded);
            $blocks[] = ['type' => 'application/ld+json', 'valid' => $valid, 'data' => $valid ? $decoded : null];
            if ($valid) {
                $this->collectTypes($decoded, $types);
            }
        }

        return [$blocks, array_values(array_unique($types))];
    }

    /** @param list<string> $types */
    private function collectTypes(mixed $data, array &$types): void
    {
        if (!is_array($data)) {
            return;
        }
        if (isset($data['@type'])) {
            foreach ((array) $data['@type'] as $type) {
                if (is_string($type)) {
                    $types[] = $type;
                }
            }
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                $this->collectTypes($value, $types);
            }
        }
    }

    private function bodyText(\DOMDocument $document): string
    {
        $body = $document->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return '';
        }
        $clone = $body->cloneNode(true);
        if (!$clone instanceof \DOMElement) {
            return '';
        }
        foreach (['script', 'style', 'noscript', 'template'] as $tag) {
            $nodes = [];
            foreach ($clone->getElementsByTagName($tag) as $node) {
                $nodes[] = $node;
            }
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->rawText($clone)));

        return $text;
    }

    private function text(?\DOMNode $node): ?string
    {
        if ($node === null) {
            return null;
        }

        return trim((string) preg_replace('/\s+/u', ' ', $this->rawText($node)));
    }

    /**
     * textContent with a space between element boundaries so
     * "<a>Home</a><h2>Heading</h2>" does not become "HomeHeading".
     */
    private function rawText(\DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $text .= $child->nodeValue;
            } elseif ($child->nodeType === XML_ELEMENT_NODE) {
                $text .= ' ' . $this->rawText($child) . ' ';
            }
        }

        return $text;
    }

    private function firstAttribute(\DOMDocument $document, string $tag, string $attribute): ?string
    {
        $node = $document->getElementsByTagName($tag)->item(0);
        if ($node === null) {
            return null;
        }
        $value = trim($node->getAttribute($attribute));

        return $value === '' ? null : $value;
    }

    /**
     * Resolve a potentially relative URL against the document base.
     */
    private function absolute(string $url, string $pageUrl, ?string $baseHref): string
    {
        if ($url === '') {
            return '';
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) === 1) {
            return $url;
        }

        $base = $baseHref !== null ? $this->absolute($baseHref, $pageUrl, null) : $pageUrl;
        $parts = parse_url($base);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (str_starts_with($url, '//')) {
            return $parts['scheme'] . ':' . $url;
        }
        if (str_starts_with($url, '/')) {
            return $origin . UrlCanonicalizer::removeDotSegments($url);
        }

        $dir = $parts['path'] ?? '/';
        $pos = strrpos($dir, '/');
        $dir = $pos === false ? '/' : substr($dir, 0, $pos + 1);

        return $origin . UrlCanonicalizer::removeDotSegments($dir . $url);
    }

    private function toUtf8(string $html): string
    {
        $charset = null;
        if (preg_match('/<meta[^>]+charset=["\']?([a-zA-Z0-9_-]+)/i', substr($html, 0, 2048), $m) === 1) {
            $charset = strtoupper($m[1]);
        } elseif (preg_match('/<\?xml[^>]+encoding=["\']([a-zA-Z0-9_-]+)/i', substr($html, 0, 200), $m) === 1) {
            $charset = strtoupper($m[1]);
        }

        if ($charset === null || $charset === 'UTF-8') {
            return $html;
        }

        try {
            $converted = mb_convert_encoding($html, 'UTF-8', $charset);
        } catch (\ValueError) {
            return $html; // unknown charset label: keep the bytes as-is
        }

        return $converted;
    }
}
