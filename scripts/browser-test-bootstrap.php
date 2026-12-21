<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;

/**
 * Membangun dan memverifikasi instance Laravel yang 100% terisolasi untuk browser testing.
 *
 * Menjamin:
 * - Tidak membaca `.env` operasional di root proyek.
 * - Menggunakan file SQLite sementara (bukan MySQL `sidatex`).
 * - Menggunakan `SESSION_DRIVER=file` dan `CACHE_STORE=file` pada storage sementara.
 * - Fail-closed apabila konfigurasi ter-cache atau mengarah ke database/storage operasional.
 *
 * @return array{app: Application, metadata: array<string, mixed>}
 */
function sidatexCreateIsolatedBrowserApp(string $basePath, ?string $runRoot = null): array
{
    $resolvedBasePath = realpath($basePath);
    if ($resolvedBasePath === false) {
        throw new RuntimeException('Base path aplikasi tidak ditemukan.');
    }

    $rawRoot = $runRoot ?? (getenv('SIDATEX_BROWSER_TEST_ROOT') ?: '');
    if ($rawRoot === '') {
        throw new RuntimeException('SIDATEX_BROWSER_TEST_ROOT wajib ditetapkan untuk server browser terisolasi.');
    }

    $resolvedRoot = realpath($rawRoot);
    if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
        throw new RuntimeException("Direktori isolasi SIDATEX_BROWSER_TEST_ROOT tidak ditemukan: {$rawRoot}");
    }

    $envDir = $resolvedRoot . DIRECTORY_SEPARATOR . 'env';
    $envFileName = '.env.browser_test';
    $envFilePath = $envDir . DIRECTORY_SEPARATOR . $envFileName;
    $sqlitePath = $resolvedRoot . DIRECTORY_SEPARATOR . 'database.sqlite';
    $storageDir = $resolvedRoot . DIRECTORY_SEPARATOR . 'storage';

    if (!is_file($envFilePath) || !is_readable($envFilePath)) {
        throw new RuntimeException("Berkas environment terisolasi tidak ditemukan: {$envFilePath}");
    }
    if (!is_file($sqlitePath) || !is_readable($sqlitePath)) {
        throw new RuntimeException("Database SQLite sementara tidak ditemukan: {$sqlitePath}");
    }
    if (!is_dir($storageDir) || !is_writable($storageDir)) {
        throw new RuntimeException("Direktori storage sementara tidak valid: {$storageDir}");
    }

    $resolvedEnvFile = realpath($envFilePath);
    $resolvedSqlite = realpath($sqlitePath);
    $resolvedStorage = realpath($storageDir);
    $repoEnvFile = realpath($resolvedBasePath . DIRECTORY_SEPARATOR . '.env');
    $repoStorage = realpath($resolvedBasePath . DIRECTORY_SEPARATOR . 'storage');

    if ($resolvedEnvFile === false || ($repoEnvFile !== false && $resolvedEnvFile === $repoEnvFile)) {
        throw new RuntimeException('Isolasi ditolak: path environment tidak boleh merujuk ke .env operasional.');
    }
    if ($resolvedStorage === false || ($repoStorage !== false && $resolvedStorage === $repoStorage)) {
        throw new RuntimeException('Isolasi ditolak: storage path tidak boleh merujuk ke folder storage operasional.');
    }

    // Bersihkan variabel environment sensitif dari parent shell/proses agar Dotenv immutable
    // hanya memuat nilai dari `.env.browser_test` terisolasi.
    $resetKeys = [
        'APP_ENV',
        'APP_DEBUG',
        'APP_KEY',
        'APP_URL',
        'DB_CONNECTION',
        'DB_URL',
        'DB_HOST',
        'DB_PORT',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
        'DB_SOCKET',
        'DB_CACHE_CONNECTION',
        'DB_CACHE_LOCK_CONNECTION',
        'SESSION_DRIVER',
        'SESSION_CONNECTION',
        'CACHE_STORE',
        'QUEUE_CONNECTION',
        'FILESYSTEM_DISK',
        'LOG_CHANNEL',
    ];

    foreach ($resetKeys as $key) {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }

    require_once $resolvedBasePath . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

    /** @var Application $app */
    $app = require $resolvedBasePath . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';

    if ($app->configurationIsCached()) {
        throw new RuntimeException(
            'Isolasi ditolak: config cache aktif (bootstrap/cache/config.php). Jalankan `php artisan config:clear` terlebih dahulu.'
        );
    }

    $app->useEnvironmentPath($envDir);
    $app->loadEnvironmentFrom($envFileName);
    $app->useStoragePath($resolvedStorage);

    $normalize = static fn (string $path): string => strtolower(str_replace('\\', '/', $path));
    $expectedSqliteNorm = $normalize($resolvedSqlite);
    $expectedStorageNorm = $normalize($resolvedStorage);
    $expectedEnvNorm = $normalize($resolvedEnvFile);

    $app->booted(static function (Application $bootedApp) use (
        $expectedSqliteNorm,
        $expectedStorageNorm,
        $expectedEnvNorm,
        $normalize
    ): void {
        if ($bootedApp->configurationIsCached()) {
            throw new RuntimeException('Isolasi gagal: konfigurasi ter-cache terdeteksi saat boot.');
        }

        $actualEnvPath = realpath($bootedApp->environmentFilePath());
        if ($actualEnvPath === false || $normalize($actualEnvPath) !== $expectedEnvNorm) {
            throw new RuntimeException('Isolasi gagal: Laravel tidak menggunakan .env.browser_test terisolasi.');
        }

        $actualStorage = realpath($bootedApp->storagePath());
        if ($actualStorage === false || $normalize($actualStorage) !== $expectedStorageNorm) {
            throw new RuntimeException('Isolasi gagal: storage path bukan direktori sementara terisolasi.');
        }

        $dbConnection = (string) config('database.default');
        $dbDatabaseRaw = (string) config('database.connections.' . $dbConnection . '.database');
        $dbDatabaseReal = $dbDatabaseRaw !== '' ? realpath($dbDatabaseRaw) : false;

        if ($dbConnection !== 'sqlite') {
            throw new RuntimeException("Isolasi gagal: DB_CONNECTION aktual '{$dbConnection}' bukan sqlite.");
        }

        if (
            $dbDatabaseRaw === '' ||
            $dbDatabaseRaw === ':memory:' ||
            strtolower(basename($dbDatabaseRaw)) === 'sidatex' ||
            $dbDatabaseReal === false ||
            $normalize($dbDatabaseReal) !== $expectedSqliteNorm
        ) {
            throw new RuntimeException("Isolasi gagal: DB_DATABASE aktual '{$dbDatabaseRaw}' tidak cocok dengan SQLite sementara.");
        }

        $sessionDriver = (string) config('session.driver');
        if ($sessionDriver === 'database' || $sessionDriver !== 'file') {
            throw new RuntimeException("Isolasi gagal: SESSION_DRIVER '{$sessionDriver}' tidak boleh memakai database.");
        }

        $sessionFiles = realpath((string) config('session.files'));
        if ($sessionFiles === false || !str_starts_with($normalize($sessionFiles), $expectedStorageNorm)) {
            throw new RuntimeException('Isolasi gagal: lokasi file session tidak berada di storage sementara.');
        }

        $cacheStore = (string) config('cache.default');
        if ($cacheStore === 'database' || $cacheStore !== 'file') {
            throw new RuntimeException("Isolasi gagal: CACHE_STORE '{$cacheStore}' tidak boleh memakai database.");
        }

        $cachePath = realpath((string) config('cache.stores.file.path'));
        if ($cachePath === false || !str_starts_with($normalize($cachePath), $expectedStorageNorm)) {
            throw new RuntimeException('Isolasi gagal: lokasi cache file tidak berada di storage sementara.');
        }

        $queueConnection = (string) config('queue.default');
        if ($queueConnection === 'database') {
            throw new RuntimeException('Isolasi gagal: QUEUE_CONNECTION tidak boleh memakai database.');
        }

        $localDiskRoot = realpath((string) config('filesystems.disks.local.root'));
        if ($localDiskRoot === false || !str_starts_with($normalize($localDiskRoot), $expectedStorageNorm)) {
            throw new RuntimeException('Isolasi gagal: filesystem local disk tidak berada di storage sementara.');
        }
    });

    return [
        'app' => $app,
        'metadata' => [
            'run_root' => $resolvedRoot,
            'env_file' => $resolvedEnvFile,
            'sqlite_path' => $resolvedSqlite,
            'storage_path' => $resolvedStorage,
        ],
    ];
}

// Mode CLI `--verify` untuk pre-flight check sebelum server dijalankan
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $args = $_SERVER['argv'] ?? [];
    if (in_array('--verify', $args, true)) {
        try {
            $repoRoot = dirname(__DIR__);
            $bundle = sidatexCreateIsolatedBrowserApp($repoRoot);
            /** @var Application $app */
            $app = $bundle['app'];
            $app->make(HttpKernel::class)->bootstrap();

            $dbConnection = (string) config('database.default');
            $dbDatabase = (string) config("database.connections.{$dbConnection}.database");
            $report = [
                'verified' => true,
                'app_env' => (string) $app->environment(),
                'db_connection' => $dbConnection,
                'db_database' => $dbDatabase,
                'session_driver' => (string) config('session.driver'),
                'session_files' => (string) config('session.files'),
                'cache_store' => (string) config('cache.default'),
                'cache_path' => (string) config('cache.stores.file.path'),
                'filesystem_local_root' => (string) config('filesystems.disks.local.root'),
                'env_file' => (string) $app->environmentFilePath(),
                'storage_path' => (string) $app->storagePath(),
                'configuration_cached' => $app->configurationIsCached(),
            ];

            echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, 'ISOLATION_PREFLIGHT_FAILED: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
    }
}
