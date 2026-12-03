<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Status visibilitas resmi batch data SIDATEX.
 * Hanya dua status yang diizinkan: PRIVATE (telaah internal) dan RILIS (publikasi resmi).
 */
enum BatchStatus: string
{
    case PRIVATE = 'PRIVATE';
    case RILIS = 'RILIS';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return [self::PRIVATE->value, self::RILIS->value];
    }

    public static function isValid(?string $status): bool
    {
        if ($status === null) {
            return false;
        }

        return in_array(strtoupper(trim($status)), self::values(), true);
    }

    public static function normalize(?string $status, self $fallback = self::PRIVATE): string
    {
        $upper = strtoupper(trim((string) $status));

        return in_array($upper, self::values(), true) ? $upper : $fallback->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::RILIS => 'Rilis',
            self::PRIVATE => 'Private',
        };
    }
}
