<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ExcelDistributionStoreServiceTest extends TestCase
{
    private function createSyntheticXlsx(array $headers, array $rows, string $filename): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($headers as $colIdx => $header) {
            $sheet->setCellValue([$colIdx + 1, 1], $header);
        }
        foreach ($rows as $rowIdx => $row) {
            foreach ($row as $colIdx => $value) {
                $sheet->setCellValue([$colIdx + 1, $rowIdx + 2], $value);
            }
        }

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sdx_excel_store_', true) . '_' . $filename;
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        return new UploadedFile(
            $tmpPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_valid_excel_distribusi_store_persists_batch_transactions_mart_and_logs(): void
    {
        DB::beginTransaction();
        $storedFile = null;

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            $hsCode = (string) DB::table('master_hs')
                ->where('is_placeholder', false)
                ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
                ->value('hs_code');
            $negaraCode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

            $file = $this->createSyntheticXlsx(
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                [['01', '2094', $hsCode, $negaraCode, '1471', '1500.50', '250.25']],
                'valid_dist_2094_01.xlsx'
            );

            $response = $this->actingAs($admin)->postJson(route('upload.process'), [
                'excel_file_final' => $file,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
                'status_final' => 'PRIVATE',
            ]);

            $response->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.status', 'PRIVATE')
                ->assertJsonPath('data.total_transactions', 1);

            $batchId = $response->json('data.batch_id');
            $storedFile = 'uploads/excel/' . $response->json('data.nama_file');

            $this->assertTrue(Storage::disk('local')->exists($storedFile));
            $this->assertSame(1, DB::table('distribusi_transactions')->where('batch_id', $batchId)->count());
            $this->assertGreaterThan(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchId)->count());
            $this->assertTrue(DB::table('activity_logs')->where('aktivitas', 'Unggah Data Excel Distribusi')->where('deskripsi', 'like', "%#{$batchId}%")->exists());
        } finally {
            if ($storedFile && Storage::disk('local')->exists($storedFile)) {
                Storage::disk('local')->delete($storedFile);
            }
            DB::rollBack();
        }
    }

    public function test_duplicate_period_and_invalid_excel_rollback_without_orphan_files(): void
    {
        DB::beginTransaction();
        $firstStoredFile = null;

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            $pegawai = User::where('role_id', 2)->firstOrFail();
            $hsCode = (string) DB::table('master_hs')
                ->where('is_placeholder', false)
                ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
                ->value('hs_code');
            $negaraCode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

            $validFile = $this->createSyntheticXlsx(
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                [['02', '2094', $hsCode, $negaraCode, '1471', '2000.00', '300.00']],
                'first_dist_2094_02.xlsx'
            );

            $firstRes = $this->actingAs($admin)->postJson(route('upload.process'), [
                'excel_file_final' => $validFile,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
                'status_final' => 'PRIVATE',
            ]);
            $firstRes->assertStatus(200);
            $firstStoredFile = 'uploads/excel/' . $firstRes->json('data.nama_file');

            $beforeFiles = Storage::disk('local')->files('uploads/excel');
            $beforeBatches = DB::table('data_batches')->count();

            // 1. Duplikasi periode harus ditolak 409 tanpa meninggalkan batch atau file orphan
            $dupFile = $this->createSyntheticXlsx(
                ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                [['02', '2094', $hsCode, $negaraCode, '1471', '2500.00', '400.00']],
                'dup_dist_2094_02.xlsx'
            );
            $dupRes = $this->actingAs($admin)->postJson(route('upload.process'), [
                'excel_file_final' => $dupFile,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);
            $dupRes->assertStatus(409)->assertJsonPath('success', false);
            $this->assertSame($beforeBatches, DB::table('data_batches')->count());
            $this->assertSame($beforeFiles, Storage::disk('local')->files('uploads/excel'));

            // 2. Kolom/struktur invalid harus ditolak 422 tanpa meninggalkan batch atau file orphan
            $badFile = $this->createSyntheticXlsx(
                ['KOLOM_SALAH', 'LAINNYA'],
                [['abc', 'def']],
                'invalid_structure.xlsx'
            );
            $badRes = $this->actingAs($admin)->postJson(route('upload.process'), [
                'excel_file_final' => $badFile,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);
            $badRes->assertStatus(422)->assertJsonPath('success', false);
            $this->assertSame($beforeBatches, DB::table('data_batches')->count());
            $this->assertSame($beforeFiles, Storage::disk('local')->files('uploads/excel'));

            // 3. Non-Super Admin ditolak 403
            $this->actingAs($pegawai)->postJson(route('upload.process'), [
                'excel_file_final' => $validFile,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ])->assertStatus(403);
        } finally {
            if ($firstStoredFile && Storage::disk('local')->exists($firstStoredFile)) {
                Storage::disk('local')->delete($firstStoredFile);
            }
            DB::rollBack();
        }
    }
}
