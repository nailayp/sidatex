<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PegawaiBpsRbacHardeningTest extends TestCase
{
    /** @var int[] */
    private array $createdBatchIds = [];

    /** @var int[] */
    private array $createdCommentIds = [];

    private int $maxLogIdBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->maxLogIdBefore = (int) (DB::table('activity_logs')->max('log_id') ?? 0);
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdCommentIds)) {
            DB::table('comments')->whereIn('comment_id', $this->createdCommentIds)->delete();
        }
        if (!empty($this->createdBatchIds)) {
            DB::table('comments')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('brs_indicator_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_origin_trade_summaries')->where('tahun', 2098)->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('neraca_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
        }

        DB::table('activity_logs')->where('log_id', '>', $this->maxLogIdBefore)->delete();

        parent::tearDown();
    }

    private function seedBatch(string $status, int $bulan, bool $trashed = false): int
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $hs = DB::table('master_hs')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => "sentinel_rbac_{$status}_{$bulan}.dbf",
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => 2098,
            'periode_bulan' => $bulan,
            'ukuran_file' => '0.15',
            'status' => $status,
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'released_by' => $status === 'RILIS' ? $admin->id : null,
            'released_at' => $status === 'RILIS' ? now() : null,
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
            'bulan' => $bulan,
            'tahun' => 2098,
            'berat' => '150.000000',
            'nilai' => '15000.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (in_array($status, ['PRIVATE', 'RILIS'], true)) {
            app(BrsAggregationService::class)->aggregateBatch($batchId, $status);
        }

        if ($trashed) {
            DB::table('trash')->insert([
                'batch_id' => $batchId,
                'data_snapshot' => json_encode(['batch_id' => $batchId, 'status' => $status]),
                'deleted_by' => $admin->id,
                'deleted_at' => now(),
            ]);
        }

        return $batchId;
    }

    public function test_pegawai_bps_ui_hides_edit_comments_activity_logs_upload_trash_and_keeps_readonly_detail(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $viewer = User::where('role_id', 3)->firstOrFail();

        $rilisId = $this->seedBatch('RILIS', 1);
        $privateId = $this->seedBatch('PRIVATE', 2);

        // 1. Pegawai BPS pada Sidebar & Manajemen Data
        $resPegawai = $this->actingAs($pegawai)->get(route('manajemen-data'));
        $resPegawai->assertStatus(200)
            ->assertSee("sentinel_rbac_RILIS_1.dbf")
            ->assertDontSee("sentinel_rbac_PRIVATE_2.dbf")
            ->assertSee('openBatchDetailModal(')
            ->assertSee('Unduh Excel')
            ->assertDontSee('Log Aktivitas')
            ->assertDontSee('Upload Data</a>', false)
            ->assertDontSee('Trash Dokumen</a>', false)
            ->assertDontSee('Edit Dokumen')
            ->assertDontSee('id="modal-edit"', false)
            ->assertDontSee('openCommentModal(')
            ->assertDontSee('id="modal-komentar"', false)
            ->assertDontSee('id="input_komentar"', false)
            ->assertDontSee('Catatan Telaah')
            ->assertDontSee('Hapus ke Trash')
            ->assertDontSee('Hapus yang Dipilih')
            ->assertDontSee('Tarik ke Private')
            ->assertDontSee('Publish ke Public')
            ->assertDontSee('PowerPoint (.pptx)');

        // 2. Viewer Eksekutif tetap melihat PRIVATE & fitur Catatan Verifikasi, namun tetap tanpa Edit/Hapus/Activity Logs
        $resViewer = $this->actingAs($viewer)->get(route('manajemen-data'));
        $resViewer->assertStatus(200)
            ->assertSee("sentinel_rbac_RILIS_1.dbf")
            ->assertSee("sentinel_rbac_PRIVATE_2.dbf")
            ->assertSee('openCommentModal(')
            ->assertSee('id="modal-komentar"', false)
            ->assertSee('id="input_komentar"', false)
            ->assertDontSee('Edit Dokumen')
            ->assertDontSee('id="modal-edit"', false)
            ->assertDontSee('Log Aktivitas')
            ->assertDontSee('Hapus yang Dipilih');

        // 3. Super Admin tetap memiliki seluruh fitur pengelolaan & audit
        $resAdmin = $this->actingAs($admin)->get(route('manajemen-data'));
        $resAdmin->assertStatus(200)
            ->assertSee("sentinel_rbac_RILIS_1.dbf")
            ->assertSee("sentinel_rbac_PRIVATE_2.dbf")
            ->assertSee('Log Aktivitas')
            ->assertSee('Upload Data')
            ->assertSee('Trash Dokumen')
            ->assertSee('Edit Dokumen')
            ->assertSee('id="modal-edit"', false)
            ->assertSee('id="modal-komentar"', false)
            ->assertSee('Hapus yang Dipilih');

        $this->assertNotSame($rilisId, $privateId);
    }

    public function test_pegawai_bps_is_blocked_from_all_restricted_backend_routes_and_allowed_only_rilis_read_and_export(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();

        $rilisId = $this->seedBatch('RILIS', 3);
        $privateId = $this->seedBatch('PRIVATE', 4);
        $draftId = $this->seedBatch('DRAFT', 5);
        $trashedId = $this->seedBatch('RILIS', 6, true);

        $commentId = DB::table('comments')->insertGetId([
            'batch_id' => $rilisId,
            'user_id' => $admin->id,
            'komentar' => 'Catatan Admin Internal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdCommentIds[] = $commentId;

        // Akses yang BOLEH untuk Pegawai BPS
        $this->actingAs($pegawai)->get(route('dashboard'))->assertStatus(200);
        $this->actingAs($pegawai)->get(route('filtering-data'))->assertStatus(200);
        $this->actingAs($pegawai)->getJson(route('filtering-data.query', ['tipe_sumber' => 'distribusi', 'tahun' => 2098]))->assertStatus(200);
        $this->actingAs($pegawai)->get(route('analisis-perdagangan'))->assertStatus(200);
        $this->actingAs($pegawai)->getJson(route('analisis-perdagangan.data', ['tahun' => 2098]))->assertStatus(200);
        $this->actingAs($pegawai)->get(route('manajemen-data'))->assertStatus(200);
        $this->actingAs($pegawai)->get(route('manajemen-data.export', ['batchId' => $rilisId]))->assertStatus(200);

        // Unduh data PRIVATE / DRAFT / TRASH tetap ditolak (403)
        $this->actingAs($pegawai)->get(route('manajemen-data.export', ['batchId' => $privateId]))->assertStatus(403);
        $this->actingAs($pegawai)->get(route('manajemen-data.export', ['batchId' => $draftId]))->assertStatus(403);
        $this->actingAs($pegawai)->get(route('manajemen-data.export', ['batchId' => $trashedId]))->assertStatus(403);

        // Activity Logs -> 403
        $this->actingAs($pegawai)->get(route('activity-logs'))->assertStatus(403);
        $this->actingAs($pegawai)->getJson(route('activity-logs'))->assertStatus(403);

        // Komentar / Catatan -> 403 (GET, POST, DELETE)
        $this->actingAs($pegawai)->getJson(route('comments.batch', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('comments.store'), ['batch_id' => $rilisId, 'komentar' => 'Ilegal'])->assertStatus(403);
        $this->actingAs($pegawai)->deleteJson(route('comments.destroy', ['commentId' => $commentId]))->assertStatus(403);

        // Edit, Toggle Release, Delete, Bulk Delete -> 403
        $this->actingAs($pegawai)->postJson(route('manajemen-data.update', ['batchId' => $rilisId]), [
            'nama_file' => 'hacked.dbf',
            'jenis_data' => 'Impor',
        ])->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('manajemen-data.toggle-release', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('manajemen-data.destroy', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('manajemen-data.bulk-delete'), ['batch_ids' => [$rilisId]])->assertStatus(403);

        // Upload & Preview & Mapping (Distribusi & Neraca) -> 403
        $this->actingAs($pegawai)->get(route('upload-data'))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('upload.preview'))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('upload.process'))->assertStatus(403);
        $this->actingAs($pegawai)->get(route('neraca.upload'))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('neraca.upload.preview'))->assertStatus(403);
        $this->actingAs($pegawai)->getJson(route('neraca.upload.rows'))->assertStatus(403);

        // Trash, Restore, & Force Delete -> 403; rute PPT lama sudah dihapus -> 404
        $this->actingAs($pegawai)->get(route('trash-data'))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('manajemen-data.restore', ['batchId' => $trashedId]))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('manajemen-data.force-delete', ['batchId' => $trashedId]))->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('trash-data.bulk-restore'), ['batch_ids' => [$trashedId]])->assertStatus(403);
        $this->actingAs($pegawai)->postJson(route('trash-data.bulk-force-delete'), ['batch_ids' => [$trashedId]])->assertStatus(403);
        $this->actingAs($pegawai)->get("/export/powerpoint/{$rilisId}")->assertStatus(404);

        // Ekspor PDF dan Excel Dashboard tetap diizinkan untuk Pegawai BPS pada data RILIS
        $this->actingAs($pegawai)->get(route('dashboard.export.pdf', ['chart' => 'tren_nilai', 'tahun' => 2098]))->assertStatus(200);
        $this->actingAs($pegawai)->get(route('dashboard.export.excel', ['table' => 'ts_bulan_fob', 'tahun' => 2098]))->assertStatus(200);

        // Pastikan data tidak termutasi
        $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $rilisId)->value('status'));
        $this->assertSame("sentinel_rbac_RILIS_3.dbf", DB::table('data_batches')->where('batch_id', $rilisId)->value('nama_file'));
        $this->assertTrue(DB::table('comments')->where('comment_id', $commentId)->exists());
    }
}
