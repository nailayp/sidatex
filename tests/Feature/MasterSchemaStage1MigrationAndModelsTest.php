<?php

namespace Tests\Feature;

use App\Models\MasterHs;
use App\Models\MasterHsMapping;
use App\Models\MasterKabkota;
use App\Models\MasterNegara;
use App\Models\MasterPelabuhan;
use App\Models\MasterProvinsi;
use App\Models\MasterWilayahBps;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class MasterSchemaStage1MigrationAndModelsTest extends TestCase
{
    private const MIGRATION_1_PATH = 'database/migrations/2026_12_11_000001_upgrade_master_pelabuhan_for_national_and_unlocode.php';
    private const MIGRATION_2_PATH = 'database/migrations/2026_12_11_000002_add_kode2_to_master_negara_and_placeholder_flag_to_master_hs.php';

    protected function setUp(): void
    {
        parent::setUp();

        // Purge & migrate fresh SQLite :memory: WITHOUT wrapping test in an outer transaction
        // so PRAGMA foreign_keys toggles work identically to real artisan migrate execution.
        DB::purge('sqlite');
        self::$sharedSqlitePdo = null;
        Artisan::call('migrate');
    }

    /**
     * @return array<int, string>
     */
    private function verified98Placeholders(): array
    {
        $codes = [];
        for ($i = 1; $i <= 99; $i++) {
            if ($i === 77) {
                continue;
            }
            $codes[] = sprintf('%02d0000', $i);
        }

        return $codes;
    }

    public function test_new_columns_indexes_and_model_metadata_match_stage_1_schema(): void
    {
        $this->assertTrue(Schema::hasColumns('master_pelabuhan', [
            'pelabuhan_id', 'kabkota_id', 'kode_provinsi', 'kode_pelabuhan',
            'kode_bps_5', 'kode_bps_3', 'un_locode', 'kode_kab', 'moda', 'nama_pelabuhan',
        ]));
        $this->assertTrue(Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_un_locode_unique'));
        $this->assertTrue(Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_pelabuhan_index'));
        $this->assertFalse(Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_pelabuhan_unique'));

        $this->assertTrue(Schema::hasColumn('master_negara', 'kode_2'));
        $this->assertTrue(Schema::hasIndex('master_negara', 'master_negara_kode_2_unique'));

        $this->assertTrue(Schema::hasColumn('master_hs', 'is_placeholder'));
        $this->assertTrue(Schema::hasIndex('master_hs', 'master_hs_is_placeholder_index'));

        $prov = MasterProvinsi::create(['kode_provinsi' => '14', 'nama_provinsi' => 'Riau']);
        $kab = MasterKabkota::create([
            'provinsi_id' => $prov->provinsi_id,
            'kode_kabkota' => '1405',
            'nama_kabkota' => 'Kab. Siak',
        ]);

        // Pelabuhan tanpa kabkota_id (luar Riau) dan kode 3-digit kembar dengan kode_pelabuhan tidak unique
        $riauPort = MasterPelabuhan::create([
            'kabkota_id' => $kab->kabkota_id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '001',
            'kode_bps_5' => '14001',
            'kode_bps_3' => '001',
            'un_locode' => 'IDLAT',
            'kode_kab' => '05',
            'moda' => '1',
            'nama_pelabuhan' => 'Lalang Terminal, St',
        ]);
        $acehPort = MasterPelabuhan::create([
            'kabkota_id' => null,
            'kode_provinsi' => '11',
            'kode_pelabuhan' => '001',
            'kode_bps_5' => '11001',
            'kode_bps_3' => '001',
            'un_locode' => 'IDLSX',
            'kode_kab' => '00',
            'moda' => '1',
            'nama_pelabuhan' => 'Lhokseumawe',
        ]);

        $this->assertNull($acehPort->fresh()->kabkota_id);
        $this->assertSame('001', $riauPort->kode_pelabuhan);
        $this->assertSame('001', $acehPort->kode_pelabuhan);
        $this->assertFalse((new MasterProvinsi())->usesTimestamps());
        $this->assertFalse((new MasterKabkota())->usesTimestamps());
        $this->assertFalse((new MasterPelabuhan())->usesTimestamps());
        $this->assertFalse((new MasterNegara())->usesTimestamps());
        $this->assertFalse((new MasterHs())->usesTimestamps());

        // Negara + kode_2
        $neg = MasterNegara::create([
            'kode_negara' => '124',
            'kode_2' => 'MY',
            'nama_negara' => 'Malaysia',
            'nation' => 'MALAYSIA',
        ]);
        $this->assertSame('MY', $neg->fresh()->kode_2);

        // HS + casts
        $hs = MasterHs::create([
            'hs_code' => '01012100',
            'is_placeholder' => false,
            'hs2' => '01',
            'oilgrp_code' => 0,
            'sektor_code' => 1,
            'hs17' => '01012100',
        ]);
        $this->assertFalse($hs->fresh()->is_placeholder);
        $this->assertSame(0, $hs->fresh()->oilgrp_code);

        // Model baru: MasterWilayahBps & MasterHsMapping (1400 sudah diseed oleh migration 2026_12_08_000001)
        $wil = MasterWilayahBps::updateOrCreate(
            ['kode_wilayah' => '1400'],
            [
                'nama_wilayah' => 'Provinsi Riau (Kab/Kota Tidak Dirinci)',
                'level' => 1,
                'kode_provinsi' => '14',
                'is_riau' => true,
            ]
        );
        $this->assertSame('string', $wil->getKeyType());
        $this->assertFalse($wil->getIncrementing());
        $this->assertTrue($wil->fresh()->is_riau);

        $map = MasterHsMapping::create(['hs22' => '01012100', 'hs17' => '01012100']);
        $this->assertTrue($map->usesTimestamps());
        $this->assertSame('01012100', $map->masterHs22->hs_code);
    }

    public function test_un_locode_and_kode2_enforce_uniqueness_while_allowing_multiple_nulls(): void
    {
        MasterPelabuhan::create([
            'kabkota_id' => null,
            'kode_pelabuhan' => '99001',
            'un_locode' => null,
            'nama_pelabuhan' => 'Tanpa Locode A',
        ]);
        MasterPelabuhan::create([
            'kabkota_id' => null,
            'kode_pelabuhan' => '99002',
            'un_locode' => null,
            'nama_pelabuhan' => 'Tanpa Locode B',
        ]);
        MasterPelabuhan::create([
            'kabkota_id' => null,
            'kode_pelabuhan' => '21007',
            'un_locode' => 'IDKIJ',
            'nama_pelabuhan' => 'Kijang',
        ]);

        $this->expectException(QueryException::class);
        MasterPelabuhan::create([
            'kabkota_id' => null,
            'kode_pelabuhan' => '21007',
            'un_locode' => 'IDKIJ',
            'nama_pelabuhan' => 'Kijang Duplikat',
        ]);
    }

    public function test_kode2_enforces_uniqueness_while_allowing_multiple_nulls(): void
    {
        MasterNegara::create(['kode_negara' => '901', 'kode_2' => null, 'nama_negara' => 'Negara A']);
        MasterNegara::create(['kode_negara' => '902', 'kode_2' => null, 'nama_negara' => 'Negara B']);
        MasterNegara::create(['kode_negara' => '000', 'kode_2' => 'ID', 'nama_negara' => 'Indonesia']);

        $this->expectException(QueryException::class);
        MasterNegara::create(['kode_negara' => '999', 'kode_2' => 'ID', 'nama_negara' => 'Duplikat ID']);
    }

    public function test_migrations_preserve_legacy_ids_foreign_keys_clean_anomaly_40_and_flag_exact_98_placeholders(): void
    {
        $mig1 = require base_path(self::MIGRATION_1_PATH);
        $mig2 = require base_path(self::MIGRATION_2_PATH);

        // Kembalikan ke kondisi sebelum kedua migrasi Tahap 1
        $mig2->down();
        $mig1->down();

        $provId = DB::table('master_provinsi')->insertGetId([
            'provinsi_id' => 4,
            'kode_provinsi' => '14',
            'nama_provinsi' => 'Riau',
        ]);
        $kabSiakId = DB::table('master_kabkota')->insertGetId([
            'kabkota_id' => 5,
            'provinsi_id' => $provId,
            'kode_kabkota' => '1405',
            'nama_kabkota' => 'Kab. Siak',
        ]);
        $kabDumaiId = DB::table('master_kabkota')->insertGetId([
            'kabkota_id' => 12,
            'provinsi_id' => $provId,
            'kode_kabkota' => '1473',
            'nama_kabkota' => 'Kota Dumai',
        ]);

        DB::table('master_pelabuhan')->insert([
            [
                'pelabuhan_id' => 24,
                'kabkota_id' => $kabSiakId,
                'kode_pelabuhan' => '243',
                'un_locode' => '   ',
                'kode_kab' => null,
                'nama_pelabuhan' => 'Kuala Enok',
            ],
            [
                'pelabuhan_id' => 35,
                'kabkota_id' => $kabSiakId,
                'kode_pelabuhan' => '278',
                'un_locode' => null,
                'kode_kab' => null,
                'nama_pelabuhan' => 'Perawang, Sumatra',
            ],
            [
                'pelabuhan_id' => 40,
                'kabkota_id' => $kabDumaiId,
                'kode_pelabuhan' => 'RIAU',
                'un_locode' => '1473',
                'kode_kab' => '12',
                'nama_pelabuhan' => '',
            ],
        ]);

        DB::table('master_negara')->insert([
            'negara_id' => 8,
            'kode_negara' => '124',
            'nama_negara' => 'Malaysia',
            'nation' => 'MALAYSIA',
        ]);

        // Seed 98 verified placeholders + 2 HS8 resmi (termasuk 61099020)
        $placeholders = $this->verified98Placeholders();
        $idCounter = 1;
        foreach ($placeholders as $phCode) {
            DB::table('master_hs')->insert([
                'hs_id' => $idCounter++,
                'hs_code' => $phCode,
                'hs2' => substr($phCode, 0, 2),
                'hs2_desc' => 'Bab ' . substr($phCode, 0, 2),
            ]);
        }
        DB::table('master_hs')->insert([
            [
                'hs_id' => 99,
                'hs_code' => '01012100',
                'hs2' => '01',
                'hs2_desc' => 'Binatang Hidup',
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'sektor_code' => 1,
                'sektor' => 'PERTANIAN',
                'hs_desc' => 'Live horses',
                'hs17' => null,
            ],
            [
                'hs_id' => 5558,
                'hs_code' => '61099020',
                'hs2' => '61',
                'hs2_desc' => 'Barang-barang Rajutan',
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'sektor_code' => 2,
                'sektor' => 'INDUSTRI PENGOLAHAN',
                'hs_desc' => null,
                'hs17' => null,
            ],
            [
                'hs_id' => 5559,
                'hs_code' => '999900',
                'hs2' => '99',
                'hs2_desc' => 'Non-verified 6-digit sample',
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'sektor_code' => 4,
                'sektor' => 'LAINNYA',
                'hs_desc' => 'Sample non-placeholder',
                'hs17' => null,
            ],
        ]);

        $roleId = DB::table('roles')->insertGetId(['role_id' => 1, 'nama_role' => 'Super Admin']);
        $userId = DB::table('users')->insertGetId([
            'role_id' => $roleId,
            'username' => 'admin_test',
            'name' => 'Admin Test',
            'nama' => 'Admin Test',
            'email' => 'admin_test@sidatex.local',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);
        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'ekspor_test.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '09',
            'tipe_sumber' => 'distribusi',
            'status' => 'RILIS',
            'uploaded_by' => $userId,
        ]);

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => 99,
            'negara_id' => 8,
            'provinsi_id' => 4,
            'kabkota_id' => 5,
            'pelabuhan_id' => 35,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '09',
            'tahun' => '2026',
            'berat' => '100.000000',
            'nilai' => '250.000000',
        ]);
        DB::table('neraca_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => 5558,
            'hs_code_raw' => '61099020',
            'mapping_status' => 'mapped',
            'negara_id' => 8,
            'provinsi_id' => 4,
            'kabkota_id' => 5,
            'pelabuhan_id' => 24,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'neraca',
            'bulan' => '09',
            'tahun' => '2026',
            'berat' => '50.000000',
            'nilai' => '125.000000',
        ]);
        DB::table('monthly_trade_summaries')->insert([
            'batch_id' => $batchId,
            'hs_id' => 99,
            'negara_id' => 8,
            'provinsi_id' => 4,
            'pelabuhan_id' => 35,
            'pelabuhan_key' => 35,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '09',
            'tahun' => '2026',
            'total_berat' => '100.000000',
            'total_nilai' => '250.000000',
            'jumlah_transaksi' => 1,
            'status_visibilitas' => 'RILIS',
        ]);

        // Jalankan migrasi up()
        $mig1->up();
        $mig2->up();

        // Verifikasi ID lama & data transaksi tetap utuh
        $this->assertSame(35, DB::table('distribusi_transactions')->value('pelabuhan_id'));
        $this->assertSame(24, DB::table('neraca_transactions')->value('pelabuhan_id'));
        $this->assertSame(99, DB::table('distribusi_transactions')->value('hs_id'));
        $this->assertSame(5558, DB::table('neraca_transactions')->value('hs_id'));
        $this->assertSame(8, DB::table('distribusi_transactions')->value('negara_id'));
        $this->assertSame(35, DB::table('monthly_trade_summaries')->value('pelabuhan_id'));

        // Pelabuhan 24 whitespace un_locode -> NULL; pelabuhan 40 tetap ada tapi un_locode -> NULL
        $this->assertNull(DB::table('master_pelabuhan')->where('pelabuhan_id', 24)->value('un_locode'));
        $p40 = DB::table('master_pelabuhan')->where('pelabuhan_id', 40)->first();
        $this->assertNotNull($p40);
        $this->assertSame('RIAU', $p40->kode_pelabuhan);
        $this->assertNull($p40->un_locode);

        // Tepat 98 placeholder tertandai; 01012100, 61099020, dan 999900 tetap false
        $this->assertSame(98, DB::table('master_hs')->where('is_placeholder', true)->count());
        $this->assertFalse((bool) DB::table('master_hs')->where('hs_id', 99)->value('is_placeholder'));
        $this->assertFalse((bool) DB::table('master_hs')->where('hs_id', 5558)->value('is_placeholder'));
        $this->assertFalse((bool) DB::table('master_hs')->where('hs_id', 5559)->value('is_placeholder'));

        // Pastikan FK kabkota_id pada master_pelabuhan tetap RESTRICT saat mencoba hapus kabkota yang masih direferensikan
        $restrictTriggered = false;
        try {
            DB::table('master_kabkota')->where('kabkota_id', 5)->delete();
        } catch (QueryException $e) {
            $restrictTriggered = true;
        }
        $this->assertTrue($restrictTriggered);
    }

    public function test_rollback_aborts_safely_when_kabkota_id_null_exists(): void
    {
        MasterPelabuhan::create([
            'kabkota_id' => null,
            'kode_provinsi' => '31',
            'kode_pelabuhan' => '31434',
            'un_locode' => 'IDCGK',
            'nama_pelabuhan' => 'Cengkareng',
        ]);

        $mig1 = require base_path(self::MIGRATION_1_PATH);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('kabkota_id NULL');
        $mig1->down();
    }

    public function test_rollback_aborts_safely_when_duplicate_kode_pelabuhan_exists(): void
    {
        $prov = MasterProvinsi::create(['kode_provinsi' => '14', 'nama_provinsi' => 'Riau']);
        $kab = MasterKabkota::create([
            'provinsi_id' => $prov->provinsi_id,
            'kode_kabkota' => '1405',
            'nama_kabkota' => 'Kab. Siak',
        ]);

        MasterPelabuhan::create([
            'kabkota_id' => $kab->kabkota_id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '001',
            'un_locode' => 'IDLAT',
            'nama_pelabuhan' => 'Lalang',
        ]);
        MasterPelabuhan::create([
            'kabkota_id' => $kab->kabkota_id,
            'kode_provinsi' => '11',
            'kode_pelabuhan' => '001',
            'un_locode' => 'IDLSX',
            'nama_pelabuhan' => 'Lhokseumawe',
        ]);

        $mig1 = require base_path(self::MIGRATION_1_PATH);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('duplikasi kode_pelabuhan');
        $mig1->down();
    }

    public function test_migration_1_fails_safely_on_duplicate_un_locode_or_referenced_anomaly_40(): void
    {
        $mig1 = require base_path(self::MIGRATION_1_PATH);
        $mig2 = require base_path(self::MIGRATION_2_PATH);

        $mig2->down();
        $mig1->down();

        $provId = DB::table('master_provinsi')->insertGetId(['provinsi_id' => 4, 'kode_provinsi' => '14', 'nama_provinsi' => 'Riau']);
        $kabId = DB::table('master_kabkota')->insertGetId([
            'kabkota_id' => 12,
            'provinsi_id' => $provId,
            'kode_kabkota' => '1473',
            'nama_kabkota' => 'Kota Dumai',
        ]);

        DB::table('master_pelabuhan')->insert([
            ['pelabuhan_id' => 1, 'kabkota_id' => $kabId, 'kode_pelabuhan' => '225', 'un_locode' => 'IDDUM', 'nama_pelabuhan' => 'Dumai A'],
            ['pelabuhan_id' => 2, 'kabkota_id' => $kabId, 'kode_pelabuhan' => '226', 'un_locode' => 'iddum', 'nama_pelabuhan' => 'Dumai Dup'],
        ]);

        try {
            $mig1->up();
            $this->fail('Seharusnya melempar RuntimeException saat duplikasi un_locode ditemukan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('duplikasi un_locode', $e->getMessage());
            $this->assertFalse(Schema::hasColumn('master_pelabuhan', 'kode_provinsi'));
        }
    }

    public function test_migration_2_fails_safely_if_placeholder_has_classification_or_transaction_reference(): void
    {
        $mig2 = require base_path(self::MIGRATION_2_PATH);
        $mig2->down();

        DB::table('master_hs')->insert([
            'hs_id' => 1,
            'hs_code' => '010000',
            'hs2' => '01',
            'hs2_desc' => 'Binatang Hidup',
            'oilgrp_code' => 0,
            'oilgrp_desc' => 'NON MIGAS',
        ]);

        try {
            $mig2->up();
            $this->fail('Seharusnya melempar RuntimeException jika kode placeholder berisi klasifikasi HS8.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bukan placeholder HS2', $e->getMessage());
            $this->assertFalse(Schema::hasColumn('master_hs', 'is_placeholder'));
        }
    }
}
