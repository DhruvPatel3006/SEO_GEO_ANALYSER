<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Crawl\RobotsPolicy;
use PHPUnit\Framework\TestCase;

final class RobotsPolicyTest extends TestCase
{
    private const UA = 'OptimAIBot/4.0 (+https://example.test/bot)';

    public function testDisallowRootBlocksEverything(): void
    {
        $policy = RobotsPolicy::parse("User-agent: *\nDisallow: /");

        self::assertFalse($policy->isAllowed('/', self::UA));
        self::assertFalse($policy->isAllowed('/anything', self::UA));
    }

    public function testEmptyDisallowAllowsEverything(): void
    {
        $policy = RobotsPolicy::parse("User-agent: *\nDisallow:");

        self::assertTrue($policy->isAllowed('/anything', self::UA));
    }

    public function testMissingRobotsAllowsEverything(): void
    {
        self::assertTrue(RobotsPolicy::parse('')->isAllowed('/anything', self::UA));
    }

    public function testSpecificGroupWinsOverWildcard(): void
    {
        $content = "User-agent: *\nDisallow: /\n\nUser-agent: OptimAIBot\nAllow: /";
        $policy = RobotsPolicy::parse($content);

        self::assertTrue($policy->isAllowed('/page', self::UA));
        self::assertFalse($policy->isAllowed('/page', 'SomeOtherBot/1.0'));
    }

    public function testLongestMatchWins(): void
    {
        $content = "User-agent: *\nDisallow: /page\nAllow: /page/specific";
        $policy = RobotsPolicy::parse($content);

        self::assertFalse($policy->isAllowed('/page', self::UA));
        self::assertTrue($policy->isAllowed('/page/specific', self::UA));
        self::assertFalse($policy->isAllowed('/page/other', self::UA));
    }

    public function testAllowWinsTies(): void
    {
        $policy = RobotsPolicy::parse("User-agent: *\nDisallow: /same\nAllow: /same");

        self::assertTrue($policy->isAllowed('/same', self::UA));
    }

    public function testWildcardAndEndAnchor(): void
    {
        $policy = RobotsPolicy::parse("User-agent: *\nDisallow: /*.pdf$");

        self::assertFalse($policy->isAllowed('/docs/file.pdf', self::UA));
        self::assertTrue($policy->isAllowed('/docs/file.pdf.html', self::UA));
        self::assertTrue($policy->isAllowed('/docs/file.html', self::UA));
    }

    public function testPathsAreCaseSensitive(): void
    {
        $policy = RobotsPolicy::parse("User-agent: *\nDisallow: /Private");

        self::assertFalse($policy->isAllowed('/Private/page', self::UA));
        self::assertTrue($policy->isAllowed('/private/page', self::UA));
    }

    public function testGroupsWithSameAgentAreMerged(): void
    {
        $content = "User-agent: OptimAIBot\nDisallow: /a\n\nUser-agent: OptimAIBot\nDisallow: /b";
        $policy = RobotsPolicy::parse($content);

        self::assertFalse($policy->isAllowed('/a', self::UA));
        self::assertFalse($policy->isAllowed('/b', self::UA));
        self::assertTrue($policy->isAllowed('/c', self::UA));
    }

    public function testCrawlDelayUsesMatchingGroupMax(): void
    {
        $content = "User-agent: *\nCrawl-delay: 1\n\nUser-agent: OptimAIBot\nCrawl-delay: 2.5";
        $policy = RobotsPolicy::parse($content);

        self::assertSame(2.5, $policy->crawlDelay(self::UA));
        self::assertSame(1.0, $policy->crawlDelay('OtherBot/1.0'));
    }

    public function testSitemapsAreCollected(): void
    {
        $content = "Sitemap: https://example.com/sitemap.xml\nUser-agent: *\nDisallow:\nSitemap: https://example.com/news.xml";
        $policy = RobotsPolicy::parse($content);

        self::assertSame(
            ['https://example.com/sitemap.xml', 'https://example.com/news.xml'],
            $policy->sitemaps(),
        );
    }

    public function testCommentsAndBlankLinesIgnored(): void
    {
        $policy = RobotsPolicy::parse("# comment\nUser-agent: * # inline\nDisallow: /secret # why\n");

        self::assertFalse($policy->isAllowed('/secret', self::UA));
        self::assertTrue($policy->isAllowed('/public', self::UA));
    }
}
