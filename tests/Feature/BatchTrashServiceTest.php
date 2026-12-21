<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BatchTrashService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BatchTrashServiceTest extends TestCase
{
    private function createSyntheticBatchWithTransaction(
        int $year,
        int $month,
        string $status = 'PRIVATE',
        string $filename = 'synthetic_trash_test.xlsx'
    ): int {
        $admin = User::where('role_id', 1)->firstOrFail();

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => $filename,
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => sprintf('%04d', $year),
            'periode_bulan' => sprintf('%02d', $month),
            'ukuran_file' => 0.12,
            'status' => $status,
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'released_by' => $status === 'RILIS' ? $admin->id : null,
            'released_at' => $status === 'RILIS' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hsId = DB::table('master_hs')->value('hs_id');
        $negaraId = DB::table('master_negara')->value('negara_id');
        $pelabuhanId = DB::table('master_pelabuhan')->value('pelabuhan_id');
        $provinsiId = DB::table('master_provinsi')->value('provinsi_id');

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'tahun' => sprintf('%04d', $year),
            'bulan' => sprintf('%02d', $month),
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'hs_id' => $hsId,
            'negara_id' => $negaraId,
            'pelabuhan_id' => $pelabuhanId,
            'provinsi_id' => $provinsiId,
            'provorig' => '1471',
            'nilai' => '1000.000000',
            'berat' => '500.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(\App\Services\BrsAggregationService::class)->aggregateBatch($batchId, $status);

        return $batchId;
    }

    public function test_non_super_admin_cannot_access_trash_lifecycle_endpoints(): void
    {
        DB::beginTransaction();

        try {
            $pegawai = User::where('role_id', 2)->firstOrFail();
            $viewer = User::where('role_id', 3)->firstOrFail();
            $batchId = $this->createSyntheticBatchWithTransaction(2095, 1, 'PRIVATE', 'rbac_trash_guard.xlsx');

            foreach ([$pegawai, $viewer] as $user) {
                $this->actingAs($user)->postJson(route('manajemen-data.destroy', $batchId))->assertStatus(403);
                $this->actingAs($user)->postJson(route('manajemen-data.restore', $batchId))->assertStatus(403);
                $this->actingAs($user)->postJson(route('manajemen-data.force-delete', $batchId), [
                    'alasan_hapus' => 'Uji otorisasi penghapusan permanen.',
                    'konfirmasi_hapus' => 'HAPUS PERMANEN',
                ])->assertStatus(403);
                $this->actingAs($user)->postJson(route('manajemen-data.bulk-delete'), ['batch_ids' => [$batchId]])->assertStatus(403);
                $this->actingAs($user)->postJson(route('trash-data.bulk-restore'), ['batch_ids' => [$batchId]])->assertStatus(403);
                $this->actingAs($user)->postJson(route('trash-data.bulk-force-delete'), [
                    'batch_ids' => [$batchId],
                    'alasan_hapus' => 'Uji otorisasi bulk penghapusan permanen.',
                    'konfirmasi_hapus' => 'HAPUS PERMANEN',
                ])->assertStatus(403);
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_trash_restore_and_force_delete_preserve_mart_logs_and_physical_archive_safety(): void
    {
        DB::beginTransaction();

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            $sharedFilename = 'shared_archive_' . uniqid() . '.xlsx';
            $uniqueFilename = 'unique_archive_' . uniqid() . '.xlsx';

            Storage::disk('local')->put("uploads/excel/{$sharedFilename}", 'shared-content');
            Storage::disk('local')->put("uploads/excel/{$uniqueFilename}", 'unique-content');

            $sharedBatch1 = $this->createSyntheticBatchWithTransaction(2095, 2, 'RILIS', $sharedFilename);
            $sharedBatch2 = $this->createSyntheticBatchWithTransaction(2095, 3, 'PRIVATE', $sharedFilename);
            $uniqueBatch = $this->createSyntheticBatchWithTransaction(2095, 4, 'PRIVATE', $uniqueFilename);

            // Batch RILIS tetap terkunci dari edit langsung meski menggunakan service Trash
            $this->actingAs($admin)->postJson(route('manajemen-data.update', $sharedBatch1), [
                'nama_file' => 'ubah_rilis.xlsx',
                'jenis_data' => 'Ekspor',
            ])->assertStatus(422);

            // Move to Trash -> keluarkan agregasi mart & catat activity_logs
            $this->actingAs($admin)->postJson(route('manajemen-data.destroy', $sharedBatch1))->assertStatus(200);
            $this->assertTrue(DB::table('trash')->where('batch_id', $sharedBatch1)->whereNull('restored_at')->exists());
            $this->assertSame(0, DB::table('monthly_trade_summaries')->where('batch_id', $sharedBatch1)->count());
            $this->assertTrue(DB::table('activity_logs')->where('aktivitas', 'Hapus Data Batch ke Trash')->where('deskripsi', 'like', "%#{$sharedBatch1}%")->exists());

            // Restore -> bangun ulang mart dengan status RILIS yang dipertahankan
            $this->actingAs($admin)->postJson(route('manajemen-data.restore', $sharedBatch1))->assertStatus(200);
            $this->assertFalse(DB::table('trash')->where('batch_id', $sharedBatch1)->whereNull('restored_at')->exists());
            $this->assertGreaterThan(0, DB::table('monthly_trade_summaries')->where('batch_id', $sharedBatch1)->count());
            $this->assertSame('RILIS', DB::table('data_batches')->where('batch_id', $sharedBatch1)->value('status'));

            // Pindahkan sharedBatch2 & uniqueBatch ke Trash
            $this->actingAs($admin)->postJson(route('manajemen-data.bulk-delete'), [
                'batch_ids' => [$sharedBatch2, $uniqueBatch],
            ])->assertStatus(200)->assertJsonPath('processed_count', 2);

            // Validasi HAPUS PERMANEN wajib persis
            $this->actingAs($admin)->postJson(route('manajemen-data.force-delete', $uniqueBatch), [
                'alasan_hapus' => 'Alasan uji penghapusan permanen yang sah.',
                'konfirmasi_hapus' => 'SALAH',
            ])->assertStatus(422);

            // Force delete sharedBatch2 -> file fisik TIDAK boleh dihapus karena masih dipakai sharedBatch1
            $this->actingAs($admin)->postJson(route('manajemen-data.force-delete', $sharedBatch2), [
                'alasan_hapus' => 'Menghapus batch duplikat uji sembari mempertahankan arsip shared.',
                'konfirmasi_hapus' => 'HAPUS PERMANEN',
            ])->assertStatus(200);
            $this->assertTrue(Storage::disk('local')->exists("uploads/excel/{$sharedFilename}"));

            // Force delete uniqueBatch -> file fisik HARUS dihapus setelah commit karena tidak ada referensi lain
            $this->actingAs($admin)->postJson(route('manajemen-data.force-delete', $uniqueBatch), [
                'alasan_hapus' => 'Menghapus batch unik uji beserta arsip fisiknya.',
                'konfirmasi_hapus' => 'HAPUS PERMANEN',
            ])->assertStatus(200);
            $this->assertFalse(Storage::disk('local')->exists("uploads/excel/{$uniqueFilename}"));
            $this->assertTrue(DB::table('activity_logs')->where('aktivitas', 'Hapus Permanen Data Batch')->where('deskripsi', 'like', "%#{$uniqueBatch}%")->exists());

            // Pastikan BatchTrashService langsung juga menangani ID tidak ditemukan dengan status 404
            $service = app(BatchTrashService::class);
            $missing = $service->moveToTrash(99999999, (int) $admin->id, '127.0.0.1');
            $this->assertFalse($missing['ok']);
            $this->assertSame(404, $missing['status']);
        } finally {
            DB::rollBack();
        }
    }
}
