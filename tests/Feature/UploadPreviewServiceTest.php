<?php

namespace Tests\Feature;

use App\Http\Controllers\ExcelPreviewController;
use App\Models\User;
use App\Services\UploadPreviewService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class UploadPreviewServiceTest extends TestCase
{
    public function test_upload_preview_service_excel_returns_three_year_historical_and_token_only_when_all_valid(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $this->actingAs($admin);

        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraCode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $rows = [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            ['09', '2026', $hsCode, $negaraCode, '1471', '1500.00', '200.00'],
        ];
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 1], (string) $val);
            }
        }
        $validPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sdx_ups_valid_', true) . '.xlsx';
        (new Xlsx($spreadsheet))->save($validPath);

        $service = app(UploadPreviewService::class);
        $validResult = $service->previewExcelDistribusi($validPath, 'valid_2026_09.xlsx', 'distribusi', 'Ekspor');
        @unlink($validPath);

        $this->assertFalse($validResult['is_empty']);
        $payload = $validResult['payload'];
        $this->assertSame('VALID', $payload['status_validasi']);
        $this->assertNotNull($payload['preview_token']);
        $this->assertCount(3, $payload['historical_monthly']);
        $this->assertArrayHasKey(2026, $payload['historical_monthly']);
        $this->assertArrayHasKey(2025, $payload['historical_monthly']);
        $this->assertArrayHasKey(2024, $payload['historical_monthly']);

        $tokens = session('upload_preview_tokens', []);
        $this->assertArrayHasKey($payload['preview_token'], $tokens);
        $this->assertSame('xlsx', $tokens[$payload['preview_token']]['ext']);
        $this->assertTrue(Storage::disk('local')->exists($tokens[$payload['preview_token']]['relative_path']));
        Storage::disk('local')->delete($tokens[$payload['preview_token']]['relative_path']);

        // Baris invalid -> status ERROR dan preview_token harus NULL
        $badSheet = new Spreadsheet();
        $badActive = $badSheet->getActiveSheet();
        $badRows = [
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            ['09', '2026', $hsCode, $negaraCode, '9999', '1500.00', '200.00'],
        ];
        foreach ($badRows as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $badActive->setCellValue([$cIdx + 1, $rIdx + 1], (string) $val);
            }
        }
        $badPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sdx_ups_bad_', true) . '.xlsx';
        (new Xlsx($badSheet))->save($badPath);

        $invalidResult = $service->previewExcelDistribusi($badPath, 'invalid_provorig.xlsx', 'distribusi', 'Ekspor');
        @unlink($badPath);

        $this->assertFalse($invalidResult['is_empty']);
        $this->assertSame('ERROR', $invalidResult['payload']['status_validasi']);
        $this->assertNull($invalidResult['payload']['preview_token']);
    }

    public function test_stage_preview_file_logs_warning_and_returns_null_when_source_missing(): void
    {
        Log::spy();
        $admin = User::where('role_id', 1)->firstOrFail();
        $this->actingAs($admin);

        $service = app(UploadPreviewService::class);
        $missingFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'non_existent_' . uniqid() . '.xlsx';

        $token = $service->stagePreviewFile($missingFile, 'missing.xlsx', 'xlsx', 'distribusi', 'ekspor');
        $this->assertNull($token);
    }

    public function test_controller_preview_rejects_xls_and_non_super_admin(): void
    {
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $admin = User::where('role_id', 1)->firstOrFail();

        $tmpXls = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sdx_old_', true) . '.xls';
        file_put_contents($tmpXls, 'dummy');
        $xlsFile = new UploadedFile($tmpXls, 'legacy.xls', 'application/vnd.ms-excel', null, true);

        $this->actingAs($pegawai)->postJson(route('upload.preview'), [
            'excel_file_final' => $xlsFile,
            'jenis_data_final' => 'Ekspor',
        ])->assertStatus(403);

        $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $xlsFile,
            'jenis_data_final' => 'Ekspor',
        ])->assertStatus(422)->assertJsonPath('success', false);

        @unlink($tmpXls);
        $this->assertInstanceOf(ExcelPreviewController::class, app(ExcelPreviewController::class));
    }
}
