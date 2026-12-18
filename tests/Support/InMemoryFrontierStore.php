<?php

declare(strict_types=1);

namespace OptimAI\Tests\Support;

use OptimAI\Domain\Crawl\FrontierItem;
use OptimAI\Domain\Crawl\FrontierStore;
use OptimAI\Domain\Crawl\UrlKey;

final class InMemoryFrontierStore implements FrontierStore
{
    /** @var array<string, array{url: string, depth: int, priority: int, state: string, seq: int}> */
    private array $items = [];

    private int $seq = 0;

    public function seed(string $url, int $depth, int $priority = 5): bool
    {
        $key = UrlKey::for($url);
        if (isset($this->items[$key])) {
            return false;
        }
        $this->items[$key] = [
            'url' => $url, 'depth' => $depth, 'priority' => $priority,
            'state' => 'queued', 'seq' => $this->seq++,
        ];

        return true;
    }

    public function markSeen(string $url): void
    {
        $key = UrlKey::for($url);
        if (isset($this->items[$key])) {
            if ($this->items[$key]['state'] === 'queued') {
                $this->items[$key]['state'] = 'done';
            }

            return;
        }
        $this->items[$key] = [
            'url' => $url, 'depth' => 0, 'priority' => 5, 'state' => 'done', 'seq' => $this->seq++,
        ];
    }

    public function claimNext(int $limit): array
    {
        $queued = array_filter($this->items, static fn (array $i): bool => $i['state'] === 'queued');
        uasort($queued, static fn (array $a, array $b): int => [$a['priority'], $a['seq']] <=> [$b['priority'], $b['seq']]);

        $out = [];
        foreach (array_slice($queued, 0, $limit, true) as $key => $item) {
            $this->items[$key]['state'] = 'inflight';
            $out[] = new FrontierItem((string) $key, $item['url'], $item['depth'], $item['priority'], 1);
        }

        return $out;
    }

    public function markDone(string $urlKey): void
    {
        $this->items[$urlKey]['state'] = 'done';
    }

    public function markFailed(string $urlKey, string $errorCode): void
    {
        $this->items[$urlKey]['state'] = 'failed';
    }

    public function stats(): array
    {
        $counts = ['queued' => 0, 'inflight' => 0, 'done' => 0, 'failed' => 0];
        foreach ($this->items as $item) {
            $counts[$item['state']]++;
        }

        return $counts;
    }

    /** @return array<string, string> key => state */
    public function states(): array
    {
        return array_map(static fn (array $i): string => $i['state'], $this->items);
    }
}
