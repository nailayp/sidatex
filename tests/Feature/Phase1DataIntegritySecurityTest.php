<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use App\Services\ExcelTransactionParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Phase1DataIntegritySecurityTest extends TestCase
{
    private array $createdBatchIds = [];
    private array $createdActivityLogIds = [];

    protected function tearDown(): void
    {
        if (!empty($this->createdBatchIds)) {
            DB::table('brs_indicator_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_origin_trade_summaries')->whereIn('tahun', [2096, 2097])->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('neraca_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
            $this->createdBatchIds = [];
        }

        if (!empty($this->createdActivityLogIds)) {
            DB::table('activity_logs')->whereIn('log_id', $this->createdActivityLogIds)->delete();
            $this->createdActivityLogIds = [];
        }

        parent::tearDown();
    }

    public function test_rilis_batch_cannot_be_edited_directly_and_preserves_metadata_transactions_and_marts(): void
    {
        $superAdmin = User::where('role_id', 1)->firstOrFail();
        $hs = DB::table('master_hs')->where('is_placeholder', false)->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        $this->assertNotNull($hs);
        $this->assertNotNull($negara);
        $this->assertNotNull($pelabuhan);

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sentinel_phase1_rilis_lock_2096_01.dbf',
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2096',
            'periode_bulan' => '01',
            'ukuran_file' => '0.20',
            'status' => 'RILIS',
            'uploaded_by' => $superAdmin->id,
            'uploaded_at' => now(),
            'released_by' => $superAdmin->id,
            'released_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $batchId;

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => $hs->hs_id,
            'negara_id' => $negara->negara_id,
            'provinsi_id' => 4,
            'pelabuhan_id' => $pelabuhan->pelabuhan_id,
            'provorig' => '1401',
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '01',
            'tahun' => '2096',
            'berat' => '250.000000',
            'nilai' => '12500.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(BrsAggregationService::class)->aggregateBatch($batchId, 'RILIS');

        $beforeTier1 = DB::table('monthly_trade_summaries')->where('batch_id', $batchId)->count();
        $beforeTier2 = DB::table('brs_indicator_summaries')->where('batch_id', $batchId)->count();
        $beforeOrigin = DB::table('monthly_origin_trade_summaries')
            ->where('tahun', '2096')
            ->where('bulan', '01')
            ->count();

        // Percobaan edit langsung batch RILIS harus ditolak 422 dan tidak mengubah apa pun
        $res = $this->actingAs($superAdmin)->postJson(route('manajemen-data.update', $batchId), [
            'nama_file' => 'diubah_tanpa_prosedur.dbf',
            'jenis_data' => 'Impor',
        ]);
        $res->assertStatus(422)
            ->assertJson(['success' => false]);

        $batchAfter = DB::table('data_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('RILIS', $batchAfter->status);
        $this->assertSame('sentinel_phase1_rilis_lock_2096_01.dbf', $batchAfter->nama_file);
        $this->assertSame('Ekspor', $batchAfter->jenis_data);
        $this->assertSame('Ekspor', DB::table('distribusi_transactions')->where('batch_id', $batchId)->value('jenis_transaksi'));
        $this->assertSame($beforeTier1, DB::table('monthly_trade_summaries')->where('batch_id', $batchId)->count());
        $this->assertSame($beforeTier2, DB::table('brs_indicator_summaries')->where('batch_id', $batchId)->count());
        $this->assertSame($beforeOrigin, DB::table('monthly_origin_trade_summaries')->where('tahun', '2096')->where('bulan', '01')->count());

        // Halaman Manajemen Data harus menampilkan indikator Terkunci (RILIS) alih-alih tombol Edit Dokumen
        $html = $this->actingAs($superAdmin)->get(route('manajemen-data'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('Terkunci (RILIS)', $html);
        $this->assertStringNotContainsString("openEditModal({$batchId},", $html);
    }

    public function test_toggle_release_retraction_requires_reason_authorization_and_logs_activity(): void
    {
        $superAdmin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $viewer = User::where('role_id', 3)->firstOrFail();
        $hs = DB::table('master_hs')->where('is_placeholder', false)->firstOrFail();
        $negara = DB::table('master_negara')->firstOrFail();
        $pelabuhan = DB::table('master_pelabuhan')->firstOrFail();

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sentinel_phase1_retract_2096_02.dbf',
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2096',
            'periode_bulan' => '02',
            'ukuran_file' => '0.10',
            'status' => 'RILIS',
            'uploaded_by' => $superAdmin->id,
            'uploaded_at' => now(),
            'released_by' => $superAdmin->id,
            'released_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $batchId;

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => $hs->hs_id,
            'negara_id' => $negara->negara_id,
            'provinsi_id' => 4,
            'pelabuhan_id' => $pelabuhan->pelabuhan_id,
            'provorig' => '1401',
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '02',
            'tahun' => '2096',
            'berat' => '100.000000',
            'nilai' => '5000.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(BrsAggregationService::class)->aggregateBatch($batchId, 'RILIS');

        // Pegawai & Viewer wajib ditolak 403
        $this->actingAs($pegawai)->postJson(route('manajemen-data.toggle-release', $batchId), [
            'alasan_penarikan' => 'Alasan tidak berwenang yang cukup panjang',
        ])->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.toggle-release', $batchId), [
            'alasan_penarikan' => 'Alasan tidak berwenang yang cukup panjang',
        ])->assertStatus(403);

        // Tanpa alasan atau kurang dari 10 karakter wajib 422 dan tetap RILIS
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.toggle-release', $batchId))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_penarikan']);

        $this->actingAs($superAdmin)->postJson(route('manajemen-data.toggle-release', $batchId), [
            'alasan_penarikan' => 'pendek',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_penarikan']);

        $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $batchId)->value('status'));

        // Penarikan sah oleh Super Admin -> PRIVATE dan tercatat di activity_logs
        $reason = 'Pembaruan data pelabuhan muat berdasarkan ralat resmi BPS RI.';
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.toggle-release', $batchId), [
            'alasan_penarikan' => $reason,
        ])->assertStatus(200)
            ->assertJson(['success' => true, 'new_status' => 'PRIVATE']);

        $this->assertSame('PRIVATE', DB::table('data_batches')->where('batch_id', $batchId)->value('status'));

        $log = DB::table('activity_logs')
            ->where('aktivitas', 'Tarik Publikasi Batch Data')
            ->where('deskripsi', 'like', "%#{$batchId}%")
            ->orderByDesc('log_id')
            ->first();
        $this->assertNotNull($log);
        $this->createdActivityLogIds[] = $log->log_id;
        $this->assertStringContainsString($reason, $log->deskripsi);
    }

    public function test_permanent_delete_validation_authorization_preserves_prior_logs_and_logs_per_batch_metadata(): void
    {
        Storage::fake('local');
        $superAdmin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $viewer = User::where('role_id', 3)->firstOrFail();
        $hs = DB::table('master_hs')->where('is_placeholder', false)->firstOrFail();
        $negara = DB::table('master_negara')->firstOrFail();
        $pelabuhan = DB::table('master_pelabuhan')->firstOrFail();

        $priorLogId = DB::table('activity_logs')->insertGetId([
            'user_id' => $superAdmin->id,
            'aktivitas' => 'Sentinel Historical Log',
            'modul' => 'Audit',
            'deskripsi' => 'Riwayat historis yang wajib dipertahankan sebelum force delete.',
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);
        $this->createdActivityLogIds[] = $priorLogId;

        $batchSingle = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sentinel_phase1_force_single.dbf',
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2096',
            'periode_bulan' => '03',
            'ukuran_file' => '0.12',
            'status' => 'PRIVATE',
            'uploaded_by' => $superAdmin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $batchSingle;

        DB::table('distribusi_transactions')->insert([
            [
                'batch_id' => $batchSingle,
                'hs_id' => $hs->hs_id,
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                'provorig' => '1401',
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '03',
                'tahun' => '2096',
                'berat' => '10.000000',
                'nilai' => '100.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'batch_id' => $batchSingle,
                'hs_id' => $hs->hs_id,
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                'provorig' => '1401',
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '03',
                'tahun' => '2096',
                'berat' => '20.000000',
                'nilai' => '200.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('trash')->insert([
            'batch_id' => $batchSingle,
            'data_snapshot' => json_encode(['batch_id' => $batchSingle]),
            'deleted_by' => $superAdmin->id,
            'deleted_at' => now(),
        ]);

        // Non-SuperAdmin harus ditolak 403 bahkan tanpa alasan/konfirmasi
        $this->actingAs($pegawai)->postJson(route('manajemen-data.force-delete', $batchSingle))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.force-delete', $batchSingle))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('trash-data.bulk-force-delete'), ['batch_ids' => [$batchSingle]])->assertStatus(403);

        // Single force delete tanpa alasan / alasan < 10 / konfirmasi tidak persis 'HAPUS PERMANEN' -> 422
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.force-delete', $batchSingle), [
            'alasan_hapus' => 'singkat',
            'konfirmasi_hapus' => 'hapus permanen',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_hapus', 'konfirmasi_hapus']);

        $this->assertTrue(DB::table('data_batches')->where('batch_id', $batchSingle)->exists());
        $this->assertSame(2, DB::table('distribusi_transactions')->where('batch_id', $batchSingle)->count());

        // Single force delete sah -> 200, metadata & jumlah transaksi tercatat di activity_logs, log lama utuh
        $reasonSingle = 'Duplikat hasil impor ulang periode Maret 2096.';
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.force-delete', $batchSingle), [
            'alasan_hapus' => $reasonSingle,
            'konfirmasi_hapus' => 'HAPUS PERMANEN',
        ])->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertFalse(DB::table('data_batches')->where('batch_id', $batchSingle)->exists());
        $this->assertSame(0, DB::table('distribusi_transactions')->where('batch_id', $batchSingle)->count());
        $this->assertTrue(DB::table('activity_logs')->where('log_id', $priorLogId)->exists());

        $singleDeleteLog = DB::table('activity_logs')
            ->where('aktivitas', 'Hapus Permanen Data Batch')
            ->where('deskripsi', 'like', "%#{$batchSingle}%")
            ->orderByDesc('log_id')
            ->first();
        $this->assertNotNull($singleDeleteLog);
        $this->createdActivityLogIds[] = $singleDeleteLog->log_id;
        $this->assertStringContainsString('sentinel_phase1_force_single.dbf', $singleDeleteLog->deskripsi);
        $this->assertStringContainsString('Transaksi terhapus: 2', $singleDeleteLog->deskripsi);
        $this->assertStringContainsString('Periode: 2096-03', $singleDeleteLog->deskripsi);
        $this->assertStringContainsString($reasonSingle, $singleDeleteLog->deskripsi);

        // Uji Bulk Force Delete untuk 2 batch berbeda (Distribusi & Neraca)
        $bulkA = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sentinel_phase1_bulk_a.dbf',
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2096',
            'periode_bulan' => '04',
            'ukuran_file' => '0.10',
            'status' => 'PRIVATE',
            'uploaded_by' => $superAdmin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $bulkB = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sentinel_phase1_bulk_b.dbf',
            'jenis_data' => 'Impor',
            'tipe_sumber' => 'neraca',
            'periode_tahun' => '2096',
            'periode_bulan' => '05',
            'ukuran_file' => '0.10',
            'status' => 'PRIVATE',
            'uploaded_by' => $superAdmin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $bulkA;
        $this->createdBatchIds[] = $bulkB;

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $bulkA,
            'hs_id' => $hs->hs_id,
            'negara_id' => $negara->negara_id,
            'provinsi_id' => 4,
            'pelabuhan_id' => $pelabuhan->pelabuhan_id,
            'provorig' => '1401',
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '04',
            'tahun' => '2096',
            'berat' => '50.000000',
            'nilai' => '500.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('neraca_transactions')->insert([
            'batch_id' => $bulkB,
            'hs_id' => $hs->hs_id,
            'hs_code_raw' => $hs->hs_code,
            'mapping_status' => 'mapped',
            'negara_id' => $negara->negara_id,
            'provinsi_id' => 4,
            'pelabuhan_id' => null,
            'jenis_transaksi' => 'Impor',
            'tipe_sumber' => 'neraca',
            'bulan' => '05',
            'tahun' => '2096',
            'berat' => '60.000000',
            'nilai' => '600.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('trash')->insert([
            [
                'batch_id' => $bulkA,
                'data_snapshot' => json_encode(['batch_id' => $bulkA]),
                'deleted_by' => $superAdmin->id,
                'deleted_at' => now(),
            ],
            [
                'batch_id' => $bulkB,
                'data_snapshot' => json_encode(['batch_id' => $bulkB]),
                'deleted_by' => $superAdmin->id,
                'deleted_at' => now(),
            ],
        ]);

        // Bulk force delete dengan teks konfirmasi salah -> 422, keduanya utuh
        $this->actingAs($superAdmin)->postJson(route('trash-data.bulk-force-delete'), [
            'batch_ids' => [$bulkA, $bulkB],
            'alasan_hapus' => 'Penghapusan massal batch percobaan dari Trash.',
            'konfirmasi_hapus' => 'HAPUS',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['konfirmasi_hapus']);

        $this->assertTrue(DB::table('data_batches')->where('batch_id', $bulkA)->exists());
        $this->assertTrue(DB::table('data_batches')->where('batch_id', $bulkB)->exists());

        // Bulk force delete sah -> 200, masing-masing batch memiliki activity log permanen sendiri
        $bulkReason = 'Pembersihan batch simulasi setelah validasi ulang selesai.';
        $this->actingAs($superAdmin)->postJson(route('trash-data.bulk-force-delete'), [
            'batch_ids' => [$bulkA, $bulkB],
            'alasan_hapus' => $bulkReason,
            'konfirmasi_hapus' => 'HAPUS PERMANEN',
        ])->assertStatus(200)
            ->assertJson(['success' => true, 'processed_count' => 2]);

        $logA = DB::table('activity_logs')
            ->where('aktivitas', 'Hapus Permanen Data Batch')
            ->where('deskripsi', 'like', "%#{$bulkA}%")
            ->first();
        $logB = DB::table('activity_logs')
            ->where('aktivitas', 'Hapus Permanen Data Batch')
            ->where('deskripsi', 'like', "%#{$bulkB}%")
            ->first();

        $this->assertNotNull($logA);
        $this->assertNotNull($logB);
        $this->createdActivityLogIds[] = $logA->log_id;
        $this->createdActivityLogIds[] = $logB->log_id;
        $this->assertStringContainsString('Sumber: distribusi', $logA->deskripsi);
        $this->assertStringContainsString('Transaksi terhapus: 1', $logA->deskripsi);
        $this->assertStringContainsString($bulkReason, $logA->deskripsi);
        $this->assertStringContainsString('Sumber: neraca', $logB->deskripsi);
        $this->assertStringContainsString('Transaksi terhapus: 1', $logB->deskripsi);
        $this->assertStringContainsString($bulkReason, $logB->deskripsi);
    }

    public function test_excel_upload_rejects_neraca_on_preview_process_and_parser_while_preserving_dbf_neraca(): void
    {
        Storage::fake('local');
        $superAdmin = User::where('role_id', 1)->firstOrFail();
        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraKode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

        $tmpXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phase1_neraca_iso_' . uniqid('', true) . '.xlsx';
        $tmpDbf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phase1_dbf_neraca_' . uniqid('', true) . '.dbf';

        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Ekspor');
            $sheet->fromArray(
                [
                    ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                    ['06', '2096', $hsCode, $negaraKode, '1471', '2500.00', '100.00'],
                ],
                null,
                'A1'
            );
            (new Xlsx($spreadsheet))->save($tmpXlsx);

            $beforeBatches = DB::table('data_batches')->count();
            $beforeDistTx = DB::table('distribusi_transactions')->count();
            $beforeNerTx = DB::table('neraca_transactions')->count();

            // 1. Preview Excel dengan sumber neraca wajib ditolak 422 dan mengarahkan ke /neraca/upload
            $previewRes = $this->actingAs($superAdmin)->postJson(route('upload.preview'), [
                'excel_file_final' => new UploadedFile($tmpXlsx, 'neraca_excel.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'neraca',
            ]);
            $previewRes->assertStatus(422)
                ->assertJson(['success' => false]);
            $this->assertStringContainsString('/neraca/upload', (string) $previewRes->json('message'));

            // 2. Process Excel dengan sumber neraca wajib ditolak 422 tanpa membuat batch/transaksi
            $processRes = $this->actingAs($superAdmin)->postJson(route('upload.process'), [
                'excel_file_final' => new UploadedFile($tmpXlsx, 'neraca_excel.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'neraca',
                'status_final' => 'PRIVATE',
            ]);
            $processRes->assertStatus(422)
                ->assertJson(['success' => false]);
            $this->assertStringContainsString('/neraca/upload', (string) $processRes->json('message'));

            $this->assertSame($beforeBatches, DB::table('data_batches')->count());
            $this->assertSame($beforeDistTx, DB::table('distribusi_transactions')->count());
            $this->assertSame($beforeNerTx, DB::table('neraca_transactions')->count());

            // 3. Guard internal parser: tolak argumen 'neraca' & tolak batch DB bertipe 'neraca'
            $parser = new ExcelTransactionParser();
            $neracaBatchId = DB::table('data_batches')->insertGetId([
                'nama_file' => 'sentinel_phase1_neraca_guard.dbf',
                'jenis_data' => 'Ekspor',
                'tipe_sumber' => 'neraca',
                'status' => 'PRIVATE',
                'uploaded_by' => $superAdmin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->createdBatchIds[] = $neracaBatchId;

            $caughtSourceGuard = false;
            try {
                $parser->parseAndInsert($tmpXlsx, $neracaBatchId, 'Ekspor', 'neraca');
            } catch (\InvalidArgumentException $e) {
                $caughtSourceGuard = true;
            }
            $this->assertTrue($caughtSourceGuard, 'Parser wajib menolak sumber data selain distribusi.');

            $caughtBatchGuard = false;
            try {
                $parser->parseAndInsert($tmpXlsx, $neracaBatchId, 'Ekspor', 'distribusi');
            } catch (\InvalidArgumentException $e) {
                $caughtBatchGuard = true;
            }
            $this->assertTrue($caughtBatchGuard, 'Parser wajib menolak batch dengan tipe_sumber neraca.');
            $this->assertSame(0, DB::table('distribusi_transactions')->where('batch_id', $neracaBatchId)->count());

            // 4. Jalur DBF Neraca di /upload-data/preview harus tetap berjalan normal (200)
            $this->createSyntheticDbf(
                $tmpDbf,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 3],
                    ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'NETTO', 'type' => 'C', 'length' => 16],
                    ['name' => 'FOB', 'type' => 'C', 'length' => 16],
                ],
                [
                    ['YEAR' => '2096', 'MTH' => '06', 'KODE_HS' => $hsCode, 'PEL_MUAT' => 'IDDUM', 'PROVPOD' => '14', 'PROVORIG' => '1473', 'NGRTUJUAN' => $negaraKode, 'NEGARA' => $negaraKode, 'NETTO' => '150.00', 'FOB' => '4500.00'],
                ]
            );

            $dbfPreviewRes = $this->actingAs($superAdmin)->postJson(route('upload.preview'), [
                'excel_file_final' => new UploadedFile($tmpDbf, 'neraca_ekspor_209606.dbf', 'application/octet-stream', null, true),
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'neraca',
            ]);
            $dbfPreviewRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('sumber_data', 'neraca');
        } finally {
            @unlink($tmpXlsx);
            @unlink($tmpDbf);
        }
    }

    public function test_excel_invalid_period_validation_preview_and_full_rollback_while_valid_excel_aggregates_and_logs(): void
    {
        Storage::fake('local');
        $superAdmin = User::where('role_id', 1)->firstOrFail();
        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraKode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

        $invalidXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phase1_invalid_period_' . uniqid('', true) . '.xlsx';
        $validXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phase1_valid_styled_' . uniqid('', true) . '.xlsx';

        try {
            // A. File Excel campuran: baris 2 valid, baris 3 bulan=13 (invalid), baris 4 tahun=1995 (invalid), baris 5 kosong berformat style
            $badSpreadsheet = new Spreadsheet();
            $badSheet = $badSpreadsheet->getActiveSheet();
            $badSheet->setTitle('Ekspor');
            $badSheet->fromArray(
                [
                    ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                    ['01', '2097', $hsCode, $negaraKode, '1471', '5000.50', '200.25'],
                    ['13', '2097', $hsCode, $negaraKode, '1471', '90000.00', '9000.00'],
                    ['02', '1995', $hsCode, $negaraKode, '1471', '80000.00', '8000.00'],
                    ['', '', '', '', '', '', ''],
                ],
                null,
                'A1'
            );
            $badSheet->getStyle('A5:G5')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            (new Xlsx($badSpreadsheet))->save($invalidXlsx);

            $previewBad = $this->actingAs($superAdmin)->postJson(route('upload.preview'), [
                'excel_file_final' => new UploadedFile($invalidXlsx, 'invalid_period.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);

            $previewBad->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('status_validasi', 'ERROR')
                ->assertJsonPath('preview_token', null)
                ->assertJsonPath('data.total_baris', 3)
                ->assertJsonPath('data.baris_valid', 1)
                ->assertJsonPath('data.baris_invalid', 2)
                ->assertJsonPath('data.total_nilai_usd_exact', '5000.500000')
                ->assertJsonPath('data.total_berat_kg_exact', '200.250000');

            $samples = $previewBad->json('data.preview_sample');
            $this->assertSame('VALID', $samples[0]['status']);
            $this->assertSame('ERROR', $samples[1]['status']);
            $this->assertStringContainsString('Bulan transaksi tidak valid', $samples[1]['pesan']);
            $this->assertSame('ERROR', $samples[2]['status']);
            $this->assertStringContainsString('Tahun transaksi tidak valid', $samples[2]['pesan']);

            // Proses simpan file periode invalid wajib ditolak 422 dengan rollback penuh (baris valid ikut batal)
            $beforeBatches = DB::table('data_batches')->count();
            $beforeTx = DB::table('distribusi_transactions')->count();
            $beforeMart = DB::table('monthly_trade_summaries')->count();
            $beforeLogs = DB::table('activity_logs')->count();

            $processBad = $this->actingAs($superAdmin)->postJson(route('upload.process'), [
                'excel_file_final' => new UploadedFile($invalidXlsx, 'invalid_period.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
                'status_final' => 'PRIVATE',
            ]);
            $processBad->assertStatus(422)
                ->assertJson(['success' => false]);

            $this->assertSame($beforeBatches, DB::table('data_batches')->count());
            $this->assertSame($beforeTx, DB::table('distribusi_transactions')->count());
            $this->assertSame($beforeMart, DB::table('monthly_trade_summaries')->count());
            $this->assertSame($beforeLogs, DB::table('activity_logs')->count());
            $this->assertSame([], Storage::disk('local')->files('uploads/excel'));

            // B. File Excel valid + baris trailing kosong berformat style tetap diproses, menghasilkan mart & activity log
            $goodSpreadsheet = new Spreadsheet();
            $goodSheet = $goodSpreadsheet->getActiveSheet();
            $goodSheet->setTitle('Ekspor');
            $goodSheet->fromArray(
                [
                    ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
                    ['07', '2097', $hsCode, $negaraKode, '1471', '3000.00', '120.00'],
                    ['07', '2097', $hsCode, $negaraKode, '1471', '2000.00', '80.00'],
                    ['', '', '', '', '', '', ''],
                    ['   ', '', '', '', '', '', ''],
                ],
                null,
                'A1'
            );
            $goodSheet->getStyle('A4:G5')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            (new Xlsx($goodSpreadsheet))->save($validXlsx);

            $previewGood = $this->actingAs($superAdmin)->postJson(route('upload.preview'), [
                'excel_file_final' => new UploadedFile($validXlsx, 'valid_styled.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);
            $previewGood->assertStatus(200)
                ->assertJsonPath('status_validasi', 'VALID')
                ->assertJsonPath('data.total_baris', 2)
                ->assertJsonPath('data.baris_valid', 2)
                ->assertJsonPath('data.baris_invalid', 0)
                ->assertJsonPath('data.total_nilai_usd_exact', '5000.000000');

            $token = $previewGood->json('preview_token');
            $this->assertNotEmpty($token);

            $processGood = $this->actingAs($superAdmin)->postJson(route('upload.process'), [
                'preview_token' => $token,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
                'status_final' => 'RILIS',
            ]);
            $processGood->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.total_transactions', 2);

            $savedBatchId = (int) $processGood->json('data.batch_id');
            $this->createdBatchIds[] = $savedBatchId;

            $savedBatch = DB::table('data_batches')->where('batch_id', $savedBatchId)->first();
            $this->assertSame('distribusi', $savedBatch->tipe_sumber);
            $this->assertSame('2097', $savedBatch->periode_tahun);
            $this->assertSame('07', $savedBatch->periode_bulan);
            $this->assertSame('RILIS', $savedBatch->status);

            $this->assertSame(2, DB::table('distribusi_transactions')->where('batch_id', $savedBatchId)->where('tipe_sumber', 'distribusi')->count());
            $this->assertGreaterThan(0, DB::table('monthly_trade_summaries')->where('batch_id', $savedBatchId)->count());
            $this->assertGreaterThan(0, DB::table('brs_indicator_summaries')->where('batch_id', $savedBatchId)->count());
            $this->assertSame(0, bccomp('5000.000000', (string) DB::table('monthly_trade_summaries')->where('batch_id', $savedBatchId)->sum('total_nilai'), 6));

            $uploadLog = DB::table('activity_logs')
                ->where('aktivitas', 'Unggah Data Excel Distribusi')
                ->where('deskripsi', 'like', "%#{$savedBatchId}%")
                ->orderByDesc('log_id')
                ->first();
            $this->assertNotNull($uploadLog);
            $this->createdActivityLogIds[] = $uploadLog->log_id;
            $this->assertStringContainsString('Periode: 07/2097', $uploadLog->deskripsi);
            $this->assertStringContainsString('Baris: 2', $uploadLog->deskripsi);
        } finally {
            @unlink($invalidXlsx);
            @unlink($validXlsx);
        }
    }

    private function createSyntheticDbf(string $path, array $fields, array $rows): void
    {
        $numFields = count($fields);
        $headerLength = 32 + ($numFields * 32) + 1;
        $recordLength = 1;
        foreach ($fields as $f) {
            $recordLength += $f['length'];
        }

        $header = pack(
            'CCCCVvvxxxxxxxxxxxxxxxxxxxx',
            0x03,
            26,
            1,
            1,
            count($rows),
            $headerLength,
            $recordLength
        );

        foreach ($fields as $f) {
            $namePadded = str_pad(substr($f['name'], 0, 10), 11, "\x00");
            $decimals = $f['decimals'] ?? 0;
            $header .= $namePadded
                . $f['type']
                . pack('V', 0)
                . pack('CC', $f['length'], $decimals)
                . str_repeat("\x00", 14);
        }
        $header .= "\x0D";

        $body = '';
        foreach ($rows as $row) {
            $rec = ' ';
            foreach ($fields as $f) {
                $val = (string) ($row[$f['name']] ?? '');
                $rec .= str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
            }
            $body .= $rec;
        }
        $body .= "\x1A";

        file_put_contents($path, $header . $body);
    }
}
