<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

/**
 * Helper terpusat untuk ekstraksi, normalisasi, dan validasi daftar tahun periode aktual
 * lintas modul SIDATEX (Manajemen Data, Trash Data, Log Aktivitas, Dashboard, Filtering, Analisis).
 */
class PeriodYearHelper
{
    /**
     * Ekstrak dan urutkan daftar tahun unik valid (4 digit) secara menurun (terbaru -> terlama).
     *
     * @param iterable<mixed> $rawYears
     * @return array<int, int>
     */
    public static function sanitizeSortedYears(iterable $rawYears, int $minYear = 1901): array
    {
        $years = [];
        foreach ($rawYears as $value) {
            if ($value === null) {
                continue;
            }
            $str = trim((string) $value);
            if ($str === '' || preg_match('/^-?\d+$/', $str) !== 1) {
                continue;
            }
            $year = (int) $str;
            if ($year >= $minYear && $year <= 9999) {
                $years[$year] = $year;
            }
        }

        $list = array_values($years);
        rsort($list);

        return $list;
    }

    /**
     * Normalisasi parameter `tahun` dari Request.
     * Mengembalikan integer 4 digit untuk tahun spesifik, atau null jika kosong / 'ALL' / tidak valid.
     */
    public static function normalizeYearParam(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }
        $str = trim((string) $raw);
        if ($str === '' || strtoupper($str) === 'ALL' || preg_match('/^\d{4}$/', $str) !== 1) {
            return null;
        }
        $year = (int) $str;

        return $year >= 1901 ? $year : null;
    }

    /**
     * Menentukan nilai tahun terpilih yang valid terhadap daftar tahun tersedia di database.
     *
     * @param array<int, int> $availableYears
     */
    public static function resolveSelectedYear(mixed $raw, array $availableYears, bool $allowAll = true, string|int|null $default = null): string
    {
        $str = trim((string) ($raw ?? ''));
        if ($allowAll && strtoupper($str) === 'ALL') {
            return 'ALL';
        }

        $parsed = self::normalizeYearParam($raw);
        if ($parsed !== null && in_array($parsed, $availableYears, true)) {
            return (string) $parsed;
        }

        if ($default !== null) {
            if ($allowAll && strtoupper((string) $default) === 'ALL') {
                return 'ALL';
            }
            $defInt = self::normalizeYearParam($default);
            if ($defInt !== null && in_array($defInt, $availableYears, true)) {
                return (string) $defInt;
            }
        }

        if (!empty($availableYears)) {
            return (string) $availableYears[0];
        }

        return 'ALL';
    }

    /**
     * Ambil daftar tahun periode aktual (periode_tahun) dari query tabel data_batches.
     *
     * @return array<int, int>
     */
    public static function distinctBatchYears(Builder $batchQuery, string $alias = 'data_batches'): array
    {
        $col = "{$alias}.periode_tahun";
        $raw = (clone $batchQuery)
            ->whereNotNull($col)
            ->select($col)
            ->distinct()
            ->pluck($col)
            ->all();

        return self::sanitizeSortedYears($raw, 2000);
    }

    /**
     * Ambil daftar tahun unik dari kolom timestamp secara portabel (MySQL 8 & SQLite).
     *
     * @return array<int, int>
     */
    public static function distinctTimestampYears(Builder $query, string $column = 'created_at'): array
    {
        $driver = $query->getConnection()->getDriverName();
        $expr = match ($driver) {
            'sqlite' => "strftime('%Y', {$column})",
            'pgsql' => "EXTRACT(YEAR FROM {$column})",
            default => "YEAR({$column})",
        };

        $raw = (clone $query)
            ->whereNotNull($column)
            ->selectRaw("DISTINCT {$expr} as yr")
            ->pluck('yr')
            ->all();

        return self::sanitizeSortedYears($raw, 2000);
    }

    /**
     * Mengonversi input filter triwulan (angka 1-4 atau alias Tw-I..IV / Triwulan I..IV) menjadi nomor kuartal 1-4.
     */
    public static function parseQuarterNumber(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        $normalized = strtoupper(trim((string) $raw));
        if ($normalized === '' || $normalized === 'ALL') {
            return null;
        }

        return match ($normalized) {
            '1', 'TW-I', 'TRIWULAN I' => 1,
            '2', 'TW-II', 'TRIWULAN II' => 2,
            '3', 'TW-III', 'TRIWULAN III' => 3,
            '4', 'TW-IV', 'TRIWULAN IV' => 4,
            default => null,
        };
    }

    /**
     * Mengembalikan daftar kode bulan dua digit ('01'..'12') untuk nomor triwulan 1-4.
     *
     * @return array<int, string>
     */
    public static function quarterMonthCodes(int $quarter): array
    {
        $start = ($quarter - 1) * 3 + 1;

        return [
            sprintf('%02d', $start),
            sprintf('%02d', $start + 1),
            sprintf('%02d', $start + 2),
        ];
    }
}
