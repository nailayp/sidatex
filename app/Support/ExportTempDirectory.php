<?php

namespace App\Support;

use RuntimeException;

class ExportTempDirectory
{
    /**
     * Pastikan direktori temporer ekspor berada di storage/app/tmp yang writable.
     */
    public static function path(): string
    {
        return self::ensureWritableDirectory(storage_path('app/tmp'), 'temporer ekspor');
    }

    /**
     * Pastikan direktori font Dompdf berada di storage/fonts yang writable.
     */
    public static function fontsPath(): string
    {
        return self::ensureWritableDirectory(storage_path('fonts'), 'font Dompdf');
    }

    /**
     * Buat path berkas temporer unik di storage/app/tmp tanpa menyisakan file 0-byte yatim.
     */
    public static function createTempFile(string $prefix, string $extension = ''): string
    {
        $dir = self::path();
        $basePath = tempnam($dir, $prefix);

        if ($basePath === false || $basePath === '') {
            throw new RuntimeException("Gagal membuat berkas temporer pada direktori '{$dir}'.");
        }

        $cleanExt = ltrim(trim($extension), '.');
        if ($cleanExt === '') {
            return $basePath;
        }

        $targetPath = $basePath . '.' . $cleanExt;
        if (!@rename($basePath, $targetPath)) {
            if (is_file($basePath)) {
                @unlink($basePath);
            }
            throw new RuntimeException("Gagal menyiapkan nama berkas temporer '{$targetPath}'.");
        }

        return $targetPath;
    }

    /**
     * Hapus berkas temporer secara aman.
     */
    public static function cleanup(?string ...$paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                @unlink($path);
            }
        }
    }

    private static function ensureWritableDirectory(string $dir, string $label): string
    {
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException("Direktori {$label} '{$dir}' tidak dapat dibuat.");
            }
        }

        if (!is_writable($dir)) {
            throw new RuntimeException("Direktori {$label} '{$dir}' tidak memiliki izin tulis.");
        }

        return realpath($dir) ?: $dir;
    }
}
