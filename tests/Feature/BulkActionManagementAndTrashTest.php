<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BulkActionManagementAndTrashTest extends TestCase
{
    private array $createdBatchIds = [];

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

        parent::tearDown();
    }

    private function createTestBatch(
        int $bulan,
        int $tahun = 2096,
        string $tipeSumber = 'distribusi',
        string $jenisData = 'Ekspor',
        string $status = 'RILIS',
        string $nilai = '15000.000000'
    ): int {
        $superAdmin = User::where('role_id', 1)->first();
        $hs = DB::table('master_hs')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        $this->assertNotNull($superAdmin);
        $this->assertNotNull($hs);
        $this->assertNotNull($negara);
        $this->assertNotNull($pelabuhan);

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => "sentinel_bulk_{$tipeSumber}_{$tahun}_{$bulan}_{$jenisData}.dbf",
            'jenis_data' => $jenisData,
            'tipe_sumber' => $tipeSumber,
            'periode_tahun' => $tahun,
            'periode_bulan' => $bulan,
            'ukuran_file' => '0.25',
            'status' => $status,
            'uploaded_by' => $superAdmin->id,
            'uploaded_at' => now(),
            'released_by' => $status === 'RILIS' ? $superAdmin->id : null,
            'released_at' => $status === 'RILIS' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $batchId;

        if ($tipeSumber === 'neraca') {
            DB::table('neraca_transactions')->insert([
                'batch_id' => $batchId,
                'hs_id' => $hs->hs_id,
                'hs_code_raw' => $hs->hs_code,
                'mapping_status' => 'mapped',
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'pelabuhan_id' => null,
                'jenis_transaksi' => $jenisData,
                'tipe_sumber' => 'neraca',
                'bulan' => $bulan,
                'tahun' => $tahun,
                'berat' => '250.000000',
                'nilai' => $nilai,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('distribusi_transactions')->insert([
                'batch_id' => $batchId,
                'hs_id' => $hs->hs_id,
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                'provorig' => '1401',
                'jenis_transaksi' => $jenisData,
                'tipe_sumber' => 'distribusi',
                'bulan' => $bulan,
                'tahun' => $tahun,
                'berat' => '300.000000',
                'nilai' => $nilai,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (in_array($status, ['PRIVATE', 'RILIS'], true)) {
            app(BrsAggregationService::class)->aggregateBatch($batchId, $status);
        }

        return $batchId;
    }

    public function test_bulk_delete_single_and_multiple_batches_moves_only_selected_to_trash(): void
    {
        $superAdmin = User::where('role_id', 1)->first();

        $batchSingle = $this->createTestBatch(1, 2096, 'distribusi', 'Ekspor', 'RILIS', '10000.000000');
        $batchMultiA = $this->createTestBatch(2, 2096, 'distribusi', 'Ekspor', 'PRIVATE', '20000.000000');
        $batchMultiB = $this->createTestBatch(3, 2096, 'neraca', 'Impor', 'RILIS', '30000.000000');
        $batchUntouched = $this->createTestBatch(4, 2096, 'distribusi', 'Ekspor', 'RILIS', '40000.000000');

        // 1. Pilih 1 data dan hapus massal ke Trash
        $resSingle = $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [$batchSingle],
        ]);
        $resSingle->assertStatus(200)
            ->assertJson([
                'success' => true,
                'partial' => false,
                'processed_count' => 1,
                'failed_count' => 0,
            ]);

        $this->assertTrue(DB::table('trash')->where('batch_id', $batchSingle)->whereNull('restored_at')->exists());
        $this->assertSame(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchSingle)->count());
        $this->assertSame(0, DB::table('brs_indicator_summaries')->where('batch_id', $batchSingle)->count());

        // 2. Pilih beberapa data sekaligus (termasuk ID duplikat untuk cek idempotensi)
        $resMulti = $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [$batchMultiA, $batchMultiB, $batchMultiA],
        ]);
        $resMulti->assertStatus(200)
            ->assertJson([
                'success' => true,
                'partial' => false,
                'processed_count' => 2,
                'failed_count' => 0,
            ]);

        $this->assertTrue(DB::table('trash')->where('batch_id', $batchMultiA)->whereNull('restored_at')->exists());
        $this->assertTrue(DB::table('trash')->where('batch_id', $batchMultiB)->whereNull('restored_at')->exists());
        $this->assertSame(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchMultiA)->count());
        $this->assertSame(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchMultiB)->count());

        // Pastikan data yang TIDAK dipilih tetap aktif dan mart-nya tetap utuh
        $this->assertFalse(DB::table('trash')->where('batch_id', $batchUntouched)->whereNull('restored_at')->exists());
        $this->assertGreaterThan(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchUntouched)->count());
        $this->assertGreaterThan(0, DB::table('brs_indicator_summaries')->where('batch_id', $batchUntouched)->count());
    }

    public function test_bulk_restore_and_bulk_force_delete_from_trash_preserve_unselected_and_guard_active_batches(): void
    {
        $superAdmin = User::where('role_id', 1)->first();

        $batchRestoreA = $this->createTestBatch(5, 2096, 'distribusi', 'Ekspor', 'RILIS', '11000.000000');
        $batchRestoreB = $this->createTestBatch(6, 2096, 'neraca', 'Ekspor', 'PRIVATE', '22000.000000');
        $batchForceA = $this->createTestBatch(7, 2096, 'distribusi', 'Impor', 'PRIVATE', '33000.000000');
        $batchForceB = $this->createTestBatch(8, 2096, 'neraca', 'Impor', 'PRIVATE', '44000.000000');
        $batchStayTrashed = $this->createTestBatch(9, 2096, 'distribusi', 'Ekspor', 'PRIVATE', '55000.000000');
        $batchActiveSafe = $this->createTestBatch(10, 2096, 'distribusi', 'Ekspor', 'RILIS', '66000.000000');

        // Pindahkan 5 batch ke Trash sekaligus
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [$batchRestoreA, $batchRestoreB, $batchForceA, $batchForceB, $batchStayTrashed],
        ])->assertStatus(200)->assertJson(['processed_count' => 5]);

        // Pulihkan 2 batch sekaligus dari Trash
        $resRestore = $this->actingAs($superAdmin)->postJson(route('trash-data.bulk-restore'), [
            'batch_ids' => [$batchRestoreA, $batchRestoreB],
        ]);
        $resRestore->assertStatus(200)
            ->assertJson([
                'success' => true,
                'partial' => false,
                'processed_count' => 2,
                'failed_count' => 0,
            ]);

        $this->assertFalse(DB::table('trash')->where('batch_id', $batchRestoreA)->whereNull('restored_at')->exists());
        $this->assertFalse(DB::table('trash')->where('batch_id', $batchRestoreB)->whereNull('restored_at')->exists());
        $this->assertGreaterThan(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchRestoreA)->count());
        $this->assertGreaterThan(0, DB::table('monthly_trade_summaries')->where('batch_id', $batchRestoreB)->count());

        // Coba hapus permanen batch aktif (tidak ada di Trash) -> wajib ditolak 422 dan batch aktif tetap utuh
        $resForceActive = $this->actingAs($superAdmin)->postJson(route('trash-data.bulk-force-delete'), [
            'batch_ids' => [$batchActiveSafe],
            'alasan_hapus' => 'Verifikasi pengaman batch aktif agar tidak terhapus permanen.',
            'konfirmasi_hapus' => 'HAPUS PERMANEN',
        ]);
        $resForceActive->assertStatus(422)->assertJson(['success' => false, 'processed_count' => 0]);
        $this->assertTrue(DB::table('data_batches')->where('batch_id', $batchActiveSafe)->exists());

        // Hapus permanen 2 batch dari Trash sekaligus
        $resForceDelete = $this->actingAs($superAdmin)->postJson(route('trash-data.bulk-force-delete'), [
            'batch_ids' => [$batchForceA, $batchForceB],
            'alasan_hapus' => 'Pembersihan batch duplikat dari Trash setelah verifikasi.',
            'konfirmasi_hapus' => 'HAPUS PERMANEN',
        ]);
        $resForceDelete->assertStatus(200)
            ->assertJson([
                'success' => true,
                'partial' => false,
                'processed_count' => 2,
                'failed_count' => 0,
            ]);

        $this->assertFalse(DB::table('data_batches')->where('batch_id', $batchForceA)->exists());
        $this->assertFalse(DB::table('data_batches')->where('batch_id', $batchForceB)->exists());
        $this->assertSame(0, DB::table('distribusi_transactions')->where('batch_id', $batchForceA)->count());
        $this->assertSame(0, DB::table('neraca_transactions')->where('batch_id', $batchForceB)->count());
        $this->assertSame(0, DB::table('trash')->whereIn('batch_id', [$batchForceA, $batchForceB])->count());

        // Pastikan batch Trash yang tidak dipilih tetap berada di Trash
        $this->assertTrue(DB::table('trash')->where('batch_id', $batchStayTrashed)->whereNull('restored_at')->exists());
        $this->assertTrue(DB::table('data_batches')->where('batch_id', $batchStayTrashed)->exists());
    }

    public function test_bulk_actions_handle_invalid_empty_and_partial_data_safely(): void
    {
        $superAdmin = User::where('role_id', 1)->first();
        $validBatch = $this->createTestBatch(11, 2096, 'distribusi', 'Ekspor', 'PRIVATE', '12000.000000');

        // Empty array -> 422 validation error
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [],
        ])->assertStatus(422);

        // Non-integer ID -> 422 validation error
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => ['abc'],
        ])->assertStatus(422);

        // Mixed valid + non-existent ID -> valid dipindahkan ke Trash, non-existent dilewati dengan laporan jelas
        $resPartialDelete = $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [$validBatch, 9999999],
        ]);
        $resPartialDelete->assertStatus(200)
            ->assertJson([
                'success' => true,
                'partial' => true,
                'processed_count' => 1,
                'failed_count' => 1,
            ]);
        $this->assertTrue(DB::table('trash')->where('batch_id', $validBatch)->whereNull('restored_at')->exists());

        // Re-delete batch yang sudah di Trash -> ditolak 409 tanpa duplikasi row trash
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [$validBatch],
        ])->assertStatus(409)->assertJson(['success' => false, 'processed_count' => 0]);
        $this->assertSame(1, DB::table('trash')->where('batch_id', $validBatch)->whereNull('restored_at')->count());

        // Conflict guard saat bulk restore dua batch pada periode identik
        $conflictBatch = $this->createTestBatch(11, 2096, 'distribusi', 'Ekspor', 'PRIVATE', '13000.000000');
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.bulk-delete'), [
            'batch_ids' => [$conflictBatch],
        ])->assertStatus(200);

        $resConflictRestore = $this->actingAs($superAdmin)->postJson(route('trash-data.bulk-restore'), [
            'batch_ids' => [$validBatch, $conflictBatch],
        ]);
        $resConflictRestore->assertStatus(200)
            ->assertJson([
                'success' => true,
                'partial' => true,
                'processed_count' => 1,
                'failed_count' => 1,
            ]);

        // Satu berhasil pulih, satu tetap di Trash karena tabrakan periode
        $this->assertFalse(DB::table('trash')->where('batch_id', $validBatch)->whereNull('restored_at')->exists());
        $this->assertTrue(DB::table('trash')->where('batch_id', $conflictBatch)->whereNull('restored_at')->exists());
    }

    public function test_unauthorized_roles_and_guests_cannot_execute_bulk_actions(): void
    {
        $batchId = $this->createTestBatch(12, 2096, 'distribusi', 'Ekspor', 'RILIS', '18000.000000');

        $pegawai = User::where('role_id', 2)->first();
        $viewer = User::where('role_id', 3)->first();
        $this->assertNotNull($pegawai);
        $this->assertNotNull($viewer);

        // Unauthenticated
        $this->postJson(route('manajemen-data.bulk-delete'), ['batch_ids' => [$batchId]])->assertStatus(401);
        $this->postJson(route('trash-data.bulk-restore'), ['batch_ids' => [$batchId]])->assertStatus(401);
        $this->postJson(route('trash-data.bulk-force-delete'), ['batch_ids' => [$batchId]])->assertStatus(401);

        // Pegawai (role 2) & Viewer Eksekutif (role 3) -> HTTP 403 Forbidden
        foreach ([$pegawai, $viewer] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->postJson(route('manajemen-data.bulk-delete'), ['batch_ids' => [$batchId]])
                ->assertStatus(403);

            $this->actingAs($unauthorizedUser)
                ->postJson(route('trash-data.bulk-restore'), ['batch_ids' => [$batchId]])
                ->assertStatus(403);

            $this->actingAs($unauthorizedUser)
                ->postJson(route('trash-data.bulk-force-delete'), ['batch_ids' => [$batchId]])
                ->assertStatus(403);
        }

        // Batch tetap aktif dan tidak terpengaruh
        $this->assertFalse(DB::table('trash')->where('batch_id', $batchId)->whereNull('restored_at')->exists());
        $this->assertTrue(DB::table('data_batches')->where('batch_id', $batchId)->exists());
    }

    public function test_manajemen_and_trash_views_render_bulk_ui_and_enforce_role_visibility(): void
    {
        $superAdmin = User::where('role_id', 1)->first();
        $pegawai = User::where('role_id', 2)->first();
        $viewer = User::where('role_id', 3)->first();

        $activeBatch = $this->createTestBatch(1, 2097, 'distribusi', 'Ekspor', 'RILIS', '14000.000000');
        $trashedBatch = $this->createTestBatch(2, 2097, 'distribusi', 'Ekspor', 'PRIVATE', '16000.000000');
        $this->actingAs($superAdmin)->postJson(route('manajemen-data.destroy', $trashedBatch))->assertStatus(200);

        // Super Admin melihat kontrol bulk action penuh pada Manajemen Data
        $resAdminManajemen = $this->actingAs($superAdmin)->get(route('manajemen-data'));
        $resAdminManajemen->assertStatus(200)
            ->assertSee('id="selectAllCheckbox"', false)
            ->assertSee('class="checkbox-box batch-checkbox"', false)
            ->assertSee('id="bulkActionToolbar"', false)
            ->assertSee('Batalkan Pilihan')
            ->assertSee('Hapus yang Dipilih')
            ->assertSee((string) $activeBatch);

        // Super Admin melihat kontrol bulk action penuh & ikon Aksi minimalis pada Trash Data
        $resAdminTrash = $this->actingAs($superAdmin)->get(route('trash-data'));
        $resAdminTrash->assertStatus(200)
            ->assertSee('id="trashSelectAllCheckbox"', false)
            ->assertSee('class="checkbox-box trash-checkbox"', false)
            ->assertSee('id="trashBulkToolbar"', false)
            ->assertSee('Batalkan Pilihan')
            ->assertSee('Pulihkan yang Dipilih')
            ->assertSee('Hapus Permanen yang Dipilih')
            ->assertSee('class="trash-col-actions"', false)
            ->assertSee('class="trash-cell-actions"', false)
            ->assertSee('class="btn-action-restore" title="Pulihkan"', false)
            ->assertSee('class="btn-action-delete" title="Hapus Permanen"', false)
            ->assertSee('handleSingleRestoreSubmit')
            ->assertSee('handleSingleForceDeleteSubmit');

        // Pegawai & Viewer tidak boleh melihat tombol Hapus yang Dipilih di Manajemen Data dan dilarang akses Trash
        foreach ([$pegawai, $viewer] as $nonAdmin) {
            $resManajemen = $this->actingAs($nonAdmin)->get(route('manajemen-data'));
            $resManajemen->assertStatus(200)
                ->assertDontSee('id="btnBulkDelete"', false)
                ->assertDontSee('Hapus yang Dipilih');

            $this->actingAs($nonAdmin)->get(route('trash-data'))->assertStatus(403);
        }
    }
}
