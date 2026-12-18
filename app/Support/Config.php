<?php

declare(strict_types=1);

namespace OptimAI\Support;

/**
 * Immutable, validated application configuration.
 *
 * Built once per process from config/defaults.php plus environment overrides.
 * Invalid values fail fast with every error listed at once.
 */
final readonly class Config
{
    private const ENVIRONMENTS = ['local', 'testing', 'staging', 'production'];

    /** @var array<string, mixed> */
    private array $values;

    /** @param array<string, mixed> $values */
    private function __construct(array $values)
    {
        $this->values = $values;
    }

    public static function fromEnvironment(): self
    {
        /** @var array<string, mixed> $values */
        $values = require dirname(__DIR__, 2) . '/config/defaults.php';

        $map = [
            'app.name'                    => 'APP_NAME',
            'app.env'                     => 'APP_ENV',
            'app.url'                     => 'APP_URL',
            'app.key'                     => 'APP_KEY',
            'app.debug'                   => 'APP_DEBUG',
            'app.allow_registration'      => 'ALLOW_REGISTRATION',
            'db.host'                     => 'DB_HOST',
            'db.port'                     => 'DB_PORT',
            'db.name'                     => 'DB_NAME',
            'db.user'                     => 'DB_USER',
            'db.pass'                     => 'DB_PASS',
            'log.level'                   => 'LOG_LEVEL',
            'log.path'                    => 'LOG_PATH',
            'session.driver'              => 'SESSION_DRIVER',
            'session.name'                => 'SESSION_NAME',
            'session.idle_seconds'        => 'SESSION_IDLE_SECONDS',
            'session.absolute_seconds'    => 'SESSION_ABSOLUTE_SECONDS',
            'crawl.user_agent'            => 'CRAWL_USER_AGENT',
            'crawl.max_pages'             => 'CRAWL_MAX_PAGES_DEFAULT',
            'crawl.max_depth'             => 'CRAWL_MAX_DEPTH_DEFAULT',
            'crawl.delay_ms'              => 'CRAWL_DELAY_MS_DEFAULT',
            'crawl.concurrency'           => 'CRAWL_CONCURRENCY',
            'crawl.per_origin_concurrency' => 'CRAWL_PER_ORIGIN_CONCURRENT',
            'crawl.request_timeout'       => 'CRAWL_REQUEST_TIMEOUT',
            'crawl.connect_timeout'       => 'CRAWL_CONNECT_TIMEOUT',
            'crawl.max_response_bytes'    => 'CRAWL_MAX_RESPONSE_BYTES',
            'crawl.max_redirects'         => 'CRAWL_MAX_REDIRECTS',
            'crawl.max_retries'           => 'CRAWL_MAX_RETRIES',
            'crawl.retry_budget_percent'  => 'CRAWL_RETRY_BUDGET_PERCENT',
            'crawl.ip_preference'         => 'CRAWL_IP_PREFERENCE',
            'crawl.retain_raw_html'       => 'RETAIN_RAW_HTML',
            'queue.driver'                => 'QUEUE_DRIVER',
            'queue.lease_seconds'         => 'WORKER_LEASE_SECONDS',
            'queue.heartbeat_seconds'     => 'WORKER_HEARTBEAT_SECONDS',
            'queue.reap_after_seconds'    => 'WORKER_REAP_AFTER_SECONDS',
            'queue.max_attempts'          => 'WORKER_MAX_ATTEMPTS',
            'ai.summary_enabled'          => 'AI_SUMMARY_ENABLED',
            'ai.provider'                 => 'AI_PROVIDER',
            'ai.model'                    => 'AI_MODEL',
            'ai.max_tokens'               => 'AI_MAX_TOKENS',
            'ai.temperature'              => 'AI_TEMPERATURE',
            'ai.timeout_seconds'          => 'AI_TIMEOUT_SECONDS',
            'ai.audit_max_tokens'         => 'AUDIT_AI_MAX_TOKENS',
            'ai.user_daily_tokens'        => 'AI_USER_DAILY_TOKENS',
            'ai.global_daily_tokens'      => 'AI_GLOBAL_DAILY_TOKENS',
            'retention.data_days'         => 'DATA_RETENTION_DAYS',
            'retention.audit_log_days'    => 'AUDIT_LOG_RETENTION_DAYS',
        ];

        $errors = [];
        foreach ($map as $path => $envKey) {
            $raw = Env::get($envKey);
            if ($raw === null) {
                continue;
            }
            $current = self::readPath($values, $path);
            try {
                $values = self::writePath($values, $path, self::castTo($raw, $current));
            } catch (\InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $config = new self($values);
        array_push($errors, ...$config->validate());

        if ($errors !== []) {
            throw new ConfigException($errors);
        }

        return $config;
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        $config = new self($values);
        $errors = $config->validate();
        if ($errors !== []) {
            throw new ConfigException($errors);
        }

        return $config;
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $value = self::readPath($this->values, $path);

        return $value ?? $default;
    }

    public function string(string $path): string
    {
        $value = $this->get($path);
        if (!is_string($value)) {
            throw new \RuntimeException("Configuration '{$path}' is not a string.");
        }

        return $value;
    }

    public function int(string $path): int
    {
        $value = $this->get($path);
        if (!is_int($value)) {
            throw new \RuntimeException("Configuration '{$path}' is not an integer.");
        }

        return $value;
    }

    public function bool(string $path): bool
    {
        $value = $this->get($path);
        if (!is_bool($value)) {
            throw new \RuntimeException("Configuration '{$path}' is not a boolean.");
        }

        return $value;
    }

    public function isProduction(): bool
    {
        return $this->string('app.env') === 'production';
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    /** @return list<string> */
    private function validate(): array
    {
        $errors = [];

        if (!in_array($this->get('app.env'), self::ENVIRONMENTS, true)) {
            $errors[] = 'APP_ENV must be one of: ' . implode(', ', self::ENVIRONMENTS) . '.';
        }
        $url = $this->get('app.url');
        if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $errors[] = 'APP_URL must be a valid http(s) URL.';
        }
        if ($this->get('app.env') === 'production') {
            $key = $this->get('app.key');
            if (!is_string($key) || strlen($key) < 32) {
                $errors[] = 'APP_KEY must be at least 32 characters in production.';
            }
        }
        foreach (['db.host' => 'DB_HOST', 'db.name' => 'DB_NAME', 'db.user' => 'DB_USER'] as $path => $label) {
            $value = $this->get($path);
            if (!is_string($value) || trim($value) === '') {
                $errors[] = "{$label} must not be empty.";
            }
        }

        $ranges = [
            'db.port'                     => [1, 65535],
            'session.idle_seconds'        => [60, 86400],
            'session.absolute_seconds'    => [300, 604800],
            'crawl.max_pages'             => [1, 50000],
            'crawl.max_depth'             => [1, 20],
            'crawl.delay_ms'              => [0, 30000],
            'crawl.concurrency'           => [1, 50],
            'crawl.per_origin_concurrency' => [1, 10],
            'crawl.request_timeout'       => [1, 60],
            'crawl.connect_timeout'       => [1, 30],
            'crawl.max_response_bytes'    => [1024, 52428800],
            'crawl.max_redirects'         => [0, 10],
            'crawl.max_retries'           => [0, 5],
            'crawl.retry_budget_percent'   => [0, 50],
            'queue.lease_seconds'         => [60, 3600],
            'queue.heartbeat_seconds'     => [5, 300],
            'queue.max_attempts'          => [1, 10],
            'ai.max_tokens'               => [64, 32768],
            'ai.audit_max_tokens'         => [256, 65536],
        ];
        foreach ($ranges as $path => [$min, $max]) {
            $value = $this->get($path);
            if (!is_int($value) || $value < $min || $value > $max) {
                $errors[] = "Configuration '{$path}' must be an integer between {$min} and {$max}.";
            }
        }

        if (!in_array($this->get('crawl.ip_preference'), ['ipv4_first', 'ipv6_first', 'system'], true)) {
            $errors[] = 'CRAWL_IP_PREFERENCE must be ipv4_first, ipv6_first or system.';
        }
        if (!in_array($this->get('session.driver'), ['database', 'file'], true)) {
            $errors[] = 'SESSION_DRIVER must be database or file.';
        }
        if ($this->int('session.absolute_seconds') < $this->int('session.idle_seconds')) {
            $errors[] = 'SESSION_ABSOLUTE_SECONDS must be >= SESSION_IDLE_SECONDS.';
        }

        return $errors;
    }

    private static function castTo(string $raw, mixed $current): mixed
    {
        return match (true) {
            is_bool($current)  => filter_var($raw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
                ?? throw new \InvalidArgumentException("Expected a boolean, got '{$raw}'."),
            is_int($current)   => preg_match('/^-?\d+$/', $raw)
                ? (int) $raw
                : throw new \InvalidArgumentException("Expected an integer, got '{$raw}'."),
            is_float($current) => is_numeric($raw)
                ? (float) $raw
                : throw new \InvalidArgumentException("Expected a number, got '{$raw}'."),
            default            => $raw,
        };
    }

    /** @param array<string, mixed> $data */
    private static function readPath(array $data, string $path): mixed
    {
        $cursor = $data;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function writePath(array $data, string $path, mixed $value): array
    {
        $segments = explode('.', $path);
        $cursor = &$data;
        foreach ($segments as $index => $segment) {
            if ($index === count($segments) - 1) {
                $cursor[$segment] = $value;
                break;
            }
            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor = &$cursor[$segment];
        }

        return $data;
    }
}
