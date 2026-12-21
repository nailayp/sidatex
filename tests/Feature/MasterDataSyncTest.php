<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\MasterDataSyncService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MasterDataSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if (app()->environment('testing') && ($activeDriver !== 'sqlite' || $activeDb !== ':memory:')) {
            throw new \RuntimeException(
                "UNSAFE TEST DATABASE: Driver '{$activeDriver}' DB '{$activeDb}', expected SQLite ':memory:'!"
            );
        }
    }

    public function test_sync_master_data_populates_verified_sources_idempotently_and_reports_missing_sources(): void
    {
        $syncService = app(MasterDataSyncService::class);
        $originalStoragePath = $this->app->storagePath();
        $isolatedStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_isolated_storage_' . uniqid('', true);
        File::ensureDirectoryExists($isolatedStorage . DIRECTORY_SEPARATOR . 'app');
        File::ensureDirectoryExists($isolatedStorage . DIRECTORY_SEPARATOR . 'logs');
        $this->app->useStoragePath($isolatedStorage);

        try {
            $beforeCounts = $this->snapshotMasterCounts();
            $this->assertSame(0, $beforeCounts['master_provinsi']);
            $this->assertSame(0, $beforeCounts['master_kabkota']);
            $this->assertSame(0, $beforeCounts['master_pelabuhan']);
            $this->assertSame(0, $beforeCounts['master_hs']);
            $this->assertSame(0, $beforeCounts['master_hs_mappings']);

            // Eksekusi pertama melalui Artisan command (terisolasi dari berkas lokal storage/app/)
            $this->artisan('sidatex:sync-master-data')->assertExitCode(0);

            $firstCounts = $this->snapshotMasterCounts();
            $this->assertSame(34, $firstCounts['master_provinsi']);
            $this->assertSame(12, $firstCounts['master_kabkota']);
            $this->assertSame(13, $firstCounts['master_wilayah_bps']);
            $this->assertSame(41, $firstCounts['master_negara']);
            $this->assertSame(11555, $firstCounts['master_hs_mappings']);
            $this->assertGreaterThanOrEqual(11555, $firstCounts['master_hs']);
            // master_pelabuhan tidak boleh diisi data palsu saat snapshot tidak tersedia
            $this->assertSame(0, $firstCounts['master_pelabuhan']);

            // Pastikan kode HS 8-digit untuk Distribusi Ekspor tersedia (bukan hanya placeholder 6-digit)
            $hsSample = DB::table('master_hs')->where('hs_code', '03022900')->first();
            $this->assertNotNull($hsSample);
            $this->assertSame('03', $hsSample->hs2);
            $this->assertSame('Ikan dan Udang', $hsSample->hs2_desc);

            // Pastikan pemetaan negara mendukung kode BPS 3-digit & ISO 2-huruf
            $malaysia = DB::table('master_negara')->where('kode_negara', '124')->first();
            $this->assertNotNull($malaysia);
            $this->assertSame('Malaysia', $malaysia->nama_negara);
            $this->assertSame('MY', $malaysia->nation);

            $singapura = DB::table('master_negara')->where('kode_negara', '122')->first();
            $this->assertNotNull($singapura);
            $this->assertSame('SG', $singapura->nation);

            // Pastikan relasi FK master_kabkota -> master_provinsi valid
            $riauProv = DB::table('master_provinsi')->where('kode_provinsi', '14')->first();
            $this->assertNotNull($riauProv);
            $riauKabCount = DB::table('master_kabkota')->where('provinsi_id', $riauProv->provinsi_id)->count();
            $this->assertSame(12, $riauKabCount);

            // Eksekusi kedua (melalui MasterDataSeeder) harus 100% idempoten tanpa duplikasi
            (new MasterDataSeeder())->run();
            $secondCounts = $this->snapshotMasterCounts();
            $this->assertSame($firstCounts, $secondCounts);

            // Verifikasi created_at pada master_wilayah_bps tidak tertimpa saat sinkronisasi ulang
            DB::table('master_wilayah_bps')
                ->where('kode_wilayah', '1400')
                ->update(['created_at' => '2020-01-01 00:00:00']);
            DB::table('master_wilayah_bps')
                ->where('kode_wilayah', '1471')
                ->update(['created_at' => '2020-01-01 00:00:00']);

            $syncService->syncAll();
            $this->assertSame('2020-01-01 00:00:00', DB::table('master_wilayah_bps')->where('kode_wilayah', '1400')->value('created_at'));
            $this->assertSame('2020-01-01 00:00:00', DB::table('master_wilayah_bps')->where('kode_wilayah', '1471')->value('created_at'));

            // Verifikasi laporan gap sumber secara eksplisit
            $report = $syncService->syncAll();
            $this->assertArrayHasKey('master_pelabuhan', $report['missing_sources']);
            $this->assertArrayHasKey('master_negara', $report['missing_sources']);
            $this->assertArrayHasKey('master_hs', $report['missing_sources']);
            $this->assertArrayHasKey('master_wilayah_bps', $report['missing_sources']);
        } finally {
            $this->app->useStoragePath($originalStoragePath);
            File::deleteDirectory($isolatedStorage);
        }
    }

    public function test_sync_hs_and_hs_mappings_rollback_atomically_on_mid_process_failure(): void
    {
        $syncService = app(MasterDataSyncService::class);
        $pdo = DB::connection()->getPdo();

        // 1. Trigger gagal di tengah chunk pada master_hs (setelah > 600 baris tersisip)
        $pdo->exec("
            CREATE TRIGGER test_abort_hs_mid_batch
            BEFORE INSERT ON master_hs
            WHEN (SELECT COUNT(*) FROM master_hs) >= 600
            BEGIN
                SELECT RAISE(ABORT, 'Simulated mid-batch failure on master_hs');
            END;
        ");

        try {
            $threw = false;
            try {
                $syncService->syncAll();
            } catch (\Throwable $e) {
                $threw = true;
                $this->assertStringContainsString('Simulated mid-batch failure on master_hs', $e->getMessage());
            }

            $this->assertTrue($threw, 'Kegagalan di tengah syncHs() wajib melempar exception.');
            $this->assertSame(0, DB::table('master_hs')->count(), 'Seluruh perubahan syncHs() wajib di-rollback saat gagal di tengah proses.');
        } finally {
            $pdo->exec('DROP TRIGGER IF EXISTS test_abort_hs_mid_batch');
        }

        // 2. Trigger gagal di tengah chunk pada master_hs_mappings (setelah > 600 baris tersisip)
        $pdo->exec("
            CREATE TRIGGER test_abort_hs_mappings_mid_batch
            BEFORE INSERT ON master_hs_mappings
            WHEN (SELECT COUNT(*) FROM master_hs_mappings) >= 600
            BEGIN
                SELECT RAISE(ABORT, 'Simulated mid-batch failure on master_hs_mappings');
            END;
        ");

        try {
            $threw = false;
            try {
                $syncService->syncAll();
            } catch (\Throwable $e) {
                $threw = true;
                $this->assertStringContainsString('Simulated mid-batch failure on master_hs_mappings', $e->getMessage());
            }

            $this->assertTrue($threw, 'Kegagalan di tengah syncHsMappings() wajib melempar exception.');
            $this->assertSame(0, DB::table('master_hs_mappings')->count(), 'Seluruh perubahan syncHsMappings() wajib di-rollback saat gagal di tengah proses.');
        } finally {
            $pdo->exec('DROP TRIGGER IF EXISTS test_abort_hs_mappings_mid_batch');
        }
    }

    public function test_partial_master_hs_json_preserves_existing_columns_and_rejects_invalid_inputs(): void
    {
        $syncService = app(MasterDataSyncService::class);
        $syncService->syncAll();

        // Isi atribut rinci pada kode 03022900 yang akan diuji terhadap snapshot parsial
        DB::table('master_hs')->where('hs_code', '03022900')->update([
            'sektor' => 'PERTANIAN',
            'sektor_code' => 1,
            'oilgrp_code' => 0,
            'oilgrp_desc' => 'NON MIGAS',
            'bec_code' => '112',
            'bec_desc' => 'Barang Konsumsi',
            'comm_desc' => 'Uraian Lama',
        ]);

        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_audit_fix_' . uniqid('', true);
        File::ensureDirectoryExists($tmpDir);

        try {
            // 1. Snapshot master_hs.json parsial (tidak menyertakan sektor, oilgrp_code, oilgrp_desc, bec_code, bec_desc)
            $hsSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_hs.json';
            File::put($hsSnap, json_encode([
                ['hs_code' => '03022900', 'comm_desc' => 'Ikan Segar Baru'],
            ], JSON_PRETTY_PRINT));

            $syncService->syncAll(['master_hs' => $hsSnap]);

            $hsRow = DB::table('master_hs')->where('hs_code', '03022900')->first();
            $this->assertSame('Ikan Segar Baru', $hsRow->comm_desc);
            $this->assertSame('PERTANIAN', $hsRow->sektor);
            $this->assertSame(1, (int) $hsRow->sektor_code);
            $this->assertSame(0, (int) $hsRow->oilgrp_code);
            $this->assertSame('NON MIGAS', $hsRow->oilgrp_desc);
            $this->assertSame('112', $hsRow->bec_code);
            $this->assertSame('Barang Konsumsi', $hsRow->bec_desc);

            // 2. Kode kabupaten/kota tidak dikenal pada master_pelabuhan.json wajib ditolak
            $badPortUnknownKab = $tmpDir . DIRECTORY_SEPARATOR . 'pel_unknown_kab.json';
            File::put($badPortUnknownKab, json_encode([
                ['kode_pelabuhan' => '99999', 'kode_kabkota' => '9999', 'nama_pelabuhan' => 'Pelabuhan Asing'],
            ], JSON_PRETTY_PRINT));

            try {
                $syncService->syncAll(['master_pelabuhan' => $badPortUnknownKab]);
                $this->fail('Kode kabupaten/kota tidak dikenal wajib ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('baris #1', $e->getMessage());
                $this->assertStringContainsString('9999', $e->getMessage());
            }
            $this->assertSame(0, DB::table('master_pelabuhan')->count());

            // 3. Kode kabupaten/kota kosong pada master_pelabuhan.json juga wajib ditolak (tanpa fallback Pekanbaru 1471)
            $badPortEmptyKab = $tmpDir . DIRECTORY_SEPARATOR . 'pel_empty_kab.json';
            File::put($badPortEmptyKab, json_encode([
                ['kode_pelabuhan' => '14225', 'kode_kabkota' => '', 'nama_pelabuhan' => 'Dumai'],
            ], JSON_PRETTY_PRINT));

            try {
                $syncService->syncAll(['master_pelabuhan' => $badPortEmptyKab]);
                $this->fail('Kode kabupaten/kota kosong wajib ditolak tanpa relasi fiktif.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('baris #1', $e->getMessage());
                $this->assertStringContainsString('14225', $e->getMessage());
            }
            $this->assertSame(0, DB::table('master_pelabuhan')->count());

            // 4. Kode provinsi kosong pada master_provinsi.json wajib ditolak (bukan menjadi '00')
            $badProv = $tmpDir . DIRECTORY_SEPARATOR . 'prov_empty.json';
            File::put($badProv, json_encode([
                ['kode_provinsi' => '', 'nama_provinsi' => 'Provinsi Tanpa Kode'],
            ], JSON_PRETTY_PRINT));

            try {
                $syncService->syncAll(['master_provinsi' => $badProv]);
                $this->fail('Kode provinsi kosong wajib ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('baris #1', $e->getMessage());
                $this->assertStringContainsString('kosong', $e->getMessage());
            }
            $this->assertFalse(DB::table('master_provinsi')->where('kode_provinsi', '00')->exists());

            // 5. Baris negara invalid pada master_negara.json wajib menggagalkan seluruh sinkronisasi negara sebelum mutasi
            $negBeforeCount = DB::table('master_negara')->count();
            $badNeg = $tmpDir . DIRECTORY_SEPARATOR . 'neg_invalid.json';
            File::put($badNeg, json_encode([
                ['kode_negara' => '998', 'nama_negara' => 'Negara Valid Pertama', 'nation' => 'NV'],
                ['kode_negara' => 'ABC', 'nama_negara' => 'Negara Kode Rusak', 'nation' => 'XX'],
            ], JSON_PRETTY_PRINT));

            try {
                $syncService->syncAll(['master_negara' => $badNeg]);
                $this->fail('Baris negara invalid wajib ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('baris #2', $e->getMessage());
                $this->assertStringContainsString('ABC', $e->getMessage());
            }
            $this->assertSame($negBeforeCount, DB::table('master_negara')->count());
            $this->assertFalse(DB::table('master_negara')->where('kode_negara', '998')->exists());
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_sync_preserves_existing_hs_attributes_transactions_batches_and_activity_logs(): void
    {
        (new RoleSeeder())->run();
        (new SuperAdminSeeder())->run();

        $syncService = app(MasterDataSyncService::class);
        $syncService->syncAll();

        $adminId = (int) DB::table('users')->where('username', 'admin_sidatex')->value('id');
        $riauProvId = (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id');
        $dumaiKabId = (int) DB::table('master_kabkota')->where('kode_kabkota', '1473')->value('kabkota_id');
        $negaraId = (int) DB::table('master_negara')->where('kode_negara', '124')->value('negara_id');

        // Simulasikan baris master_hs yang sudah punya atribut klasifikasi lengkap
        DB::table('master_hs')->where('hs_code', '03022900')->update([
            'sektor' => 'PERTANIAN',
            'sektor_code' => 1,
            'oilgrp_code' => 0,
            'oilgrp_desc' => 'NON MIGAS',
            'bec_code' => '112',
            'bec_desc' => 'Barang Konsumsi',
            'comm_desc' => 'Ikan Segar Pilihan',
        ]);
        $hsId = (int) DB::table('master_hs')->where('hs_code', '03022900')->value('hs_id');

        $pelId = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $dumaiKabId,
            'kode_pelabuhan' => '14225',
            'un_locode' => 'IDDUM',
            'kode_kab' => '1473',
            'nama_pelabuhan' => 'Dumai',
        ]);

        $batchRilisId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'existing_rilis.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '09',
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => '0.50',
            'status' => 'RILIS',
            'uploaded_by' => $adminId,
            'uploaded_at' => now(),
            'released_by' => $adminId,
            'released_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchRilisId,
            'hs_id' => $hsId,
            'negara_id' => $negaraId,
            'provinsi_id' => $riauProvId,
            'kabkota_id' => $dumaiKabId,
            'provorig' => '1473',
            'pelabuhan_id' => $pelId,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '09',
            'tahun' => '2026',
            'berat' => '12500.500000',
            'nilai' => '98000.250000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('activity_logs')->insert([
            'user_id' => $adminId,
            'aktivitas' => 'Baseline Audit Log',
            'modul' => 'Upload Data',
            'deskripsi' => 'Log eksisting sebelum sinkronisasi master',
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $txBefore = DB::table('distribusi_transactions')->first();
        $batchBefore = DB::table('data_batches')->where('batch_id', $batchRilisId)->first();

        // Jalankan sinkronisasi ulang dua kali
        $syncService->syncAll();
        $syncService->syncAll();

        // Atribut klasifikasi rinci master_hs tidak tertimpa menjadi null
        $hsAfter = DB::table('master_hs')->where('hs_id', $hsId)->first();
        $this->assertSame('PERTANIAN', $hsAfter->sektor);
        $this->assertSame(0, (int) $hsAfter->oilgrp_code);
        $this->assertSame('NON MIGAS', $hsAfter->oilgrp_desc);
        $this->assertSame('Barang Konsumsi', $hsAfter->bec_desc);
        $this->assertSame('Ikan Segar Pilihan', $hsAfter->comm_desc);

        // Pelabuhan eksisting tetap aman
        $this->assertSame(1, DB::table('master_pelabuhan')->count());

        // Transaksi, batch, status rilis, dan activity_logs tetap utuh 100%
        $txAfter = DB::table('distribusi_transactions')->first();
        $batchAfter = DB::table('data_batches')->where('batch_id', $batchRilisId)->first();
        $this->assertSame(1, DB::table('data_batches')->count());
        $this->assertSame($batchBefore->status, $batchAfter->status);
        $this->assertSame('RILIS', $batchAfter->status);
        $this->assertSame(1, DB::table('distribusi_transactions')->count());
        $this->assertEquals($txBefore->nilai, $txAfter->nilai);
        $this->assertEquals($txBefore->berat, $txAfter->berat);
        $this->assertSame(1, DB::table('activity_logs')->count());
    }

    public function test_snapshot_json_import_handles_foreign_keys_and_export_snapshot_excludes_operational_data(): void
    {
        (new RoleSeeder())->run();
        (new SuperAdminSeeder())->run();

        $syncService = app(MasterDataSyncService::class);
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_master_snap_' . uniqid('', true);
        File::ensureDirectoryExists($tmpDir);

        try {
            $pelSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json';
            File::put($pelSnap, json_encode([
                ['kode_pelabuhan' => '14225', 'un_locode' => 'IDDUM', 'kode_kabkota' => '1472', 'nama_pelabuhan' => 'Dumai'],
                ['kode_pelabuhan' => '14261', 'un_locode' => 'IDPKU', 'kode_kabkota' => '1471', 'nama_pelabuhan' => 'Pekanbaru'],
            ], JSON_PRETTY_PRINT));

            $negSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_negara.json';
            File::put($negSnap, json_encode([
                ['kode_negara' => '124', 'kode_2' => 'MY', 'nama_negara' => 'Malaysia', 'nation' => 'my'],
                ['kode_negara' => '122', 'kode_2' => 'SG', 'nama_negara' => 'Singapura', 'nation' => 'sg'],
                ['kode_negara' => '111', 'kode_2' => 'JP', 'nama_negara' => 'Jepang', 'nation' => 'jp'],
            ], JSON_PRETTY_PRINT));

            $overrides = [
                'master_pelabuhan' => $pelSnap,
                'master_negara' => $negSnap,
            ];

            $syncService->syncAll($overrides);
            $syncService->syncAll($overrides);

            // Verifikasi FK kabkota_id pada master_pelabuhan (termasuk alias 1472 -> 1473)
            $dumaiKabId = (int) DB::table('master_kabkota')->where('kode_kabkota', '1473')->value('kabkota_id');
            $pkuKabId = (int) DB::table('master_kabkota')->where('kode_kabkota', '1471')->value('kabkota_id');

            $dumaiPort = DB::table('master_pelabuhan')->where('kode_pelabuhan', '14225')->first();
            $pkuPort = DB::table('master_pelabuhan')->where('kode_pelabuhan', '14261')->first();
            $this->assertNotNull($dumaiPort);
            $this->assertNotNull($pkuPort);
            $this->assertSame($dumaiKabId, (int) $dumaiPort->kabkota_id);
            $this->assertSame($pkuKabId, (int) $pkuPort->kabkota_id);
            $this->assertSame(2, DB::table('master_pelabuhan')->count());

            // Verifikasi normalisasi nation uppercase dari snapshot JSON negara
            $jp = DB::table('master_negara')->where('kode_negara', '111')->first();
            $this->assertNotNull($jp);
            $this->assertSame('JP', $jp->nation);

            // Verifikasi sidatex:export-master-snapshot hanya mengekspor tabel master
            $exportDir = $tmpDir . DIRECTORY_SEPARATOR . 'exported';
            Artisan::call('sidatex:export-master-snapshot', ['--output-dir' => $exportDir]);

            $this->assertFileExists($exportDir . DIRECTORY_SEPARATOR . 'master_provinsi.json');
            $this->assertFileExists($exportDir . DIRECTORY_SEPARATOR . 'master_kabkota.json');
            $this->assertFileExists($exportDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json');
            $this->assertFileExists($exportDir . DIRECTORY_SEPARATOR . 'master_wilayah_bps.json');
            $this->assertFileExists($exportDir . DIRECTORY_SEPARATOR . 'master_negara.json');
            $this->assertFileExists($exportDir . DIRECTORY_SEPARATOR . 'master_hs.json');
            $this->assertFileDoesNotExist($exportDir . DIRECTORY_SEPARATOR . 'users.json');
            $this->assertFileDoesNotExist($exportDir . DIRECTORY_SEPARATOR . 'data_batches.json');

            // Verifikasi DBF Distribusi Ekspor tervalidasi VALID dengan HS 8-digit, negara 3-digit & ISO 2-huruf, serta pelabuhan snapshot
            $tmpDbf = $tmpDir . DIRECTORY_SEPARATOR . 'dist_ekspor_sync_check.dbf';
            $this->createSyntheticDbf(
                $tmpDbf,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
                    ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 5],
                    ['name' => 'NETTO', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                    ['name' => 'FOB', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                ],
                [
                    // Cocok via kode_negara 124 (MY) & kode_pelabuhan 14225
                    ['YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03022900', 'PEL_MUAT' => 'IDDUM', 'PROVPOD' => '14', 'PROVORIG' => '1473', 'NGRTUJUAN' => 'MY', 'NEGARA' => '124', 'PELABUHAN' => '14225', 'NETTO' => '12600.000000', 'FOB' => '5906.533800'],
                    // Cocok via ISO 2-huruf SG (NEGARA dikosongkan) & UN/LOCODE IDPKU
                    ['YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03024900', 'PEL_MUAT' => 'IDPKU', 'PROVPOD' => '14', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'SG', 'NEGARA' => '', 'PELABUHAN' => '', 'NETTO' => '900.000000', 'FOB' => '1647.000000'],
                ]
            );

            $preview = app(\App\Services\BrsDataProcessingService::class)
                ->generatePreview($tmpDbf, 'dist_ekspor_sync_check.dbf', 'distribusi', 'ekspor', 10);

            $this->assertSame(2, $preview['meta']['total_baris']);
            $this->assertSame([], $preview['errors']);
            $this->assertSame(2, $preview['meta']['baris_valid']);
            $this->assertSame(0, $preview['meta']['baris_invalid']);
            $this->assertSame('7553.533800', $preview['kpi']['total_nilai_usd']);
            $this->assertSame('13500.000000', $preview['kpi']['total_berat_kg']);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_export_master_snapshot_includes_all_stage1_columns_and_excludes_operational_data(): void
    {
        (new RoleSeeder())->run();
        (new SuperAdminSeeder())->run();

        $adminId = (int) DB::table('users')->where('username', 'admin_sidatex')->value('id');
        $riauProvId = (int) DB::table('master_provinsi')->insertGetId([
            'kode_provinsi' => '14',
            'nama_provinsi' => 'Riau',
        ]);
        DB::table('master_provinsi')->insert([
            'kode_provinsi' => '11',
            'nama_provinsi' => 'Aceh',
        ]);
        $siakKabId = (int) DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $riauProvId,
            'kode_kabkota' => '1405',
            'nama_kabkota' => 'Kab. Siak',
        ]);

        // Pelabuhan Riau (dengan kabkota_id) dan Pelabuhan Nasional (kabkota_id NULL)
        DB::table('master_pelabuhan')->insert([
            [
                'kabkota_id' => $siakKabId,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '278',
                'kode_bps_5' => '14278',
                'kode_bps_3' => '278',
                'un_locode' => 'IDPWG',
                'kode_kab' => '05',
                'moda' => '1',
                'nama_pelabuhan' => 'Perawang, Sumatra',
            ],
            [
                'kabkota_id' => null,
                'kode_provinsi' => '11',
                'kode_pelabuhan' => '001',
                'kode_bps_5' => '11001',
                'kode_bps_3' => '001',
                'un_locode' => 'IDLSX',
                'kode_kab' => '00',
                'moda' => '1',
                'nama_pelabuhan' => 'Lhokseumawe',
            ],
        ]);

        $negaraId = (int) DB::table('master_negara')->insertGetId([
            'kode_negara' => '124',
            'kode_2' => 'MY',
            'nama_negara' => 'Malaysia',
            'nation' => 'MALAYSIA',
        ]);

        DB::table('master_hs')->insert([
            'hs_code' => '010000',
            'is_placeholder' => true,
            'hs2' => '01',
            'hs2_desc' => 'Binatang Hidup',
            'hs17' => null,
            'sektor' => null,
            'bec_desc' => null,
            'oilgrp_desc' => null,
            'comm_desc' => null,
        ]);

        $hsId = (int) DB::table('master_hs')->insertGetId([
            'hs_code' => '15119090',
            'is_placeholder' => false,
            'hs2' => '15',
            'hs2_desc' => 'Lemak & Minyak Hewan/Nabati',
            'hs17' => '15119090',
            'sektor' => 'INDUSTRI PENGOLAHAN',
            'bec_desc' => 'Bahan Baku/Penolong',
            'oilgrp_desc' => 'NON MIGAS',
            'comm_desc' => 'Minyak Kelapa Sawit Olahan',
        ]);

        DB::table('master_wilayah_bps')->insert([
            'kode_wilayah' => '1405',
            'nama_wilayah' => 'Kab. Siak',
            'level' => 2,
            'kode_provinsi' => '14',
            'is_riau' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Data operasional tidak boleh ikut terekspor
        $batchId = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => 'operasional.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '10',
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => '0.10',
            'status' => 'RILIS',
            'uploaded_by' => $adminId,
            'uploaded_at' => now(),
            'released_by' => $adminId,
            'released_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pelId = (int) DB::table('master_pelabuhan')->where('un_locode', 'IDPWG')->value('pelabuhan_id');
        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => $hsId,
            'negara_id' => $negaraId,
            'provinsi_id' => $riauProvId,
            'kabkota_id' => $siakKabId,
            'provorig' => '1405',
            'pelabuhan_id' => $pelId,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '10',
            'tahun' => '2026',
            'berat' => '1000.000000',
            'nilai' => '2500.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('activity_logs')->insert([
            'user_id' => $adminId,
            'aktivitas' => 'Operasional',
            'modul' => 'Upload',
            'deskripsi' => 'Log operasional',
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $exportDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_export_stage1_' . uniqid('', true);
        File::ensureDirectoryExists($exportDir);

        try {
            Artisan::call('sidatex:export-master-snapshot', ['--output-dir' => $exportDir]);

            // Pastikan data operasional tidak diekspor
            foreach (['users.json', 'data_batches.json', 'distribusi_transactions.json', 'neraca_transactions.json', 'activity_logs.json', 'comments.json', 'trash.json'] as $forbidden) {
                $this->assertFileDoesNotExist($exportDir . DIRECTORY_SEPARATOR . $forbidden);
            }

            $ports = json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json'), true);
            $this->assertCount(2, $ports);
            $portsByLocode = collect($ports)->keyBy('un_locode');

            $this->assertSame('14', $portsByLocode['IDPWG']['kode_provinsi']);
            $this->assertSame('14278', $portsByLocode['IDPWG']['kode_bps_5']);
            $this->assertSame('278', $portsByLocode['IDPWG']['kode_bps_3']);
            $this->assertSame('05', $portsByLocode['IDPWG']['kode_kab']);
            $this->assertSame('1', $portsByLocode['IDPWG']['moda']);
            $this->assertArrayNotHasKey('kabkota_id', $portsByLocode['IDPWG']);
            $this->assertArrayNotHasKey('pelabuhan_id', $portsByLocode['IDPWG']);
            $this->assertSame('1405', $portsByLocode['IDPWG']['kode_kabkota']);

            $this->assertArrayNotHasKey('kabkota_id', $portsByLocode['IDLSX']);
            $this->assertArrayNotHasKey('pelabuhan_id', $portsByLocode['IDLSX']);
            $this->assertNull($portsByLocode['IDLSX']['kode_kabkota']);
            $this->assertSame('11', $portsByLocode['IDLSX']['kode_provinsi']);
            $this->assertSame('11001', $portsByLocode['IDLSX']['kode_bps_5']);
            $this->assertSame('001', $portsByLocode['IDLSX']['kode_bps_3']);
            $this->assertSame('00', $portsByLocode['IDLSX']['kode_kab']);
            $this->assertSame('1', $portsByLocode['IDLSX']['moda']);
            $this->assertSame('Lhokseumawe', $portsByLocode['IDLSX']['nama_pelabuhan']);

            $provRows = json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_provinsi.json'), true);
            $this->assertArrayNotHasKey('provinsi_id', $provRows[0]);
            $kabRows = json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_kabkota.json'), true);
            $this->assertArrayNotHasKey('kabkota_id', $kabRows[0]);
            $this->assertArrayNotHasKey('provinsi_id', $kabRows[0]);

            $countries = json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_negara.json'), true);
            $this->assertCount(1, $countries);
            $this->assertArrayNotHasKey('negara_id', $countries[0]);
            $this->assertSame('124', $countries[0]['kode_negara']);
            $this->assertSame('MY', $countries[0]['kode_2']);
            $this->assertSame('MALAYSIA', $countries[0]['nation']);
            $this->assertSame('Malaysia', $countries[0]['nama_negara']);

            $hsRows = collect(json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_hs.json'), true))->keyBy('hs_code');
            $this->assertArrayNotHasKey('hs_id', $hsRows['010000']);
            $this->assertTrue($hsRows['010000']['is_placeholder']);
            $this->assertFalse($hsRows['15119090']['is_placeholder']);
            $this->assertSame('15', $hsRows['15119090']['hs2']);
            $this->assertSame('15119090', $hsRows['15119090']['hs17']);
            $this->assertSame('INDUSTRI PENGOLAHAN', $hsRows['15119090']['sektor']);
            $this->assertSame('Bahan Baku/Penolong', $hsRows['15119090']['bec_desc']);
            $this->assertSame('NON MIGAS', $hsRows['15119090']['oilgrp_desc']);
            $this->assertSame('Minyak Kelapa Sawit Olahan', $hsRows['15119090']['comm_desc']);

            $wilayahRows = collect(json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_wilayah_bps.json'), true))
                ->keyBy('kode_wilayah');
            $this->assertTrue($wilayahRows->has('1400'));
            $this->assertTrue($wilayahRows->has('1405'));
            $this->assertSame('1405', $wilayahRows['1405']['kode_wilayah']);
            $this->assertSame('Kab. Siak', $wilayahRows['1405']['nama_wilayah']);
            $this->assertSame(2, $wilayahRows['1405']['level']);
            $this->assertSame('14', $wilayahRows['1405']['kode_provinsi']);
            $this->assertTrue($wilayahRows['1405']['is_riau']);
        } finally {
            File::deleteDirectory($exportDir);
        }
    }

    public function test_sync_supports_null_kabkota_ports_separates_14278_idper_idpwg_preserves_keys_and_is_idempotent(): void
    {
        (new RoleSeeder())->run();
        (new SuperAdminSeeder())->run();

        $syncService = app(MasterDataSyncService::class);
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_ports_sync_' . uniqid('', true);
        File::ensureDirectoryExists($tmpDir);

        try {
            // Seed provinsi + kabkota terlebih dahulu
            $emptySnap = $tmpDir . DIRECTORY_SEPARATOR . 'empty.json';
            File::put($emptySnap, json_encode([], JSON_PRETTY_PRINT));
            $negSeedSnap = $tmpDir . DIRECTORY_SEPARATOR . 'neg_seed.json';
            File::put($negSeedSnap, json_encode([
                ['kode_negara' => '124', 'kode_2' => 'MY', 'nama_negara' => 'Malaysia', 'nation' => 'MALAYSIA'],
            ], JSON_PRETTY_PRINT));
            $syncService->syncAll(['master_negara' => $negSeedSnap]);

            $adminId = (int) DB::table('users')->where('username', 'admin_sidatex')->value('id');
            $riauProvId = (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id');
            $dumaiKabId = (int) DB::table('master_kabkota')->where('kode_kabkota', '1473')->value('kabkota_id');
            $negaraId = (int) DB::table('master_negara')->where('kode_negara', '124')->value('negara_id');
            $hsId = (int) DB::table('master_hs')->where('hs_code', '03022900')->value('hs_id');

            // Pelabuhan eksisting yang sudah direferensikan transaksi RILIS (belum punya UN/LOCODE)
            $dumaiExistingId = (int) DB::table('master_pelabuhan')->insertGetId([
                'kabkota_id' => $dumaiKabId,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '225',
                'kode_bps_5' => '14225',
                'kode_bps_3' => '225',
                'un_locode' => null,
                'kode_kab' => '73',
                'moda' => '1',
                'nama_pelabuhan' => 'Dumai',
            ]);

            // Pelabuhan eksisting di luar snapshot harus tetap dipertahankan (tidak boleh dihapus)
            $extraPortId = (int) DB::table('master_pelabuhan')->insertGetId([
                'kabkota_id' => $dumaiKabId,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '991',
                'kode_bps_5' => '14991',
                'kode_bps_3' => '991',
                'un_locode' => 'IDEXT',
                'kode_kab' => '73',
                'moda' => '1',
                'nama_pelabuhan' => 'Pelabuhan Eksisting Non-Snapshot',
            ]);

            $batchRilisId = (int) DB::table('data_batches')->insertGetId([
                'nama_file' => 'rilis_port_pk.dbf',
                'jenis_data' => 'Ekspor',
                'periode_tahun' => '2026',
                'periode_bulan' => '10',
                'tipe_sumber' => 'distribusi',
                'ukuran_file' => '0.20',
                'status' => 'RILIS',
                'uploaded_by' => $adminId,
                'uploaded_at' => now(),
                'released_by' => $adminId,
                'released_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('distribusi_transactions')->insert([
                'batch_id' => $batchRilisId,
                'hs_id' => $hsId,
                'negara_id' => $negaraId,
                'provinsi_id' => $riauProvId,
                'kabkota_id' => $dumaiKabId,
                'provorig' => '1473',
                'pelabuhan_id' => $dumaiExistingId,
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '10',
                'tahun' => '2026',
                'berat' => '5000.000000',
                'nilai' => '15000.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $pelSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json';
            File::put($pelSnap, json_encode([
                // 1. Pelabuhan nasional dengan kabkota_id NULL
                [
                    'kode_pelabuhan' => '001',
                    'kode_provinsi' => '11',
                    'kode_bps_5' => '11001',
                    'kode_bps_3' => '001',
                    'un_locode' => 'IDLSX',
                    'kode_kab' => '00',
                    'moda' => '1',
                    'kabkota_id' => null,
                    'kode_kabkota' => null,
                    'nama_pelabuhan' => 'Lhokseumawe',
                ],
                // 2. Kasus khusus kode BPS 14278: IDPER (Perawang) dan IDPWG (Perawang, Sumatra) harus terpisah
                [
                    'kode_pelabuhan' => '14278',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14278',
                    'kode_bps_3' => '278',
                    'un_locode' => 'IDPER',
                    'kode_kab' => '05',
                    'moda' => '1',
                    'kode_kabkota' => '1405',
                    'nama_pelabuhan' => 'Perawang',
                ],
                [
                    'kode_pelabuhan' => '14278',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14278',
                    'kode_bps_3' => '278',
                    'un_locode' => 'IDPWG',
                    'kode_kab' => '05',
                    'moda' => '1',
                    'kode_kabkota' => '1405',
                    'nama_pelabuhan' => 'Perawang, Sumatra',
                ],
                // 3. Pemutakhiran pelabuhan eksisting Dumai dengan UN/LOCODE tanpa mengubah pelabuhan_id
                [
                    'kode_pelabuhan' => '225',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14225',
                    'kode_bps_3' => '225',
                    'un_locode' => 'IDDUM',
                    'kode_kab' => '73',
                    'moda' => '1',
                    'kode_kabkota' => '1473',
                    'nama_pelabuhan' => 'Dumai',
                ],
            ], JSON_PRETTY_PRINT));

            $overrides = [
                'master_pelabuhan' => $pelSnap,
                'master_negara' => $negSeedSnap,
            ];

            // Sinkronisasi dua kali berturut-turut harus idempoten
            $syncService->syncAll($overrides);
            $syncService->syncAll($overrides);

            $this->assertSame(12, DB::table('master_kabkota')->count(), 'Tidak boleh membuat kabupaten/kota fiktif.');
            $this->assertSame(5, DB::table('master_pelabuhan')->count(), 'Harus berisi 2 eksisting + 3 baru tanpa duplikasi.');

            $lhok = DB::table('master_pelabuhan')->where('un_locode', 'IDLSX')->first();
            $this->assertNotNull($lhok);
            $this->assertNull($lhok->kabkota_id);
            $this->assertSame('11', $lhok->kode_provinsi);
            $this->assertSame('11001', $lhok->kode_bps_5);
            $this->assertSame('001', $lhok->kode_bps_3);
            $this->assertSame('1', $lhok->moda);

            $idper = DB::table('master_pelabuhan')->where('un_locode', 'IDPER')->first();
            $idpwg = DB::table('master_pelabuhan')->where('un_locode', 'IDPWG')->first();
            $this->assertNotNull($idper);
            $this->assertNotNull($idpwg);
            $this->assertNotSame($idper->pelabuhan_id, $idpwg->pelabuhan_id);
            $this->assertSame('Perawang', $idper->nama_pelabuhan);
            $this->assertSame('Perawang, Sumatra', $idpwg->nama_pelabuhan);
            $this->assertSame('14278', $idper->kode_bps_5);
            $this->assertSame('14278', $idpwg->kode_bps_5);

            // Primary key pelabuhan Dumai tetap dan menerima un_locode IDDUM
            $dumaiAfter = DB::table('master_pelabuhan')->where('pelabuhan_id', $dumaiExistingId)->first();
            $this->assertNotNull($dumaiAfter);
            $this->assertSame('IDDUM', $dumaiAfter->un_locode);

            // Pelabuhan eksisting di luar snapshot tetap ada
            $this->assertTrue(DB::table('master_pelabuhan')->where('pelabuhan_id', $extraPortId)->exists());

            // Transaksi dan status batch RILIS tidak berubah
            $txAfter = DB::table('distribusi_transactions')->first();
            $this->assertSame($dumaiExistingId, (int) $txAfter->pelabuhan_id);
            $this->assertEquals(15000.0, (float) $txAfter->nilai);
            $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $batchRilisId)->value('status'));
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_sync_imports_country_kode2_all_hs_attributes_protects_hs_from_null_and_rolls_back_port_failure(): void
    {
        $syncService = app(MasterDataSyncService::class);
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_full_attrs_' . uniqid('', true);
        File::ensureDirectoryExists($tmpDir);

        try {
            $negSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_negara.json';
            File::put($negSnap, json_encode([
                ['kode_negara' => '124', 'kode_2' => 'MY', 'nama_negara' => 'Malaysia', 'nation' => 'MALAYSIA'],
                ['kode_negara' => '116', 'kode_2' => 'CN', 'nama_negara' => 'Tiongkok', 'nation' => 'CHINA'],
            ], JSON_PRETTY_PRINT));

            $hsFullSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_hs_full.json';
            File::put($hsFullSnap, json_encode([
                [
                    'hs_code' => '15119090',
                    'hs2' => '15',
                    'hs2_desc' => 'Lemak & Minyak Hewan/Nabati',
                    'hs17' => '15119090',
                    'sektor' => 'INDUSTRI PENGOLAHAN',
                    'sektor_code' => 2,
                    'bec_desc' => 'Bahan Baku/Penolong',
                    'oilgrp_code' => 0,
                    'oilgrp_desc' => 'NON MIGAS',
                    'comm_desc' => 'Minyak Sawit Olahan',
                    'is_placeholder' => false,
                ],
                [
                    'hs_code' => '150000',
                    'hs2' => '15',
                    'hs2_desc' => 'Lemak & Minyak Hewan/Nabati',
                    'is_placeholder' => true,
                ],
            ], JSON_PRETTY_PRINT));

            $syncService->syncAll([
                'master_negara' => $negSnap,
                'master_hs' => $hsFullSnap,
            ]);

            // Verifikasi kode_2 negara terimpor penuh
            $cn = DB::table('master_negara')->where('kode_negara', '116')->first();
            $this->assertNotNull($cn);
            $this->assertSame('CN', $cn->kode_2);
            $this->assertSame('CHINA', $cn->nation);

            // Verifikasi seluruh atribut HS terimpor penuh
            $hs = DB::table('master_hs')->where('hs_code', '15119090')->first();
            $this->assertNotNull($hs);
            $this->assertSame('INDUSTRI PENGOLAHAN', $hs->sektor);
            $this->assertSame('Bahan Baku/Penolong', $hs->bec_desc);
            $this->assertSame('NON MIGAS', $hs->oilgrp_desc);
            $this->assertSame('Minyak Sawit Olahan', $hs->comm_desc);
            $this->assertSame('15119090', $hs->hs17);
            $this->assertSame(0, (int) $hs->is_placeholder);

            $placeholder = DB::table('master_hs')->where('hs_code', '150000')->first();
            $this->assertNotNull($placeholder);
            $this->assertSame(1, (int) $placeholder->is_placeholder);

            // Snapshot HS berikutnya berisi null eksplisit pada kolom klasifikasi tidak boleh menimpa atribut non-null eksisting
            $hsNullSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_hs_nulls.json';
            File::put($hsNullSnap, json_encode([
                [
                    'hs_code' => '15119090',
                    'hs2' => '15',
                    'hs2_desc' => 'Lemak & Minyak Hewan/Nabati',
                    'hs17' => null,
                    'sektor' => null,
                    'bec_desc' => null,
                    'oilgrp_desc' => null,
                    'comm_desc' => null,
                    'is_placeholder' => false,
                ],
            ], JSON_PRETTY_PRINT));

            $syncService->syncAll([
                'master_negara' => $negSnap,
                'master_hs' => $hsNullSnap,
            ]);

            $hsAfterNull = DB::table('master_hs')->where('hs_code', '15119090')->first();
            $this->assertSame('INDUSTRI PENGOLAHAN', $hsAfterNull->sektor);
            $this->assertSame('Bahan Baku/Penolong', $hsAfterNull->bec_desc);
            $this->assertSame('NON MIGAS', $hsAfterNull->oilgrp_desc);
            $this->assertSame('Minyak Sawit Olahan', $hsAfterNull->comm_desc);
            $this->assertSame('15119090', $hsAfterNull->hs17);

            // Kegagalan di tengah import master_pelabuhan wajib menyebabkan rollback atomik
            $pelRollbackSnap = $tmpDir . DIRECTORY_SEPARATOR . 'pel_rollback.json';
            File::put($pelRollbackSnap, json_encode([
                [
                    'kode_pelabuhan' => '14225',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14225',
                    'kode_bps_3' => '225',
                    'un_locode' => 'IDDUM',
                    'kode_kabkota' => '1473',
                    'nama_pelabuhan' => 'Dumai',
                ],
                [
                    'kode_pelabuhan' => '14277',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14277',
                    'kode_bps_3' => '277',
                    'un_locode' => 'IDBUN',
                    'kode_kabkota' => '1405',
                    'nama_pelabuhan' => 'Buatan',
                ],
            ], JSON_PRETTY_PRINT));

            $pdo = DB::connection()->getPdo();
            $pdo->exec("
                CREATE TRIGGER test_abort_pelabuhan_second_row
                BEFORE INSERT ON master_pelabuhan
                WHEN (SELECT COUNT(*) FROM master_pelabuhan) >= 1
                BEGIN
                    SELECT RAISE(ABORT, 'Simulated mid-batch failure on master_pelabuhan');
                END;
            ");

            try {
                $threw = false;
                try {
                    $syncService->syncAll([
                        'master_negara' => $negSnap,
                        'master_pelabuhan' => $pelRollbackSnap,
                    ]);
                } catch (\Throwable $e) {
                    $threw = true;
                    $this->assertStringContainsString('Simulated mid-batch failure on master_pelabuhan', $e->getMessage());
                }

                $this->assertTrue($threw);
                $this->assertSame(0, DB::table('master_pelabuhan')->count(), 'Baris pertama master_pelabuhan wajib di-rollback saat baris kedua gagal.');
            } finally {
                $pdo->exec('DROP TRIGGER IF EXISTS test_abort_pelabuhan_second_row');
            }
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_cross_database_import_re_resolves_kabkota_id_by_kode_kabkota_and_preserves_port_fks(): void
    {
        (new RoleSeeder())->run();
        (new SuperAdminSeeder())->run();

        $syncService = app(MasterDataSyncService::class);
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_cross_db_fk_' . uniqid('', true);
        File::ensureDirectoryExists($tmpDir);

        try {
            // Simulasikan database tujuan dengan urutan primary key master_kabkota yang berbeda dari database sumber
            $riauProvId = (int) DB::table('master_provinsi')->insertGetId([
                'kode_provinsi' => '14',
                'nama_provinsi' => 'Riau',
            ]);
            DB::table('master_provinsi')->insert([
                'kode_provinsi' => '31',
                'nama_provinsi' => 'DKI Jakarta',
            ]);

            // Sengaja sisipkan urutan berbeda: 1471 mendapat ID 1, 1405 mendapat ID 2, 1473 mendapat ID 3
            $pekanbaruId = (int) DB::table('master_kabkota')->insertGetId([
                'provinsi_id' => $riauProvId,
                'kode_kabkota' => '1471',
                'nama_kabkota' => 'Kota Pekanbaru',
            ]);
            $siakId = (int) DB::table('master_kabkota')->insertGetId([
                'provinsi_id' => $riauProvId,
                'kode_kabkota' => '1405',
                'nama_kabkota' => 'Kab. Siak',
            ]);
            $dumaiId = (int) DB::table('master_kabkota')->insertGetId([
                'provinsi_id' => $riauProvId,
                'kode_kabkota' => '1473',
                'nama_kabkota' => 'Kota Dumai',
            ]);

            $negSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_negara.json';
            File::put($negSnap, json_encode([
                ['kode_negara' => '124', 'kode_2' => 'MY', 'nama_negara' => 'Malaysia', 'nation' => 'MALAYSIA'],
            ], JSON_PRETTY_PRINT));
            $syncService->syncAll(['master_negara' => $negSnap]);

            $adminId = (int) DB::table('users')->where('username', 'admin_sidatex')->value('id');
            $negaraId = (int) DB::table('master_negara')->where('kode_negara', '124')->value('negara_id');
            $hsId = (int) DB::table('master_hs')->where('hs_code', '03022900')->value('hs_id');

            // Pelabuhan eksisting di DB tujuan (ID 101) yang sudah direferensikan transaksi
            DB::table('master_pelabuhan')->insert([
                'pelabuhan_id' => 101,
                'kabkota_id' => $dumaiId,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '225',
                'kode_bps_5' => '14225',
                'kode_bps_3' => '225',
                'un_locode' => null,
                'kode_kab' => '73',
                'moda' => '1',
                'nama_pelabuhan' => 'Dumai',
            ]);

            $batchId = (int) DB::table('data_batches')->insertGetId([
                'nama_file' => 'cross_db_rilis.dbf',
                'jenis_data' => 'Impor',
                'periode_tahun' => '2026',
                'periode_bulan' => '10',
                'tipe_sumber' => 'distribusi',
                'ukuran_file' => '0.15',
                'status' => 'RILIS',
                'uploaded_by' => $adminId,
                'uploaded_at' => now(),
                'released_by' => $adminId,
                'released_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('distribusi_transactions')->insert([
                'batch_id' => $batchId,
                'hs_id' => $hsId,
                'negara_id' => $negaraId,
                'provinsi_id' => $riauProvId,
                'kabkota_id' => $dumaiId,
                'provorig' => '1473',
                'pelabuhan_id' => 101,
                'jenis_transaksi' => 'Impor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '10',
                'tahun' => '2026',
                'berat' => '2500.000000',
                'nilai' => '9000.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Snapshot dari DB sumber dengan kabkota_id sumber yang bertabrakan/berbeda (mis. Siak 1405 punya kabkota_id = $pekanbaruId di DB sumber!)
            $pelSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json';
            File::put($pelSnap, json_encode([
                [
                    'kode_pelabuhan' => '14278',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14278',
                    'kode_bps_3' => '278',
                    'un_locode' => 'IDPER',
                    'kode_kab' => '05',
                    'moda' => '1',
                    'kabkota_id' => $pekanbaruId, // Sengaja dibuat ID milik Pekanbaru di DB tujuan; wajib diabaikan & resolved ke Siak!
                    'kode_kabkota' => '1405',
                    'nama_pelabuhan' => 'Perawang',
                ],
                [
                    'kode_pelabuhan' => '14278',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14278',
                    'kode_bps_3' => '278',
                    'un_locode' => 'IDPWG',
                    'kode_kab' => '05',
                    'moda' => '1',
                    'kabkota_id' => 9999, // ID fiktif DB sumber; wajib diabaikan & resolved via kode_kabkota '1405'
                    'kode_kabkota' => '1405',
                    'nama_pelabuhan' => 'Perawang, Sumatra',
                ],
                [
                    'kode_pelabuhan' => '225',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14225',
                    'kode_bps_3' => '225',
                    'un_locode' => 'IDDUM',
                    'kode_kab' => '73',
                    'moda' => '1',
                    'kabkota_id' => 8888,
                    'kode_kabkota' => '1473',
                    'nama_pelabuhan' => 'Dumai',
                ],
                [
                    'kode_pelabuhan' => '434',
                    'kode_provinsi' => '31',
                    'kode_bps_5' => '31434',
                    'kode_bps_3' => '434',
                    'un_locode' => 'IDCGK',
                    'kode_kab' => '00',
                    'moda' => '4',
                    'kabkota_id' => null,
                    'kode_kabkota' => '',
                    'nama_pelabuhan' => 'Soekarno-Hatta',
                ],
            ], JSON_PRETTY_PRINT));

            $overrides = [
                'master_negara' => $negSnap,
                'master_pelabuhan' => $pelSnap,
            ];

            // Impor dua kali untuk memastikan idempoten penuh
            $syncService->syncAll($overrides);
            $syncService->syncAll($overrides);

            $this->assertSame(4, DB::table('master_pelabuhan')->count(), 'Tidak boleh terjadi duplikasi pada impor berulang.');

            // Pastikan IDPER & IDPWG terpisah dan mengarah ke kabkota_id Siak di DB tujuan (bukan ID sumber / bukan Pekanbaru)
            $idper = DB::table('master_pelabuhan')->where('un_locode', 'IDPER')->first();
            $idpwg = DB::table('master_pelabuhan')->where('un_locode', 'IDPWG')->first();
            $this->assertNotNull($idper);
            $this->assertNotNull($idpwg);
            $this->assertNotSame($idper->pelabuhan_id, $idpwg->pelabuhan_id);
            $this->assertSame($siakId, (int) $idper->kabkota_id);
            $this->assertSame($siakId, (int) $idpwg->kabkota_id);
            $this->assertNotSame($pekanbaruId, (int) $idper->kabkota_id);

            // Pastikan pelabuhan nasional memiliki kabkota_id = NULL
            $cgk = DB::table('master_pelabuhan')->where('un_locode', 'IDCGK')->first();
            $this->assertNotNull($cgk);
            $this->assertNull($cgk->kabkota_id);
            $this->assertSame('31', $cgk->kode_provinsi);

            // Pastikan ID pelabuhan eksisting (101) dipertahankan dan menerima IDDUM
            $dumai = DB::table('master_pelabuhan')->where('pelabuhan_id', 101)->first();
            $this->assertNotNull($dumai);
            $this->assertSame('IDDUM', $dumai->un_locode);
            $this->assertSame($dumaiId, (int) $dumai->kabkota_id);
            $this->assertSame(101, (int) DB::table('distribusi_transactions')->value('pelabuhan_id'));
            $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $batchId)->value('status'));

            // Tolak snapshot yang hanya mengirim kabkota_id sumber tanpa kode_kabkota atau identitas wilayah resmi
            $unsafeSnap = $tmpDir . DIRECTORY_SEPARATOR . 'unsafe_kabkota_id.json';
            File::put($unsafeSnap, json_encode([
                [
                    'kode_pelabuhan' => '99999',
                    'un_locode' => 'IDXXX',
                    'kabkota_id' => $pekanbaruId,
                    'nama_pelabuhan' => 'Pelabuhan Tanpa Kode Wilayah',
                ],
            ], JSON_PRETTY_PRINT));

            try {
                $syncService->syncAll([
                    'master_negara' => $negSnap,
                    'master_pelabuhan' => $unsafeSnap,
                ]);
                $this->fail('Snapshot dengan kabkota_id mentah tanpa kode_kabkota/identitas wilayah wajib ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('kabkota_id sumber tidak dapat digunakan langsung', $e->getMessage());
            }

            $this->assertFalse(DB::table('master_pelabuhan')->where('un_locode', 'IDXXX')->exists());
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_sync_hs_resolves_placeholders_explicitly_without_misidentifying_hs8_and_preserves_transactions(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        (new RoleSeeder())->run();
        (new SuperAdminSeeder())->run();

        $syncService = app(MasterDataSyncService::class);
        $originalStoragePath = $this->app->storagePath();
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_hs_placeholder_' . uniqid('', true);
        File::ensureDirectoryExists($tmpDir . DIRECTORY_SEPARATOR . 'app');
        File::ensureDirectoryExists($tmpDir . DIRECTORY_SEPARATOR . 'logs');
        $this->app->useStoragePath($tmpDir);

        try {
            $provId = (int) DB::table('master_provinsi')->insertGetId([
                'kode_provinsi' => '14',
                'nama_provinsi' => 'Riau',
            ]);
            $kabId = (int) DB::table('master_kabkota')->insertGetId([
                'provinsi_id' => $provId,
                'kode_kabkota' => '1473',
                'nama_kabkota' => 'Kota Dumai',
            ]);
            $pelId = (int) DB::table('master_pelabuhan')->insertGetId([
                'kabkota_id' => $kabId,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '225',
                'kode_bps_5' => '14225',
                'kode_bps_3' => '225',
                'un_locode' => 'IDDUM',
                'kode_kab' => '73',
                'moda' => '1',
                'nama_pelabuhan' => 'Dumai',
            ]);
            $negaraId = (int) DB::table('master_negara')->insertGetId([
                'kode_negara' => '124',
                'kode_2' => 'MY',
                'nama_negara' => 'Malaysia',
                'nation' => 'MALAYSIA',
            ]);

            // 1. Placeholder HS6 (030000) sudah ada sebelum HS8 dengan hs2 sama ('03')
            $ph03Id = (int) DB::table('master_hs')->insertGetId([
                'hs_code' => '030000',
                'hs2' => '03',
                'hs2_desc' => 'Deskripsi Placeholder Lama',
                'is_placeholder' => false,
            ]);
            $hs03Id = (int) DB::table('master_hs')->insertGetId([
                'hs_code' => '03022900',
                'hs2' => '03',
                'hs2_desc' => 'Ikan dan Udang',
                'sektor' => 'PERTANIAN',
                'sektor_code' => 1,
                'bec_desc' => 'Bahan Baku/Penolong',
                'oilgrp_desc' => 'NON MIGAS',
                'comm_desc' => 'Ikan Segar',
                'hs_desc' => 'Fresh or chilled fish',
                'is_placeholder' => false,
            ]);

            // 2. HS8 (15111000) sudah ada LEBIH DULU tanpa placeholder HS6 ('150000' belum ada -> pemicu bug orderBy hs_id)
            $hs15Id = (int) DB::table('master_hs')->insertGetId([
                'hs_code' => '15111000',
                'hs2' => '15',
                'hs2_desc' => 'Deskripsi HS8 Awal',
                'sektor' => 'INDUSTRI PENGOLAHAN',
                'sektor_code' => 2,
                'bec_desc' => 'Bahan Baku/Penolong',
                'oilgrp_desc' => 'NON MIGAS',
                'comm_desc' => 'Minyak Kelapa Sawit Mentah',
                'hs_desc' => 'Crude palm oil',
                'is_placeholder' => false,
            ]);

            $adminId = (int) DB::table('users')->where('username', 'admin_sidatex')->value('id');
            $batchId = (int) DB::table('data_batches')->insertGetId([
                'nama_file' => 'hs_placeholder_regression.dbf',
                'jenis_data' => 'Ekspor',
                'periode_tahun' => '2026',
                'periode_bulan' => '10',
                'tipe_sumber' => 'distribusi',
                'ukuran_file' => '0.10',
                'status' => 'RILIS',
                'uploaded_by' => $adminId,
                'uploaded_at' => now(),
                'released_by' => $adminId,
                'released_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('distribusi_transactions')->insert([
                'batch_id' => $batchId,
                'hs_id' => $hs15Id,
                'negara_id' => $negaraId,
                'provinsi_id' => $provId,
                'kabkota_id' => $kabId,
                'provorig' => '1473',
                'pelabuhan_id' => $pelId,
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '10',
                'tahun' => '2026',
                'berat' => '1000.000000',
                'nilai' => '3500.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('neraca_transactions')->insert([
                'batch_id' => $batchId,
                'hs_id' => $hs03Id,
                'hs_code_raw' => '03022900',
                'mapping_status' => 'mapped',
                'negara_id' => $negaraId,
                'provinsi_id' => $provId,
                'kabkota_id' => $kabId,
                'pelabuhan_id' => $pelId,
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'neraca',
                'bulan' => '10',
                'tahun' => '2026',
                'berat' => '500.000000',
                'nilai' => '1500.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $negSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_negara.json';
            File::put($negSnap, json_encode([
                ['kode_negara' => '124', 'kode_2' => 'MY', 'nama_negara' => 'Malaysia', 'nation' => 'MALAYSIA'],
            ], JSON_PRETTY_PRINT));

            $pelSnap = $tmpDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json';
            File::put($pelSnap, json_encode([
                [
                    'kode_pelabuhan' => '225',
                    'kode_provinsi' => '14',
                    'kode_bps_5' => '14225',
                    'kode_bps_3' => '225',
                    'un_locode' => 'IDDUM',
                    'kode_kab' => '73',
                    'moda' => '1',
                    'kode_kabkota' => '1473',
                    'nama_pelabuhan' => 'Dumai',
                ],
            ], JSON_PRETTY_PRINT));

            $overrides = [
                'master_negara' => $negSnap,
                'master_pelabuhan' => $pelSnap,
            ];

            // Sinkronisasi pertama dan kedua (harus idempoten)
            $syncService->syncAll($overrides);
            $afterFirst = $this->snapshotMasterCounts();

            $syncService->syncAll($overrides);
            $afterSecond = $this->snapshotMasterCounts();

            $this->assertSame($afterFirst, $afterSecond);
            $this->assertSame(98, DB::table('master_hs')->where('is_placeholder', true)->count());
            $this->assertSame(11555, DB::table('master_hs')->where('is_placeholder', false)->count());
            $this->assertSame(11653, $afterSecond['master_hs']);
            $this->assertSame(11555, $afterSecond['master_hs_mappings']);

            // Placeholder 030000 yang sudah ada diperbarui in-place tanpa duplikasi dan ditandai is_placeholder=true
            $this->assertSame(1, DB::table('master_hs')->where('hs_code', '030000')->count());
            $ph03After = DB::table('master_hs')->where('hs_code', '030000')->first();
            $this->assertSame($ph03Id, (int) $ph03After->hs_id);
            $this->assertSame('03', $ph03After->hs2);
            $this->assertSame('Ikan dan Udang', $ph03After->hs2_desc);
            $this->assertSame(1, (int) $ph03After->is_placeholder);

            // Placeholder 150000 yang tadinya belum ada WAJIB terbuat meski HS8 15111000 sudah ada lebih dulu
            $this->assertSame(1, DB::table('master_hs')->where('hs_code', '150000')->count());
            $ph15After = DB::table('master_hs')->where('hs_code', '150000')->first();
            $this->assertNotNull($ph15After);
            $this->assertNotSame($hs15Id, (int) $ph15After->hs_id);
            $this->assertSame('15', $ph15After->hs2);
            $this->assertSame('Lemak & Minyak Hewan/Nabati', $ph15After->hs2_desc);
            $this->assertSame(1, (int) $ph15After->is_placeholder);

            // Atribut, identitas placeholder=false, PK, dan hs17 pada HS8 tetap utuh
            $hs15After = DB::table('master_hs')->where('hs_code', '15111000')->first();
            $this->assertSame($hs15Id, (int) $hs15After->hs_id);
            $this->assertSame(0, (int) $hs15After->is_placeholder);
            $this->assertSame('15111000', $hs15After->hs17);
            $this->assertSame('INDUSTRI PENGOLAHAN', $hs15After->sektor);
            $this->assertSame('Bahan Baku/Penolong', $hs15After->bec_desc);
            $this->assertSame('NON MIGAS', $hs15After->oilgrp_desc);
            $this->assertSame('Minyak Kelapa Sawit Mentah', $hs15After->comm_desc);
            $this->assertSame('Crude palm oil', $hs15After->hs_desc);

            $hs03After = DB::table('master_hs')->where('hs_code', '03022900')->first();
            $this->assertSame($hs03Id, (int) $hs03After->hs_id);
            $this->assertSame(0, (int) $hs03After->is_placeholder);
            $this->assertSame('03022900', $hs03After->hs17);
            $this->assertSame('PERTANIAN', $hs03After->sektor);
            $this->assertSame('Ikan Segar', $hs03After->comm_desc);

            // Relasi transaksi dan status batch RILIS tetap utuh
            $this->assertSame($hs15Id, (int) DB::table('distribusi_transactions')->value('hs_id'));
            $this->assertSame($hs03Id, (int) DB::table('neraca_transactions')->value('hs_id'));
            $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $batchId)->value('status'));

            // Snapshot HS yang mencoba memberi is_placeholder=true pada HS8 wajib ditolak
            $badHsSnap = $tmpDir . DIRECTORY_SEPARATOR . 'bad_hs_placeholder.json';
            File::put($badHsSnap, json_encode([
                [
                    'hs_code' => '15111000',
                    'is_placeholder' => true,
                ],
            ], JSON_PRETTY_PRINT));

            try {
                $syncService->syncAll(array_merge($overrides, ['master_hs' => $badHsSnap]));
                $this->fail('Snapshot yang memberi is_placeholder=true pada HS8 wajib ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('hanya diperbolehkan untuk kode placeholder HS6 resmi', $e->getMessage());
            }

            $this->assertSame(0, (int) DB::table('master_hs')->where('hs_code', '15111000')->value('is_placeholder'));
        } finally {
            $this->app->useStoragePath($originalStoragePath);
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_export_master_snapshot_excludes_anomalies_preserves_nulls_resolves_hs17_and_keeps_source_db_unchanged(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        // Izinkan simulasi duplikat IDKIJ pra-deduplikasi hanya di SQLite :memory:
        DB::statement('DROP INDEX IF EXISTS master_pelabuhan_un_locode_unique');

        $riauId = (int) DB::table('master_provinsi')->insertGetId(['kode_provinsi' => '14', 'nama_provinsi' => 'Riau']);
        DB::table('master_provinsi')->insert([
            ['kode_provinsi' => '11', 'nama_provinsi' => 'Aceh'],
            ['kode_provinsi' => '21', 'nama_provinsi' => 'Kepulauan Riau'],
            ['kode_provinsi' => '72', 'nama_provinsi' => 'Sulawesi Tengah'],
        ]);

        $siakId = (int) DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $riauId,
            'kode_kabkota' => '1405',
            'nama_kabkota' => 'Kab. Siak',
        ]);
        $dumaiId = (int) DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $riauId,
            'kode_kabkota' => '1473',
            'nama_kabkota' => 'Kota Dumai',
        ]);

        DB::table('master_pelabuhan')->insert([
            ['kabkota_id' => $siakId, 'kode_provinsi' => '14', 'kode_pelabuhan' => '003', 'kode_bps_5' => '14003', 'kode_bps_3' => '003', 'un_locode' => 'IDFTG', 'kode_kab' => '05', 'moda' => '1', 'nama_pelabuhan' => 'Futong Terminal'],
            ['kabkota_id' => $siakId, 'kode_provinsi' => '14', 'kode_pelabuhan' => '278', 'kode_bps_5' => '14278', 'kode_bps_3' => '278', 'un_locode' => 'IDPWG', 'kode_kab' => '05', 'moda' => '1', 'nama_pelabuhan' => 'Perawang, Sumatra'],
            ['kabkota_id' => $siakId, 'kode_provinsi' => '14', 'kode_pelabuhan' => '278.a', 'kode_bps_5' => '14278', 'kode_bps_3' => '278', 'un_locode' => 'IDPER', 'kode_kab' => '05', 'moda' => '1', 'nama_pelabuhan' => 'Perawang'],
            ['kabkota_id' => null, 'kode_provinsi' => '11', 'kode_pelabuhan' => '11001', 'kode_bps_5' => '11001', 'kode_bps_3' => '001', 'un_locode' => 'IDLSX', 'kode_kab' => '00', 'moda' => '1', 'nama_pelabuhan' => 'Lhok Sukon'],
            // Duplikat identik IDKIJ -> hanya 1 diekspor
            ['kabkota_id' => null, 'kode_provinsi' => '21', 'kode_pelabuhan' => '21007', 'kode_bps_5' => '21007', 'kode_bps_3' => '007', 'un_locode' => 'IDKIJ', 'kode_kab' => '00', 'moda' => '1', 'nama_pelabuhan' => 'Kijang'],
            ['kabkota_id' => null, 'kode_provinsi' => '21', 'kode_pelabuhan' => '21007', 'kode_bps_5' => '21007', 'kode_bps_3' => '007', 'un_locode' => 'IDKIJ', 'kode_kab' => '00', 'moda' => '1', 'nama_pelabuhan' => 'Kijang'],
            // Anomali RIAU & belum terverifikasi IDBAH wajib dikecualikan
            ['kabkota_id' => $dumaiId, 'kode_provinsi' => '14', 'kode_pelabuhan' => 'RIAU', 'kode_bps_5' => null, 'kode_bps_3' => null, 'un_locode' => '1473', 'kode_kab' => '12', 'moda' => null, 'nama_pelabuhan' => ''],
            ['kabkota_id' => null, 'kode_provinsi' => '72', 'kode_pelabuhan' => '72004', 'kode_bps_5' => '72004', 'kode_bps_3' => '004', 'un_locode' => 'IDBAH', 'kode_kab' => '00', 'moda' => null, 'nama_pelabuhan' => ''],
        ]);

        DB::table('master_negara')->insert([
            ['kode_negara' => '000', 'kode_2' => null, 'nama_negara' => 'Indonesia', 'nation' => 'INDONESIA'],
            ['kode_negara' => '138', 'kode_2' => 'ID', 'nama_negara' => 'Indonesia', 'nation' => 'INDONESIA'],
            ['kode_negara' => '116', 'kode_2' => 'CN', 'nama_negara' => 'Cina', 'nation' => 'CHINA'],
            ['kode_negara' => '572', 'kode_2' => 'RU', 'nama_negara' => 'Fed Russia', 'nation' => 'RUSSIA FEDERATION'],
        ]);

        DB::table('master_wilayah_bps')->insert([
            ['kode_wilayah' => '1', 'nama_wilayah' => 'Januari', 'level' => 1, 'kode_provinsi' => null, 'is_riau' => false],
            ['kode_wilayah' => '11', 'nama_wilayah' => 'November', 'level' => 1, 'kode_provinsi' => null, 'is_riau' => false],
            ['kode_wilayah' => '1405', 'nama_wilayah' => 'Kab. Siak', 'level' => 2, 'kode_provinsi' => '14', 'is_riau' => true],
            ['kode_wilayah' => '1472', 'nama_wilayah' => 'Kota Dumai', 'level' => 2, 'kode_provinsi' => '14', 'is_riau' => true],
            ['kode_wilayah' => '1473', 'nama_wilayah' => 'Kota Dumai', 'level' => 2, 'kode_provinsi' => '14', 'is_riau' => true],
        ]);

        DB::table('master_hs')->insert([
            ['hs_code' => '610000', 'is_placeholder' => true, 'hs2' => '61', 'hs2_desc' => 'Pakaian Jadi Rajutan', 'hs17' => null, 'hs_desc' => null],
            ['hs_code' => '61099020', 'is_placeholder' => false, 'hs2' => '61', 'hs2_desc' => 'Pakaian Jadi Rajutan', 'hs17' => null, 'hs_desc' => null],
        ]);
        DB::table('master_hs_mappings')->insert([
            'hs22' => '61099020',
            'hs17' => '61099020',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $beforeCounts = $this->snapshotMasterCounts();
        $exportDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_reconcile_export_' . uniqid('', true);

        try {
            $exitCode = Artisan::call('sidatex:export-master-snapshot', ['--output-dir' => $exportDir]);
            $this->assertSame(0, $exitCode);

            // DB sumber tidak boleh berubah
            $this->assertSame($beforeCounts, $this->snapshotMasterCounts());
            $this->assertTrue(DB::table('master_negara')->where('kode_negara', '000')->exists());
            $this->assertTrue(DB::table('master_wilayah_bps')->where('kode_wilayah', '11')->exists());
            $this->assertNull(DB::table('master_hs')->where('hs_code', '61099020')->value('hs17'));

            // Pelabuhan: IDFTG (1405), IDPWG, IDPER, IDLSX (null), 1 IDKIJ -> total 5; RIAU & IDBAH dikecualikan
            $ports = collect(json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_pelabuhan.json'), true))
                ->keyBy('un_locode');
            $this->assertCount(5, $ports);
            $this->assertSame('1405', $ports['IDFTG']['kode_kabkota']);
            $this->assertTrue($ports->has('IDPWG') && $ports->has('IDPER'));
            $this->assertNull($ports['IDLSX']['kode_kabkota']);
            $this->assertTrue($ports->has('IDKIJ'));
            $this->assertFalse($ports->has('IDBAH'));
            $this->assertFalse($ports->has('1473'));

            // Negara: 000 dikecualikan; 138, 116, 572 tetap dipertahankan apa adanya
            $countries = collect(json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_negara.json'), true))
                ->keyBy('kode_negara');
            $this->assertCount(3, $countries);
            $this->assertFalse($countries->has('000'));
            $this->assertSame('ID', $countries['138']['kode_2']);
            $this->assertSame('Cina', $countries['116']['nama_negara']);
            $this->assertSame('Fed Russia', $countries['572']['nama_negara']);

            // Wilayah: baris bulan '1' dan '11' (November) dikecualikan; 1400, 1405, 1472, 1473 ada
            $wilayah = collect(json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_wilayah_bps.json'), true))
                ->keyBy('kode_wilayah');
            $this->assertFalse($wilayah->has('1'));
            $this->assertFalse($wilayah->has('11'));
            $this->assertTrue($wilayah->has('1405') && $wilayah->has('1472') && $wilayah->has('1473'));

            // HS: 610000 placeholder=true, 61099020 placeholder=false, hs17 tertaut dari mapping, hs_desc tetap NULL (bukan "")
            $hs = collect(json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . 'master_hs.json'), true))
                ->keyBy('hs_code');
            $this->assertTrue($hs['610000']['is_placeholder']);
            $this->assertFalse($hs['61099020']['is_placeholder']);
            $this->assertSame('61099020', $hs['61099020']['hs17']);
            $this->assertNull($hs['61099020']['hs_desc']);

            // Pastikan seluruh 6 berkas bebas dari ID auto-increment sumber
            foreach (['master_provinsi.json', 'master_kabkota.json', 'master_pelabuhan.json', 'master_wilayah_bps.json', 'master_negara.json', 'master_hs.json'] as $file) {
                $rows = json_decode((string) File::get($exportDir . DIRECTORY_SEPARATOR . $file), true);
                foreach ($rows as $row) {
                    foreach (['provinsi_id', 'kabkota_id', 'pelabuhan_id', 'negara_id', 'hs_id', 'created_at', 'updated_at'] as $forbidden) {
                        $this->assertArrayNotHasKey($forbidden, $row, "{$file} tidak boleh mengekspor {$forbidden}.");
                    }
                }
            }
        } finally {
            File::deleteDirectory($exportDir);
        }
    }

    public function test_export_master_snapshot_dry_run_validates_integrity_writes_zero_files_and_fails_on_mismatches(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $riauId = (int) DB::table('master_provinsi')->insertGetId(['kode_provinsi' => '14', 'nama_provinsi' => 'Riau']);
        DB::table('master_provinsi')->insert(['kode_provinsi' => '11', 'nama_provinsi' => 'Aceh']);
        $siakId = (int) DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $riauId,
            'kode_kabkota' => '1405',
            'nama_kabkota' => 'Kab. Siak',
        ]);
        DB::table('master_pelabuhan')->insert([
            'kabkota_id' => $siakId,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '278',
            'kode_bps_5' => '14278',
            'kode_bps_3' => '278',
            'un_locode' => 'IDPWG',
            'kode_kab' => '05',
            'moda' => '1',
            'nama_pelabuhan' => 'Perawang, Sumatra',
        ]);
        DB::table('master_negara')->insert([
            'kode_negara' => '138',
            'kode_2' => 'ID',
            'nama_negara' => 'Indonesia',
            'nation' => 'INDONESIA',
        ]);
        DB::table('master_hs')->insert([
            'hs_code' => '010000',
            'is_placeholder' => true,
            'hs2' => '01',
            'hs2_desc' => 'Binatang Hidup',
        ]);

        $nonExistentDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_dryrun_no_write_' . uniqid('', true);

        // 1. Dry-run penuh harus gagal karena jumlah tidak sesuai target rekonsiliasi & ada item belum terverifikasi, tanpa menulis file atau membuat folder
        $exitMismatch = Artisan::call('sidatex:export-master-snapshot', [
            '--output-dir' => $nonExistentDir,
            '--dry-run' => true,
        ]);
        $output = Artisan::output();
        $this->assertSame(1, $exitMismatch);
        $this->assertDirectoryDoesNotExist($nonExistentDir);
        $this->assertStringContainsString('Target Rekonsiliasi', $output);
        $this->assertStringContainsString('IDBAH', $output);
        $this->assertStringContainsString('1212', $output);

        // 2. Simulasikan kesalahan struktural: pelabuhan luar Riau memiliki kabkota_id tidak NULL & HS8 bertanda is_placeholder=true
        DB::table('master_pelabuhan')->insert([
            'kabkota_id' => $siakId,
            'kode_provinsi' => '11',
            'kode_pelabuhan' => '11001',
            'kode_bps_5' => '11001',
            'kode_bps_3' => '001',
            'un_locode' => 'IDLSX',
            'kode_kab' => '00',
            'moda' => '1',
            'nama_pelabuhan' => 'Lhok Sukon',
        ]);
        DB::table('master_hs')->insert([
            'hs_code' => '15111000',
            'is_placeholder' => true,
            'hs2' => '15',
            'hs2_desc' => 'Minyak',
        ]);

        $exitBroken = Artisan::call('sidatex:export-master-snapshot', [
            '--output-dir' => $nonExistentDir,
            '--dry-run' => true,
            '--allow-partial-counts' => true,
        ]);
        $brokenOutput = Artisan::output();
        $this->assertSame(1, $exitBroken);
        $this->assertDirectoryDoesNotExist($nonExistentDir);
        $this->assertStringContainsString('pelabuhan nasional luar Riau harus memiliki kode_kabkota NULL', $brokenOutput);
        $this->assertStringContainsString('kode HS8 wajib memiliki is_placeholder=false', $brokenOutput);

        // 3. Perbaiki error struktural, namun masih ada item unverified (IDBAH/IDJYP/1212..3571 belum ada)
        //    -> --dry-run --allow-partial-counts TIDAK boleh menyatakan lulus penuh (exit 1) tanpa membuat file
        DB::table('master_pelabuhan')->where('un_locode', 'IDLSX')->update(['kabkota_id' => null]);
        DB::table('master_hs')->where('hs_code', '15111000')->update(['is_placeholder' => false]);

        $exitWithUnverified = Artisan::call('sidatex:export-master-snapshot', [
            '--output-dir' => $nonExistentDir,
            '--dry-run' => true,
            '--allow-partial-counts' => true,
        ]);
        $unverifiedOutput = Artisan::output();
        $this->assertSame(1, $exitWithUnverified);
        $this->assertDirectoryDoesNotExist($nonExistentDir);
        $this->assertStringNotContainsString('lulus tanpa ketidaksesuaian', $unverifiedOutput);
    }

    public function test_export_master_snapshot_rejects_non_identical_idkij_duplicate_and_missing_schema(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $provId = (int) DB::table('master_provinsi')->insertGetId(['kode_provinsi' => '21', 'nama_provinsi' => 'Kepulauan Riau']);
        $nonExistentDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_hardening_no_write_' . uniqid('', true);

        // 1. Duplikat IDKIJ dengan kode_bps_3 berbeda harus ditolak sebagai ERROR
        DB::statement('DROP INDEX IF EXISTS master_pelabuhan_un_locode_unique');
        DB::table('master_pelabuhan')->insert([
            [
                'kabkota_id' => null,
                'kode_provinsi' => '21',
                'kode_pelabuhan' => '21007',
                'kode_bps_5' => '21007',
                'kode_bps_3' => '007',
                'un_locode' => 'IDKIJ',
                'kode_kab' => '01',
                'moda' => '1',
                'nama_pelabuhan' => 'Kijang',
            ],
            [
                'kabkota_id' => null,
                'kode_provinsi' => '21',
                'kode_pelabuhan' => '21007',
                'kode_bps_5' => '21007',
                'kode_bps_3' => '999',
                'un_locode' => 'IDKIJ',
                'kode_kab' => '01',
                'moda' => '1',
                'nama_pelabuhan' => 'Kijang',
            ],
        ]);
        $exitIdkij = Artisan::call('sidatex:export-master-snapshot', [
            '--output-dir' => $nonExistentDir,
            '--dry-run' => true,
            '--allow-partial-counts' => true,
        ]);
        $idkijOutput = Artisan::output();
        $this->assertSame(1, $exitIdkij);
        $this->assertDirectoryDoesNotExist($nonExistentDir);
        $this->assertStringContainsString("duplikasi natural key un_locode 'IDKIJ'", $idkijOutput);

        // 2. Tabel wajib master_wilayah_bps dan master_hs_mappings tidak tersedia harus menghasilkan ERROR eksplisit
        \Illuminate\Support\Facades\Schema::dropIfExists('master_wilayah_bps');
        \Illuminate\Support\Facades\Schema::dropIfExists('master_hs_mappings');
        $exitMissingTables = Artisan::call('sidatex:export-master-snapshot', [
            '--output-dir' => $nonExistentDir,
        ]);
        $missingTablesOutput = Artisan::output();
        $this->assertSame(1, $exitMissingTables);
        $this->assertDirectoryDoesNotExist($nonExistentDir);
        $this->assertStringContainsString("Tabel wajib 'master_wilayah_bps' tidak tersedia", $missingTablesOutput);
        $this->assertStringContainsString("Tabel wajib 'master_hs_mappings' tidak tersedia", $missingTablesOutput);

        // 3. Kolom wajib Stage 1 kode_bps_5 pada master_pelabuhan tidak tersedia harus berhenti rapi tanpa undefined array key
        DB::statement('DROP INDEX IF EXISTS master_pelabuhan_kode_bps_5_index');
        \Illuminate\Support\Facades\Schema::table('master_pelabuhan', function ($table) {
            $table->dropColumn('kode_bps_5');
        });
        $exitMissingCol = Artisan::call('sidatex:export-master-snapshot', [
            '--output-dir' => $nonExistentDir,
        ]);
        $missingColOutput = Artisan::output();
        $this->assertSame(1, $exitMissingCol);
        $this->assertDirectoryDoesNotExist($nonExistentDir);
        $this->assertStringContainsString("kolom wajib 'kode_bps_5'", $missingColOutput);
        $this->assertStringNotContainsString('Undefined array key', $missingColOutput);
        $this->assertGreaterThan(0, $provId);
    }

    public function test_export_master_snapshot_reports_missing_province_table_before_data_queries(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        \Illuminate\Support\Facades\Schema::dropIfExists('master_provinsi');

        $exit = Artisan::call('sidatex:export-master-snapshot', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("Tabel wajib 'master_provinsi' tidak tersedia", $output);
        $this->assertStringNotContainsString('SQLSTATE', $output);
    }

    public function test_export_master_snapshot_reports_missing_country_table_before_data_queries(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        \Illuminate\Support\Facades\Schema::dropIfExists('master_negara');

        $exit = Artisan::call('sidatex:export-master-snapshot', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("Tabel wajib 'master_negara' tidak tersedia", $output);
        $this->assertStringNotContainsString('SQLSTATE', $output);
    }

    public function test_export_master_snapshot_reports_missing_required_wilayah_column(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('DROP INDEX IF EXISTS master_wilayah_bps_kode_provinsi_is_riau_index');
        \Illuminate\Support\Facades\Schema::table('master_wilayah_bps', function ($table): void {
            $table->dropColumn('is_riau');
        });

        $exit = Artisan::call('sidatex:export-master-snapshot', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("master_wilayah_bps belum memiliki kolom wajib 'is_riau'", $output);
        $this->assertStringNotContainsString('SQLSTATE', $output);
    }

    public function test_export_master_snapshot_reports_missing_required_hs_column(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('DROP INDEX IF EXISTS master_hs_is_placeholder_index');
        \Illuminate\Support\Facades\Schema::table('master_hs', function ($table): void {
            $table->dropColumn('is_placeholder');
        });

        $exit = Artisan::call('sidatex:export-master-snapshot', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("master_hs belum memiliki kolom wajib 'is_placeholder'", $output);
        $this->assertStringNotContainsString('SQLSTATE', $output);
    }

    /**
     * @param array<int, array{name:string, type:string, length:int, decimals?:int}> $fields
     * @param array<int, array<string, string>> $records
     */
    private function createSyntheticDbf(string $path, array $fields, array $records): void
    {
        $numFields = count($fields);
        $headerLen = 32 + ($numFields * 32) + 1;
        $recordLen = 1;
        foreach ($fields as $f) {
            $recordLen += $f['length'];
        }

        $header = pack('CCCCVvv', 0x03, 26, 12, 11, count($records), $headerLen, $recordLen)
            . str_repeat("\0", 20);

        $fieldDescriptors = '';
        foreach ($fields as $f) {
            $namePadded = str_pad(substr($f['name'], 0, 11), 11, "\0");
            $fieldDescriptors .= $namePadded
                . $f['type']
                . str_repeat("\0", 4)
                . pack('CC', $f['length'], $f['decimals'] ?? 0)
                . str_repeat("\0", 14);
        }

        $body = '';
        foreach ($records as $rec) {
            $body .= ' ';
            foreach ($fields as $f) {
                $val = (string) ($rec[$f['name']] ?? '');
                $body .= $f['type'] === 'N'
                    ? str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_LEFT)
                    : str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
            }
        }

        file_put_contents($path, $header . $fieldDescriptors . "\r" . $body . "\x1A");
    }

    /**
     * @return array<string, int>
     */
    private function snapshotMasterCounts(): array
    {
        return [
            'master_provinsi' => DB::table('master_provinsi')->count(),
            'master_kabkota' => DB::table('master_kabkota')->count(),
            'master_pelabuhan' => DB::table('master_pelabuhan')->count(),
            'master_wilayah_bps' => DB::table('master_wilayah_bps')->count(),
            'master_negara' => DB::table('master_negara')->count(),
            'master_hs' => DB::table('master_hs')->count(),
            'master_hs_mappings' => DB::table('master_hs_mappings')->count(),
        ];
    }
}
