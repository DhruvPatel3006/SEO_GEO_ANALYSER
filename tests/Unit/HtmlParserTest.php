<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Crawl\HtmlParser;
use PHPUnit\Framework\TestCase;

final class HtmlParserTest extends TestCase
{
    private const PAGE = 'https://example.com/docs/page.html';

    private function parse(string $html): \OptimAI\Domain\Crawl\ParsedPage
    {
        return (new HtmlParser())->parse($html, self::PAGE);
    }

    public function testExtractsHeadMetadata(): void
    {
        $page = $this->parse(<<<'HTML'
            <!doctype html>
            <html lang="en-GB">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width">
              <meta name="description" content="A test page">
              <meta name="robots" content="noindex, NOFOLLOW">
              <link rel="canonical" href="https://example.com/docs/page.html">
              <link rel="alternate" hreflang="de" href="https://example.com/de/">
              <meta property="og:title" content="OG title">
              <meta name="twitter:card" content="summary">
              <title>  Test   title </title>
            </head><body><h1>Hello</h1></body></html>
            HTML);

        self::assertSame('Test title', $page->title);
        self::assertSame('A test page', $page->metaDescription);
        self::assertSame('https://example.com/docs/page.html', $page->canonical);
        self::assertSame('en-GB', $page->lang);
        self::assertSame('utf-8', $page->charset);
        self::assertTrue($page->viewport);
        self::assertSame(['noindex', 'nofollow'], $page->metaRobots);
        self::assertTrue($page->isNoindex());
        self::assertTrue($page->isNofollow());
        self::assertSame(['de' => 'https://example.com/de/'], $page->hreflang);
        self::assertSame('OG title', $page->openGraph['og:title']);
        self::assertSame('summary', $page->twitter['twitter:card']);
        self::assertSame(['Hello'], $page->headingTexts(1));
    }

    public function testResolvesLinksAgainstBaseHrefAndClassifiesInternal(): void
    {
        $page = $this->parse(<<<'HTML'
            <html><head><base href="https://example.com/app/"></head>
            <body>
              <a href="relative.html">Rel</a>
              <a href="/root.html">Root</a>
              <a href="https://other.com/x">Ext</a>
              <a href="#frag">Skip</a>
              <a href="mailto:a@b.c">Skip</a>
            </body></html>
            HTML);

        self::assertCount(3, $page->links);
        self::assertSame('https://example.com/app/relative.html', $page->links[0]['href']);
        self::assertSame('https://example.com/root.html', $page->links[1]['href']);
        self::assertSame('https://other.com/x', $page->links[2]['href']);
        self::assertTrue($page->links[0]['internal']);
        self::assertTrue($page->links[1]['internal']);
        self::assertFalse($page->links[2]['internal']);
        self::assertSame(['https://example.com/app/relative.html', 'https://example.com/root.html'], $page->internalLinks());
        self::assertSame(['https://other.com/x'], $page->externalLinks());
    }

    public function testImagesAltAndDimensions(): void
    {
        $page = $this->parse(<<<'HTML'
            <html><body>
              <img src="/a.png" alt="A" width="100" height="50">
              <img src="/b.png" alt="">
              <img src="/c.png">
            </body></html>
            HTML);

        self::assertCount(3, $page->images);
        self::assertTrue($page->images[0]['has_alt']);
        self::assertSame(100, $page->images[0]['width']);
        self::assertFalse($page->images[1]['has_alt'], 'empty alt is not descriptive alt');
        self::assertFalse($page->images[2]['has_alt']);
        self::assertSame('https://example.com/a.png', $page->images[0]['src']);
    }

    public function testJsonLdExtractionAndErrors(): void
    {
        $page = $this->parse(<<<'HTML'
            <html><head>
              <script type="application/ld+json">{"@type":"Organization","name":"X"}</script>
              <script type="application/ld+json">{broken json</script>
            </head><body></body></html>
            HTML);

        self::assertCount(2, $page->jsonLd);
        self::assertTrue($page->jsonLd[0]['valid']);
        self::assertFalse($page->jsonLd[1]['valid']);
        self::assertSame(['Organization'], $page->schemaTypes);
    }

    public function testFormInputsAndButtons(): void
    {
        $page = $this->parse(<<<'HTML'
            <html><body>
              <label for="email">Email</label><input id="email" type="text">
              <input id="name" aria-label="Name">
              <input id="unlabelled">
              <label>Wrapped <input id="wrapped"></label>
              <input type="hidden" id="hidden">
              <button><svg></svg></button>
              <button>Visible</button>
            </body></html>
            HTML);

        self::assertCount(4, $page->formInputs);
        self::assertTrue($page->formInputs[0]['has_label']);
        self::assertTrue($page->formInputs[1]['has_aria']);
        self::assertFalse($page->formInputs[2]['has_label']);
        self::assertTrue($page->formInputs[3]['has_label'], 'ancestor label counts');
        self::assertSame(1, $page->buttonsWithoutName);
    }

    public function testBodyTextWordCountAndLandmarks(): void
    {
        $page = $this->parse(<<<'HTML'
            <html><body>
              <nav><a href="/">Home</a></nav>
              <main><h2>Heading</h2><p>One two three four five.</p>
              <script>var ignored = "words words";</script>
              <style>.ignored { color: red; }</style></main>
            </body></html>
            HTML);

        self::assertTrue($page->hasMain);
        self::assertTrue($page->hasNav);
        self::assertStringNotContainsString('ignored', $page->bodyText);
        self::assertSame(7, $page->wordCount); // "Home Heading One two three four five."
        self::assertStringStartsWith('Home Heading One two', $page->first150Words);
    }

    public function testCharsetConversion(): void
    {
        $html = "<html><head><meta charset=\"ISO-8859-1\"><title>Caf\xE9</title></head><body></body></html>";
        $page = $this->parse($html);

        self::assertSame('Café', $page->title);
    }

    public function testBrokenHtmlStillParses(): void
    {
        $page = $this->parse('<html><body><h1>Unclosed<div><p>text');

        self::assertStringContainsString('Unclosed', $page->headingTexts(1)[0] ?? '');
        self::assertStringContainsString('text', $page->bodyText);
    }

    public function testEmptyInput(): void
    {
        $page = $this->parse('');

        self::assertNull($page->title);
        self::assertSame(0, $page->wordCount);
        self::assertSame([], $page->links);
    }

    public function testContentHashIsStableForSameText(): void
    {
        $a = $this->parse('<html><body><p>same text</p></body></html>');
        $b = $this->parse('<html><body><div>same   text</div></body></html>');

        self::assertSame($a->contentHash, $b->contentHash);
    }
}
