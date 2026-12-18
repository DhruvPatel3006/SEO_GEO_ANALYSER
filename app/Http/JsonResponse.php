<?php

declare(strict_types=1);

namespace OptimAI\Http;

use OptimAI\Support\RequestId;

/**
 * JSON response using the API envelope from blueprint 25.1:
 *   {"data": ..., "error": null|{code,message,fields?}, "meta": {"request_id": ...}}
 */
final readonly class JsonResponse
{
    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    public function __construct(
        public array $payload,
        public int $status = 200,
        public array $headers = [],
    ) {
    }

    /** @param array<string, mixed> $meta */
    public static function ok(mixed $data, int $status = 200, array $meta = []): self
    {
        return new self([
            'data'  => $data,
            'error' => null,
            'meta'  => ['request_id' => RequestId::get()] + $meta,
        ], $status);
    }

    /** @param array<string, list<string>> $fields */
    public static function error(string $code, string $message, int $status, array $fields = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        return new self([
            'data'  => null,
            'error' => $error,
            'meta'  => ['request_id' => RequestId::get()],
        ], $status);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->status !== 204) {
            echo json_encode($this->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }
}
