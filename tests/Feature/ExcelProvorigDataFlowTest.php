<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use App\Services\DistributionStatisticsService;
use App\Services\ExcelTransactionParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ExcelProvorigDataFlowTest extends TestCase
{
    private array $tempFiles = [];
    private array $createdBatchIds = [];
    private array $createdActivityLogIds = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && file_exists($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        if (!empty($this->createdBatchIds)) {
            DB::table('brs_indicator_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_origin_trade_summaries')->whereIn('tahun', [2093, 2094])->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
            $this->createdBatchIds = [];
        }

        if (!empty($this->createdActivityLogIds)) {
            DB::table('activity_logs')->whereIn('log_id', $this->createdActivityLogIds)->delete();
            $this->createdActivityLogIds = [];
        }

        parent::tearDown();
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     */
    private function createXlsx(string $sheetTitle, array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetTitle);

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $val) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex + 1);
                $cellRef = $colLetter . ($rowIndex + 1);
                $sheet->setCellValueExplicit($cellRef, (string) $val, DataType::TYPE_STRING);
            }
        }

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p32_provorig_' . uniqid('', true) . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);
        $spreadsheet->disconnectWorksheets();
        $this->tempFiles[] = $tmpPath;

        return $tmpPath;
    }

    private function validMasterCodes(): array
    {
        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraKode = (string) DB::table('master_negara')
            ->whereNotNull('kode_negara')
            ->value('kode_negara');
        $riauProvId = (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id');
        $sumbarProvId = (int) DB::table('master_provinsi')->where('kode_provinsi', '13')->value('provinsi_id');
        $kabPekanbaruId = (int) DB::table('master_kabkota')->where('kode_kabkota', '1471')->value('kabkota_id');
        $kabSiakId = (int) DB::table('master_kabkota')->where('kode_kabkota', '1405')->value('kabkota_id');
        $kabDumaiId = (int) (
            DB::table('master_kabkota')->where('kode_kabkota', '1473')->value('kabkota_id')
            ?? DB::table('master_kabkota')->where('kode_kabkota', '1472')->value('kabkota_id')
        );

        $this->assertNotEmpty($hsCode);
        $this->assertNotEmpty($negaraKode);
        $this->assertGreaterThan(0, $riauProvId);
        $this->assertGreaterThan(0, $kabPekanbaruId);
        $this->assertGreaterThan(0, $kabDumaiId);

        // Pastikan referensi resmi 1371 (Kota Padang) tersedia di master_wilayah_bps
        $this->assertTrue(DB::table('master_wilayah_bps')->where('kode_wilayah', '1371')->exists());

        return compact(
            'hsCode',
            'negaraKode',
            'riauProvId',
            'sumbarProvId',
            'kabPekanbaruId',
            'kabSiakId',
            'kabDumaiId'
        );
    }

    public function test_excel_ekspor_stores_riau_1400_dumai_1472_1473_and_verified_outer_riau_preserving_provinsi_id(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // Menyerupai struktur aktual 1794284580_Ekspor.xlsx: punya PROVORIG 4 digit tanpa kolom PROVPOD
        $xlsxPath = $this->createXlsx('Ekspor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            ['04', '2093', $m['hsCode'], $m['negaraKode'], '1471', '1000.00', '100.00'],
            ['04', '2093', $m['hsCode'], $m['negaraKode'], '1405', '2000.00', '200.00'],
            ['04', '2093', $m['hsCode'], $m['negaraKode'], '1472', '3000.00', '300.00'],
            ['04', '2093', $m['hsCode'], $m['negaraKode'], '1473', '4000.00', '400.00'],
            ['04', '2093', $m['hsCode'], $m['negaraKode'], '1400', '500.00', '50.00'],
            ['04', '2093', $m['hsCode'], $m['negaraKode'], '1371', '1500.00', '150.00'],
        ]);

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($xlsxPath, 'eks_provorig_209304.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);

        $previewRes->assertStatus(200)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.total_baris', 6)
            ->assertJsonPath('data.baris_valid', 6)
            ->assertJsonPath('data.baris_invalid', 0)
            ->assertJsonPath('data.total_nilai_usd_exact', '12000.000000');

        $token = $previewRes->json('preview_token');
        $this->assertNotEmpty($token);

        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $token,
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);

        $storeRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_transactions', 6);

        $batchId = (int) $storeRes->json('data.batch_id');
        $this->createdBatchIds[] = $batchId;

        $rows = DB::table('distribusi_transactions')
            ->where('batch_id', $batchId)
            ->orderBy('transaction_id')
            ->get()
            ->keyBy('provorig');

        $this->assertCount(6, $rows);

        // Semua baris harus mempertahankan provinsi_id = Riau (14), bukan Sumbar (13) untuk '1371'
        foreach ($rows as $row) {
            $this->assertSame($m['riauProvId'], (int) $row->provinsi_id);
            $this->assertNotSame($m['sumbarProvId'], (int) $row->provinsi_id);
        }

        // Riau terdaftar memetakan kabkota_id yang benar
        $this->assertSame('1471', $rows['1471']->provorig);
        $this->assertSame($m['kabPekanbaruId'], (int) $rows['1471']->kabkota_id);

        $this->assertSame('1405', $rows['1405']->provorig);
        $this->assertSame($m['kabSiakId'], (int) $rows['1405']->kabkota_id);

        // Dumai 1472 & 1473 sama-sama terhubung ke kabkota_id Kota Dumai sambil mempertahankan provorig aktual
        $this->assertSame('1472', $rows['1472']->provorig);
        $this->assertSame($m['kabDumaiId'], (int) $rows['1472']->kabkota_id);

        $this->assertSame('1473', $rows['1473']->provorig);
        $this->assertSame($m['kabDumaiId'], (int) $rows['1473']->kabkota_id);

        // Kode 1400 agregat Riau & 1371 luar Riau terverifikasi -> kabkota_id = NULL
        $this->assertSame('1400', $rows['1400']->provorig);
        $this->assertNull($rows['1400']->kabkota_id);

        $this->assertSame('1371', $rows['1371']->provorig);
        $this->assertNull($rows['1371']->kabkota_id);
    }

    public function test_excel_ekspor_preview_and_store_reject_invalid_riau_unverified_outer_riau_non4digit_and_bad_provpod(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // Pastikan '1212' belum terverifikasi di master_wilayah_bps (uji bahwa awalan provinsi '12' saja tidak cukup)
        $this->assertFalse(DB::table('master_wilayah_bps')->where('kode_wilayah', '1212')->exists());

        // 1. Campuran baris valid (1.000 USD) + berbagai pelanggaran PROVORIG/PROVPOD
        $badRowsXlsx = $this->createXlsx('Ekspor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '1471', '1000.00', '100.00'],   // VALID
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '1499', '9000.00', '900.00'],   // ERROR: Riau tidak di master
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '1212', '9000.00', '900.00'],   // ERROR: luar Riau belum terverifikasi
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '9901', '9000.00', '900.00'],   // ERROR: 4 digit non-resmi
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '14', '9000.00', '900.00'],     // ERROR: bukan 4 digit
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '1', '9000.00', '900.00'],      // ERROR: anomali bulan 1-11
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '14', '', '9000.00', '900.00'],       // ERROR: kosong saat Ekspor
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '31', '1471', '9000.00', '900.00'],   // ERROR: PROVPOD bukan Riau
        ]);

        $previewBad = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($badRowsXlsx, 'bad_provorig.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);

        $previewBad->assertStatus(200)
            ->assertJsonPath('status_validasi', 'ERROR')
            ->assertJsonPath('preview_token', null)
            ->assertJsonPath('data.total_baris', 8)
            ->assertJsonPath('data.baris_valid', 1)
            ->assertJsonPath('data.baris_invalid', 7)
            // Data invalid tidak boleh masuk ke total estimasi
            ->assertJsonPath('data.total_nilai_usd_exact', '1000.000000')
            ->assertJsonPath('data.total_berat_kg_exact', '100.000000');

        $errors = $previewBad->json('data.errors');
        $this->assertCount(7, $errors);
        $this->assertStringContainsString('1499', $errors[0]['alasan']);
        $this->assertStringContainsString('1212', $errors[1]['alasan']);
        $this->assertStringContainsString('9901', $errors[2]['alasan']);
        $this->assertStringContainsString('4 digit', $errors[3]['alasan']);
        $this->assertStringContainsString('4 digit', $errors[4]['alasan']);
        $this->assertStringContainsString('kosong', strtolower($errors[5]['alasan']));
        $this->assertStringContainsString('PROVPOD', $errors[6]['alasan']);

        // Proses simpan wajib menolak & melakukan rollback penuh
        $beforeBatches = DB::table('data_batches')->count();
        $beforeTx = DB::table('distribusi_transactions')->count();
        $beforeMart = DB::table('monthly_trade_summaries')->count();
        $beforeLogs = DB::table('activity_logs')->count();

        $processBad = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($badRowsXlsx, 'bad_provorig.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);

        $processBad->assertStatus(422)->assertJson(['success' => false]);
        $this->assertStringContainsString('1499', (string) $processBad->json('message'));

        $this->assertSame($beforeBatches, DB::table('data_batches')->count());
        $this->assertSame($beforeTx, DB::table('distribusi_transactions')->count());
        $this->assertSame($beforeMart, DB::table('monthly_trade_summaries')->count());
        $this->assertSame($beforeLogs, DB::table('activity_logs')->count());
        $this->assertSame([], Storage::disk('local')->files('uploads/excel'));

        // 2. Ekspor tanpa kolom PROVORIG sama sekali wajib ditolak di preview dan simpan
        $missingHeaderXlsx = $this->createXlsx('Ekspor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'FOB (US$)', 'NETTO (KG)'],
            ['05', '2093', $m['hsCode'], $m['negaraKode'], '500.00', '50.00'],
        ]);

        $previewMissing = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($missingHeaderXlsx, 'missing_provorig.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewMissing->assertStatus(422)->assertJson(['success' => false]);
        $this->assertStringContainsString('PROVORIG', (string) $previewMissing->json('message'));

        $processMissing = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($missingHeaderXlsx, 'missing_provorig.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $processMissing->assertStatus(422)->assertJson(['success' => false]);
        $this->assertStringContainsString('PROVORIG', (string) $processMissing->json('message'));
    }

    public function test_excel_impor_allows_missing_or_empty_provorig_and_validates_when_populated(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // 1. Impor tanpa kolom PROVORIG -> VALID, provorig=NULL, kabkota_id=NULL, tanpa origin mart
        $imporNoColXlsx = $this->createXlsx('Impor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'CIF (US$)', 'NETTO (KG)'],
            ['06', '2093', $m['hsCode'], $m['negaraKode'], '2500.00', '300.00'],
        ]);

        $previewNoCol = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($imporNoColXlsx, 'impor_nocol.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewNoCol->assertStatus(200)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.baris_valid', 1);

        $storeNoCol = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $previewNoCol->json('preview_token'),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'RILIS',
        ]);
        $storeNoCol->assertStatus(200)->assertJsonPath('success', true);
        $batchNoColId = (int) $storeNoCol->json('data.batch_id');
        $this->createdBatchIds[] = $batchNoColId;

        $txNoCol = DB::table('distribusi_transactions')->where('batch_id', $batchNoColId)->first();
        $this->assertNotNull($txNoCol);
        $this->assertNull($txNoCol->provorig);
        $this->assertNull($txNoCol->kabkota_id);
        $this->assertSame($m['riauProvId'], (int) $txNoCol->provinsi_id);
        $this->assertSame(0, DB::table('monthly_origin_trade_summaries')->where(['tahun' => '2093', 'bulan' => '06', 'jenis_transaksi' => 'impor'])->count());

        // 2. Impor dengan kolom PROVORIG berisi baris kosong dan baris terisi valid ('1471')
        $imporMixedXlsx = $this->createXlsx('Impor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'CIF (US$)', 'NETTO (KG)'],
            ['07', '2093', $m['hsCode'], $m['negaraKode'], '', '1200.00', '100.00'],
            ['07', '2093', $m['hsCode'], $m['negaraKode'], '1471', '800.00', '50.00'],
        ]);

        $previewMixed = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($imporMixedXlsx, 'impor_mixed.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewMixed->assertStatus(200)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.baris_valid', 2);

        $storeMixed = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $previewMixed->json('preview_token'),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $storeMixed->assertStatus(200)->assertJsonPath('success', true);
        $batchMixedId = (int) $storeMixed->json('data.batch_id');
        $this->createdBatchIds[] = $batchMixedId;

        $txMixed = DB::table('distribusi_transactions')->where('batch_id', $batchMixedId)->orderBy('transaction_id')->get();
        $this->assertCount(2, $txMixed);
        $this->assertNull($txMixed[0]->provorig);
        $this->assertNull($txMixed[0]->kabkota_id);
        $this->assertSame('1471', $txMixed[1]->provorig);
        $this->assertSame($m['kabPekanbaruId'], (int) $txMixed[1]->kabkota_id);

        // 3. Impor dengan PROVORIG terisi nilai tidak valid ('1499') tetap harus ditolak
        $imporBadXlsx = $this->createXlsx('Impor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'CIF (US$)', 'NETTO (KG)'],
            ['08', '2093', $m['hsCode'], $m['negaraKode'], '1499', '900.00', '90.00'],
        ]);

        $previewBadImpor = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($imporBadXlsx, 'impor_bad.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewBadImpor->assertStatus(200)
            ->assertJsonPath('status_validasi', 'ERROR')
            ->assertJsonPath('preview_token', null);

        $processBadImpor = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($imporBadXlsx, 'impor_bad.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $processBadImpor->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_excel_ekspor_rilis_populates_origin_mart_accurately_and_prevents_duplication_on_reaggregation(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        $xlsxPath = $this->createXlsx('Ekspor', [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            ['09', '2094', $m['hsCode'], $m['negaraKode'], '1471', '2000000.00', '1000000.00'],
            ['09', '2094', $m['hsCode'], $m['negaraKode'], '1400', '1000000.00', '500000.00'],
            ['09', '2094', $m['hsCode'], $m['negaraKode'], '1371', '1000000.00', '500000.00'],
        ]);

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($xlsxPath, 'eks_mart_209409.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewRes->assertStatus(200)->assertJsonPath('status_validasi', 'VALID');

        // 1. Simpan sebagai PRIVATE terlebih dahulu -> tidak boleh masuk monthly_origin_trade_summaries
        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $previewRes->json('preview_token'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $storeRes->assertStatus(200);
        $batchId = (int) $storeRes->json('data.batch_id');
        $this->createdBatchIds[] = $batchId;

        $this->assertSame(0, DB::table('monthly_origin_trade_summaries')->where(['tahun' => '2094', 'bulan' => '09', 'jenis_transaksi' => 'ekspor'])->count());

        // 2. Rilis batch -> monthly_origin_trade_summaries terbentuk dengan tepat (Riau 3 jt vs Non-Riau 1 jt)
        $releaseRes = $this->actingAs($admin)->post(route('manajemen-data.toggle-release', $batchId));
        $releaseRes->assertRedirect();
        $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $batchId)->value('status'));

        $originRows = DB::table('monthly_origin_trade_summaries')
            ->where(['tahun' => '2094', 'bulan' => '09', 'jenis_transaksi' => 'ekspor'])
            ->orderBy('provorig')
            ->get()
            ->keyBy('provorig');

        $this->assertCount(3, $originRows);
        $this->assertSame(0, (int) $originRows['1371']->is_riau);
        $this->assertSame(1, (int) $originRows['1400']->is_riau);
        $this->assertSame(1, (int) $originRows['1471']->is_riau);

        $originStats = app(DistributionStatisticsService::class)->getOriginDistribution(2094, 9);
        $this->assertEqualsWithDelta(4.0, $originStats['total_fob_juta_usd'], 0.01);
        $this->assertEqualsWithDelta(3.0, $originStats['riau_fob_juta_usd'], 0.01);
        $this->assertEqualsWithDelta(75.0, $originStats['riau_share_persen'], 0.01);
        $this->assertEqualsWithDelta(1.0, $originStats['non_riau_fob_juta_usd'], 0.01);
        $this->assertEqualsWithDelta(25.0, $originStats['non_riau_share_persen'], 0.01);

        // 3. Re-agregasi dua kali tidak menghasilkan duplikasi maupun pergeseran total
        $aggregator = app(BrsAggregationService::class);
        $aggregator->aggregateBatch($batchId, 'RILIS');
        $aggregator->aggregateBatch($batchId, 'RILIS');

        $afterReagg = DB::table('monthly_origin_trade_summaries')
            ->where(['tahun' => '2094', 'bulan' => '09', 'jenis_transaksi' => 'ekspor'])
            ->get();
        $this->assertCount(3, $afterReagg);
        $this->assertSame(0, bccomp('4000000.000000', (string) $afterReagg->sum('total_nilai'), 2));
        $this->assertSame(0, bccomp('2000000.000000', (string) $afterReagg->sum('total_berat'), 2));
    }
}
