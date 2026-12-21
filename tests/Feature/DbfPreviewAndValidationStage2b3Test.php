<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DbfIngestionService;
use App\Services\DbfReaderService;
use App\Services\DbfUploadValidationService;
use App\Services\Parsers\ExportDistributionDbfParser;
use App\Services\Parsers\ExportNeracaDbfParser;
use App\Services\Parsers\ImportDistributionDbfParser;
use App\Services\Parsers\ImportNeracaDbfParser;
use App\Services\TradeAggregationService;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DbfPreviewAndValidationStage2b3Test extends TestCase
{
    /**
     * 1. Test DbfUploadValidationService secara terisolasi untuk 4 varian parser.
     */
    public function test_dbf_upload_validation_service_routes_all_four_parsers_accurately(): void
    {
        $service = app(DbfUploadValidationService::class);

        // A. Distribusi Ekspor
        $pathDistExp = base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2609_POD_based.DBF');
        $this->assertFileExists($pathDistExp);
        $resDistExp = $service->validateAndPreview($pathDistExp, '14_Atap_ekspor_2609_POD_based.DBF', 'distribusi', 'ekspor');
        $this->assertEquals('distribusi', $resDistExp['sumber_data']);
        $this->assertEquals('ekspor', $resDistExp['jenis_transaksi']);
        $this->assertEquals(2026, $resDistExp['tahun']);
        $this->assertEquals(9, $resDistExp['bulan']);
        $this->assertEquals(841, $resDistExp['total_baris']);
        $this->assertEquals(841, $resDistExp['baris_valid']);
        $this->assertEquals(0, $resDistExp['baris_invalid']);
        $this->assertNotEmpty($resDistExp['sample_data']);

        // B. Distribusi Impor
        $pathDistImp = base_path('referensi_bps/impor_distribusi/2026/14_impor_atap_kdprov_0926.DBF');
        $this->assertFileExists($pathDistImp);
        $resDistImp = $service->validateAndPreview($pathDistImp, '14_impor_atap_kdprov_0926.DBF', 'distribusi', 'impor');
        $this->assertEquals('distribusi', $resDistImp['sumber_data']);
        $this->assertEquals('impor', $resDistImp['jenis_transaksi']);
        $this->assertEquals(2026, $resDistImp['tahun']);
        $this->assertEquals(9, $resDistImp['bulan']);
        $this->assertEquals(931, $resDistImp['total_baris']);
        $this->assertEquals(931, $resDistImp['baris_valid']);
        $this->assertEquals(0, $resDistImp['baris_invalid']);

        // C. Neraca Ekspor
        $pathNeracaExp = base_path('referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2609_PROVORIG_based.DBF');
        if (file_exists($pathNeracaExp) && is_readable($pathNeracaExp)) {
            $resNeracaExp = $service->validateAndPreview($pathNeracaExp, '14_Atap_ekspor_2609_PROVORIG_based.DBF', 'neraca', 'ekspor');
            $this->assertEquals('neraca', $resNeracaExp['sumber_data']);
            $this->assertEquals('ekspor', $resNeracaExp['jenis_transaksi']);
            $this->assertEquals(2026, $resNeracaExp['tahun']);
            $this->assertEquals(9, $resNeracaExp['bulan']);
            $this->assertEquals(950, $resNeracaExp['total_baris']);
            $this->assertEquals(950, $resNeracaExp['baris_valid']);
        }

        // D. Neraca Impor (KPPBC 15 Kolom)
        $pathNeracaImp = base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_0826.DBF');
        if (file_exists($pathNeracaImp) && is_readable($pathNeracaImp)) {
            $resNeracaImp = $service->validateAndPreview($pathNeracaImp, '14_impor_atap_kppbc_0826.DBF', 'neraca', 'impor');
            $this->assertEquals('neraca', $resNeracaImp['sumber_data']);
            $this->assertEquals('impor', $resNeracaImp['jenis_transaksi']);
            $this->assertEquals(2026, $resNeracaImp['tahun']);
            $this->assertEquals(8, $resNeracaImp['bulan']);
            $this->assertEquals(1021, $resNeracaImp['total_baris']);
            $this->assertEquals(1021, $resNeracaImp['baris_valid']);
            $this->assertArrayHasKey('kppbc', $resNeracaImp['sample_data'][0]);
            $this->assertArrayHasKey('nama_kppbc', $resNeracaImp['sample_data'][0]);
        }
    }

    /**
     * 2. Test Endpoint HTTP POST /upload-data/preview untuk Distribusi Ekspor & Impor.
     */
    public function test_http_preview_endpoint_supports_distribusi_ekspor_and_impor(): void
    {
        $admin = User::where('role_id', 1)->first();
        $this->assertNotNull($admin);

        // Ekspor Distribusi
        $fileExp = new UploadedFile(
            base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2609_POD_based.DBF'),
            '14_Atap_ekspor_2609_POD_based.DBF',
            'application/octet-stream',
            null,
            true
        );

        $resExp = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $fileExp,
            'sumber_data_final' => 'Distribusi',
            'jenis_data_final' => 'Ekspor',
        ]);

        $resExp->assertStatus(200);
        $resExp->assertJsonPath('success', true);
        $resExp->assertJsonPath('sumber_data', 'distribusi');
        $resExp->assertJsonPath('jenis_data', 'Ekspor');
        $resExp->assertJsonPath('jumlah_baris', 841);
        $resExp->assertJsonPath('tahun', 2026);
        $resExp->assertJsonPath('bulan', 9);

        // Impor Distribusi
        $fileImp = new UploadedFile(
            base_path('referensi_bps/impor_distribusi/2026/14_impor_atap_kdprov_0926.DBF'),
            '14_impor_atap_kdprov_0926.DBF',
            'application/octet-stream',
            null,
            true
        );

        $resImp = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $fileImp,
            'sumber_data_final' => 'Distribusi',
            'jenis_data_final' => 'Impor',
        ]);

        $resImp->assertStatus(200);
        $resImp->assertJsonPath('success', true);
        $resImp->assertJsonPath('sumber_data', 'distribusi');
        $resImp->assertJsonPath('jenis_data', 'Impor');
        $resImp->assertJsonPath('jumlah_baris', 931);
    }

    /**
     * 3. Test Endpoint HTTP POST /upload-data/preview untuk Neraca Ekspor & Impor.
     */
    public function test_http_preview_endpoint_supports_neraca_ekspor_and_impor(): void
    {
        $admin = User::where('role_id', 1)->first();
        $this->assertNotNull($admin);

        $pathNeracaExp = base_path('referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2609_PROVORIG_based.DBF');
        if (file_exists($pathNeracaExp) && is_readable($pathNeracaExp)) {
            $fileExp = new UploadedFile(
                $pathNeracaExp,
                '14_Atap_ekspor_2609_PROVORIG_based.DBF',
                'application/octet-stream',
                null,
                true
            );

            $resExp = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $fileExp,
                'sumber_data_final' => 'Neraca',
                'jenis_data_final' => 'Ekspor',
            ]);

            $resExp->assertStatus(200);
            $resExp->assertJsonPath('success', true);
            $resExp->assertJsonPath('sumber_data', 'neraca');
            $resExp->assertJsonPath('jenis_data', 'Ekspor');
            $resExp->assertJsonPath('jumlah_baris', 950);
        }

        $pathNeracaImp = base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_0826.DBF');
        if (file_exists($pathNeracaImp) && is_readable($pathNeracaImp)) {
            $fileImp = new UploadedFile(
                $pathNeracaImp,
                '14_impor_atap_kppbc_0826.DBF',
                'application/octet-stream',
                null,
                true
            );

            $resImp = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $fileImp,
                'sumber_data_final' => 'Neraca',
                'jenis_data_final' => 'Impor',
            ]);

            $resImp->assertStatus(200);
            $resImp->assertJsonPath('success', true);
            $resImp->assertJsonPath('sumber_data', 'neraca');
            $resImp->assertJsonPath('jenis_data', 'Impor');
            $resImp->assertJsonPath('jumlah_baris', 1021);
        }
    }

    /**
     * 4. Verifikasi bahwa Preview bersifat READ-ONLY dan TIDAK mengubah basis data.
     */
    public function test_preview_is_strictly_read_only_and_does_not_mutate_database(): void
    {
        $admin = User::where('role_id', 1)->first();
        $this->assertNotNull($admin);

        $distCountBefore = DB::table('distribusi_transactions')->count();
        $neracaCountBefore = DB::table('neraca_transactions')->count();
        $batchCountBefore = DB::table('data_batches')->count();

        $fileExp = new UploadedFile(
            base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2609_POD_based.DBF'),
            '14_Atap_ekspor_2609_POD_based.DBF',
            'application/octet-stream',
            null,
            true
        );

        $response = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $fileExp,
            'sumber_data_final' => 'Distribusi',
            'jenis_data_final' => 'Ekspor',
        ]);

        $response->assertStatus(200);

        $distCountAfter = DB::table('distribusi_transactions')->count();
        $neracaCountAfter = DB::table('neraca_transactions')->count();
        $batchCountAfter = DB::table('data_batches')->count();

        $this->assertSame($distCountBefore, $distCountAfter, 'Tabel distribusi_transactions tidak boleh berubah saat preview.');
        $this->assertSame($neracaCountBefore, $neracaCountAfter, 'Tabel neraca_transactions tidak boleh berubah saat preview.');
        $this->assertSame($batchCountBefore, $batchCountAfter, 'Tabel data_batches tidak boleh bertambah saat preview.');
    }

    /**
     * 5. Bulan satu digit ('09') wajib terdeteksi pada duplikasi preview dan ditolak saat ingestion.
     */
    public function test_dbf_validation_and_ingestion_detects_and_prevents_single_digit_month_09_duplication(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $pathExp = base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2609_POD_based.DBF');
        $this->assertFileExists($pathExp);

        DB::beginTransaction();
        try {
            $activeSepBatch = DB::table('data_batches')
                ->where('tipe_sumber', 'distribusi')
                ->whereRaw('LOWER(jenis_data) = ?', ['ekspor'])
                ->where('periode_tahun', '2026')
                ->where('periode_bulan', '09')
                ->whereNotIn('batch_id', function ($query) {
                    $query->select('batch_id')->from('trash')->whereNull('restored_at');
                })
                ->first();

            if (!$activeSepBatch) {
                $insertedId = DB::table('data_batches')->insertGetId([
                    'nama_file' => 'batch_sep_2026_existing.dbf',
                    'jenis_data' => 'Ekspor',
                    'periode_tahun' => '2026',
                    'periode_bulan' => '09',
                    'tipe_sumber' => 'distribusi',
                    'ukuran_file' => '0.10',
                    'status' => 'PRIVATE',
                    'uploaded_by' => $admin->id,
                    'uploaded_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $activeSepBatch = DB::table('data_batches')->where('batch_id', $insertedId)->first();
            }

            $this->assertSame('2026', $activeSepBatch->periode_tahun);
            $this->assertSame('09', $activeSepBatch->periode_bulan);

            $validationService = app(DbfUploadValidationService::class);
            $preview = $validationService->validateAndPreview(
                $pathExp,
                '14_Atap_ekspor_2609_POD_based.DBF',
                'distribusi',
                'ekspor'
            );

            $this->assertSame(2026, $preview['tahun']);
            $this->assertSame(9, $preview['bulan']);
            $this->assertNotNull($preview['duplikasi_batch'], 'Batch periode 2026/09 wajib terdeteksi sebagai duplikat pada preview.');
            $this->assertSame((int) $activeSepBatch->batch_id, (int) $preview['duplikasi_batch']['batch_id']);
            $this->assertSame($activeSepBatch->nama_file, $preview['duplikasi_batch']['nama_file']);

            $batchCountBefore = DB::table('data_batches')->count();
            $ingestionService = app(DbfIngestionService::class);

            $duplicateBlocked = false;
            try {
                $ingestionService->ingest(
                    $pathExp,
                    '14_Atap_ekspor_2609_POD_based.DBF',
                    'distribusi',
                    'ekspor',
                    (int) $admin->id,
                    'PRIVATE',
                    false
                );
            } catch (\Exception $e) {
                $duplicateBlocked = true;
                $this->assertStringContainsString('sudah pernah', $e->getMessage());
            }

            $this->assertTrue($duplicateBlocked, 'Ingestion wajib menolak duplikasi periode bulan 09 tahun 2026.');
            $this->assertSame($batchCountBefore, DB::table('data_batches')->count());
        } finally {
            DB::rollBack();
        }
    }

    /**
     * 6. Bulan dua digit ('11') dan tahun empat digit ('2026') wajib terdeteksi dan dicegah duplikasinya.
     */
    public function test_dbf_validation_and_ingestion_detects_and_prevents_two_digit_month_and_four_digit_year_duplication(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $sampleHs = DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->first();
        $sampleNegara = DB::table('master_negara')->first();
        $samplePelabuhan = DB::table('master_pelabuhan')->first();
        $this->assertNotNull($sampleHs);
        $this->assertNotNull($sampleNegara);
        $this->assertNotNull($samplePelabuhan);

        $tempDbf = tempnam(sys_get_temp_dir(), 'sidatex_dbf_1126_');
        $this->assertNotFalse($tempDbf);
        file_put_contents($tempDbf, 'DUMMY_DBF_HEADER');

        DB::beginTransaction();
        try {
            $existingBatchId = DB::table('data_batches')->insertGetId([
                'nama_file' => 'batch_nov_2026_existing.dbf',
                'jenis_data' => 'Ekspor',
                'periode_tahun' => '2026',
                'periode_bulan' => '11',
                'tipe_sumber' => 'distribusi',
                'ukuran_file' => '0.05',
                'status' => 'RILIS',
                'uploaded_by' => $admin->id,
                'uploaded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $stubExportParser = new class (
                app(DbfReaderService::class),
                $sampleHs->hs_code,
                $sampleNegara->kode_negara,
                $samplePelabuhan->kode_pelabuhan
            ) extends ExportDistributionDbfParser {
                public function __construct(
                    DbfReaderService $dbfReader,
                    private readonly string $hsCode,
                    private readonly string $negaraKode,
                    private readonly string $pelabuhanKode
                ) {
                    parent::__construct($dbfReader);
                }

                public function inspect(string $filePath, ?string $originalFilename = null): array
                {
                    return [
                        'format' => 'DBF',
                        'modul' => 'distribusi',
                        'jenis_transaksi' => 'ekspor',
                        'tahun' => 2026,
                        'bulan' => 11,
                        'total_baris' => 1,
                        'fields' => ['YEAR', 'MTH', 'KODE_HS', 'NEGARA', 'PELABUHAN', 'NETTO', 'FOB'],
                        'sample_rows' => [],
                    ];
                }

                public function parseStream(string $filePath, ?int $limit = null, int $offset = 0, ?string $originalFilename = null): Generator
                {
                    yield [
                        'raw' => ['YEAR' => 2026, 'MTH' => 11],
                        'hs_code' => $this->hsCode,
                        'hs2' => substr($this->hsCode, 0, 2),
                        'tahun' => 2026,
                        'bulan' => 11,
                        'pelabuhan_bps' => $this->pelabuhanKode,
                        'pelabuhan_locode' => '',
                        'negara_kode' => $this->negaraKode,
                        'negara_iso' => '',
                        'provpod' => '14',
                        'provorig' => '1471',
                        'kategori_barang' => 'NonMigas',
                        'berat_kg' => '1000.000000',
                        'nilai_usd' => '2500.000000',
                        'jenis_transaksi' => 'ekspor',
                        'tipe_sumber' => 'distribusi',
                    ];
                }
            };

            $validationService = new DbfUploadValidationService(
                $stubExportParser,
                app(ImportDistributionDbfParser::class),
                app(ExportNeracaDbfParser::class),
                app(ImportNeracaDbfParser::class)
            );

            $preview = $validationService->validateAndPreview(
                $tempDbf,
                '14_Atap_ekspor_2611_POD_based.DBF',
                'distribusi',
                'ekspor'
            );

            $this->assertSame(2026, $preview['tahun']);
            $this->assertSame(11, $preview['bulan']);
            $this->assertNotNull($preview['duplikasi_batch'], 'Batch periode 2026/11 wajib terdeteksi sebagai duplikat pada preview.');
            $this->assertSame($existingBatchId, (int) $preview['duplikasi_batch']['batch_id']);

            $batchCountBefore = DB::table('data_batches')->count();
            $ingestionService = new DbfIngestionService(
                $validationService,
                app(TradeAggregationService::class)
            );

            $duplicateBlocked = false;
            try {
                $ingestionService->ingest(
                    $tempDbf,
                    '14_Atap_ekspor_2611_POD_based.DBF',
                    'distribusi',
                    'ekspor',
                    (int) $admin->id,
                    'PRIVATE',
                    false
                );
            } catch (\Exception $e) {
                $duplicateBlocked = true;
                $this->assertStringContainsString('sudah pernah', $e->getMessage());
            }

            $this->assertTrue($duplicateBlocked, 'Ingestion wajib menolak duplikasi periode bulan 11 tahun 2026.');
            $this->assertSame($batchCountBefore, DB::table('data_batches')->count());
        } finally {
            DB::rollBack();
            if (file_exists($tempDbf)) {
                @unlink($tempDbf);
            }
        }
    }
}
