#!/usr/bin/env php
<?php

declare(strict_types=1);

use OptimAI\Infrastructure\Persistence\Connection;
use OptimAI\Infrastructure\Queue\MysqlQueue;
use OptimAI\Worker\AuditJobHandler;
use OptimAI\Worker\JobCancelledException;

$config = require __DIR__ . '/../bootstrap.php';

// Legacy crawl/analysis classes still live under src/ during the migration.
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/src/autoload.php';

$options = getopt('', ['once', 'max-jobs:', 'stop-file:', 'worker-id:']);
$once = isset($options['once']);
$maxJobs = isset($options['max-jobs']) ? (int) $options['max-jobs'] : 0;
$stopFile = isset($options['stop-file'])
    ? (string) $options['stop-file']
    : dirname(__DIR__) . '/storage/worker.stop';
$workerId = isset($options['worker-id'])
    ? (string) $options['worker-id']
    : (gethostname() ?: 'worker') . ':' . getmypid();

$memoryLimit = $config->int('queue.memory_limit_mb') * 1024 * 1024;

$queue = new MysqlQueue(Connection::fromConfig($config));
$handler = new AuditJobHandler($config);

$running = true;
if (function_exists('pcntl_signal')) {
    pcntl_signal(SIGTERM, static function () use (&$running): void {
        $running = false;
    });
    pcntl_signal(SIGINT, static function () use (&$running): void {
        $running = false;
    });
}

fwrite(STDOUT, "[worker {$workerId}] started\n");
$processed = 0;

while ($running) {
    if ($maxJobs > 0 && $processed >= $maxJobs) {
        break;
    }
    if (is_file($stopFile)) {
        fwrite(STDOUT, "[worker] stop file detected\n");
        break;
    }
    if (memory_get_usage(true) > $memoryLimit) {
        fwrite(STDERR, "[worker] memory limit reached, exiting for supervisor restart\n");
        break;
    }
    if (function_exists('pcntl_signal_dispatch')) {
        pcntl_signal_dispatch();
    }

    $job = $queue->claim($workerId);
    if ($job === null) {
        if ($once) {
            break;
        }
        usleep(1_000_000);
        continue;
    }

    fwrite(STDOUT, "[worker] claimed job {$job->id} ({$job->type}, attempt {$job->attempts})\n");

    try {
        $result = $handler->handle($job, static fn (): bool => $queue->isCancelRequested($job->id));
        $queue->complete($job->id, $workerId, $result);
        fwrite(STDOUT, "[worker] job {$job->id} succeeded\n");
    } catch (JobCancelledException) {
        $queue->markCancelled($job->id, $workerId);
        fwrite(STDOUT, "[worker] job {$job->id} cancelled\n");
    } catch (Throwable $e) {
        $queue->fail($job->id, $workerId, 'JOB_FAILED', $e->getMessage());
        fwrite(STDERR, "[worker] job {$job->id} failed: {$e->getMessage()}\n");
    }

    $processed++;
}

fwrite(STDOUT, "[worker] stopped after {$processed} job(s)\n");
exit(0);
