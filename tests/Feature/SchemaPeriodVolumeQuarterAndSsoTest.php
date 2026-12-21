<?php

namespace Tests\Feature;

use App\Models\MasterProvinsi;
use App\Models\User;
use App\Services\AuthService;
use App\Services\ExcelTransactionParser;
use App\Services\StatisticsCalculationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ZipArchive;

class SchemaPeriodVolumeQuarterAndSsoTest extends TestCase
{
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_string($file) && file_exists($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    /**
     * 1. Verifikasi struktur database & pelestarian angka nol di depan (leading zero).
     */
    public function test_schema_types_and_leading_zeros_preserved_across_master_and_period_tables(): void
    {
        $pdo = DB::connection()->getPdo();

        $checkColumnType = function (string $table, string $column, string $expectedContains) use ($pdo): void {
            $cols = $pdo->query("PRAGMA table_info(\"{$table}\")")->fetchAll(\PDO::FETCH_ASSOC);
            $colMap = [];
            foreach ($cols as $col) {
                $colMap[$col['name']] = strtolower((string) $col['type']);
            }
            $this->assertArrayHasKey($column, $colMap, "Kolom {$table}.{$column} wajib ada.");
            $this->assertStringContainsString(strtolower($expectedContains), $colMap[$column], "Tipe kolom {$table}.{$column} harus {$expectedContains}, aktual: {$colMap[$column]}");
        };

        // ID & FK terstandarisasi ke INTEGER (INT), periode & kode wilayah ke VARCHAR
        $checkColumnType('users', 'id', 'integer');
        $checkColumnType('users', 'sso_id', 'varchar');
        $checkColumnType('users', 'auth_provider', 'varchar');
        $checkColumnType('data_batches', 'uploaded_by', 'integer');
        $checkColumnType('data_batches', 'periode_bulan', 'varchar');
        $checkColumnType('data_batches', 'periode_tahun', 'varchar');
        $checkColumnType('master_provinsi', 'kode_provinsi', 'varchar');
        $checkColumnType('master_kabkota', 'kode_kabkota', 'varchar');
        $checkColumnType('distribusi_transactions', 'bulan', 'varchar');
        $checkColumnType('distribusi_transactions', 'tahun', 'varchar');
        $checkColumnType('neraca_transactions', 'bulan', 'varchar');
        $checkColumnType('neraca_transactions', 'tahun', 'varchar');
        $checkColumnType('monthly_trade_summaries', 'bulan', 'varchar');
        $checkColumnType('monthly_trade_summaries', 'tahun', 'varchar');
        $checkColumnType('brs_indicator_summaries', 'id', 'integer');
        $checkColumnType('brs_indicator_summaries', 'bulan', 'varchar');
        $checkColumnType('brs_indicator_summaries', 'tahun', 'varchar');

        DB::beginTransaction();
        try {
            $provId = DB::table('master_provinsi')->insertGetId([
                'kode_provinsi' => '05',
                'nama_provinsi' => 'Provinsi Uji Leading Zero',
            ]);
            $kabId = DB::table('master_kabkota')->insertGetId([
                'provinsi_id' => $provId,
                'kode_kabkota' => '0501',
                'nama_kabkota' => 'Kabupaten Uji 0501',
            ]);

            $provModel = MasterProvinsi::findOrFail($provId);
            $this->assertSame('05', $provModel->kode_provinsi);
            $this->assertSame('0501', $provModel->kabkota()->firstOrFail()->kode_kabkota);

            $storedMonth = DB::table('monthly_trade_summaries')
                ->where('tahun', '2026')
                ->where('bulan', '09')
                ->value('bulan');
            $this->assertSame('09', $storedMonth, 'Kode bulan 09 tidak boleh berubah menjadi 9.');
        } finally {
            DB::rollBack();
        }
    }

    /**
     * 2. Import Excel harus membaca kode teks & menyimpan leading zero (05, 09, 2026).
     */
    public function test_excel_parser_preserves_leading_zeros_for_province_month_and_hs(): void
    {
        DB::beginTransaction();
        try {
            $provId = DB::table('master_provinsi')->insertGetId([
                'kode_provinsi' => '05',
                'nama_provinsi' => 'Provinsi 05 Uji',
            ]);
            $hs = DB::table('master_hs')->where('hs_code', '01012100')->first()
                ?? DB::table('master_hs')->first();
            $negara = DB::table('master_negara')->where('kode_negara', '000')->first()
                ?? DB::table('master_negara')->first();
            $this->assertNotNull($hs);
            $this->assertNotNull($negara);

            $batchId = DB::table('data_batches')->insertGetId([
                'nama_file' => 'uji_excel_leading_zero_09_2026.xlsx',
                'jenis_data' => 'Ekspor',
                'periode_tahun' => '2026',
                'periode_bulan' => '09',
                'tipe_sumber' => 'distribusi',
                'status' => 'PRIVATE',
                'uploaded_by' => 1,
                'uploaded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $xlsxPath = $this->createMinimalXlsx([
                ['BULAN', 'TAHUN', 'PROVINSI', 'PROVORIG', 'KODE HS', 'NEGARA', 'NETTO (KG)', 'FOB (US$)'],
                ['09', '2026', '05', '1400', $hs->hs_code, $negara->kode_negara, '12500.50', '98000.25'],
            ]);

            $parser = app(ExcelTransactionParser::class);
            $inserted = $parser->parseAndInsert($xlsxPath, $batchId, 'Ekspor');
            $this->assertSame(1, $inserted);

            $tx = DB::table('distribusi_transactions')->where('batch_id', $batchId)->first();
            $this->assertNotNull($tx);
            $this->assertSame('09', $tx->bulan);
            $this->assertSame('2026', $tx->tahun);
            $this->assertSame($provId, (int) $tx->provinsi_id);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * 3. Pertumbuhan Volume (YoY) dihitung dari berat (bukan FOB) & mendukung analisis YoY Triwulanan + parsial.
     */
    public function test_volume_yoy_quarterly_yoy_and_partial_quarter_comparison(): void
    {
        $superAdmin = User::where('role_id', 1)->firstOrFail();

        DB::beginTransaction();
        try {
            $hs = DB::table('master_hs')->firstOrFail();
            $negara = DB::table('master_negara')->firstOrFail();
            $pelabuhan = DB::table('master_pelabuhan')->firstOrFail();
            $kabkota = DB::table('master_kabkota')->first();

            // Tahun pembanding 2096: Q3 lengkap (07, 08, 09)
            // Berat 2096: Jul=1000, Agu=1000, Sep=1000 -> Jul+Agu=2000, Full Q3=3000
            // Nilai 2096: Jul=10000, Agu=10000, Sep=10000 -> Jul+Agu=20000
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2096', '07', '10000.000000', '1000.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2096', '08', '10000.000000', '1000.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2096', '09', '10000.000000', '1000.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);

            // Tahun berjalan 2097: Q3 PARSIAL (hanya 07 & 08; 09 belum ada)
            // Sengaja buat nilai FOB NAIK (+50%: 15000 per bulan -> 30000) sementara Volume TURUN (-20%: 800 per bulan -> 1600)
            // Agar teruji bahwa Pertumbuhan Volume (YoY) TIDAK menggunakan FOB!
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2097', '07', '15000.000000', '800.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2097', '08', '15000.000000', '800.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);

            // A. Uji mode Bulanan: Volume YoY = -20.0%, FOB YoY = +50.0%
            $statSvc = app(StatisticsCalculationService::class);
            $metrics = $statSvc->getOfficialDashboardMetrics(2097, 'Ekspor', 'distribusi', ['RILIS']);
            $this->assertEquals(50.0, $metrics['yony']);
            $this->assertEquals(-20.0, $metrics['yony_volume']);

            // B. Uji mode Triwulanan Parsial (Q3 2097 vs Q3 2096):
            // 2 bulan 2097 (Jul+Agu = 30000 FOB / 1600 kg) harus dibandingkan secara setara ke Jul+Agu 2096 (20000 FOB / 2000 kg)
            // Bukan dibandingkan mentah terhadap Jul+Agu+Sep 2096 (30000 FOB / 3000 kg)
            $resTw = $this->actingAs($superAdmin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'periode_mode' => 'triwulanan',
                'tahun' => '2097',
                'triwulan' => 'Tw-III',
                'kabkota_id' => $kabkota ? $kabkota->kabkota_id : 'ALL',
            ]));

            $resTw->assertStatus(200);
            $resTw->assertJsonPath('periode_mode', 'triwulanan');
            $this->assertNull($resTw->json('summary.mtom'), 'Pertumbuhan bulanan tidak boleh dicampur ke mode triwulanan.');
            $this->assertEqualsWithDelta(30000.0, (float) $resTw->json('summary.total_fob'), 0.01);
            $this->assertEqualsWithDelta(1600.0, (float) $resTw->json('summary.total_netto'), 0.01);
            $this->assertEquals(50.0, $resTw->json('summary.yony'));
            $this->assertEquals(-20.0, $resTw->json('summary.yony_volume'));
            $this->assertTrue((bool) $resTw->json('period_analysis.is_partial'));
            $this->assertStringContainsString('belum lengkap', strtolower((string) $resTw->json('period_analysis.comparison_note')));

            // C. Uji mode Tahunan & tahun tanpa pembanding (2095)
            $resTahun = $this->actingAs($superAdmin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'periode_mode' => 'tahunan',
                'tahun' => '2097',
            ]));
            $resTahun->assertStatus(200);
            $resTahun->assertJsonPath('periode_mode', 'tahunan');
            $this->assertEquals(50.0, $resTahun->json('summary.yony'));
            $this->assertEquals(-20.0, $resTahun->json('summary.yony_volume'));

            $resNoPrev = $this->actingAs($superAdmin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'periode_mode' => 'triwulanan',
                'tahun' => '2096',
                'triwulan' => 'Tw-III',
            ]));
            $resNoPrev->assertStatus(200);
            $this->assertNull($resNoPrev->json('summary.yony'));
            $this->assertNull($resNoPrev->json('summary.yony_volume'));
        } finally {
            DB::rollBack();
        }
    }

    /**
     * 4. Autentikasi lokal tetap berjalan, password ter-hash, dan struktur persiapan SSO kompatibel.
     */
    public function test_local_authentication_and_sso_preparation_structure(): void
    {
        DB::beginTransaction();
        try {
            $localUser = User::forceCreate([
                'role_id' => 2,
                'nip' => '199001012015031001',
                'name' => 'Pegawai Lokal Uji',
                'nama' => 'Pegawai Lokal Uji',
                'email' => 'pegawai_uji_sso@sidatex.local',
                'username' => 'pegawai_lokal_uji',
                'password' => Hash::make('RahasiaBps#2026'),
                'is_active' => true,
            ]);
            $localUser->refresh();

            $this->assertNotEmpty($localUser->password);
            $this->assertTrue(Hash::check('RahasiaBps#2026', $localUser->password));
            $this->assertSame('local', $localUser->auth_provider ?? 'local');
            $this->assertTrue($localUser->usesLocalAuthentication());

            // Login gagal dengan password salah
            $this->post('/login', [
                'username' => 'pegawai_lokal_uji',
                'password' => 'salah-total',
            ])->assertSessionHasErrors('username');
            $this->assertGuest();

            // Login lokal berhasil & diarahkan ke dashboard sesuai role
            $this->post('/login', [
                'username' => 'pegawai_lokal_uji',
                'password' => 'RahasiaBps#2026',
            ])->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($localUser);

            // Logout tetap berfungsi
            $this->post('/logout')->assertRedirect(route('login'));
            $this->assertGuest();

            // Verifikasi AuthService hook SSO hanya mengembalikan user aktif yang terdaftar
            $authService = app(AuthService::class);
            $this->assertNull($authService->findActiveUserBySsoIdentity('bps-sso', 'nip-tidak-ada'));

            $localUser->update([
                'sso_id' => '199001012015031001',
                'auth_provider' => 'local',
            ]);
            $matched = $authService->findActiveUserBySsoIdentity('local', '199001012015031001');
            $this->assertNotNull($matched);
            $this->assertSame($localUser->id, $matched->id);

            // Pastikan halaman dashboard merender kartu Pertumbuhan Volume YoY & switcher periode
            $html = $this->actingAs($localUser)->get(route('dashboard'))->assertStatus(200)->getContent();
            $this->assertStringContainsString('id="kpiYonyVolume"', $html);
            $this->assertStringContainsString('id="filterPeriodeMode"', $html);
            $this->assertStringContainsString('id="cardGrowthVolYoyQtr"', $html);
        } finally {
            DB::rollBack();
        }
    }

    private function seedSentinelPeriod(
        string $sourceType,
        string $jenis,
        string $tahun,
        string $bulan,
        string $nilai,
        string $berat,
        object $hs,
        object $negara,
        object $pelabuhan,
        ?int $kabkotaId = null
    ): void {
        $now = now();
        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => "sentinel_vol_{$sourceType}_{$tahun}_{$bulan}.dbf",
            'jenis_data' => $jenis,
            'periode_tahun' => $tahun,
            'periode_bulan' => $bulan,
            'tipe_sumber' => $sourceType,
            'status' => 'RILIS',
            'uploaded_by' => 1,
            'uploaded_at' => $now,
            'released_by' => 1,
            'released_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => $hs->hs_id,
            'negara_id' => $negara->negara_id,
            'provinsi_id' => 4,
            'kabkota_id' => $kabkotaId,
            'pelabuhan_id' => $pelabuhan->pelabuhan_id,
            'jenis_transaksi' => $jenis,
            'tipe_sumber' => $sourceType,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'berat' => $berat,
            'nilai' => $nilai,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('monthly_trade_summaries')->insert([
            'batch_id' => $batchId,
            'status_visibilitas' => 'RILIS',
            'tipe_sumber' => $sourceType,
            'jenis_transaksi' => $jenis,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'hs_id' => $hs->hs_id,
            'hs2' => $hs->hs2,
            'mapping_status' => 'mapped',
            'is_migas' => 0,
            'sektor' => 'INDUSTRI PENGOLAHAN',
            'bec_category' => $hs->bec_desc,
            'provorig_key' => '1471',
            'negara_id' => $negara->negara_id,
            'provinsi_id' => 4,
            'pelabuhan_id' => $pelabuhan->pelabuhan_id,
            'pelabuhan_key' => $pelabuhan->pelabuhan_id,
            'total_berat' => $berat,
            'total_nilai' => $nilai,
            'jumlah_transaksi' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createMinimalXlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sidatex_xlsx_') . '.xlsx';
        $this->tempFiles[] = $path;

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Ekspor" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

        $sheetRowsXml = '';
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $sheetRowsXml .= "<row r=\"{$rowNum}\">";
            foreach ($row as $cIdx => $val) {
                $cellRef = $cols[$cIdx] . $rowNum;
                $escaped = htmlspecialchars((string) $val, ENT_XML1);
                $sheetRowsXml .= "<c r=\"{$cellRef}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $sheetRowsXml .= '</row>';
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRowsXml . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /**
     * 5. Tabel YoY Triwulanan: pembedaan tegas data belum tersedia (null) vs nol riil (0.0),
     * keterangan cakupan triwulan & subtitle UI, serta guard KPI pertumbuhan tanpa 0% palsu.
     */
    public function test_quarterly_yoy_distinguishes_unavailable_null_from_recorded_zero_and_renders_subtitle(): void
    {
        $superAdmin = User::where('role_id', 1)->firstOrFail();

        $page = $this->actingAs($superAdmin)->get(route('dashboard'));
        $page->assertStatus(200);
        $page->assertSee('Nilai YoY (Triwulanan)');
        $page->assertSee('Volume YoY (Triwulanan)');
        $page->assertSee('Belum tersedia');

        DB::beginTransaction();
        try {
            $hs = DB::table('master_hs')->firstOrFail();
            $negara = DB::table('master_negara')->firstOrFail();
            $pelabuhan = DB::table('master_pelabuhan')->firstOrFail();
            $kabkota = DB::table('master_kabkota')->first();

            // Tahun 2098:
            // - Q1 (01): Tercatat nilai & volume benar-benar 0.000000 (bukan kosong!)
            // - Q2: Tidak ada data sama sekali (belum tersedia)
            // - Q3 (07, 08, 09): Lengkap; sedangkan pembanding 2097 hanya punya 07 & 08 (09 belum tersedia di pembanding)
            // - Q4: Tidak ada data sama sekali (belum tersedia)
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2097', '07', '10000.000000', '1000.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2097', '08', '10000.000000', '1000.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);

            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2098', '01', '0.000000', '0.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2098', '07', '15000.000000', '800.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2098', '08', '15000.000000', '800.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);
            $this->seedSentinelPeriod('distribusi', 'Ekspor', '2098', '09', '12000.000000', '900.000000', $hs, $negara, $pelabuhan, $kabkota?->kabkota_id);

            $res = $this->actingAs($superAdmin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'periode_mode' => 'bulanan',
                'tahun' => '2098',
            ]));

            $res->assertStatus(200);
            $quarters = $res->json('quarterly_yoy');
            $this->assertCount(4, $quarters);

            // Q1: nol yang benar-benar tercatat -> has_curr_data true, curr_fob === 0, curr_netto === 0, YoY null
            $q1 = $quarters[0];
            $this->assertTrue($q1['has_curr_data']);
            $this->assertSame(0, $q1['curr_fob']);
            $this->assertSame(0, $q1['curr_netto']);
            $this->assertNull($q1['fob_yoy']);
            $this->assertNull($q1['volume_yoy']);

            // Q2 & Q4: data belum tersedia -> has_curr_data false, curr_fob === null, curr_netto === null, YoY null
            foreach ([$quarters[1], $quarters[3]] as $emptyQ) {
                $this->assertFalse($emptyQ['has_curr_data']);
                $this->assertNull($emptyQ['curr_fob']);
                $this->assertNull($emptyQ['curr_netto']);
                $this->assertNull($emptyQ['fob_yoy']);
                $this->assertNull($emptyQ['volume_yoy']);
                $this->assertStringContainsString('belum tersedia', strtolower((string) $emptyQ['comparison_note']));
            }

            // Q3: 2098 punya Jul, Agu, Sep; 2097 hanya punya Jul, Agu -> hitung setara pada Jul+Agu (+50% / -20%) & jelaskan Sep belum tersedia
            $q3 = $quarters[2];
            $this->assertTrue($q3['has_curr_data']);
            $this->assertEqualsWithDelta(42000.0, (float) $q3['curr_fob'], 0.01);
            $this->assertEqualsWithDelta(2500.0, (float) $q3['curr_netto'], 0.01);
            $this->assertEquals(50.0, $q3['fob_yoy']);
            $this->assertEquals(-20.0, $q3['volume_yoy']);
            $this->assertStringContainsString('Sep belum tersedia', (string) $q3['comparison_note']);

            // Q-to-Q pada 2098 harus null karena Q2 belum tersedia (bukan 0%)
            $this->assertNull($res->json('summary.qtoq'));
            // YoY Nilai & Volume pada Sep 2098 harus null karena pembanding Sep 2097 belum tersedia (bukan 0%)
            $this->assertNull($res->json('summary.yony'));
            $this->assertNull($res->json('summary.yony_volume'));
        } finally {
            DB::rollBack();
        }
    }
}
