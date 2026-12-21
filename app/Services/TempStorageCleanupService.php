<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class TempStorageCleanupService
{
    /**
     * Daftar mutlak direktori sementara yang diizinkan beserta kebijakan keamanan masing-masing.
     */
    public const ALLOWED_TARGETS = [
        'tmp' => [
            'relative_path' => 'tmp',
            'default_ttl_hours' => 24,
            'allowed_extensions' => ['xlsx', 'pdf', 'tmp'],
            'requires_inactive_session' => false,
        ],
        'temp_staging' => [
            'relative_path' => 'private' . DIRECTORY_SEPARATOR . 'temp_staging',
            'default_ttl_hours' => 2,
            'allowed_extensions' => ['dbf', 'xlsx'],
            'requires_inactive_session' => true,
        ],
        'temp_neraca_preview' => [
            'relative_path' => 'private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview',
            'default_ttl_hours' => 2,
            'allowed_extensions' => ['xlsx'],
            'requires_inactive_session' => true,
        ],
    ];

    /**
     * Direktori terlarang yang tidak boleh disentuh dalam kondisi apa pun.
     */
    private const PROTECTED_RELATIVE_PREFIXES = [
        'private/uploads',
        'uploads',
        'exports',
        'backups',
        'referensi_bps',
    ];

    private string $storageAppRoot;
    private string $projectRoot;

    public function __construct(?string $storageAppRoot = null, ?string $projectRoot = null)
    {
        $this->storageAppRoot = $storageAppRoot ?? storage_path('app');
        $this->projectRoot = $projectRoot ?? base_path();
    }

    /**
     * Menjalankan audit dry-run (default) atau pembersihan file temporer terkontrol.
     *
     * Penghapusan hanya terjadi apabila dry_run === false DAN confirm_delete === true.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function cleanup(array $options = []): array
    {
        $requestedDryRun = (bool) ($options['dry_run'] ?? true);
        $confirmDelete = (bool) ($options['confirm_delete'] ?? false);
        $effectiveDryRun = $requestedDryRun || !$confirmDelete;
        $now = isset($options['now']) ? (int) $options['now'] : time();

        $targets = $options['targets'] ?? array_keys(self::ALLOWED_TARGETS);
        if (!is_array($targets) || $targets === []) {
            throw new InvalidArgumentException('Daftar target pembersihan tidak boleh kosong.');
        }

        $ttlOverrides = is_array($options['ttl_hours'] ?? null) ? $options['ttl_hours'] : [];
        $resolvedTargets = [];
        $maxSessionTtlSeconds = 0;

        foreach ($targets as $target) {
            $canonicalKey = $this->normalizeAndAssertAllowedTarget((string) $target);
            $spec = self::ALLOWED_TARGETS[$canonicalKey];
            $ttlHours = array_key_exists($canonicalKey, $ttlOverrides)
                ? (float) $ttlOverrides[$canonicalKey]
                : (float) $spec['default_ttl_hours'];

            if ($ttlHours < 0) {
                throw new InvalidArgumentException("Batas umur (TTL) untuk '{$canonicalKey}' tidak boleh negatif.");
            }

            $ttlSeconds = (int) round($ttlHours * 3600);
            if ($spec['requires_inactive_session']) {
                $maxSessionTtlSeconds = max($maxSessionTtlSeconds, $ttlSeconds);
            }

            $resolvedTargets[$canonicalKey] = [
                'spec' => $spec,
                'ttl_hours' => $ttlHours,
                'ttl_seconds' => $ttlSeconds,
                'directory' => $this->resolveAllowedDirectoryPath($spec['relative_path']),
            ];
        }

        $sessionState = $this->resolveSessionState($options, $now, max($maxSessionTtlSeconds, (int) config('session.lifetime', 120) * 60));
        $isLinkChecker = is_callable($options['is_link_checker'] ?? null)
            ? $options['is_link_checker']
            : static fn (string $path): bool => is_link($path);
        $deleter = is_callable($options['deleter'] ?? null)
            ? $options['deleter']
            : static fn (string $path): bool => @unlink($path);

        $summary = [
            'mode' => $effectiveDryRun ? 'DRY_RUN' : 'DELETE',
            'dry_run' => $effectiveDryRun,
            'executed_at' => date('Y-m-d H:i:s', $now),
            'active_session_references_count' => count($sessionState['referenced_paths']),
            'unreadable_active_sessions' => $sessionState['unreadable_count'],
            'totals' => [
                'scanned' => 0,
                'eligible' => 0,
                'deleted' => 0,
                'skipped' => 0,
                'failed' => 0,
                'bytes_eligible' => 0,
                'bytes_deleted' => 0,
            ],
            'targets' => [],
        ];

        foreach ($resolvedTargets as $key => $targetInfo) {
            $targetResult = $this->processTarget(
                $key,
                $targetInfo['directory'],
                $targetInfo['spec'],
                $targetInfo['ttl_seconds'],
                $now,
                $effectiveDryRun,
                $sessionState,
                $isLinkChecker,
                $deleter
            );

            $summary['targets'][$key] = $targetResult;
            foreach (['scanned', 'eligible', 'deleted', 'skipped', 'failed', 'bytes_eligible', 'bytes_deleted'] as $metric) {
                $summary['totals'][$metric] += $targetResult[$metric];
            }
        }

        $this->logSummary($summary, (bool) ($options['record_activity_log'] ?? true));

        return $summary;
    }

    /**
     * Memastikan target berasal dari allowlist resmi dan bukan path terlarang atau traversal.
     */
    public function normalizeAndAssertAllowedTarget(string $target): string
    {
        $trimmed = trim($target);
        $normalized = strtolower(str_replace('\\', '/', trim($trimmed, "/\\")));

        if ($normalized === '' || str_contains($normalized, '..')) {
            throw new InvalidArgumentException("Target path '{$target}' tidak valid atau mengandung traversal.");
        }

        $withoutPrefix = preg_replace('#^storage/app/#', '', $normalized) ?? $normalized;
        foreach (self::PROTECTED_RELATIVE_PREFIXES as $protected) {
            if ($withoutPrefix === $protected || str_starts_with($withoutPrefix, $protected . '/')) {
                throw new InvalidArgumentException("Target '{$target}' termasuk direktori yang dilindungi dan dilarang dibersihkan.");
            }
        }

        if (isset(self::ALLOWED_TARGETS[$withoutPrefix])) {
            return $withoutPrefix;
        }

        foreach (self::ALLOWED_TARGETS as $key => $spec) {
            $canonicalRelative = strtolower(str_replace('\\', '/', $spec['relative_path']));
            if ($withoutPrefix === $canonicalRelative) {
                return $key;
            }
        }

        throw new InvalidArgumentException("Target '{$target}' berada di luar allowlist pembersihan yang diizinkan.");
    }

    /**
     * Memvalidasi direktori target dengan realpath() agar tetap berada di dalam storage/app root.
     */
    private function resolveAllowedDirectoryPath(string $relativePath): ?string
    {
        $realRoot = realpath($this->storageAppRoot);
        if ($realRoot === false || !is_dir($realRoot) || is_link($this->storageAppRoot)) {
            throw new RuntimeException('Direktori root storage/app tidak valid atau berupa symbolic link.');
        }

        $candidate = $realRoot . DIRECTORY_SEPARATOR . $relativePath;
        if (is_link($candidate)) {
            throw new RuntimeException("Direktori target '{$relativePath}' berupa symbolic link dan ditolak.");
        }

        if (!file_exists($candidate)) {
            return null;
        }

        $realTarget = realpath($candidate);
        if ($realTarget === false || !is_dir($realTarget)) {
            throw new RuntimeException("Direktori target '{$relativePath}' tidak dapat divalidasi dengan realpath.");
        }

        if (!$this->isPathInsideDirectory($realTarget, $realRoot)) {
            throw new RuntimeException("Direktori target '{$relativePath}' keluar dari batas storage/app.");
        }

        $this->assertNotInsideProtectedDirectory($realTarget, $realRoot);

        return $realTarget;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array{referenced_paths: array<int, string>, unreadable_count: int}  $sessionState
     * @return array<string, mixed>
     */
    private function processTarget(
        string $key,
        ?string $realTargetDir,
        array $spec,
        int $ttlSeconds,
        int $now,
        bool $effectiveDryRun,
        array $sessionState,
        callable $isLinkChecker,
        callable $deleter
    ): array {
        $result = [
            'key' => $key,
            'path' => $realTargetDir,
            'exists' => $realTargetDir !== null,
            'ttl_seconds' => $ttlSeconds,
            'scanned' => 0,
            'eligible' => 0,
            'deleted' => 0,
            'skipped' => 0,
            'failed' => 0,
            'bytes_eligible' => 0,
            'bytes_deleted' => 0,
            'skip_reasons' => [],
            'errors' => [],
            'eligible_files' => [],
        ];

        if ($realTargetDir === null) {
            return $result;
        }

        $realRoot = realpath($this->storageAppRoot);
        $entries = @scandir($realTargetDir);
        if ($entries === false) {
            $result['failed']++;
            $result['errors'][] = "Gagal membaca isi direktori '{$realTargetDir}'.";
            return $result;
        }

        foreach ($entries as $entryName) {
            if ($entryName === '.' || $entryName === '..') {
                continue;
            }

            $entryPath = $realTargetDir . DIRECTORY_SEPARATOR . $entryName;
            $result['scanned']++;

            try {
                $skipReason = $this->evaluateSkipReason(
                    $entryPath,
                    $entryName,
                    $realTargetDir,
                    $realRoot !== false ? $realRoot : $this->storageAppRoot,
                    $spec,
                    $ttlSeconds,
                    $now,
                    $sessionState,
                    $isLinkChecker
                );

                if ($skipReason !== null) {
                    $result['skipped']++;
                    $result['skip_reasons'][$skipReason] = ($result['skip_reasons'][$skipReason] ?? 0) + 1;
                    continue;
                }

                $sizeBytes = (int) (@filesize($entryPath) ?: 0);
                $result['eligible']++;
                $result['bytes_eligible'] += $sizeBytes;
                $result['eligible_files'][] = $entryName;

                if ($effectiveDryRun) {
                    continue;
                }

                $deleted = (bool) $deleter($entryPath);
                clearstatcache(true, $entryPath);

                if (!$deleted || file_exists($entryPath)) {
                    throw new RuntimeException("Gagal menghapus berkas '{$entryName}'.");
                }

                $result['deleted']++;
                $result['bytes_deleted'] += $sizeBytes;
            } catch (\Throwable $e) {
                $result['failed']++;
                $result['errors'][] = "[{$entryName}] " . $e->getMessage();
                Log::warning("TempStorageCleanup: Gagal memproses berkas '{$entryPath}': " . $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Mengevaluasi seluruh pemeriksaan keamanan file sebelum memenuhi syarat hapus.
     *
     * @param  array<string, mixed>  $spec
     * @param  array{referenced_paths: array<int, string>, unreadable_count: int}  $sessionState
     */
    private function evaluateSkipReason(
        string $entryPath,
        string $entryName,
        string $realTargetDir,
        string $realRoot,
        array $spec,
        int $ttlSeconds,
        int $now,
        array $sessionState,
        callable $isLinkChecker
    ): ?string {
        if ((bool) $isLinkChecker($entryPath) || is_link($entryPath)) {
            return 'symlink';
        }

        if (is_dir($entryPath)) {
            return 'directory';
        }

        if (!is_file($entryPath)) {
            return 'not_regular_file';
        }

        $realFile = realpath($entryPath);
        if ($realFile === false || !$this->isPathInsideDirectory($realFile, $realTargetDir)) {
            return 'outside_allowlist';
        }

        $this->assertNotInsideProtectedDirectory($realFile, $realRoot);

        if (str_starts_with($entryName, '.')) {
            return 'system_dotfile';
        }

        $extension = strtolower((string) pathinfo($entryName, PATHINFO_EXTENSION));
        if ($extension === '' || !in_array($extension, $spec['allowed_extensions'], true)) {
            return 'unknown_extension';
        }

        $mtime = @filemtime($entryPath);
        if ($mtime === false) {
            throw new RuntimeException("Tidak dapat membaca waktu modifikasi '{$entryName}'.");
        }

        if (($now - $mtime) < $ttlSeconds) {
            return 'not_expired';
        }

        if ($spec['requires_inactive_session'] && $sessionState['unreadable_count'] > 0) {
            return 'active_session_unverified';
        }

        if ($this->isReferencedByActiveSession($realFile, $realRoot, $sessionState['referenced_paths'])) {
            return 'active_session_reference';
        }

        if (!$this->tryAcquireExclusiveLock($entryPath)) {
            return 'file_locked';
        }

        return null;
    }

    /**
     * Memeriksa kunci file non-blocking agar berkas yang sedang ditulis/dibaca proses lain tidak dihapus.
     */
    private function tryAcquireExclusiveLock(string $path): bool
    {
        $handle = @fopen($path, 'r+b');
        if ($handle === false) {
            return false;
        }

        $locked = !@flock($handle, LOCK_EX | LOCK_NB);
        if (!$locked) {
            @flock($handle, LOCK_UN);
        }
        @fclose($handle);

        return !$locked;
    }

    /**
     * Mengumpulkan daftar berkas yang masih direferensikan oleh sesi aktif.
     *
     * @param  array<string, mixed>  $options
     * @return array{referenced_paths: array<int, string>, unreadable_count: int}
     */
    private function resolveSessionState(array $options, int $now, int $lookbackSeconds): array
    {
        if (array_key_exists('active_session_files', $options) && is_array($options['active_session_files'])) {
            $normalized = [];
            foreach ($options['active_session_files'] as $path) {
                if (is_string($path) && trim($path) !== '') {
                    $normalized[] = $this->normalizeComparablePath($path);
                }
            }

            return [
                'referenced_paths' => array_values(array_unique($normalized)),
                'unreadable_count' => (int) ($options['unreadable_active_sessions'] ?? 0),
            ];
        }

        $referenced = [];
        $unreadable = 0;
        $cutoff = $now - max(60, $lookbackSeconds);
        $driver = (string) config('session.driver', 'file');

        if ($driver === 'database') {
            $table = (string) config('session.table', 'sessions');
            try {
                if (Schema::hasTable($table)) {
                    $rows = DB::table($table)
                        ->where('last_activity', '>=', $cutoff)
                        ->select(['id', 'payload'])
                        ->get();

                    foreach ($rows as $row) {
                        $decoded = $this->decodeSessionPayload((string) ($row->payload ?? ''));
                        if ($decoded === null) {
                            $unreadable++;
                            continue;
                        }
                        $referenced = array_merge($referenced, $this->extractPreviewPathsFromSession($decoded));
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('TempStorageCleanup: Gagal memeriksa tabel sessions: ' . $e->getMessage());
                $unreadable++;
            }
        } elseif ($driver === 'file') {
            $sessionDir = (string) config('session.files', storage_path('framework/sessions'));
            if (is_dir($sessionDir)) {
                $files = @scandir($sessionDir) ?: [];
                foreach ($files as $name) {
                    if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
                        continue;
                    }
                    $full = $sessionDir . DIRECTORY_SEPARATOR . $name;
                    if (!is_file($full) || is_link($full)) {
                        continue;
                    }
                    $mtime = @filemtime($full);
                    if ($mtime === false || $mtime < $cutoff) {
                        continue;
                    }
                    $raw = @file_get_contents($full);
                    if (!is_string($raw) || $raw === '') {
                        $unreadable++;
                        continue;
                    }
                    $decoded = $this->decodeRawSessionData($raw);
                    if ($decoded === null) {
                        $unreadable++;
                        continue;
                    }
                    $referenced = array_merge($referenced, $this->extractPreviewPathsFromSession($decoded));
                }
            }
        }

        return [
            'referenced_paths' => array_values(array_unique($referenced)),
            'unreadable_count' => $unreadable,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeSessionPayload(string $payload): ?array
    {
        if ($payload === '') {
            return null;
        }

        $raw = base64_decode($payload, true);
        if ($raw === false) {
            return null;
        }

        return $this->decodeRawSessionData($raw);
    }

    /**
     * Mendekode payload mentah sesi (mendukung Laravel 13 JSON, PHP serialize, dan EncryptedStore).
     *
     * @return array<string, mixed>|null
     */
    private function decodeRawSessionData(string $raw): ?array
    {
        if ($raw === '') {
            return null;
        }

        // Saat enkripsi sesi aktif, payload wajib berhasil didekripsi terlebih dahulu (fail-closed).
        if ((bool) config('session.encrypt', false)) {
            return $this->decryptAndDecodeSessionData($raw);
        }

        $plaintextDecoded = $this->decodePlaintextSessionData($raw);
        if ($plaintextDecoded !== null) {
            return $plaintextDecoded;
        }

        return $this->decryptAndDecodeSessionData($raw);
    }

    /**
     * Mendekode payload sesi plaintext dari JSON (default Laravel 13) atau PHP serialize secara aman.
     *
     * @return array<string, mixed>|null
     */
    private function decodePlaintextSessionData(string $plaintext): ?array
    {
        if ($plaintext === '') {
            return null;
        }

        $jsonDecoded = json_decode($plaintext, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            if (!$this->isValidSessionArray($jsonDecoded)) {
                return null;
            }

            // Jangan pernah menganggap amplop terenkripsi Laravel sebagai JSON sesi kosong.
            if (isset($jsonDecoded['iv'], $jsonDecoded['value'], $jsonDecoded['mac'])) {
                return null;
            }

            return $jsonDecoded;
        }

        $unserialized = @unserialize($plaintext, ['allowed_classes' => false]);
        if ($unserialized === false && $plaintext !== serialize(false)) {
            return null;
        }

        return $this->isValidSessionArray($unserialized) ? $unserialized : null;
    }

    /**
     * Mendekripsi payload EncryptedStore Laravel (Crypt::decrypt / decryptString) lalu mendekode isinya.
     *
     * @return array<string, mixed>|null
     */
    private function decryptAndDecodeSessionData(string $ciphertext): ?array
    {
        try {
            $decrypted = Crypt::decrypt($ciphertext);
            if (is_string($decrypted)) {
                return $this->decodePlaintextSessionData($decrypted);
            }

            return $this->isValidSessionArray($decrypted) ? $decrypted : null;
        } catch (\Throwable) {
            try {
                $decryptedString = Crypt::decryptString($ciphertext);
                return $this->decodePlaintextSessionData($decryptedString);
            } catch (\Throwable) {
                return null;
            }
        }
    }

    /**
     * Memastikan hasil decoding berupa map asosiatif sesi (bukan skalar, objek, atau list acak).
     */
    private function isValidSessionArray(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        return $value === [] || !array_is_list($value);
    }

    /**
     * @param  array<string, mixed>  $sessionData
     * @return array<int, string>
     */
    private function extractPreviewPathsFromSession(array $sessionData): array
    {
        $paths = [];

        if (!empty($sessionData['neraca_preview_file']) && is_string($sessionData['neraca_preview_file'])) {
            $paths[] = $this->normalizeComparablePath($sessionData['neraca_preview_file']);
        }

        if (!empty($sessionData['upload_preview_tokens']) && is_array($sessionData['upload_preview_tokens'])) {
            foreach ($sessionData['upload_preview_tokens'] as $meta) {
                if (is_array($meta) && !empty($meta['relative_path']) && is_string($meta['relative_path'])) {
                    $paths[] = $this->normalizeComparablePath($meta['relative_path']);
                }
            }
        }

        return $paths;
    }

    /**
     * @param  array<int, string>  $referencedPaths
     */
    private function isReferencedByActiveSession(string $realFile, string $realRoot, array $referencedPaths): bool
    {
        if ($referencedPaths === []) {
            return false;
        }

        $comparableFull = $this->normalizeComparablePath($realFile);
        $comparableRoot = rtrim($this->normalizeComparablePath($realRoot), '/');
        $relativeToApp = str_starts_with($comparableFull, $comparableRoot . '/')
            ? substr($comparableFull, strlen($comparableRoot) + 1)
            : basename($comparableFull);

        foreach ($referencedPaths as $ref) {
            if ($ref === $comparableFull || $ref === $relativeToApp || str_ends_with($comparableFull, '/' . ltrim($ref, '/'))) {
                return true;
            }
        }

        return false;
    }

    private function isPathInsideDirectory(string $realChild, string $realParent): bool
    {
        $child = rtrim($this->normalizeComparablePath($realChild), '/');
        $parent = rtrim($this->normalizeComparablePath($realParent), '/');

        return $child === $parent || str_starts_with($child, $parent . '/');
    }

    private function assertNotInsideProtectedDirectory(string $realPath, string $realRoot): void
    {
        $comparablePath = rtrim($this->normalizeComparablePath($realPath), '/');
        $comparableRoot = rtrim($this->normalizeComparablePath($realRoot), '/');

        foreach (self::PROTECTED_RELATIVE_PREFIXES as $prefix) {
            $protectedFull = $comparableRoot . '/' . $prefix;
            if ($comparablePath === $protectedFull || str_starts_with($comparablePath, $protectedFull . '/')) {
                throw new InvalidArgumentException("Akses ditolak: path '{$realPath}' berada pada direktori terproteksi.");
            }
        }

        $realProject = realpath($this->projectRoot);
        if ($realProject !== false) {
            $projectComparable = rtrim($this->normalizeComparablePath($realProject), '/');
            foreach (['storage/backups', 'referensi_bps', 'storage/app/exports', 'storage/app/private/uploads'] as $projectProtected) {
                $fullProtected = $projectComparable . '/' . $projectProtected;
                if ($comparablePath === $fullProtected || str_starts_with($comparablePath, $fullProtected . '/')) {
                    throw new InvalidArgumentException("Akses ditolak: path '{$realPath}' termasuk direktori operasional terlarang.");
                }
            }
        }
    }

    private function normalizeComparablePath(string $path): string
    {
        $normalized = str_replace('\\', '/', trim($path));
        if (PHP_OS_FAMILY === 'Windows') {
            $normalized = strtolower($normalized);
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function logSummary(array $summary, bool $recordActivityLog): void
    {
        $totals = $summary['totals'];
        $message = sprintf(
            'TempStorageCleanup [%s]: scanned=%d eligible=%d deleted=%d skipped=%d failed=%d bytes_deleted=%d',
            $summary['mode'],
            $totals['scanned'],
            $totals['eligible'],
            $totals['deleted'],
            $totals['skipped'],
            $totals['failed'],
            $totals['bytes_deleted']
        );

        if ($totals['failed'] > 0) {
            Log::warning($message, ['targets' => $summary['targets']]);
        } else {
            Log::info($message, ['totals' => $totals]);
        }

        if (!$summary['dry_run'] && $recordActivityLog) {
            ActivityLogger::logSystem('Cleanup Storage Temporer', 'Pemeliharaan Sistem', $message);
        }
    }
}
