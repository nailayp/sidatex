<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected static ?\PDO $sharedSqlitePdo = null;
    private static ?string $isolatedStorageRoot = null;
    private static bool $isolatedStorageShutdownRegistered = false;

    /**
     * Safety Guard Mutlak:
     * Berjalan tepat sebelum parent::setUpTraits() agar trait seperti RefreshDatabase
     * atau DatabaseTransactions tidak pernah mengeksekusi query pada database selain sidatex_testing atau SQLite :memory:,
     * sekaligus mengisolasi seluruh path storage pengujian agar tidak menyentuh storage operasional.
     */
    protected function setUpTraits(): array
    {
        $this->initializeIsolatedTestStorage();
        $this->enforceTestDatabaseSafety();
        $this->initializeSqliteInMemory();

        return parent::setUpTraits();
    }

    /**
     * Mengarahkan seluruh jalur storage PHPUnit (filesystems, ExportTempDirectory, Dompdf, view, cache, logs)
     * ke direktori sandbox terisolasi di direktori temporer sistem.
     */
    protected function initializeIsolatedTestStorage(): void
    {
        if (self::$isolatedStorageRoot === null) {
            $baseTmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_phpunit_' . getmypid();
            $storageRoot = $baseTmp . DIRECTORY_SEPARATOR . 'storage';

            foreach ([
                'app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'uploads',
                'app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'temp_staging',
                'app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview',
                'app' . DIRECTORY_SEPARATOR . 'public',
                'app' . DIRECTORY_SEPARATOR . 'tmp',
                'fonts',
                'logs',
                'framework' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'data',
                'framework' . DIRECTORY_SEPARATOR . 'sessions',
                'framework' . DIRECTORY_SEPARATOR . 'testing' . DIRECTORY_SEPARATOR . 'disks',
                'framework' . DIRECTORY_SEPARATOR . 'views',
            ] as $subdir) {
                $dirPath = $storageRoot . DIRECTORY_SEPARATOR . $subdir;
                if (!is_dir($dirPath)) {
                    mkdir($dirPath, 0775, true);
                }
            }

            self::$isolatedStorageRoot = $storageRoot;

            if (!self::$isolatedStorageShutdownRegistered) {
                self::$isolatedStorageShutdownRegistered = true;
                register_shutdown_function(static function () use ($baseTmp): void {
                    self::deleteSandboxDirectoryTree($baseTmp);
                });
            }
        }

        $storageRoot = self::$isolatedStorageRoot;

        // Bersihkan sisa direktori sementara antar test agar setiap kasus uji mulai dari sandbox bersih.
        foreach ([
            $storageRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'tmp',
            $storageRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'temp_staging',
            $storageRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview',
        ] as $cleanDir) {
            if (is_dir($cleanDir)) {
                self::clearDirectoryContents($cleanDir);
            } else {
                mkdir($cleanDir, 0775, true);
            }
        }

        $this->app->useStoragePath($storageRoot);

        Config::set('filesystems.disks.local.root', $storageRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private');
        Config::set('filesystems.disks.public.root', $storageRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public');
        Storage::forgetDisk(['local', 'public']);

        Config::set('dompdf.options.temp_dir', $storageRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'tmp');
        Config::set('dompdf.options.font_dir', $storageRoot . DIRECTORY_SEPARATOR . 'fonts');
        Config::set('dompdf.options.font_cache', $storageRoot . DIRECTORY_SEPARATOR . 'fonts');
        Config::set('view.compiled', $storageRoot . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'views');
        Config::set('cache.stores.file.path', $storageRoot . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'data');
        Config::set('cache.stores.file.lock_path', $storageRoot . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'data');
        Config::set('session.files', $storageRoot . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'sessions');
        Config::set('logging.channels.single.path', $storageRoot . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'laravel.log');
        Config::set('logging.channels.daily.path', $storageRoot . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'laravel.log');

        if ($this->app->resolved('log')) {
            Log::forgetChannel('single');
            Log::forgetChannel('daily');
            Log::forgetChannel('stack');
        }
    }

    private static function clearDirectoryContents(string $dir): void
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                self::deleteSandboxDirectoryTree($path);
            }
        }
    }

    private static function deleteSandboxDirectoryTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        self::clearDirectoryContents($dir);
        @rmdir($dir);
    }

    protected function initializeSqliteInMemory(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite' && Config::get('database.connections.sqlite.database') === ':memory:') {
            $usesRefreshDb = in_array(
                \Illuminate\Foundation\Testing\RefreshDatabase::class,
                class_uses_recursive(static::class),
                true
            );
            if ($usesRefreshDb) {
                DB::purge('sqlite');
                return;
            }

            if (self::$sharedSqlitePdo !== null) {
                try {
                    $hasUsers = self::$sharedSqlitePdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
                    if (!$hasUsers) {
                        self::$sharedSqlitePdo = null;
                    }
                } catch (\Throwable $e) {
                    self::$sharedSqlitePdo = null;
                }
            }

            if (self::$sharedSqlitePdo === null) {
                \Illuminate\Support\Facades\Artisan::call('migrate');

                // Muat Master Data referensi lengkap ke SQLite in-memory jika tersedia
                $masterDbPath = base_path('database/seeders/data/testing_master.sqlite');
                if (!file_exists($masterDbPath)) {
                    $masterDbPath = storage_path('framework/cache/testing_master.sqlite');
                }
                if (file_exists($masterDbPath)) {
                    $rawPdo = DB::connection()->getPdo();
                    $normPath = str_replace('\\', '/', $masterDbPath);
                    $rawPdo->exec("PRAGMA foreign_keys = OFF");
                    $rawPdo->exec("ATTACH DATABASE 'file:{$normPath}?mode=ro' AS disk_ref");

                    $refTables = [
                        'roles',
                        'users',
                        'master_provinsi',
                        'master_kabkota',
                        'master_negara',
                        'master_pelabuhan',
                        'master_hs',
                        'master_hs_mappings',
                        'master_wilayah_bps',
                        'data_batches',
                        'trash',
                        'comments',
                        'brs_indicator_summaries',
                        'monthly_origin_trade_summaries',
                        'monthly_trade_summaries',
                        'distribusi_transactions',
                        'neraca_transactions',
                    ];
                    foreach ($refTables as $tbl) {
                        try {
                            $targetCols = $rawPdo->query("PRAGMA table_info(`{$tbl}`)")->fetchAll(\PDO::FETCH_COLUMN, 1);
                            $diskCols = $rawPdo->query("PRAGMA disk_ref.table_info(`{$tbl}`)")->fetchAll(\PDO::FETCH_COLUMN, 1);
                            $commonCols = array_intersect($targetCols, $diskCols);

                            $colList = implode(', ', array_map(fn($c) => "`{$c}`", $commonCols));
                            $rawPdo->exec("INSERT OR REPLACE INTO `{$tbl}` ({$colList}) SELECT {$colList} FROM disk_ref.`{$tbl}`");
                        } catch (\Throwable $e) {
                            // Abaikan jika tabel opsional
                        }
                    }
                    try {
                        $rawPdo->exec("DETACH DATABASE disk_ref");
                    } catch (\Throwable $e) {
                    }
                    $rawPdo->exec("PRAGMA foreign_keys = ON");
                }

                // Seed baseline testing accounts untuk RBAC
                $pegawaiUser = \App\Models\User::firstOrNew(['username' => 'pegawai_sidatex']);
                if (!$pegawaiUser->exists) {
                    $pegawaiUser->fill([
                        'nip' => null,
                        'name' => 'Pegawai SIDATEX',
                        'nama' => 'Pegawai SIDATEX',
                        'email' => 'pegawai@sidatex.local',
                        'password' => \Illuminate\Support\Facades\Hash::make('password'),
                    ]);
                    $pegawaiUser->role_id = 2;
                    $pegawaiUser->is_active = true;
                    $pegawaiUser->save();
                }

                $viewerUser = \App\Models\User::firstOrNew(['username' => 'viewer_sidatex']);
                if (!$viewerUser->exists) {
                    $viewerUser->fill([
                        'nip' => null,
                        'name' => 'Viewer Eksekutif SIDATEX',
                        'nama' => 'Viewer Eksekutif SIDATEX',
                        'email' => 'viewer@sidatex.local',
                        'password' => \Illuminate\Support\Facades\Hash::make('password'),
                    ]);
                    $viewerUser->role_id = 3;
                    $viewerUser->is_active = true;
                    $viewerUser->save();
                }

                // Baseline master data pelabuhan & wilayah
                $kabkotaId = \Illuminate\Support\Facades\DB::table('master_kabkota')->value('kabkota_id') ?? 1;
                \Illuminate\Support\Facades\DB::table('master_pelabuhan')->insertOrIgnore([
                    'pelabuhan_id' => 1,
                    'kabkota_id' => $kabkotaId,
                    'kode_pelabuhan' => 'IDDUM',
                    'nama_pelabuhan' => 'Pelabuhan Dumai',
                ]);

                \Illuminate\Support\Facades\DB::table('master_hs')->insertOrIgnore([
                    ['hs_code' => '27090010', 'hs2' => '27', 'hs2_desc' => 'Minyak Bumi Mentah', 'oilgrp_code' => 1, 'oilgrp_desc' => 'MIGAS', 'sektor' => 'MIGAS', 'is_placeholder' => false],
                    ['hs_code' => '15111000', 'hs2' => '15', 'hs2_desc' => 'Minyak Kelapa Sawit', 'oilgrp_code' => 0, 'oilgrp_desc' => 'NON MIGAS', 'sektor' => 'INDUSTRI PENGOLAHAN', 'is_placeholder' => false],
                ]);

                // Baseline sample summary data
                $hsId = \Illuminate\Support\Facades\DB::table('master_hs')->value('hs_id') ?? 1;
                $negaraId = \Illuminate\Support\Facades\DB::table('master_negara')->value('negara_id') ?? 1;
                $provinsiId = \Illuminate\Support\Facades\DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id') ?? 14;

                \Illuminate\Support\Facades\DB::table('monthly_trade_summaries')->insertOrIgnore([
                    'hs_id' => $hsId,
                    'negara_id' => $negaraId,
                    'provinsi_id' => $provinsiId,
                    'pelabuhan_id' => null,
                    'pelabuhan_key' => 0,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'distribusi',
                    'bulan' => '09',
                    'tahun' => '2026',
                    'total_berat' => 1000.000000,
                    'total_nilai' => 5000.000000,
                    'jumlah_transaksi' => 10,
                    'status_visibilitas' => 'RILIS',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Normalisasi data periode fixture lama agar tersimpan sebagai kode VARCHAR(2)/VARCHAR(4)
                $rawPdo = DB::connection()->getPdo();
                $rawPdo->exec("UPDATE data_batches SET periode_bulan = printf('%02d', CAST(periode_bulan AS INTEGER)) WHERE periode_bulan IS NOT NULL AND TRIM(periode_bulan) != ''");
                $rawPdo->exec("UPDATE data_batches SET periode_tahun = printf('%04d', CAST(periode_tahun AS INTEGER)) WHERE periode_tahun IS NOT NULL AND TRIM(periode_tahun) != ''");
                foreach (['distribusi_transactions', 'neraca_transactions', 'monthly_trade_summaries', 'monthly_origin_trade_summaries', 'brs_indicator_summaries'] as $tbl) {
                    $rawPdo->exec("UPDATE \"{$tbl}\" SET bulan = printf('%02d', CAST(bulan AS INTEGER)) WHERE bulan IS NOT NULL AND TRIM(bulan) != ''");
                    $rawPdo->exec("UPDATE \"{$tbl}\" SET tahun = printf('%04d', CAST(tahun AS INTEGER)) WHERE tahun IS NOT NULL AND TRIM(tahun) != ''");
                }

                self::$sharedSqlitePdo = DB::connection()->getPdo();
            } else {
                DB::connection()->setPdo(self::$sharedSqlitePdo);
            }
        }
    }

    /**
     * Verifikasi integritas nama database pada konfigurasi dan koneksi PDO runtime.
     */
    public function enforceTestDatabaseSafety(): void
    {
        $forbiddenDbs = [
            'sidatex',
            'sidatex_staging',
            'sidatex_prod',
            'sidatex_production',
        ];

        // 1. Periksa database default pada konfigurasi Laravel
        $defaultConn = Config::get('database.default', 'sqlite');
        $activeDbName = Config::get("database.connections.{$defaultConn}.database");

        foreach ($forbiddenDbs as $forbidden) {
            if (strcasecmp((string) $activeDbName, $forbidden) === 0) {
                throw new \RuntimeException(
                    "FATAL SECURITY VIOLATION: Test runner dilarang berjalan pada database '{$activeDbName}'! " .
                    "Test suite SIDATEX hanya diizinkan berjalan pada SQLite ':memory:' atau database terisolasi 'sidatex_testing'."
                );
            }
        }

        $isSqliteMemory = ($defaultConn === 'sqlite' && ($activeDbName === ':memory:' || empty($activeDbName)));

        if (!$isSqliteMemory && strcasecmp((string) $activeDbName, 'sidatex_testing') !== 0) {
            throw new \RuntimeException(
                "FATAL CONFIG ERROR: Database aktif adalah '{$activeDbName}', bukan 'sidatex_testing' atau SQLite ':memory:'. " .
                "Pastikan konfigurasi .env.testing dan phpunit.xml mengarah ke SQLite ':memory:' atau 'sidatex_testing'."
            );
        }

        // 2. Periksa SELURUH koneksi yang terdaftar di config('database.connections')
        $allConnections = Config::get('database.connections', []);
        foreach ($allConnections as $connName => $connConfig) {
            if (is_array($connConfig) && isset($connConfig['database'])) {
                $dbVal = (string) $connConfig['database'];
                foreach ($forbiddenDbs as $forbidden) {
                    if (strcasecmp($dbVal, $forbidden) === 0) {
                        throw new \RuntimeException(
                            "FATAL SECURITY VIOLATION: Koneksi '{$connName}' terkonfigurasi ke database terlarang '{$dbVal}'! Eksekusi dihentikan!"
                        );
                    }
                }
            }
        }

        // 3. Periksa koneksi PDO riil (strict whitelist 'sidatex_testing' / ':memory:' + fail-closed)
        try {
            $connection = DB::connection();
            $pdo = $connection->getPdo();
            $realDb = (string) $connection->getDatabaseName();

            if (in_array(strtolower($realDb), $forbiddenDbs, true)) {
                throw new \RuntimeException(
                    "FATAL SECURITY VIOLATION: Koneksi PDO riil tersambung ke '{$realDb}'. Eksekusi dihentikan!"
                );
            }

            if ($connection->getDriverName() === 'sqlite') {
                if ($realDb !== ':memory:' && !empty($realDb)) {
                    throw new \RuntimeException(
                        "UNSAFE DATABASE: Runtime SQLite connection is '{$realDb}', expected ':memory:'!"
                    );
                }
            } elseif (strcasecmp($realDb, 'sidatex_testing') !== 0) {
                throw new \RuntimeException(
                    "UNSAFE DATABASE: Runtime Laravel connection is '{$realDb}', expected 'sidatex_testing' or SQLite ':memory:'!"
                );
            }

            if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
                $pdoDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

                if (in_array(strtolower($pdoDb), $forbiddenDbs, true)) {
                    throw new \RuntimeException(
                        "FATAL SECURITY VIOLATION: Sesi PDO MySQL riil tersambung ke '{$pdoDb}'. Eksekusi dihentikan!"
                    );
                }

                if (strcasecmp($pdoDb, 'sidatex_testing') !== 0) {
                    throw new \RuntimeException(
                        "UNSAFE PDO DATABASE: Live MySQL PDO session is '{$pdoDb}', expected 'sidatex_testing'!"
                    );
                }
            }
        } catch (\PDOException $e) {
            throw new \RuntimeException(
                "FATAL PDO VERIFICATION ERROR: Gagal memverifikasi koneksi PDO runtime: " . $e->getMessage(),
                0,
                $e
            );
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "FATAL PDO VERIFICATION ERROR: Gagal memverifikasi koneksi PDO runtime: " . $e->getMessage(),
                0,
                $e
            );
        }
    }
}
