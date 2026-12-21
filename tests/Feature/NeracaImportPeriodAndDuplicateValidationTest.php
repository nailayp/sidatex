<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DbfReaderService;
use App\Services\NeracaUploadService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class NeracaImportPeriodAndDuplicateValidationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if (app()->environment('testing') && ($activeDriver !== 'sqlite' || $activeDb !== ':memory:')) {
            throw new \RuntimeException("UNSAFE TEST DATABASE: Driver '{$activeDriver}' DB '{$activeDb}', expected SQLite ':memory:'.");
        }
    }

    protected function getSuperAdmin(): User
    {
        $admin = User::where('role_id', 1)->first();
        $this->assertNotNull($admin, 'Super Admin fixture harus tersedia pada DB pengujian.');

        return $admin;
    }

    public function test_neraca_import_january_2025_preview_and_store_not_blocked_by_october_2026_batch(): void
    {
        Storage::fake('local');
        $admin = $this->getSuperAdmin();

        $existingOctId = DB::table('data_batches')->insertGetId([
            'nama_file' => '1796195481_14_impor_atap_kppbc_1026.DBF',
            'jenis_data' => 'Impor',
            'tipe_sumber' => 'neraca',
            'periode_tahun' => '2026',
            'periode_bulan' => '10',
            'ukuran_file' => '0.23',
            'status' => 'RILIS',
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $jan2025Path = base_path('referensi_bps/impor_neraca/2025/14_impor_atap_kppbc_0125.dbf');
        $this->assertFileExists($jan2025Path);

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($jan2025Path, '14_impor_atap_kppbc_0125.dbf', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
        ]);

        $previewRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('format', 'DBF')
            ->assertJsonPath('sumber_data', 'neraca')
            ->assertJsonPath('jenis_data', 'Impor')
            ->assertJsonPath('tahun', 2025)
            ->assertJsonPath('bulan', 1)
            ->assertJsonPath('data.tahun', 2025)
            ->assertJsonPath('data.bulan', 1)
            ->assertJsonPath('data.duplikasi_batch', null);

        $previewToken = (string) $previewRes->json('preview_token');
        $this->assertNotEmpty($previewToken);

        $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'preview_token' => $previewToken,
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
            'status_final' => 'PRIVATE',
        ]);

        $storeRes->assertStatus(200)->assertJsonPath('success', true);
        $createdBatchId = (int) $storeRes->json('data.batch_id');
        $this->assertGreaterThan($existingOctId, $createdBatchId);

        $storedBatch = DB::table('data_batches')->where('batch_id', $createdBatchId)->first();
        $this->assertNotNull($storedBatch);
        $this->assertSame('neraca', $storedBatch->tipe_sumber);
        $this->assertSame('Impor', $storedBatch->jenis_data);
        $this->assertSame('2025', $storedBatch->periode_tahun);
        $this->assertSame('01', $storedBatch->periode_bulan);

        $txPeriods = DB::table('neraca_transactions')
            ->where('batch_id', $createdBatchId)
            ->select('tahun', 'bulan')
            ->distinct()
            ->get();
        $this->assertCount(1, $txPeriods);
        $this->assertSame('2025', $txPeriods[0]->tahun);
        $this->assertSame('01', $txPeriods[0]->bulan);
    }

    public function test_neraca_import_october_2026_detects_duplicate_and_blocks_second_upload(): void
    {
        Storage::fake('local');
        $admin = $this->getSuperAdmin();

        $oct2026Path = base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_1026.DBF');
        $this->assertFileExists($oct2026Path);

        $firstStore = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($oct2026Path, '14_impor_atap_kppbc_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
            'status_final' => 'RILIS',
        ]);

        $firstStore->assertStatus(200)->assertJsonPath('success', true);
        $firstBatchId = (int) $firstStore->json('data.batch_id');

        $firstBatch = DB::table('data_batches')->where('batch_id', $firstBatchId)->first();
        $this->assertSame('2026', $firstBatch->periode_tahun);
        $this->assertSame('10', $firstBatch->periode_bulan);

        $dupPreview = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($oct2026Path, '14_impor_atap_kppbc_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
        ]);

        $dupPreview->assertStatus(200)
            ->assertJsonPath('tahun', 2026)
            ->assertJsonPath('bulan', 10)
            ->assertJsonPath('data.duplikasi_batch.exists', true)
            ->assertJsonPath('data.duplikasi_batch.batch_id', $firstBatchId);

        $batchCountBefore = DB::table('data_batches')->count();

        $dupStore = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($oct2026Path, '14_impor_atap_kppbc_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
            'status_final' => 'PRIVATE',
        ]);

        $dupStore->assertStatus(409)->assertJsonPath('success', false);
        $this->assertStringContainsString("Batch #{$firstBatchId}", (string) $dupStore->json('message'));
        $this->assertSame($batchCountBefore, DB::table('data_batches')->count());
    }

    public function test_two_different_periods_neraca_import_both_succeed_independently(): void
    {
        Storage::fake('local');
        $admin = $this->getSuperAdmin();

        $jan2025Path = base_path('referensi_bps/impor_neraca/2025/14_impor_atap_kppbc_0125.dbf');
        $oct2026Path = base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_1026.DBF');

        $resJan = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($jan2025Path, '14_impor_atap_kppbc_0125.dbf', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
            'status_final' => 'PRIVATE',
        ]);
        $resJan->assertStatus(200)->assertJsonPath('success', true);

        $resOct = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($oct2026Path, '14_impor_atap_kppbc_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
            'status_final' => 'PRIVATE',
        ]);
        $resOct->assertStatus(200)->assertJsonPath('success', true);

        $janBatch = DB::table('data_batches')->where('batch_id', $resJan->json('data.batch_id'))->first();
        $octBatch = DB::table('data_batches')->where('batch_id', $resOct->json('data.batch_id'))->first();

        $this->assertSame(['2025', '01'], [$janBatch->periode_tahun, $janBatch->periode_bulan]);
        $this->assertSame(['2026', '10'], [$octBatch->periode_tahun, $octBatch->periode_bulan]);
    }

    public function test_distribusi_and_neraca_same_period_are_not_treated_as_duplicates(): void
    {
        Storage::fake('local');
        $admin = $this->getSuperAdmin();

        $distOctPath = base_path('referensi_bps/impor_distribusi/2026/14_impor_atap_kdprov_1026.DBF');
        $neracaOctPath = base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_1026.DBF');
        $this->assertFileExists($distOctPath);
        $this->assertFileExists($neracaOctPath);

        $distStore = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($distOctPath, '14_impor_atap_kdprov_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Distribusi',
            'jenis_data_final' => 'Impor',
            'status_final' => 'RILIS',
        ]);
        $distStore->assertStatus(200)->assertJsonPath('success', true);

        $neracaPreview = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile($neracaOctPath, '14_impor_atap_kppbc_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
        ]);
        $neracaPreview->assertStatus(200)
            ->assertJsonPath('tahun', 2026)
            ->assertJsonPath('bulan', 10)
            ->assertJsonPath('data.duplikasi_batch', null);

        $neracaStore = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($neracaOctPath, '14_impor_atap_kppbc_1026.DBF', 'application/octet-stream', null, true),
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Impor',
            'status_final' => 'PRIVATE',
        ]);
        $neracaStore->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_excel_serial_date_and_month_name_period_preview_matches_stored_period(): void
    {
        Storage::fake('local');
        $admin = $this->getSuperAdmin();

        // Verifikasi helper serial date & format tanggal (45658 = 2025-01-01, 46296 = 2026-10-01)
        $this->assertSame(2025, DbfReaderService::parseSpreadsheetYear('45658'));
        $this->assertSame(1, DbfReaderService::parseSpreadsheetMonth('45658'));
        $this->assertSame(2026, DbfReaderService::parseSpreadsheetYear('46296'));
        $this->assertSame(10, DbfReaderService::parseSpreadsheetMonth('46296'));
        $this->assertSame(2025, DbfReaderService::parseSpreadsheetYear('2025-01-15'));
        $this->assertSame(1, DbfReaderService::parseSpreadsheetMonth('Januari'));

        $neracaSvc = new NeracaUploadService();
        $this->assertSame(2025, $neracaSvc->normalizeYear('45658'));
        $this->assertSame(1, $neracaSvc->normalizeMonth('45658'));
        $this->assertSame(2025, $neracaSvc->normalizeYear('257'));
        $this->assertSame(10, $neracaSvc->normalizeMonth('126'));

        $hs = DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->first();
        $negara = DB::table('master_negara')->first();
        $this->assertNotNull($hs);
        $this->assertNotNull($negara);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Impor');
        $sheet->fromArray([
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'NETTO (KG)', 'CIF (US$)', 'PROVORIG'],
            ['45658', '45658', $hs->hs_code, $negara->kode_negara, '1250.5', '3400.25', '1471'],
        ]);

        $tempXlsx = tempnam(sys_get_temp_dir(), 'sidatex_excel_serial_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempXlsx);

        try {
            $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => new UploadedFile($tempXlsx, 'impor_serial_date.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'sumber_data_final' => 'Distribusi',
                'jenis_data_final' => 'Impor',
            ]);

            $previewRes->assertStatus(200)
                ->assertJsonPath('format', 'EXCEL')
                ->assertJsonPath('tahun', 2025)
                ->assertJsonPath('bulan', 1)
                ->assertJsonPath('data.tahun', 2025)
                ->assertJsonPath('data.bulan', 1)
                ->assertJsonPath('data.duplikasi_batch', null);

            $storeRes = $this->actingAs($admin)->postJson(route('upload.process'), [
                'preview_token' => $previewRes->json('preview_token'),
                'sumber_data_final' => 'Distribusi',
                'jenis_data_final' => 'Impor',
                'status_final' => 'PRIVATE',
            ]);

            $storeRes->assertStatus(200)->assertJsonPath('success', true);
            $batchId = (int) $storeRes->json('data.batch_id');
            $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
            $this->assertSame('2025', $batch->periode_tahun);
            $this->assertSame('01', $batch->periode_bulan);

            $tx = DB::table('distribusi_transactions')->where('batch_id', $batchId)->first();
            $this->assertSame('2025', $tx->tahun);
            $this->assertSame('01', $tx->bulan);
        } finally {
            if (file_exists($tempXlsx)) {
                @unlink($tempXlsx);
            }
        }
    }
}
