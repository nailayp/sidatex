<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class FormRequestAndGateAuthorizationTest extends TestCase
{
    public function test_registered_gates_match_role_policies_for_all_three_roles(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $viewer = User::where('role_id', 3)->firstOrFail();

        $this->assertTrue(Gate::forUser($admin)->allows('manage-data'));
        $this->assertTrue(Gate::forUser($admin)->allows('view-private-data'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-comments'));
        $this->assertTrue(Gate::forUser($admin)->allows('view-activity-logs'));

        $this->assertFalse(Gate::forUser($pegawai)->allows('manage-data'));
        $this->assertFalse(Gate::forUser($pegawai)->allows('view-private-data'));
        $this->assertFalse(Gate::forUser($pegawai)->allows('manage-comments'));
        $this->assertFalse(Gate::forUser($pegawai)->allows('view-activity-logs'));

        $this->assertFalse(Gate::forUser($viewer)->allows('manage-data'));
        $this->assertTrue(Gate::forUser($viewer)->allows('view-private-data'));
        $this->assertTrue(Gate::forUser($viewer)->allows('manage-comments'));
        $this->assertFalse(Gate::forUser($viewer)->allows('view-activity-logs'));
    }

    public function test_activity_logs_preserves_302_redirect_for_viewer_browser_and_403_json_for_ajax(): void
    {
        $viewer = User::where('role_id', 3)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();
        $admin = User::where('role_id', 1)->firstOrFail();

        $this->actingAs($admin)->get(route('activity-logs'))->assertStatus(200);
        $this->actingAs($viewer)->get(route('activity-logs'))->assertRedirect(route('dashboard'));
        $this->actingAs($viewer)->getJson(route('activity-logs'))->assertStatus(403);
        $this->actingAs($pegawai)->get(route('activity-logs'))->assertStatus(403);
        $this->actingAs($pegawai)->getJson(route('activity-logs'))->assertStatus(403);
    }

    public function test_update_batch_request_validates_filename_traversal_jenis_and_status(): void
    {
        DB::beginTransaction();

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            $pegawai = User::where('role_id', 2)->firstOrFail();
            $viewer = User::where('role_id', 3)->firstOrFail();

            $batchId = DB::table('data_batches')->insertGetId([
                'nama_file' => 'batch_formreq_test.xlsx',
                'jenis_data' => 'Ekspor',
                'tipe_sumber' => 'distribusi',
                'periode_tahun' => '2092',
                'periode_bulan' => '01',
                'ukuran_file' => 0.1,
                'status' => 'PRIVATE',
                'uploaded_by' => $admin->id,
                'uploaded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([$pegawai, $viewer] as $nonAdmin) {
                $this->actingAs($nonAdmin)->postJson(route('manajemen-data.update', $batchId), [
                    'nama_file' => 'valid.xlsx',
                    'jenis_data' => 'Ekspor',
                ])->assertStatus(403);
            }

            // Path traversal ditolak 422
            $this->actingAs($admin)->postJson(route('manajemen-data.update', $batchId), [
                'nama_file' => '..\\secret.xlsx',
                'jenis_data' => 'Ekspor',
            ])->assertStatus(422)->assertJsonValidationErrors(['nama_file']);

            // Status non-resmi ditolak 422
            $this->actingAs($admin)->postJson(route('manajemen-data.update', $batchId), [
                'nama_file' => 'valid_name.xlsx',
                'jenis_data' => 'Ekspor',
                'status' => 'DRAFT',
            ])->assertStatus(422)->assertJsonValidationErrors(['status']);

            // Request valid berhasil 200
            $this->actingAs($admin)->postJson(route('manajemen-data.update', $batchId), [
                'nama_file' => 'updated_formreq.xlsx',
                'jenis_data' => 'Ekspor',
            ])->assertStatus(200)->assertJsonPath('success', true);
        } finally {
            DB::rollBack();
        }
    }

    public function test_bulk_batch_ids_and_force_delete_requests_enforce_exact_constraints(): void
    {
        DB::beginTransaction();

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            $pegawai = User::where('role_id', 2)->firstOrFail();

            // Non-admin ditolak 403
            $this->actingAs($pegawai)->postJson(route('manajemen-data.bulk-delete'), [
                'batch_ids' => [1],
            ])->assertStatus(403);

            // Kosong, bukan array, >500, dan elemen invalid ditolak 422
            $this->actingAs($admin)->postJson(route('manajemen-data.bulk-delete'), [
                'batch_ids' => [],
            ])->assertStatus(422)->assertJsonValidationErrors(['batch_ids']);

            $this->actingAs($admin)->postJson(route('manajemen-data.bulk-delete'), [
                'batch_ids' => 'bukan-array',
            ])->assertStatus(422)->assertJsonValidationErrors(['batch_ids']);

            $this->actingAs($admin)->postJson(route('manajemen-data.bulk-delete'), [
                'batch_ids' => range(1, 501),
            ])->assertStatus(422)->assertJsonValidationErrors(['batch_ids']);

            $this->actingAs($admin)->postJson(route('manajemen-data.bulk-delete'), [
                'batch_ids' => [0],
            ])->assertStatus(422)->assertJsonValidationErrors(['batch_ids.0']);

            // ForceDeleteBatchRequest: alasan < 10 karakter dan konfirmasi bukan HAPUS PERMANEN ditolak 422
            $this->actingAs($admin)->postJson(route('manajemen-data.force-delete', 1), [
                'alasan_hapus' => 'pendek',
                'konfirmasi_hapus' => 'hapus permanen',
            ])->assertStatus(422)->assertJsonValidationErrors(['alasan_hapus', 'konfirmasi_hapus']);

            // BulkForceDeleteBatchRequest: validasi batch_ids + alasan_hapus + konfirmasi_hapus
            $this->actingAs($admin)->postJson(route('trash-data.bulk-force-delete'), [
                'batch_ids' => [],
                'alasan_hapus' => 'pendek',
                'konfirmasi_hapus' => 'SALAH',
            ])->assertStatus(422)->assertJsonValidationErrors(['batch_ids', 'alasan_hapus', 'konfirmasi_hapus']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_store_comment_request_preserves_role_checks_and_validation(): void
    {
        DB::beginTransaction();

        try {
            $pegawai = User::where('role_id', 2)->firstOrFail();
            $viewer = User::where('role_id', 3)->firstOrFail();
            $rilisBatchId = (int) DB::table('data_batches')->where('status', 'RILIS')->value('batch_id');

            $this->actingAs($pegawai)->postJson(route('comments.store'), [
                'batch_id' => $rilisBatchId,
                'komentar' => 'Tidak diizinkan untuk pegawai.',
            ])->assertStatus(403)
                ->assertJsonPath('message', 'Akses ditolak. Hanya Super Admin dan Viewer Eksekutif yang dapat menambahkan komentar.');

            $this->actingAs($viewer)->postJson(route('comments.store'), [
                'batch_id' => $rilisBatchId,
                'komentar' => '',
            ])->assertStatus(422)->assertJsonValidationErrors(['komentar']);

            $this->actingAs($viewer)->postJson(route('comments.store'), [
                'batch_id' => $rilisBatchId,
                'komentar' => 'Catatan verifikasi Viewer Eksekutif melalui StoreCommentRequest.',
            ])->assertStatus(201)->assertJsonPath('success', true);
        } finally {
            DB::rollBack();
        }
    }
}
