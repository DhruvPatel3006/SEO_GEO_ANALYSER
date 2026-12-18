<?php

declare(strict_types=1);

namespace OptimAI\Support;

/**
 * Context-aware output encoding. Every dynamic value in a template or JSON
 * response must pass through one of these methods.
 */
final class Escaper
{
    public static function html(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * Encode data for embedding in a script context. HEX flags make the
     * output safe even inside an inline script block.
     */
    public static function json(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
        );
    }

    public static function url(?string $value): string
    {
        return self::html($value);
    }
}
