<?php

declare(strict_types=1);

namespace OptimAI\Domain\Job;

/**
 * Immutable queue job projection. The jobs table is the single source of
 * truth for leasing, heartbeats, retries and cancellation (blueprint 23.1).
 */
final readonly class Job
{
    /**
     * @param array<string, mixed>      $payload
     * @param array<string, mixed>|null $result
     */
    public function __construct(
        public int $id,
        public string $type,
        public string $status,
        public int $priority,
        public array $payload,
        public ?array $result,
        public int $attempts,
        public int $maxAttempts,
        public bool $cancelRequested,
        public ?string $errorCode,
        public ?string $errorMessage,
        public string $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $payload = json_decode((string) ($row['payload_json'] ?? '{}'), true);
        $result = null;
        if (isset($row['result_json']) && is_string($row['result_json']) && $row['result_json'] !== '') {
            $decoded = json_decode($row['result_json'], true);
            $result = is_array($decoded) ? $decoded : null;
        }

        return new self(
            (int) $row['id'],
            (string) $row['type'],
            (string) $row['status'],
            (int) $row['priority'],
            is_array($payload) ? $payload : [],
            $result,
            (int) $row['attempts'],
            (int) $row['max_attempts'],
            (bool) $row['cancel_requested'],
            $row['error_code'] !== null ? (string) $row['error_code'] : null,
            $row['error_message'] !== null ? (string) $row['error_message'] : null,
            (string) $row['created_at'],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'type'             => $this->type,
            'status'           => $this->status,
            'priority'         => $this->priority,
            'attempts'         => $this->attempts,
            'max_attempts'     => $this->maxAttempts,
            'cancel_requested' => $this->cancelRequested,
            'result'           => $this->result,
            'error'            => $this->errorCode === null ? null : [
                'code'    => $this->errorCode,
                'message' => $this->errorMessage ?? '',
            ],
            'created_at'       => $this->createdAt,
        ];
    }
}
