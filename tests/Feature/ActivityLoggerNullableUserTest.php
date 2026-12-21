<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ActivityLoggerNullableUserTest extends TestCase
{
    public function test_authenticated_user_activity_records_exact_user_id(): void
    {
        DB::beginTransaction();

        try {
            $pegawai = User::where('role_id', 2)->firstOrFail();
            Auth::login($pegawai);

            ActivityLogger::log('Uji Aktivitas Terautentikasi', 'Pengujian', 'Aksi oleh pegawai.');

            $log = DB::table('activity_logs')
                ->where('aktivitas', 'Uji Aktivitas Terautentikasi')
                ->orderByDesc('log_id')
                ->first();

            $this->assertNotNull($log);
            $this->assertSame((int) $pegawai->id, (int) $log->user_id);
            $this->assertNotSame(1, (int) $log->user_id);
        } finally {
            Auth::logout();
            DB::rollBack();
        }
    }

    public function test_unauthenticated_log_does_not_fallback_to_user_id_1(): void
    {
        DB::beginTransaction();

        try {
            Auth::logout();

            ActivityLogger::log('Uji Tanpa Sesi', 'Sistem', 'Dipanggil tanpa autentikasi.');

            $log = DB::table('activity_logs')
                ->where('aktivitas', 'Uji Tanpa Sesi')
                ->orderByDesc('log_id')
                ->first();

            $this->assertNotNull($log);
            $this->assertNull($log->user_id);
            $this->assertNull($log->ip_address);
        } finally {
            DB::rollBack();
        }
    }

    public function test_log_system_stores_null_user_id_and_null_ip_in_cli_context(): void
    {
        DB::beginTransaction();

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            Auth::login($admin);

            ActivityLogger::logSystem('Cleanup Storage Temporer', 'Pemeliharaan Sistem', 'Eksekusi CLI otomatis.');

            $log = DB::table('activity_logs')
                ->where('aktivitas', 'Cleanup Storage Temporer')
                ->orderByDesc('log_id')
                ->first();

            $this->assertNotNull($log);
            $this->assertNull($log->user_id);
            $this->assertNull($log->ip_address);
        } finally {
            Auth::logout();
            DB::rollBack();
        }
    }

    public function test_login_rate_limit_logs_anonymous_activity_with_null_user_id(): void
    {
        DB::beginTransaction();

        try {
            $username = 'unknown_attacker_' . uniqid();
            $ip = '10.20.30.40';
            $key = 'login:' . hash('sha256', strtolower($username) . '|' . $ip);
            RateLimiter::clear($key);

            for ($i = 0; $i < 5; $i++) {
                $this->withServerVariables(['REMOTE_ADDR' => $ip])
                    ->post('/login', [
                        'username' => $username,
                        'password' => 'wrong-password',
                    ]);
            }

            $blockedResponse = $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/login', [
                    'username' => $username,
                    'password' => 'wrong-password',
                ]);

            $blockedResponse->assertStatus(429);

            $log = DB::table('activity_logs')
                ->where('aktivitas', 'Login Dibatasi Rate Limit')
                ->orderByDesc('log_id')
                ->first();

            $this->assertNotNull($log);
            $this->assertNull($log->user_id);
            $this->assertSame($ip, $log->ip_address);

            RateLimiter::clear($key);
        } finally {
            DB::rollBack();
        }
    }

    public function test_comment_controller_logs_authenticated_user_id_explicitly(): void
    {
        DB::beginTransaction();

        try {
            $admin = User::where('role_id', 1)->firstOrFail();
            $batch = DB::table('data_batches')->first();
            $this->assertNotNull($batch);

            $storeResponse = $this->actingAs($admin)->postJson('/comments', [
                'batch_id' => $batch->batch_id,
                'komentar' => 'Catatan audit CRIT-03.',
            ]);
            $storeResponse->assertStatus(201);
            $commentId = $storeResponse->json('data.comment_id');

            $storeLog = DB::table('activity_logs')
                ->where('aktivitas', 'Tambah Komentar')
                ->orderByDesc('log_id')
                ->first();
            $this->assertNotNull($storeLog);
            $this->assertSame((int) $admin->id, (int) $storeLog->user_id);

            $deleteResponse = $this->actingAs($admin)->deleteJson("/comments/{$commentId}");
            $deleteResponse->assertStatus(200);

            $deleteLog = DB::table('activity_logs')
                ->where('aktivitas', 'Hapus Komentar')
                ->orderByDesc('log_id')
                ->first();
            $this->assertNotNull($deleteLog);
            $this->assertSame((int) $admin->id, (int) $deleteLog->user_id);
        } finally {
            DB::rollBack();
        }
    }

    public function test_foreign_key_constraint_on_activity_logs_user_id_is_enforced(): void
    {
        DB::beginTransaction();

        try {
            $this->expectException(QueryException::class);

            DB::table('activity_logs')->insert([
                'user_id' => 99999999,
                'aktivitas' => 'Uji FK Invalid',
                'modul' => 'Pengujian',
                'deskripsi' => 'Harus ditolak oleh foreign key.',
                'ip_address' => null,
                'created_at' => now(),
            ]);
        } finally {
            DB::rollBack();
        }
    }

    public function test_activity_logs_ui_filter_and_sorting_handle_null_user_id_and_null_ip(): void
    {
        DB::beginTransaction();

        try {
            $admin = User::where('role_id', 1)->firstOrFail();

            ActivityLogger::logSystem(
                'Cleanup Storage Temporer',
                'Pemeliharaan Sistem',
                'Penghapusan file temporer otomatis.'
            );

            $response = $this->actingAs($admin)->get('/activity-logs?modul=Pemeliharaan+Sistem&aktivitas=Cleanup+Storage+Temporer&q=temporer&sort_by=pengguna&sort_dir=asc');

            $response->assertStatus(200)
                ->assertSee('Sistem / Anonim')
                ->assertSee('Cleanup Storage Temporer')
                ->assertSee('Pemeliharaan Sistem');

            $descResponse = $this->actingAs($admin)->get('/activity-logs?sort_by=pengguna&sort_dir=desc');
            $descResponse->assertStatus(200);
        } finally {
            DB::rollBack();
        }
    }

    public function test_best_effort_log_swallows_db_failure_while_mandatory_log_throws_for_rollback(): void
    {
        DB::beginTransaction();

        try {
            // Best-effort log: FK invalid tetap ditangani aman tanpa melempar exception
            ActivityLogger::log('Uji Best Effort Gagal', 'Pengujian', 'Tidak boleh menjatuhkan proses utama.', 99999999);
            $this->assertFalse(DB::table('activity_logs')->where('aktivitas', 'Uji Best Effort Gagal')->exists());

            // Mandatory audit log: FK invalid WAJIB melempar QueryException agar transaksi dapat di-rollback
            $this->expectException(QueryException::class);
            ActivityLogger::logMandatory('Uji Mandatory Gagal', 'Manajemen Data', 'Harus memicu rollback transaksi.', 99999999, '127.0.0.1');
        } finally {
            DB::rollBack();
        }
    }
}
