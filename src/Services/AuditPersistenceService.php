<?php
declare(strict_types=1);

namespace OptimAI\Services;

use OptimAI\Repositories\AuditRepository;
use OptimAI\Repositories\WebsiteRepository;

/**
 * AuditPersistenceService
 * Takes audit output from ScanService and persists everything to MySQL.
 */
class AuditPersistenceService
{
    private AuditRepository $auditRepo;
    private WebsiteRepository $websiteRepo;
    private RecommendationEngine $recEngine;
    private ScoreHistoryService $historyService;

    public function __construct()
    {
        $this->auditRepo      = new AuditRepository();
        $this->websiteRepo    = new WebsiteRepository();
        $this->recEngine      = new RecommendationEngine();
        $this->historyService = new ScoreHistoryService();
    }

    /**
     * Persist a full audit result.
     *
     * @param array $data      Decoded audit details from ScanService
     * @param int   $websiteId Website ID
     * @param int   $projectId Project ID
     * @return int  New audit ID
     */
    public function persist(array $data, int $websiteId, int $projectId): int
    {
        $scores = $data['scores'] ?? [];

        $allChecks = array_merge(
            $data['checks']['seo'] ?? [],
            $data['checks']['geo'] ?? [],
            $data['checks']['security'] ?? [],
            $data['checks']['accessibility'] ?? [],
            $data['checks']['best_practices'] ?? []
        );

        $totalIssues = 0;
        $criticalIssues = 0;
        foreach ($allChecks as $check) {
            if (($check['status'] ?? 'pass') !== 'pass') {
                $totalIssues++;
                if (($check['severity'] ?? '') === 'critical') {
                    $criticalIssues++;
                }
            }
        }

        $auditId = $this->auditRepo->insert([
            'website_id'       => $websiteId,
            'project_id'       => $projectId,
            'url'              => $data['url'] ?? '',
            'final_url'        => $data['final_url'] ?? null,
            'cms'              => $data['cms'] ?? null,
            'response_time_ms' => $data['response_time_ms'] ?? null,
            'page_size_kb'     => $data['page_size_kb'] ?? null,
            'raw_json'         => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'score_overall'    => $scores['overall']['score'] ?? null,
            'score_seo'        => $scores['seo']['score'] ?? null,
            'score_geo'        => $scores['geo']['score'] ?? null,
            'score_security'   => $scores['security']['score'] ?? null,
            'score_access'     => $scores['accessibility']['score'] ?? null,
            'score_bp'         => $scores['best_practices']['score'] ?? null,
            'total_issues'     => $totalIssues,
            'critical_issues'  => $criticalIssues,
        ]);

        $this->persistIssues($auditId, $websiteId, $data['checks'] ?? []);
        $this->recEngine->generate($auditId, $websiteId, $data);
        $this->historyService->record($auditId, $websiteId, $scores, $totalIssues, $criticalIssues);

        $cms = $data['cms'] ?? null;
        if ($cms && $cms !== 'Unknown') {
            $this->websiteRepo->updateCMS($websiteId, $cms);
        }

        return $auditId;
    }

    private function persistIssues(int $auditId, int $websiteId, array $checks): void
    {
        $categoryMap = [
            'seo'            => 'seo',
            'geo'            => 'geo',
            'security'       => 'security',
            'accessibility'  => 'accessibility',
            'best_practices' => 'best_practices',
        ];

        $issues = [];

        foreach ($categoryMap as $key => $category) {
            foreach ($checks[$key] ?? [] as $check) {
                $issues[] = [
                    'audit_id'   => $auditId,
                    'website_id' => $websiteId,
                    'category'   => $category,
                    'check_id'   => $this->slugify($check['name'] ?? 'unknown'),
                    'title'      => $check['name'] ?? 'Unknown Check',
                    'severity'   => $this->mapSeverity($check['severity'] ?? 'low'),
                    // audit_issues.status is ENUM('pass','fail'); a warning is a
                    // failing issue whose severity carries the nuance.
                    'status'     => ($check['status'] ?? 'pass') === 'pass' ? 'pass' : 'fail',
                    'detail'     => $check['detail'] ?? null,
                    'fix_hint'   => null,
                    'deduction'  => $check['deduction'] ?? 0,
                ];
            }
        }

        if (!empty($issues)) {
            $this->auditRepo->insertIssues($issues);
        }
    }

    private function slugify(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($text)), '_');
    }

    private function mapSeverity(string $severity): string
    {
        return match ($severity) {
            'critical', 'high' => 'critical',
            'medium'           => 'warning',
            default            => 'info',
        };
    }
}
