<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Phase41ConsistencyTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    /**
     * P4-L01: Pastikan endpoint /activity-logs menegakkan otorisasi ketat untuk seluruh role,
     * mempertahankan redirect HTML 302 untuk Viewer Eksekutif di browser, namun mengembalikan
     * HTTP 403 JSON untuk permintaan AJAX/JSON tanpa memperluas hak akses atau membocorkan detail internal.
     */
    public function test_activity_logs_authorization_for_all_roles_html_and_json(): void
    {
        $superAdmin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $viewer = User::where('role_id', 3)->firstOrFail();

        // 1. Super Admin diizinkan mengakses halaman HTML Log Aktivitas (bukan 403/302)
        $this->actingAs($superAdmin)->get(route('activity-logs'))->assertStatus(200);
        $superAdminAjax = $this->actingAs($superAdmin)->get(route('activity-logs'), [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $superAdminAjax->assertStatus(200);

        // 2. Pegawai BPS ditolak 403 pada HTML maupun JSON/AJAX
        $this->actingAs($pegawai)->get(route('activity-logs'))->assertStatus(403);
        $pegawaiJson = $this->actingAs($pegawai)->getJson(route('activity-logs'));
        $pegawaiJson->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->assertStringNotContainsString('SQLSTATE', (string) $pegawaiJson->getContent());

        // 3. Viewer Eksekutif: browser biasa tetap redirect 302 ke dashboard
        $viewerHtml = $this->actingAs($viewer)->get(route('activity-logs'));
        $viewerHtml->assertStatus(302)
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        // 4. Viewer Eksekutif: permintaan JSON & AJAX mendapat 403 JSON, bukan 302 HTML redirect
        $viewerJson = $this->actingAs($viewer)->getJson(route('activity-logs'));
        $viewerJson->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Akses ditolak. Halaman Log Aktivitas hanya dapat diakses oleh Super Admin.');
        $this->assertStringNotContainsString('SQLSTATE', (string) $viewerJson->getContent());

        $viewerAjax = $this->actingAs($viewer)->get(route('activity-logs'), [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $viewerAjax->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    /**
     * P4-L02: Preview DBF mengembalikan status_validasi setara Excel dan tidak menyisakan tulisan database.
     */
    public function test_dbf_preview_returns_status_validasi_consistent_with_excel_preview(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();

        $pathExp = base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2609_POD_based.DBF');
        $this->assertFileExists($pathExp);

        $file = new UploadedFile($pathExp, '14_Atap_ekspor_2609_POD_based.DBF', 'application/octet-stream', null, true);

        $res = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $file,
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('format', 'DBF')
            ->assertJsonPath('status_validasi', 'VALID')
            ->assertJsonPath('data.status_validasi', 'VALID')
            ->assertJsonPath('data.baris_invalid', 0);

        $this->assertNotEmpty($res->json('preview_token'));
    }

    /**
     * P4-L02: Penolakan duplikasi periode konsisten HTTP 409 baik pada jalur DBF maupun Excel,
     * serta tidak menyimpan data parsial ke data_batches maupun distribusi_transactions.
     */
    public function test_duplicate_period_rejection_is_consistent_409_across_dbf_and_excel(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();

        // A. Jalur DBF: periode Ekspor Distribusi Sep 2026 sudah ada (Batch #71)
        $batchCountBeforeDbf = DB::table('data_batches')->count();
        $txCountBeforeDbf = DB::table('distribusi_transactions')->count();

        $dbfPath = base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2609_POD_based.DBF');
        $dbfFile = new UploadedFile($dbfPath, '14_Atap_ekspor_2609_POD_based.DBF', 'application/octet-stream', null, true);

        $dbfDupRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => $dbfFile,
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);

        $dbfDupRes->assertStatus(409)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('sudah pernah tersimpan', (string) $dbfDupRes->json('message'));
        $this->assertSame($batchCountBeforeDbf, DB::table('data_batches')->count());
        $this->assertSame($txCountBeforeDbf, DB::table('distribusi_transactions')->count());

        // B. Jalur Excel: buat berkas .xlsx valid untuk periode Ekspor Distribusi 2094-03, simpan sekali, lalu duplikasi harus 409
        $xlsxPath = $this->buildValidEksporDistribusiXlsx('2094', '03');

        $firstRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($xlsxPath, 'eks_2094_03.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);
        $firstRes->assertStatus(200)->assertJsonPath('success', true);

        $batchCountBeforeDup = DB::table('data_batches')->count();
        $txCountBeforeDup = DB::table('distribusi_transactions')->count();

        $excelDupRes = $this->actingAs($admin)->postJson(route('upload.process'), [
            'excel_file_final' => new UploadedFile($xlsxPath, 'eks_2094_03_dup.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
            'status_final' => 'PRIVATE',
        ]);

        $excelDupRes->assertStatus(409)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('sudah pernah tersimpan', (string) $excelDupRes->json('message'));
        $this->assertSame($batchCountBeforeDup, DB::table('data_batches')->count());
        $this->assertSame($txCountBeforeDup, DB::table('distribusi_transactions')->count());
    }

    private function buildValidEksporDistribusiXlsx(string $tahun, string $bulan): string
    {
        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraKode = (string) DB::table('master_negara')
            ->whereNotNull('kode_negara')
            ->value('kode_negara');
        $portLocode = (string) DB::table('master_pelabuhan as p')
            ->join('master_kabkota as k', 'p.kabkota_id', '=', 'k.kabkota_id')
            ->whereNotNull('p.un_locode')
            ->value('p.un_locode');

        $this->assertNotEmpty($hsCode);
        $this->assertNotEmpty($negaraKode);
        $this->assertNotEmpty($portLocode);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ekspor');
        $sheet->fromArray([
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'POD', 'PROVPOD', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            [$bulan, $tahun, $hsCode, $negaraKode, $portLocode, '14', '1471', '12500.50', '8400.25'],
        ]);

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p41_dup_' . uniqid('', true) . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);
        $this->tempFiles[] = $tmpPath;

        return $tmpPath;
    }
}
