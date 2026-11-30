<?php

namespace App\Support;

/**
 * Removes secrets and credentials from anything that is about to be
 * written to a log (Laravel log files and the automation_logs table).
 */
final class SensitiveData
{
    public const REDACTED = '[REDACTED]';

    /** Keys whose values must never be logged (compared case-insensitively). */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'plaintexttoken',
        'access_token',
        'authorization',
        'cookie',
        'secret',
        'api_key',
        'app_key',
        'certificate',
        'signature',
    ];

    public static function scrub(mixed $value): mixed
    {
        if (is_array($value)) {
            $clean = [];

            foreach ($value as $key => $item) {
                $clean[$key] = is_string($key) && self::isSensitiveKey($key)
                    ? self::REDACTED
                    : self::scrub($item);
            }

            return $clean;
        }

        if (is_string($value)) {
            return self::scrubString($value);
        }

        return $value;
    }

    public static function scrubString(string $text): string
    {
        // "Bearer <anything>" headers.
        $text = preg_replace('/Bearer\s+[^\s"\',]+/i', 'Bearer '.self::REDACTED, $text) ?? $text;

        // Sanctum plain-text tokens look like "<id>|<40+ chars>".
        $text = preg_replace('/\b\d+\|[A-Za-z0-9]{40,}\b/', self::REDACTED, $text) ?? $text;

        return $text;
    }

    private static function isSensitiveKey(string $key): bool
    {
        return in_array(strtolower($key), self::SENSITIVE_KEYS, true);
    }
}
