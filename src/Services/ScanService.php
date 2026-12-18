<?php
declare(strict_types=1);

namespace OptimAI\Services;

use OptimAI\Core\CrawlConfig;
use OptimAI\Core\CrawlEngine;
use OptimAI\Core\WebsiteContextBuilder;
use OptimAI\SEO\SEOAnalyzer;
use OptimAI\GEO\GEOAnalyzer;
use OptimAI\Security\SecurityAnalyzer;
use OptimAI\Accessibility\AccessibilityAnalyzer;
use OptimAI\BestPractices\BestPracticeAnalyzer;
use OptimAI\Reporting\ScoreCalculator;

/**
 * ScanService — Central orchestrator for website analysis.
 *
 * Pipeline (v2 — multi-page):
 *   URL → CrawlEngine::crawl() → CrawlResult
 *       → WebsiteContextBuilder::build() → WebsiteContext
 *           → SEOAnalyzer::analyze(ctx)
 *           → GEOAnalyzer::analyze(ctx)
 *           → SecurityAnalyzer::analyze(ctx)
 *           → AccessibilityAnalyzer::analyze(ctx)
 *           → BestPracticeAnalyzer::analyze(ctx)
 *           → ScoreCalculator::calculate(...)
 *           → Build response (same structure as v1 for backward compatibility)
 */
class ScanService
{
    private CrawlEngine $crawlEngine;
    private WebsiteContextBuilder $contextBuilder;
    private SEOAnalyzer $seoAnalyzer;
    private GEOAnalyzer $geoAnalyzer;
    private SecurityAnalyzer $securityAnalyzer;
    private AccessibilityAnalyzer $accessibilityAnalyzer;
    private BestPracticeAnalyzer $bestPracticeAnalyzer;
    private ScoreCalculator $scoreCalculator;

    public function __construct(?CrawlConfig $config = null)
    {
        $this->crawlEngine          = new CrawlEngine($config);
        $this->contextBuilder       = new WebsiteContextBuilder();
        $this->seoAnalyzer          = new SEOAnalyzer();
        $this->geoAnalyzer          = new GEOAnalyzer();
        $this->securityAnalyzer     = new SecurityAnalyzer();
        $this->accessibilityAnalyzer = new AccessibilityAnalyzer();
        $this->bestPracticeAnalyzer = new BestPracticeAnalyzer();
        $this->scoreCalculator      = new ScoreCalculator();
    }

    /**
     * Run a full scan on a target URL.
     *
     * Returns the same output structure as v1 for backward compatibility
     * with AuditPersistenceService, RecommendationEngine, and the UI.
     */
    public function scan(string $targetUrl): array
    {
        // ── Step 1: Crawl the website ──
        $crawlResult = $this->crawlEngine->crawl($targetUrl);

        // Validate we got at least the homepage
        if ($crawlResult->homepageResponse === null) {
            $details = [];
            foreach (array_slice($crawlResult->errors, 0, 3, true) as $failedUrl => $message) {
                $details[] = mb_substr((string) $message, 0, 300);
            }
            $suffix = $details === [] ? '' : ' Details: ' . implode(' | ', $details);
            throw new \Exception(
                'Could not fetch the target URL. The crawl returned no pages.' . $suffix
            );
        }

        if ($crawlResult->homepageResponse->statusCode !== 200) {
            $errorMsg = !empty($crawlResult->homepageResponse->error)
                ? $crawlResult->homepageResponse->error
                : 'HTTP Status ' . $crawlResult->homepageResponse->statusCode;
            throw new \Exception(
                'Could not fetch the target URL. Please check your internet connection or URL. Details: ' . $errorMsg
            );
        }

        // ── Step 2: Build WebsiteContext ──
        $ctx = $this->contextBuilder->build($crawlResult);

        // ── Step 3: Run all analyzers ──
        $seoChecks          = $this->seoAnalyzer->analyze($ctx, $ctx->robotsAnalysis, $ctx->sitemapAnalysis);
        $geoChecks          = $this->geoAnalyzer->analyze($ctx);
        $securityChecks     = $this->securityAnalyzer->analyze($ctx);
        $accessibilityChecks = $this->accessibilityAnalyzer->analyze($ctx);
        $bestPracticeChecks = $this->bestPracticeAnalyzer->analyze($ctx);

        // ── Step 4: Calculate scores ──
        $scores = $this->scoreCalculator->calculate(
            $seoChecks,
            $geoChecks,
            $securityChecks,
            $accessibilityChecks,
            $bestPracticeChecks
        );

        // ── Step 5: Build response (backward-compatible with v1) ──
        $parsed = $ctx->homepageParsed;

        return [
            'url'              => $targetUrl,
            'final_url'        => $ctx->homepageFinalUrl,
            'cms'              => $ctx->cms,
            'response_time_ms' => $ctx->homepageResponseTimeMs,
            'page_size_kb'     => round($ctx->homepageSizeBytes / 1024, 2),
            'scores'           => $scores,
            'checks'           => [
                'seo'            => $seoChecks,
                'geo'            => $geoChecks,
                'security'       => $securityChecks,
                'accessibility'  => $accessibilityChecks,
                'best_practices' => $bestPracticeChecks,
            ],
            'page_summary' => [
                'title'            => $parsed['title'] ?? '',
                'description'      => $parsed['description'] ?? '',
                'word_count'       => $parsed['word_count'] ?? 0,
                'image_count'      => $parsed['image_count'] ?? 0,
                'schema_types'     => $ctx->allSchemaTypes,
                'has_llms_txt'     => $ctx->llmsAnalysis['llms_txt']['exists'] ?? false,
                'has_llms_full_txt' => $ctx->llmsAnalysis['llms_full_txt']['exists'] ?? false,
                'internal_links'   => $ctx->allInternalLinks,
                'json_ld'          => $ctx->allJsonLd,
                'images'           => $parsed['images'] ?? [],
            ],
            'robots_analysis' => [
                'exists'  => $ctx->robotsAnalysis['exists'] ?? false,
                'content' => $ctx->robotsContent,
                'ai_bots' => $ctx->aiBotStatus,
            ],
            'sitemap_analysis' => [
                'exists'     => $ctx->sitemapAnalysis['exists'] ?? false,
                'total_urls' => $ctx->sitemapAnalysis['total_urls'] ?? 0,
                'sitemaps'   => $ctx->robotsAnalysis['sitemaps'] ?? [],
            ],
            // ── New: Multi-page crawl metadata ──
            'crawl_stats' => [
                'job_id'           => $ctx->crawlJobId,
                'pages_crawled'    => $ctx->pagesCrawled,
                'pages_errored'    => $ctx->pagesErrored,
                'crawl_time_s'     => round($ctx->crawlTimeSeconds, 2),
                'max_depth'        => $ctx->maxDepthReached,
                'stop_reason'      => $ctx->crawlStopReason,
                'duplicate_titles' => count($ctx->duplicateTitles),
                'orphan_pages'     => count($ctx->orphanPages),
                'errors'           => $ctx->crawlErrors,
            ],
        ];
    }
}
