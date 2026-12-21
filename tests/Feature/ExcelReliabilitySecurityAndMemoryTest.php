<?php

namespace Tests\Feature;

use App\Http\Controllers\ExcelPreviewController;
use App\Models\User;
use App\Services\ExcelDistribusiWorkbookService;
use App\Services\ExcelTransactionParser;
use App\Services\MasterLookupService;
use App\Services\NeracaUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

class ExcelReliabilitySecurityAndMemoryTest extends TestCase
{
    private array $tempFiles = [];
    private array $createdBatchIds = [];
    private array $createdPortIds = [];
    private array $createdProvIds = [];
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
            DB::table('monthly_origin_trade_summaries')->whereIn('tahun', [2088, 2089, 2090, 2091, 2092])->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
            $this->createdBatchIds = [];
        }

        if (!empty($this->createdPortIds)) {
            DB::table('master_pelabuhan')->whereIn('pelabuhan_id', $this->createdPortIds)->delete();
            $this->createdPortIds = [];
        }

        if (!empty($this->createdProvIds)) {
            DB::table('master_provinsi')->whereIn('provinsi_id', $this->createdProvIds)->delete();
            $this->createdProvIds = [];
        }

        if (!empty($this->createdActivityLogIds)) {
            DB::table('activity_logs')->whereIn('log_id', $this->createdActivityLogIds)->delete();
            $this->createdActivityLogIds = [];
        }

        parent::tearDown();
    }

    /**
     * @param array<string, array<int, array<int, mixed>>> $sheetsData
     */
    private function createMultiSheetXlsx(array $sheetsData): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        foreach ($sheetsData as $sheetName => $rows) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($sheetName);
            foreach ($rows as $rowIndex => $row) {
                foreach ($row as $colIndex => $val) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
                    $cellRef = $colLetter . ($rowIndex + 1);
                    if ($val === null || $val === '') {
                        $sheet->getStyle($cellRef)->getFont()->setBold(false);
                    } else {
                        $sheet->setCellValueExplicit($cellRef, (string) $val, DataType::TYPE_STRING);
                    }
                }
            }
        }

        $spreadsheet->setActiveSheetIndex(0);
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_xlsx_' . uniqid('', true) . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $this->tempFiles[] = $path;

        return $path;
    }

    private function uploadXlsx(string $path, string $originalName = 'distribusi.xlsx'): UploadedFile
    {
        return new UploadedFile(
            $path,
            $originalName,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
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
        $riauPort = DB::table('master_pelabuhan as p')
            ->leftJoin('master_kabkota as k', 'p.kabkota_id', '=', 'k.kabkota_id')
            ->leftJoin('master_provinsi as pr', 'k.provinsi_id', '=', 'pr.provinsi_id')
            ->whereNotNull('p.un_locode')
            ->where(function ($q) {
                $q->where('p.kode_provinsi', '14')
                    ->orWhere('pr.kode_provinsi', '14');
            })
            ->select('p.*')
            ->first();
        $outerWilayah = DB::table('master_wilayah_bps')
            ->whereRaw('LENGTH(TRIM(kode_wilayah)) = 4')
            ->whereRaw("TRIM(kode_wilayah) NOT LIKE '14%'")
            ->value('kode_wilayah');

        $this->assertNotEmpty($hsCode);
        $this->assertNotEmpty($negaraKode);
        $this->assertNotNull($riauPort);

        return [
            'hsCode' => trim($hsCode),
            'negaraKode' => trim($negaraKode),
            'portLocode' => trim((string) $riauPort->un_locode),
            'portId' => (int) $riauPort->pelabuhan_id,
            'outerWilayah' => $outerWilayah ? trim((string) $outerWilayah) : null,
            'riauProvId' => (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id'),
            'pekanbaruKabId' => (int) DB::table('master_kabkota')->where('kode_kabkota', '1471')->value('kabkota_id'),
        ];
    }

    private function cleanupPreviewTokenFile(?string $token): void
    {
        if (!is_string($token) || $token === '') {
            return;
        }
        $sessionData = session('preview_staging_' . $token);
        if (is_array($sessionData) && !empty($sessionData['relative_path'])) {
            Storage::disk('local')->delete($sessionData['relative_path']);
        }
    }

    public function test_valid_xlsx_preview_and_store_persist_with_exact_preview_parity(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        $xlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PEL_MUAT', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], $m['portLocode'], '14', '1471', '1250.75', '340.50'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], $m['portLocode'], '14', '1400', '749.25', '159.50'],
            ],
        ]);

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($xlsx, 'eks_valid_2091.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);

        $previewRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.total_baris', 2)
            ->assertJsonPath('data.baris_valid', 2)
            ->assertJsonPath('data.baris_invalid', 0);

        $previewNilai = (float) $previewRes->json('data.total_nilai_usd_exact');
        $previewBerat = (float) $previewRes->json('data.total_berat_kg_exact');
        $this->assertEqualsWithDelta(2000.00, $previewNilai, 0.0001);
        $this->assertEqualsWithDelta(500.00, $previewBerat, 0.0001);

        $token = (string) $previewRes->json('preview_token');
        $this->assertNotEmpty($token);

        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $token,
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);

        $storeRes->assertStatus(200)->assertJsonPath('success', true);
        $batchId = (int) $storeRes->json('data.batch_id');
        $this->assertGreaterThan(0, $batchId);
        $this->createdBatchIds[] = $batchId;

        $txCount = DB::table('distribusi_transactions')->where('batch_id', $batchId)->count();
        $sumNilai = (float) DB::table('distribusi_transactions')->where('batch_id', $batchId)->sum('nilai');
        $sumBerat = (float) DB::table('distribusi_transactions')->where('batch_id', $batchId)->sum('berat');

        $this->assertSame(2, $txCount);
        $this->assertEqualsWithDelta($previewNilai, $sumNilai, 0.0001);
        $this->assertEqualsWithDelta($previewBerat, $sumBerat, 0.0001);

        // Re-uploading the same period must return 409 without creating a duplicate batch
        $dupRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => $this->uploadXlsx($xlsx, 'eks_dup_2091.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $dupRes->assertStatus(409);
        $this->assertSame(
            1,
            DB::table('data_batches')->where('periode_tahun', '2091')->where('periode_bulan', '04')->count()
        );
    }

    public function test_xls_legacy_format_is_rejected_at_preview_and_store(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        $xlsBytes = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\x00", 512);
        $xlsPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_legacy_' . uniqid('', true) . '.xls';
        file_put_contents($xlsPath, $xlsBytes);
        $this->tempFiles[] = $xlsPath;

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($xlsPath, 'legacy_data.xls', 'application/vnd.ms-excel', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);

        $previewRes->assertStatus(422);
        $this->assertStringContainsString('.xlsx', strtolower((string) $previewRes->json('message')));

        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($xlsPath, 'legacy_data.xls', 'application/vnd.ms-excel', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);

        $storeRes->assertStatus(422);
        $this->assertStringContainsString('.xlsx', strtolower((string) $storeRes->json('message')));
    }

    public function test_fake_xlsx_extension_and_corrupt_zip_or_xml_are_rejected_with_422(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        // 1. Plain text disguised as .xlsx
        $fakeTxt = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_fake_' . uniqid('', true) . '.xlsx';
        file_put_contents($fakeTxt, 'bukan arsip zip / xlsx yang sah');
        $this->tempFiles[] = $fakeTxt;

        $resFake = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($fakeTxt, 'palsu.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resFake->assertStatus(422);

        // 2. Valid ZIP header but corrupt XML inside worksheet
        $corruptZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_badxml_' . uniqid('', true) . '.xlsx';
        $this->tempFiles[] = $corruptZip;
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($corruptZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Ekspor" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet><sheetData><row><unclosed_tag');
        $zip->close();

        $resCorrupt = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($corruptZip, 'xml_rusak.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resCorrupt->assertStatus(422);
    }

    public function test_multisheet_and_single_sheet_selection_and_opposite_direction_rejection(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // 1. Multi-sheet workbook with 5 irrelevant sheets + target 'Ekspor' sheet
        $multiXlsx = $this->createMultiSheetXlsx([
            'Ringkasan' => [['INFO'], ['Irrelevant 1']],
            'Panduan' => [['INFO'], ['Irrelevant 2']],
            'Referensi' => [['INFO'], ['Irrelevant 3']],
            'Catatan' => [['INFO'], ['Irrelevant 4']],
            'Lampiran' => [['INFO'], ['Irrelevant 5']],
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '500.00', '100.00'],
            ],
        ]);

        $resMulti = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($multiXlsx, 'multisheet.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resMulti->assertStatus(200)->assertJsonPath('data.baris_valid', 1);
        $this->cleanupPreviewTokenFile($resMulti->json('preview_token'));

        // 2. Single neutral sheet falls back safely
        $neutralXlsx = $this->createMultiSheetXlsx([
            'DataUtama' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '300.00', '60.00'],
            ],
        ]);

        $resNeutral = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($neutralXlsx, 'neutral.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resNeutral->assertStatus(200)->assertJsonPath('data.baris_valid', 1);
        $this->cleanupPreviewTokenFile($resNeutral->json('preview_token'));

        // 3. Single opposite-direction sheet ('Impor' on 'Ekspor' upload) must return 422
        $oppositeXlsx = $this->createMultiSheetXlsx([
            'Impor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '300.00', '60.00'],
            ],
        ]);

        $resOpp = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($oppositeXlsx, 'wrong_dir.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resOpp->assertStatus(422);
    }

    public function test_missing_and_duplicate_headers_are_rejected_with_422(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // 1. Missing required header (KODE_NGR omitted)
        $missingHeaderXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], '14', '1471', '100.00', '50.00'],
            ],
        ]);

        $resMissing = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($missingHeaderXlsx, 'no_negara_header.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resMissing->assertStatus(422);

        // 2. Duplicate header name ('BULAN' twice)
        $dupHeaderXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '100.00', '50.00'],
            ],
        ]);

        $resDup = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($dupHeaderXlsx, 'dup_header.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resDup->assertStatus(422);
        $this->assertStringContainsString('duplikat', strtolower((string) $resDup->json('message')));
    }

    public function test_large_streamed_xlsx_with_over_2000_styled_empty_rows_has_low_memory_and_exact_totals(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        $rows = [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
        ];
        // 1.500 valid data rows
        for ($i = 0; $i < 1500; $i++) {
            $rows[] = ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '10.00', '2.50'];
        }

        // Write 2.100 styled trailing empty rows directly in spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ekspor');
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $col = Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValueExplicit($col . ($rIdx + 1), (string) $val, DataType::TYPE_STRING);
            }
        }
        $startEmpty = count($rows) + 1;
        for ($e = 0; $e < 2100; $e++) {
            $sheet->getStyle('A' . ($startEmpty + $e))->getFont()->setItalic(true);
            $sheet->getStyle('H' . ($startEmpty + $e))->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $bigPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_large_' . uniqid('', true) . '.xlsx';
        (new Xlsx($spreadsheet))->save($bigPath);
        $spreadsheet->disconnectWorksheets();
        $this->tempFiles[] = $bigPath;

        $memBefore = memory_get_usage(true);
        $res = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($bigPath, 'large_styled.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $memDelta = memory_get_usage(true) - $memBefore;

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.total_baris', 1500)
            ->assertJsonPath('data.baris_valid', 1500)
            ->assertJsonPath('data.baris_invalid', 0);

        $this->assertEqualsWithDelta(15000.00, (float) $res->json('data.total_nilai_usd_exact'), 0.001);
        $this->assertEqualsWithDelta(3750.00, (float) $res->json('data.total_berat_kg_exact'), 0.001);
        $this->assertLessThan(32 * 1024 * 1024, $memDelta);

        $this->cleanupPreviewTokenFile($res->json('preview_token'));
    }

    public function test_invalid_period_and_numeric_rows_return_http_200_error_excluded_from_totals_and_blocked_from_store(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        $xlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '100.00', '20.00'], // Valid
                ['13', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '9000.00', '900.00'], // Invalid month
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', 'BUKAN_ANGKA', '500.00'], // Invalid numeric
            ],
        ]);

        $res = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($xlsx, 'row_errors.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status_validasi', 'ERROR')
            ->assertJsonPath('data.total_baris', 3)
            ->assertJsonPath('data.baris_valid', 1)
            ->assertJsonPath('data.baris_invalid', 2)
            ->assertJsonPath('preview_token', null);

        $this->assertEqualsWithDelta(100.00, (float) $res->json('data.total_nilai_usd_exact'), 0.0001);
        $this->assertEqualsWithDelta(20.00, (float) $res->json('data.total_berat_kg_exact'), 0.0001);

        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => $this->uploadXlsx($xlsx, 'row_errors.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $storeRes->assertStatus(422);
    }

    public function test_unregistered_and_ambiguous_ports_are_rejected_as_422_and_never_stored_null(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // 1. Unknown port -> 422
        $unknownPortXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PEL_MUAT', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], 'ZZXXX', '14', '1471', '100.00', '20.00'],
            ],
        ]);

        $resUnknown = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($unknownPortXlsx, 'unknown_port.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resUnknown->assertStatus(422);

        $resStoreUnknown = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => $this->uploadXlsx($unknownPortXlsx, 'unknown_port.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $resStoreUnknown->assertStatus(422);

        // 2. Ambiguous port sharing kode_pelabuhan '99278' with two distinct un_locode entries -> 422 when queried without UN/LOCODE
        $p1 = DB::table('master_pelabuhan')->insertGetId([
            'kode_pelabuhan' => '99278',
            'un_locode' => 'ZZPA1',
            'kode_bps_5' => '99278',
            'kode_bps_3' => '278',
            'kode_provinsi' => '14',
            'kabkota_id' => $m['pekanbaruKabId'],
            'nama_pelabuhan' => 'Uji Ambigu 1',
        ]);
        $p2 = DB::table('master_pelabuhan')->insertGetId([
            'kode_pelabuhan' => '99278',
            'un_locode' => 'ZZPA2',
            'kode_bps_5' => '99278',
            'kode_bps_3' => '278',
            'kode_provinsi' => '14',
            'kabkota_id' => $m['pekanbaruKabId'],
            'nama_pelabuhan' => 'Uji Ambigu 2',
        ]);
        $this->createdPortIds[] = $p1;
        $this->createdPortIds[] = $p2;

        $ambiguousXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PELABUHAN', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '99278', '14', '1471', '100.00', '20.00'],
            ],
        ]);

        $resAmb = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($ambiguousXlsx, 'ambig_port.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resAmb->assertStatus(422);
    }

    public function test_jakarta_port_never_silently_overwrites_reporting_province_and_unknown_prov_causes_error(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        $jakartaProvId = DB::table('master_provinsi')->where('kode_provinsi', '31')->value('provinsi_id');
        if (!$jakartaProvId) {
            $jakartaProvId = DB::table('master_provinsi')->insertGetId([
                'kode_provinsi' => '31',
                'nama_provinsi' => 'DKI Jakarta Uji',
            ]);
            $this->createdProvIds[] = (int) $jakartaProvId;
        }

        $jktPortId = DB::table('master_pelabuhan')->insertGetId([
            'kode_pelabuhan' => '31701',
            'un_locode' => 'ZZJKT',
            'kode_bps_5' => '31701',
            'kode_bps_3' => '701',
            'kode_provinsi' => '31',
            'kabkota_id' => null,
            'nama_pelabuhan' => 'Tanjung Priok Uji',
        ]);
        $this->createdPortIds[] = (int) $jktPortId;

        // 1. PROVPOD kosong + pelabuhan Jakarta (kode_provinsi=31) -> MUST return row ERROR (never provinsi_id=31 and never silently 14)
        $emptyPodWithJkt = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PEL_MUAT', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], 'ZZJKT', '', '1471', '200.00', '50.00'],
            ],
        ]);

        $resEmptyPod = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($emptyPodWithJkt, 'empty_pod_jkt.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resEmptyPod->assertStatus(200)
            ->assertJsonPath('status_validasi', 'ERROR')
            ->assertJsonPath('data.baris_valid', 0)
            ->assertJsonPath('data.baris_invalid', 1)
            ->assertJsonPath('preview_token', null);

        // 2. Unknown PROPINSI '99' -> ERROR
        $unknownProvXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'PROPINSI', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', '99', $m['hsCode'], $m['negaraKode'], '1471', '200.00', '50.00'],
            ],
        ]);

        $resUnkProv = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($unknownProvXlsx, 'unk_prov.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resUnkProv->assertStatus(200)
            ->assertJsonPath('status_validasi', 'ERROR')
            ->assertJsonPath('data.baris_valid', 0)
            ->assertJsonPath('data.baris_invalid', 1);

        // 3. Explicit PROVPOD='14' alongside Jakarta port (kode_provinsi=31) -> provinsi_id MUST stay Riau (14), never Jakarta (31)
        $explicitPodWithJkt = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PEL_MUAT', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['08', '2091', $m['hsCode'], $m['negaraKode'], 'ZZJKT', '14', '1471', '200.00', '50.00'],
            ],
        ]);

        $resValidPod = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($explicitPodWithJkt, 'pod14_jkt.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resValidPod->assertStatus(200)->assertJsonPath('data.baris_valid', 1);

        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $resValidPod->json('preview_token'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $storeRes->assertStatus(200);

        $batchId = (int) $storeRes->json('data.batch_id');
        $this->assertGreaterThan(0, $batchId);
        $this->createdBatchIds[] = $batchId;

        $tx = DB::table('distribusi_transactions')->where('batch_id', $batchId)->first();
        $this->assertSame($m['riauProvId'], (int) $tx->provinsi_id);
        $this->assertNotSame((int) $jakartaProvId, (int) $tx->provinsi_id);
    }

    public function test_provorig_valid_invalid_and_impor_empty_handling(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // Mixed Ekspor with invalid PROVORIG ('14', '1499', '3299') + valid ('1471', '1400', outer)
        $eksporRows = [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '100.00', '10.00'],
            ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1400', '100.00', '10.00'],
            ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '14', '500.00', '50.00'],
            ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1499', '500.00', '50.00'],
            ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '3299', '500.00', '50.00'],
        ];
        if ($m['outerWilayah'] !== null) {
            $eksporRows[] = ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', $m['outerWilayah'], '100.00', '10.00'];
        }
        $expectedValid = $m['outerWilayah'] !== null ? 3 : 2;

        $eksporXlsx = $this->createMultiSheetXlsx(['Ekspor' => $eksporRows]);
        $resEks = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($eksporXlsx, 'provorig_mix.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resEks->assertStatus(200)
            ->assertJsonPath('status_validasi', 'ERROR')
            ->assertJsonPath('data.baris_valid', $expectedValid)
            ->assertJsonPath('data.baris_invalid', 3)
            ->assertJsonPath('preview_token', null);

        // Impor without PROVORIG allowed
        $imporXlsx = $this->createMultiSheetXlsx([
            'Impor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'CIF (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '', '250.00', '25.00'],
            ],
        ]);
        $resImp = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($imporXlsx, 'impor_empty_orig.xlsx'),
            'jenis_data_final' => 'Impor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resImp->assertStatus(200)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.baris_valid', 1)
            ->assertJsonPath('data.baris_invalid', 0);
        $this->cleanupPreviewTokenFile($resImp->json('preview_token'));
    }

    public function test_ooxml_security_blocks_zip_entry_bomb_xxe_doctype_and_rels_traversal_on_distribusi_and_neraca(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        // 1. Excessive ZIP entries (>1000) -> 422 on both Distribusi & Neraca
        $bombZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_bomb_' . uniqid('', true) . '.xlsx';
        $this->tempFiles[] = $bombZip;
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($bombZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        for ($i = 0; $i < 1005; $i++) {
            $zip->addFromString("xl/extra/e{$i}.xml", '<x/>');
        }
        $zip->close();

        $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($bombZip, 'bomb.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('neraca.upload.preview'), [
            'file' => $this->uploadXlsx($bombZip, 'bomb.xlsx'),
            'source_type' => 'ekspor',
        ])->assertStatus(422);

        // 2. XXE / DOCTYPE declaration inside xl/workbook.xml -> 422
        $xxeZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_xxe_' . uniqid('', true) . '.xlsx';
        $this->tempFiles[] = $xxeZip;
        $zip2 = new ZipArchive();
        $this->assertTrue($zip2->open($xxeZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip2->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip2->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip2->addFromString('xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe "pwn">]><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="Ekspor" sheetId="1"/></sheets></workbook>');
        $zip2->close();

        $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($xxeZip, 'xxe.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('neraca.upload.preview'), [
            'file' => $this->uploadXlsx($xxeZip, 'xxe.xlsx'),
            'source_type' => 'ekspor',
        ])->assertStatus(422);

        // 3. Rel traversal & TargetMode="External" -> 422
        $travZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p33_trav_' . uniqid('', true) . '.xlsx';
        $this->tempFiles[] = $travZip;
        $zip3 = new ZipArchive();
        $this->assertTrue($zip3->open($travZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip3->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip3->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip3->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Ekspor" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip3->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="../etc/passwd" TargetMode="External"/></Relationships>');
        $zip3->close();

        $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($travZip, 'trav.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('neraca.upload.preview'), [
            'file' => $this->uploadXlsx($travZip, 'trav.xlsx'),
            'source_type' => 'ekspor',
        ])->assertStatus(422);
    }

    public function test_mid_parse_failure_rolls_back_completely_and_allows_clean_retry_on_same_period(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // Rows 1..9 valid, row 10 has unregistered port -> store fails & rolls back completely
        $failingRows = [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PEL_MUAT', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
        ];
        for ($i = 1; $i <= 9; $i++) {
            $failingRows[] = ['07', '2092', $m['hsCode'], $m['negaraKode'], $m['portLocode'], '14', '1471', '100.00', '10.00'];
        }
        $failingRows[] = ['07', '2092', $m['hsCode'], $m['negaraKode'], 'BADPT', '14', '1471', '100.00', '10.00'];

        $failXlsx = $this->createMultiSheetXlsx(['Ekspor' => $failingRows]);

        $resFailStore = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => $this->uploadXlsx($failXlsx, 'mid_fail_2092.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $resFailStore->assertStatus(422);

        // Ensure complete rollback: zero batches, zero transactions, zero summaries for 2092-07
        $this->assertSame(0, DB::table('data_batches')->where('nama_file', 'mid_fail_2092.xlsx')->count());
        $this->assertSame(0, DB::table('distribusi_transactions')->where('tahun', '2092')->where('bulan', '07')->count());
        $this->assertSame(0, DB::table('monthly_trade_summaries')->where('tahun', '2092')->where('bulan', '07')->count());

        // Retry with fixed row 10 on the exact same period (2092-07) must NOT suffer false 409 conflict
        $fixedRows = $failingRows;
        $fixedRows[10][4] = $m['portLocode'];
        $fixedXlsx = $this->createMultiSheetXlsx(['Ekspor' => $fixedRows]);

        $resRetryPreview = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($fixedXlsx, 'retry_ok_2092.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resRetryPreview->assertStatus(200)->assertJsonPath('data.baris_valid', 10);

        $resRetryStore = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $resRetryPreview->json('preview_token'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $resRetryStore->assertStatus(200)->assertJsonPath('success', true);

        $batchId = (int) $resRetryStore->json('data.batch_id');
        $this->assertGreaterThan(0, $batchId);
        $this->createdBatchIds[] = $batchId;
        $this->assertSame(10, DB::table('distribusi_transactions')->where('batch_id', $batchId)->count());
    }

    public function test_neraca_xml_reader_is_always_closed_in_finally_on_success_and_failure(): void
    {
        $spyWorkbook = new class extends ExcelDistribusiWorkbookService {
            /** @var array<int, object> */
            public array $openedReaders = [];
            public bool $failOnDataRowXml = false;

            public function openZipEntryXmlReader(string $absZipPath, string $entryName): \XMLReader
            {
                $zip = new ZipArchive();
                if ($zip->open($absZipPath) !== true) {
                    throw new \InvalidArgumentException('Gagal membuka zip.');
                }
                $content = $zip->getFromName($entryName);
                $zip->close();

                $reader = new class extends \XMLReader {
                    public bool $wasClosed = false;

                    #[\ReturnTypeWillChange]
                    public function close(): bool
                    {
                        $this->wasClosed = true;
                        return parent::close();
                    }
                };
                $reader->xml((string) $content, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
                $this->openedReaders[] = $reader;

                return $reader;
            }

            public function parseSafeSimpleXml(string $xmlContent, string $errorMessage = 'Struktur XML Excel tidak valid.'): \SimpleXMLElement
            {
                if ($this->failOnDataRowXml && $errorMessage === 'Baris worksheet XLSX tidak valid.') {
                    throw new \RuntimeException('Simulasi exception di tengah XMLReader row parsing');
                }

                return parent::parseSafeSimpleXml($xmlContent, $errorMessage);
            }
        };

        $validNeracaXlsx = $this->createMultiSheetXlsx([
            'RawDataEkspor' => [
                ['BULAN', 'TAHUN', 'PROPINSI', 'HS', 'NEGARA', 'BERAT', 'NILAI', 'PROPASAL'],
                ['01', '2026', '14', '03011195', '124', '100.000', '500.00', 'Kota Pekanbaru'],
            ],
        ]);

        $svc = new NeracaUploadService(null, $spyWorkbook);
        $preview = $svc->generatePreview($validNeracaXlsx, 'ekspor', 10);
        $this->assertTrue($preview['success']);
        $this->assertGreaterThan(0, count($spyWorkbook->openedReaders));
        foreach ($spyWorkbook->openedReaders as $reader) {
            $this->assertTrue($reader->wasClosed, 'XMLReader harus ditutup pada generatePreview() sukses.');
        }

        $spyWorkbook->openedReaders = [];
        $pageRes = $svc->getPaginatedRows($validNeracaXlsx, 'ekspor', 1, 10);
        $this->assertSame(1, $pageRes['total']);
        $this->assertGreaterThan(0, count($spyWorkbook->openedReaders));
        foreach ($spyWorkbook->openedReaders as $reader) {
            $this->assertTrue($reader->wasClosed, 'XMLReader harus ditutup pada getPaginatedRows() sukses.');
        }

        // Kondisi gagal di tengah XMLReader::read() pada streamProcessSheetData() & getPaginatedRows() -> seluruh openedReaders wajib tertutup via finally
        $spyWorkbook->openedReaders = [];
        $spyWorkbook->failOnDataRowXml = true;
        $threwPreview = false;
        try {
            $svc->generatePreview($validNeracaXlsx, 'ekspor', 10);
        } catch (\RuntimeException $e) {
            $threwPreview = true;
        }
        $this->assertTrue($threwPreview);
        $this->assertGreaterThan(0, count($spyWorkbook->openedReaders));
        foreach ($spyWorkbook->openedReaders as $reader) {
            $this->assertTrue($reader->wasClosed, 'XMLReader harus tetap ditutup via finally saat generatePreview() gagal.');
        }

        $spyWorkbook->openedReaders = [];
        $threwPage = false;
        try {
            $svc->getPaginatedRows($validNeracaXlsx, 'ekspor', 1, 10);
        } catch (\RuntimeException $e) {
            $threwPage = true;
        }
        $this->assertTrue($threwPage);
        $this->assertGreaterThan(0, count($spyWorkbook->openedReaders));
        foreach ($spyWorkbook->openedReaders as $reader) {
            $this->assertTrue($reader->wasClosed, 'XMLReader harus tetap ditutup via finally saat getPaginatedRows() gagal.');
        }
    }

    public function test_cross_alias_duplicate_headers_are_rejected_while_valid_aliases_and_bps_country_pair_succeed(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $m = $this->validMasterCodes();

        // 1. BULAN & MTH bersatu -> wajib ditolak 422 dengan pesan lintas-alias yang jelas
        $bulanMthXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'MTH', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '100.00', '20.00'],
            ],
        ]);
        $resBulanMth = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($bulanMthXlsx, 'dup_bulan_mth.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resBulanMth->assertStatus(422);
        $this->assertStringContainsString('lintas-alias', strtolower((string) $resBulanMth->json('message')));
        $this->assertStringContainsString('BULAN', (string) $resBulanMth->json('message'));
        $this->assertStringContainsString('MTH', (string) $resBulanMth->json('message'));

        $storeBulanMth = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => $this->uploadXlsx($bulanMthXlsx, 'dup_bulan_mth.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $storeBulanMth->assertStatus(422);

        // 2. FOB (US$) & NILAI bersatu -> ditolak 422
        $fobNilaiXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NILAI', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], '14', '1471', '100.00', '100.00', '20.00'],
            ],
        ]);
        $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($fobNilaiXlsx, 'dup_fob_nilai.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ])->assertStatus(422);

        // 3. Normalisasi spasi ganda internal: 'KODE HS' & 'KODE   HS' -> ditolak 422
        $doubleSpaceXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE   HS', 'KODE_NGR', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                ['04', '2091', $m['hsCode'], $m['hsCode'], $m['negaraKode'], '14', '1471', '100.00', '20.00'],
            ],
        ]);
        $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($doubleSpaceXlsx, 'dup_space.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ])->assertStatus(422);

        // 4. Alias valid tunggal ('MTH' + 'THN' + 'HS' + pasangan resmi BPS 'KODE_NGR' & 'NEGARA') -> diterima 200 VALID
        $validAliasXlsx = $this->createMultiSheetXlsx([
            'Ekspor' => [
                ['MTH', 'THN', 'HS', 'KODE_NGR', 'NEGARA', 'PROVPOD', 'PROVORIG', 'FOB', 'BERAT'],
                ['04', '2091', $m['hsCode'], $m['negaraKode'], 'Negara Deskriptif Uji', '14', '1471', '100.00', '20.00'],
            ],
        ]);
        $resValidAlias = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $this->uploadXlsx($validAliasXlsx, 'valid_aliases.xlsx'),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $resValidAlias->assertStatus(200)
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.baris_valid', 1)
            ->assertJsonPath('data.baris_invalid', 0);
        $this->cleanupPreviewTokenFile($resValidAlias->json('preview_token'));
    }

    public function test_neraca_paginated_preview_masks_internal_exceptions_and_succeeds_for_valid_file(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        // 1. Sukses pagination pada file Neraca valid
        $validNeracaXlsx = $this->createMultiSheetXlsx([
            'RawDataEkspor' => [
                ['BULAN', 'TAHUN', 'PROPINSI', 'HS', 'NEGARA', 'BERAT', 'NILAI', 'PROPASAL'],
                ['01', '2026', '14', '03011195', '124', '100.000', '500.00', 'Kota Pekanbaru'],
            ],
        ]);

        $resValidPage = $this->actingAs($admin)
            ->withSession([
                'neraca_preview_file' => $validNeracaXlsx,
                'neraca_preview_source' => 'ekspor',
            ])
            ->getJson(route('neraca.upload.rows', ['page' => 1, 'per_page' => 10]));

        $resValidPage->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('pagination.total', 1);

        // 2. Exception internal pada pagination harus mengembalikan HTTP 500 dengan pesan masked (tanpa path / trace / detail internal)
        $badZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p34_secret_err_path_' . uniqid('', true) . '.xlsx';
        file_put_contents($badZip, "PK\x03\x04_CORRUPT_SECRET_TRACE_ONLY");
        $this->tempFiles[] = $badZip;

        $resErrPage = $this->actingAs($admin)
            ->withSession([
                'neraca_preview_file' => $badZip,
                'neraca_preview_source' => 'ekspor',
            ])
            ->getJson(route('neraca.upload.rows', ['page' => 1, 'per_page' => 10]));

        $resErrPage->assertStatus(500)
            ->assertJsonPath('success', false);
        $msg = (string) $resErrPage->json('message');
        $this->assertNotEmpty($msg);
        $this->assertStringNotContainsString($badZip, $msg);
        $this->assertStringNotContainsString('ZIP / XLSX', $msg);
        $this->assertStringNotContainsString('SQL', strtoupper($msg));
        $this->assertStringNotContainsString('Exception', $msg);
    }
}
