<?php

declare(strict_types=1);

namespace OptimAI\Support;

use ErrorException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Central error handling: converts PHP errors into exceptions, logs every
 * uncaught throwable, and returns a sanitized response to the client.
 *
 * The full detail (message, file, line, trace) never leaves the server unless
 * APP_DEBUG is explicitly enabled.
 */
final class ErrorHandler
{
    private static ?LoggerInterface $logger = null;
    private static bool $debug = false;

    public static function register(Config $config, ?LoggerInterface $logger = null): void
    {
        self::$logger = $logger ?? Logger::make($config);
        self::$debug = $config->bool('app.debug');

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false; // silenced with @
            }
            if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
                self::$logger?->notice('php_deprecation', ['message' => $message, 'file' => $file, 'line' => $line]);

                return true;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function handleException(Throwable $e): void
    {
        $requestId = RequestId::get();

        self::$logger?->error('unhandled_exception', [
            'request_id' => $requestId,
            'exception'  => $e::class,
            'message'    => $e->getMessage(),
            'file'       => $e->getFile(),
            'line'       => $e->getLine(),
            'trace'      => $e->getTraceAsString(),
        ]);

        if (PHP_SAPI === 'cli') {
            $class = $e::class;
            fwrite(STDERR, "[{$requestId}] {$class}: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n");
            exit(1);
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }

        $error = [
            'code'       => 'INTERNAL_ERROR',
            'message'    => 'An unexpected error occurred.',
            'request_id' => $requestId,
        ];
        if (self::$debug) {
            $error['debug'] = [
                'exception' => $e::class,
                'message'   => $e->getMessage(),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
            ];
        }

        echo json_encode(
            ['data' => null, 'error' => $error, 'meta' => ['request_id' => $requestId]],
            JSON_UNESCAPED_SLASHES,
        );
    }

    public static function handleShutdown(): void
    {
        $last = error_get_last();
        if ($last === null) {
            return;
        }
        if (!in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }

        self::$logger?->critical('fatal_error', [
            'request_id' => RequestId::get(),
            'message'    => $last['message'],
            'file'       => $last['file'],
            'line'       => $last['line'],
        ]);
    }
}
