<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FilteringController;
use App\Http\Controllers\NeracaController;
use App\Models\User;
use App\Services\BrsDataProcessingService;
use App\Services\DbfReaderService;
use App\Services\DbfUploadValidationService;
use App\Services\StatisticsCalculationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NeracaEksporJan2025ValidationRegressionTest extends TestCase
{
    use DatabaseTransactions;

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

    public function test_january_2025_neraca_ekspor_preview_validates_all_912_rows_with_1400_support(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();

        // Verifikasi 1400 terdaftar di master_wilayah_bps (level 1 Provinsi) dan TIDAK ada di master_kabkota
        $wilayah1400 = DB::table('master_wilayah_bps')->where('kode_wilayah', '1400')->first();
        $this->assertNotNull($wilayah1400);
        $this->assertSame(1, (int) $wilayah1400->level);
        $this->assertSame('14', $wilayah1400->kode_provinsi);
        $this->assertTrue((bool) $wilayah1400->is_riau);
        $this->assertFalse(DB::table('master_kabkota')->where('kode_kabkota', '1400')->exists());

        $path = base_path('referensi_bps/ekspor_neraca/2025/14_Atap_ekspor_2501_PROVORIG_based.dbf');
        $this->assertFileExists($path);

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($path, basename($path), 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Ekspor',
        ]);

        $previewRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('sumber_data', 'neraca')
            ->assertJsonPath('jenis_data', 'Ekspor')
            ->assertJsonPath('tahun', 2025)
            ->assertJsonPath('bulan', 1)
            ->assertJsonPath('data.total_baris', 912)
            ->assertJsonPath('data.baris_valid', 912)
            ->assertJsonPath('data.baris_invalid', 0)
            ->assertJsonPath('data.total_nilai_usd_exact', '1492936353.183100')
            ->assertJsonPath('data.total_berat_kg_exact', '1962020825.241000')
            ->assertJsonPath('data.unmapped.count', 0)
            ->assertJsonPath('data.errors', []);

        $sample = $previewRes->json('data.preview_sample');
        $this->assertSame('03011195', $sample[0]['hs']);
        $this->assertSame('Taiwan', $sample[0]['negara']);
        $this->assertSame('IDCGK', $sample[0]['pelabuhan']);
        $this->assertSame('VALID', $sample[0]['status']);
        $this->assertSame('28500.000000', $sample[0]['nilai_usd']);
        $this->assertSame('95.000000', $sample[0]['berat_kg']);

        $this->assertSame('03011195', $sample[1]['hs']);
        $this->assertSame('Singapura', $sample[1]['negara']);
        $this->assertSame('IDCGK', $sample[1]['pelabuhan']);
        $this->assertSame('VALID', $sample[1]['status']);

        $validator = app(DbfUploadValidationService::class);
        $valResult = $validator->validateAndPreview($path, basename($path), 'neraca', 'ekspor', 5);
        $this->assertSame(912, $valResult['total_baris']);
        $this->assertSame(912, $valResult['baris_valid']);
        $this->assertSame(0, $valResult['baris_invalid']);
    }

    public function test_storing_january_2025_neraca_ekspor_preserves_null_kabkota_for_1400_and_aggregates_provincial_totals(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();

        $path = base_path('referensi_bps/ekspor_neraca/2025/14_Atap_ekspor_2501_PROVORIG_based.dbf');
        $res = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($path, basename($path), 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Ekspor',
            'status_final' => 'RILIS',
        ]);

        $res->assertStatus(200)->assertJsonPath('success', true);
        $batchId = (int) $res->json('data.batch_id');

        $riauProvinsiId = (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id');
        $this->assertGreaterThan(0, $riauProvinsiId);

        // Semua 912 baris tersimpan dengan provinsi_id Riau; tepat 891 terpetakan ke kab/kota & 21 baris (1400) memiliki kabkota_id NULL
        $storedCount = DB::table('neraca_transactions')->where('batch_id', $batchId)->count();
        $mappedKabCount = DB::table('neraca_transactions')->where('batch_id', $batchId)->whereNotNull('kabkota_id')->count();
        $nullKabCount = DB::table('neraca_transactions')->where('batch_id', $batchId)->whereNull('kabkota_id')->count();
        $riauProvCount = DB::table('neraca_transactions')->where('batch_id', $batchId)->where('provinsi_id', $riauProvinsiId)->count();

        $this->assertSame(912, $storedCount);
        $this->assertSame(891, $mappedKabCount);
        $this->assertSame(21, $nullKabCount);
        $this->assertSame(912, $riauProvCount);

        $nullKabTotals = DB::table('neraca_transactions')
            ->where('batch_id', $batchId)
            ->whereNull('kabkota_id')
            ->selectRaw('SUM(nilai) as sum_nilai, SUM(berat) as sum_berat')
            ->first();
        $this->assertEqualsWithDelta(18.0, (float) $nullKabTotals->sum_nilai, 0.0001);
        $this->assertEqualsWithDelta(46.6, (float) $nullKabTotals->sum_berat, 0.0001);

        $totals = DB::table('neraca_transactions')
            ->where('batch_id', $batchId)
            ->selectRaw('SUM(nilai) as total_nilai, SUM(berat) as total_berat')
            ->first();
        $this->assertEqualsWithDelta(1492936353.1831, (float) $totals->total_nilai, 0.01);
        $this->assertEqualsWithDelta(1962020825.2410, (float) $totals->total_berat, 0.01);

        // Konsistensi agregasi BRS (Tier 1 monthly_trade_summaries & Tier 2 brs_indicator_summaries) tanpa duplikasi/hilang
        $mtsAgg = DB::table('monthly_trade_summaries')
            ->where('batch_id', $batchId)
            ->selectRaw('SUM(jumlah_transaksi) as tx_cnt, SUM(total_nilai) as sum_nilai, SUM(total_berat) as sum_berat')
            ->first();
        $this->assertSame(912, (int) $mtsAgg->tx_cnt);
        $this->assertEqualsWithDelta(1492936353.1831, (float) $mtsAgg->sum_nilai, 0.01);
        $this->assertEqualsWithDelta(1962020825.2410, (float) $mtsAgg->sum_berat, 0.01);

        $brsTotal = DB::table('brs_indicator_summaries')
            ->where('batch_id', $batchId)
            ->where('kategori_dimensi', 'TOTAL')
            ->first();
        $this->assertNotNull($brsTotal);
        $this->assertEqualsWithDelta(1492936353.1831, (float) $brsTotal->nilai_usd, 0.01);

        // Konsistensi DashboardController (metrics & payload lengkap), FilteringController, NeracaController
        $this->actingAs($admin);
        $dashMetrics = app(DashboardController::class)->metrics(Request::create('/dashboard/metrics', 'GET', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2025',
            'bulan' => '1',
        ]))->getData(true)['data'];
        $this->assertEqualsWithDelta(1492936353.1831, (float) $dashMetrics['total_fob'], 0.01);
        $this->assertEqualsWithDelta(1962020825.2410, (float) $dashMetrics['total_netto'], 0.01);

        $dashPayload = app(DashboardController::class)->compileDashboardPayload(Request::create('/dashboard', 'GET', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2025',
            'bulan' => '1',
        ]), $admin, false);
        $this->assertEqualsWithDelta(1492936353.1831, (float) $dashPayload['summary']['total_fob'], 0.01);

        $filterRes = app(FilteringController::class)->query(Request::create('/filtering-data/query', 'GET', [
            'tipe_sumber' => 'neraca',
            'jenis_transaksi' => 'Ekspor',
            'tahun' => '2025',
            'bulan' => '1',
        ]))->getData(true);
        $this->assertSame(912, (int) $filterRes['summary']['total_rows']);
        $this->assertSame('1492936353.183100', $filterRes['summary']['total_nilai_fob_exact']);

        $neracaMetrics = app(NeracaController::class)->getMetrics(Request::create('/neraca/metrics', 'GET', ['tahun' => '2025']))->getData(true);
        $this->assertEqualsWithDelta(1492936353.1831, (float) $neracaMetrics['summary']['total_ekspor_fob'], 0.01);

        // Filter Kab/Kota TIDAK boleh menampilkan 1400 sebagai pilihan kabupaten/kota
        $filterOpts = app(StatisticsCalculationService::class)->getAvailableFilterOptions(['RILIS', 'PRIVATE']);
        $neracaKabs = collect($filterOpts['by_source']['neraca']['kabkotas'] ?? []);
        $kabCodes = collect($filterOpts['kabkotas'])->pluck('kode_kabkota')->merge($neracaKabs->pluck('kode_kabkota'))->all();
        $kabNames = collect($filterOpts['kabkotas'])->pluck('nama_kabkota')->merge($neracaKabs->pluck('nama_kabkota'))->all();
        $this->assertNotContains('1400', $kabCodes);
        $this->assertNotContains('Provinsi Riau (Kab/Kota Tidak Dirinci)', $kabNames);
        $this->assertContains('1471', $kabCodes);
    }

    public function test_master_wilayah_riau_1400_seeder_is_safe_and_idempotent(): void
    {
        $seeder = new \Database\Seeders\MasterWilayahRiau1400Seeder();
        $seeder->run();
        $seeder->run();

        $rows = DB::table('master_wilayah_bps')->where('kode_wilayah', '1400')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]->level);
        $this->assertSame('14', $rows[0]->kode_provinsi);
        $this->assertTrue((bool) $rows[0]->is_riau);
        $this->assertFalse(DB::table('master_kabkota')->where('kode_kabkota', '1400')->exists());
    }

    public function test_regression_for_1400_normal_kabkota_and_unknown_region_codes(): void
    {
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'neraca_ekspor_errs_' . uniqid('', true) . '.dbf';

        try {
            $this->createSyntheticDbf(
                $tmpPath,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVORIG2', 'type' => 'C', 'length' => 2],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
                    ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 5],
                    ['name' => 'NETTO', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                    ['name' => 'FOB', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                    ['name' => 'KETERANGAN', 'type' => 'C', 'length' => 10],
                ],
                [
                    // 1. Valid: Kab/Kota normal (1471 Pekanbaru) via IDCGK (31434)
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '31', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'TW', 'NEGARA' => '115',
                        'PELABUHAN' => '31434', 'NETTO' => '95.000000', 'FOB' => '28500.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    // 2. Valid: Provinsi Riau tidak dirinci (1400) via IDCGK (31434) -> kabkota_id NULL, provinsi Riau
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '15111000', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '31', 'PROVORIG' => '1400', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '31434', 'NETTO' => '0.500000', 'FOB' => '5.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    // 3. Error: Kode wilayah Riau tidak dikenal (1499 tidak ada di master_wilayah_bps)
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '31', 'PROVORIG' => '1499', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '31434', 'NETTO' => '10.000000', 'FOB' => '950.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    // 4. Error: PROVORIG2 (12) tidak sesuai provinsi PELABUHAN (31434) maupun Riau (14)
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '12', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '31434', 'NETTO' => '10.000000', 'FOB' => '950.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    // 5. Error: PROVORIG bukan wilayah Riau (1271 Medan)
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDBLW',
                        'PROVORIG2' => '12', 'PROVORIG' => '1271', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '12144', 'NETTO' => '10.000000', 'FOB' => '950.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    // 6. Error: PROVORIG kosong
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDDUM',
                        'PROVORIG2' => '14', 'PROVORIG' => '', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '14225', 'NETTO' => '10.000000', 'FOB' => '950.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    // 7. Error: Format desimal koma pada DBF tetap ditolak tanpa distorsi nilai
                    [
                        'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDDUM',
                        'PROVORIG2' => '14', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '14225', 'NETTO' => '12,50', 'FOB' => '950.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                ]
            );

            $brs = app(BrsDataProcessingService::class);
            $res = $brs->validateAndEnrich($tmpPath, 'neraca_ekspor_errs.dbf', 'neraca', 'ekspor', ['sample_limit' => 10]);

            $this->assertSame(7, $res['meta']['total_baris']);
            $this->assertSame(2, $res['meta']['baris_valid']);
            $this->assertSame(5, $res['meta']['baris_invalid']);
            $this->assertSame(1, $res['meta']['numeric_error_count']);

            // Baris 1 (1471) memiliki kabkota_id valid; Baris 2 (1400) memiliki kabkota_id NULL dengan provinsi_id Riau
            $validRows = $res['enriched_rows'];
            $this->assertNotNull($validRows[0]['kabkota_id']);
            $this->assertNull($validRows[1]['kabkota_id']);
            $this->assertSame($validRows[0]['provinsi_id'], $validRows[1]['provinsi_id']);

            $errsByRow = collect($res['errors'])->keyBy('baris');
            $this->assertStringContainsString("Kab/Kota produsen '1499' belum terdaftar di Master Wilayah.", $errsByRow[3]['alasan']);
            $this->assertStringContainsString("PROVORIG2 '12' bukan provinsi asal barang Riau (14).", $errsByRow[4]['alasan']);
            $this->assertStringContainsString("PROVORIG2 '12' bukan provinsi asal barang Riau (14).", $errsByRow[5]['alasan']);
            $this->assertStringContainsString("Kode Kab/Kota asal komoditas (PROVORIG) kosong", $errsByRow[6]['alasan']);
            $this->assertStringContainsString("bukan format desimal valid", $errsByRow[7]['alasan']);

            $this->assertSame('invalid', DbfReaderService::parseNullableDecimal('12,50', 6)['status']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_distribusi_and_neraca_impor_validation_rules_remain_unchanged(): void
    {
        $tmpDist = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dist_ekspor_rule_' . uniqid('', true) . '.dbf';
        $tmpImp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'neraca_impor_0125_' . uniqid('', true) . '.dbf';

        try {
            // Distribusi Ekspor tetap menolak PROVPOD != '14' meski PROVORIG = '1471' & PELABUHAN = '31434'
            $this->createSyntheticDbf(
                $tmpDist,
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
                [[
                    'YEAR' => '2025', 'MTH' => '01', 'KODE_HS' => '03011195', 'PEL_MUAT' => 'IDCGK',
                    'PROVPOD' => '31', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'TW', 'NEGARA' => '115',
                    'PELABUHAN' => '31434', 'NETTO' => '10.000000', 'FOB' => '100.000000',
                ]]
            );

            $brs = app(BrsDataProcessingService::class);
            $distRes = $brs->validateAndEnrich($tmpDist, 'dist_ekspor_rule.dbf', 'distribusi', 'ekspor');
            $this->assertSame(0, $distRes['meta']['baris_valid']);
            $this->assertSame(1, $distRes['meta']['baris_invalid']);
            $this->assertStringContainsString("PROVPOD '31' bukan pelabuhan muat Riau (14).", $distRes['errors'][0]['alasan']);

            // Neraca Impor tetap menolak PROV_KPPBC != '14'
            $this->createSyntheticDbf(
                $tmpImp,
                [
                    ['name' => 'TIPE', 'type' => 'C', 'length' => 1],
                    ['name' => 'JENIS', 'type' => 'C', 'length' => 3],
                    ['name' => 'HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'K_NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'NEG_ASAL', 'type' => 'C', 'length' => 2],
                    ['name' => 'K_PELB', 'type' => 'C', 'length' => 5],
                    ['name' => 'PEL_BONG', 'type' => 'C', 'length' => 5],
                    ['name' => 'KPPBC', 'type' => 'C', 'length' => 6],
                    ['name' => 'NAMA_KPPBC', 'type' => 'C', 'length' => 20],
                    ['name' => 'PROV_KPPBC', 'type' => 'C', 'length' => 2],
                    ['name' => 'B0125', 'type' => 'N', 'length' => 16, 'decimals' => 4],
                    ['name' => 'N0125', 'type' => 'N', 'length' => 16, 'decimals' => 4],
                ],
                [[
                    'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '10019919', 'K_NEGARA' => '122',
                    'NEG_ASAL' => 'SG', 'K_PELB' => '14225', 'PEL_BONG' => 'IDDUM', 'KPPBC' => '040300',
                    'NAMA_KPPBC' => 'KPPBC TANJUNG PRIOK', 'PROV_KPPBC' => '31', 'B0125' => '100.0000', 'N0125' => '500.0000',
                ]]
            );

            $impRes = $brs->validateAndEnrich($tmpImp, '14_impor_atap_kppbc_0125.dbf', 'neraca', 'impor');
            $this->assertSame(0, $impRes['meta']['baris_valid']);
            $this->assertSame(1, $impRes['meta']['baris_invalid']);
            $this->assertStringContainsString("PROV_KPPBC '31' bukan pabean wilayah Riau (14).", $impRes['errors'][0]['alasan']);
        } finally {
            @unlink($tmpDist);
            @unlink($tmpImp);
        }
    }

    /**
     * @param array<int, array{name:string, type:string, length:int, decimals?:int}> $fields
     * @param array<int, array<string, string>> $rows
     */
    private function createSyntheticDbf(string $path, array $fields, array $rows): void
    {
        $headerLength = 32 + (count($fields) * 32) + 1;
        $recordLength = 1 + array_sum(array_column($fields, 'length'));

        $header = pack(
            'CCCCVvvxxxxxxxxxxxxxxxxxxxx',
            0x03,
            25,
            1,
            1,
            count($rows),
            $headerLength,
            $recordLength
        );

        foreach ($fields as $f) {
            $header .= str_pad(substr($f['name'], 0, 10), 11, "\x00")
                . $f['type']
                . pack('V', 0)
                . pack('CC', $f['length'], $f['decimals'] ?? 0)
                . str_repeat("\x00", 14);
        }
        $header .= "\x0D";

        $body = '';
        foreach ($rows as $row) {
            $rec = ' ';
            foreach ($fields as $f) {
                $val = (string) ($row[$f['name']] ?? '');
                $rec .= $f['type'] === 'N'
                    ? str_pad(substr($val, -$f['length']), $f['length'], ' ', STR_PAD_LEFT)
                    : str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
            }
            $body .= $rec;
        }
        file_put_contents($path, $header . $body . "\x1A");
    }
}
