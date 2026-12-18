<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Crawl\UrlCanonicalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlCanonicalizerTest extends TestCase
{
    #[DataProvider('cases')]
    public function testCanonicalize(string $input, string $expected): void
    {
        self::assertSame($expected, UrlCanonicalizer::canonicalize($input));
    }

    /** @return iterable<string, array{string, string}> */
    public static function cases(): iterable
    {
        yield 'scheme and host case' => ['HTTP://ExAmPle.COM/A', 'http://example.com/A'];
        yield 'default https port' => ['https://example.com:443/a', 'https://example.com/a'];
        yield 'default http port' => ['http://example.com:80/a', 'http://example.com/a'];
        yield 'non default port' => ['https://example.com:8443/a', 'https://example.com:8443/a'];
        yield 'fragment' => ['https://example.com/a#top', 'https://example.com/a'];
        yield 'dot segments' => ['https://example.com/a/../b/./c', 'https://example.com/b/c'];
        yield 'duplicate slashes' => ['https://example.com//a///b', 'https://example.com/a/b'];
        yield 'percent escape uppercase' => ['https://example.com/a%2fb', 'https://example.com/a%2Fb'];
        yield 'unreserved decode' => ['https://example.com/%7Euser', 'https://example.com/~user'];
        yield 'tracker strip' => ['https://example.com/a?utm_source=x&mc_cid=1&mc_eid=2&id=3', 'https://example.com/a?id=3'];
        yield 'query sort' => ['https://example.com/a?b=2&a=1', 'https://example.com/a?a=1&b=2'];
        yield 'empty query value' => ['https://example.com/a?b=', 'https://example.com/a'];
        yield 'trailing slash' => ['https://example.com/a/', 'https://example.com/a'];
        yield 'root slash kept' => ['https://example.com/', 'https://example.com/'];
        yield 'empty path' => ['https://example.com', 'https://example.com/'];
        yield 'index php' => ['https://example.com/index.php', 'https://example.com/'];
        yield 'nested index html' => ['https://example.com/docs/index.html', 'https://example.com/docs'];
        yield 'index with trailing slash' => ['https://example.com/docs/index.php/', 'https://example.com/docs'];
        yield 'path case preserved' => ['https://example.com/Path', 'https://example.com/Path'];
        yield 'duplicate params sorted' => ['https://example.com/a?x=2&x=1', 'https://example.com/a?x=1&x=2'];
        yield 'non http scheme unchanged' => ['mailto:test@example.com', 'mailto:test@example.com'];
        yield 'ipv6 host' => ['http://[::1]:8080/a', 'http://[::1]:8080/a'];
        yield 'empty input' => ['', ''];
    }
}
