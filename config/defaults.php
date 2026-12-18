<?php

declare(strict_types=1);

/**
 * Installation defaults.
 *
 * Resolution order (see blueprint 30.1): project setting (DB) -> environment
 * variable -> this file. Every value here is overridable through .env.
 */
return [
    'app' => [
        'name'               => 'OptimAI',
        'env'                => 'production',
        'url'                => 'http://localhost',
        'key'                => '',
        'debug'              => false,
        'allow_registration' => false,
    ],
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'seo_geo_db',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'log' => [
        'level' => 'info',
        'path'  => dirname(__DIR__) . '/storage/logs/app.log',
    ],
    'session' => [
        'driver'           => 'database',
        'name'             => 'optimai_session',
        'idle_seconds'     => 1800,
        'absolute_seconds' => 43200,
    ],
    'crawl' => [
        'user_agent'              => 'OptimAIBot/4.0 (+https://github.com/Jay007mach/SEO_GEO_Analyzer)',
        'max_pages'               => 1000,
        'max_depth'               => 5,
        'delay_ms'                => 200,
        'concurrency'             => 10,
        'per_origin_concurrency'  => 2,
        'request_timeout'         => 15,
        'connect_timeout'         => 5,
        'max_response_bytes'      => 10485760,
        'max_redirects'           => 5,
        'max_retries'             => 2,
        'retry_budget_percent'     => 10,
        'ip_preference'           => 'ipv4_first',
        'retain_raw_html'         => false,
    ],
    'queue' => [
        'driver'               => 'mysql',
        'lease_seconds'        => 600,
        'heartbeat_seconds'    => 30,
        'reap_after_seconds'   => 180,
        'max_attempts'         => 3,
        'memory_limit_mb'      => 512,
    ],
    'ai' => [
        'summary_enabled'    => false,
        'provider'           => 'openrouter',
        'model'              => '',
        'max_tokens'         => 1024,
        'temperature'        => 0.2,
        'timeout_seconds'    => 60,
        'audit_max_tokens'   => 4096,
        'user_daily_tokens'  => 500000,
        'global_daily_tokens' => 2000000,
    ],
    'retention' => [
        'data_days'      => 90,
        'audit_log_days' => 180,
    ],
];
