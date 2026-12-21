<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Menjaga agar detail internal (SQLSTATE, nama tabel, stack trace, maupun path server)
 * tidak pernah terkirim ke pengguna akhir melalui respons JSON maupun flash message.
 */
final class SafeExceptionMessage
{
    /**
     * @param array<int, class-string<Throwable>> $safeExceptionClasses
     */
    public static function sanitize(
        Throwable $exception,
        string $fallbackMessage,
        array $safeExceptionClasses = [\InvalidArgumentException::class, \DomainException::class]
    ): string {
        if ($exception instanceof QueryException || $exception instanceof PDOException) {
            return $fallbackMessage;
        }

        $isAllowedClass = false;
        foreach ($safeExceptionClasses as $safeClass) {
            if ($exception instanceof $safeClass) {
                $isAllowedClass = true;
                break;
            }
        }

        if (!$isAllowedClass) {
            return $fallbackMessage;
        }

        $raw = trim($exception->getMessage());
        if ($raw === '' || self::containsSensitiveDetail($raw)) {
            return $fallbackMessage;
        }

        return $raw;
    }

    private static function containsSensitiveDetail(string $message): bool
    {
        $patterns = [
            '/SQLSTATE\[/i',
            '/PDOException/i',
            '/QueryException/i',
            '/\b[A-Z]:\\\\/i',
            '/\b[A-Z]:\//i',
            '/\/(?:var|home|srv|opt|etc|tmp|laragon|users)\//i',
            '/vendor[\\\\\/]/i',
            '/Illuminate\\\\/i',
            '/Stack trace:/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message) === 1) {
                return true;
            }
        }

        return false;
    }
}
