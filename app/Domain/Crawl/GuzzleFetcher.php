<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\TransferStats;
use OptimAI\Core\CrawlConfig;
use OptimAI\Core\FetcherInterface;
use OptimAI\Core\PageResponse;
use Psr\Http\Message\ResponseInterface;

/**
 * Native PHP fetcher (Guzzle/curl) implementing the legacy FetcherInterface.
 *
 * This is the default backend: it removes the hard dependency on the Python
 * Scrapling bridge (blueprint D-01). It enforces timeouts, response size caps,
 * redirect limits, TLS verification, retries, and bounded concurrency.
 */
final class GuzzleFetcher implements PinnedFetcherInterface
{
    private const RETRY_STATUSES = [429, 500, 502, 503, 504];

    public function fetch(string $url, CrawlConfig $config): PageResponse
    {
        $client = $this->client($config);
        $times = [];

        try {
            $response = $client->request('GET', $url, $this->options($config, $times));
        } catch (GuzzleException $e) {
            return $this->errorResponse($url, $e);
        }

        return $this->toPageResponse($url, $response, $config, $times[$url] ?? 0);
    }

    /**
     * Fetch with a pre-validated address pin (CURLOPT_RESOLVE), so DNS cannot
     * be rebound between validation and connection.
     */
    public function fetchPinned(string $url, PinnedTarget $target, CrawlConfig $config): PageResponse
    {
        $client = $this->client($config);
        $times = [];
        $options = $this->options($config, $times);
        $options['curl'] = [
            CURLOPT_RESOLVE   => [$target->resolveEntry()],
            CURLOPT_IPRESOLVE => str_contains($target->preferredAddress(), ':')
                ? CURL_IPRESOLVE_V6
                : CURL_IPRESOLVE_V4,
        ];

        try {
            $response = $client->request('GET', $url, $options);
        } catch (GuzzleException $e) {
            return $this->errorResponse($url, $e);
        }

        return $this->toPageResponse($url, $response, $config, $times[$url] ?? 0);
    }

    /**
     * @param iterable<array{url: string, depth: int}|string> $urls
     * @param callable(\OptimAI\Core\PageResponse): void         $onComplete
     */
    public function fetchPool(iterable $urls, CrawlConfig $config, callable $onComplete): void
    {
        $client = $this->client($config);
        $pending = [];
        $index = 0;
        $times = [];

        $requests = function () use ($urls, $config, &$pending, &$index): \Generator {
            foreach ($urls as $item) {
                $url = is_array($item) ? (string) $item['url'] : (string) $item;
                $pending[$index] = $url;
                yield $index => new Request('GET', $url, [
                    'User-Agent' => $config->userAgent,
                    'Accept'     => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                ]);
                $index++;
            }
        };

        $pool = new Pool($client, $requests(), [
            'concurrency' => max(1, $config->maxConcurrent),
            'options'     => $this->options($config, $times),
            'fulfilled'   => function (ResponseInterface $response, int $idx) use (&$pending, $onComplete, $config, $times): void {
                $url = $pending[$idx];
                unset($pending[$idx]);
                $onComplete($this->toPageResponse($url, $response, $config, $times[$url] ?? 0));
            },
            'rejected'    => function (mixed $reason, int $idx) use (&$pending, $onComplete): void {
                $url = $pending[$idx];
                unset($pending[$idx]);
                $onComplete($this->errorResponse($url, $reason instanceof GuzzleException
                    ? $reason
                    : new \RuntimeException('Request failed: ' . (string) $reason)));
            },
        ]);

        $pool->promise()->wait();
    }

    private function client(CrawlConfig $config): Client
    {
        $stack = HandlerStack::create();
        $stack->push(Middleware::retry(
            function (int $retries, $request, $response = null, $exception = null) use ($config): bool {
                if ($retries >= $config->maxRetries) {
                    return false;
                }
                if ($exception instanceof ConnectException) {
                    return true;
                }

                return $response !== null && in_array($response->getStatusCode(), self::RETRY_STATUSES, true);
            },
            static fn (int $retries): int => (int) (($config->retryBackoffMs / 1000) * (2 ** $retries) * 1000),
        ));

        return new Client([
            'handler'     => $stack,
            'http_errors' => false,
            'verify'      => true,
            'cookies'     => false,
        ]);
    }

    /**
     * @param array<string, int> $times
     * @return array<string, mixed>
     */
    private function options(CrawlConfig $config, array &$times): array
    {
        return [
            'headers'         => [
                'User-Agent' => $config->userAgent,
                'Accept'     => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ],
            'timeout'         => $config->requestTimeoutSeconds,
            'connect_timeout' => $config->connectTimeoutSeconds,
            'allow_redirects' => [
                'max'             => $config->maxRedirects,
                'strict'          => true,
                'referer'         => false,
                'protocols'       => ['http', 'https'],
                'track_redirects' => true,
            ],
            'http_errors'     => false,
            'decode_content'  => true,
            // Never enable 'stream': Guzzle routes streamed requests to its
            // StreamHandler, which ignores curl options (defeating the SSRF
            // address pin) and reports every fopen() failure, including TLS
            // verification errors, as "Connection refused".
            'on_stats'        => static function (TransferStats $stats) use (&$times): void {
                $times[(string) $stats->getEffectiveUri()] = (int) round($stats->getTransferTime() * 1000);
            },
        ];
    }

    private function toPageResponse(string $url, ResponseInterface $response, CrawlConfig $config, int $elapsedMs): PageResponse
    {
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }

        $max = $config->maxResponseSizeBytes;
        $contentLength = (int) $response->getHeaderLine('content-length');
        if ($contentLength > $max) {
            return $this->tooLarge($url, $contentLength, $max);
        }

        $stream = $response->getBody();
        $body = '';
        while (!$stream->eof() && strlen($body) < $max) {
            $chunk = $stream->read(min(65536, $max - strlen($body)));
            if ($chunk === '') {
                break;
            }
            $body .= $chunk;
        }
        if (!$stream->eof()) {
            return $this->tooLarge($url, strlen($body), $max);
        }

        $history = $response->getHeader('X-Guzzle-Redirect-History');
        $finalUrl = $history === [] ? $url : (string) end($history);

        return new PageResponse(
            url: $url,
            finalUrl: $finalUrl,
            statusCode: $response->getStatusCode(),
            html: $body,
            headers: $headers,
            rawHeaders: '',
            responseTimeMs: $elapsedMs,
            sizeBytes: strlen($body),
        );
    }

    private function tooLarge(string $url, int $size, int $max): PageResponse
    {
        return new PageResponse(
            url: $url,
            finalUrl: $url,
            statusCode: 0,
            html: '',
            headers: [],
            rawHeaders: '',
            responseTimeMs: 0,
            sizeBytes: $size,
            error: "Response too large: {$size} bytes (max {$max})",
        );
    }

    private function errorResponse(string $url, GuzzleException|\Throwable $e): PageResponse
    {
        $message = strtolower($e->getMessage());
        $code = match (true) {
            str_contains($message, 'ssl') || str_contains($message, 'certificate') => 'TLS_ERROR',
            str_contains($message, 'could not resolve host')                       => 'DNS_ERROR',
            $e instanceof ConnectException && str_contains($message, 'timed out')   => 'CONNECT_TIMEOUT',
            $e instanceof ConnectException                                          => 'CONNECT_ERROR',
            default                                                                 => 'REQUEST_FAILED',
        };

        return new PageResponse(
            url: $url,
            finalUrl: $url,
            statusCode: 0,
            html: '',
            headers: [],
            rawHeaders: '',
            responseTimeMs: 0,
            sizeBytes: 0,
            error: "[{$code}] " . $e->getMessage(),
        );
    }
}
