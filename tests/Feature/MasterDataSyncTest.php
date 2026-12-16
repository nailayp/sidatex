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

        $beforeCounts = $this->snapshotMasterCounts();
        $this->assertSame(0, $beforeCounts['master_provinsi']);
        $this->assertSame(0, $beforeCounts['master_kabkota']);
        $this->assertSame(0, $beforeCounts['master_pelabuhan']);
        $this->assertSame(0, $beforeCounts['master_hs']);
        $this->assertSame(0, $beforeCounts['master_hs_mappings']);

        // Eksekusi pertama melalui Artisan command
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
