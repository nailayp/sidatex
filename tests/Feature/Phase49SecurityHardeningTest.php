<?php

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Boost\BoostServiceProvider;
use Tests\TestCase;

class Phase49SecurityHardeningTest extends TestCase
{
    private User $admin;
    private User $pegawai;
    private User $viewer;
    private int $rilisBatchId;
    private int $privateBatchId;

    /** @var int[] */
    private array $createdUserIds = [];
    /** @var int[] */
    private array $createdBatchIds = [];
    private int $maxLogIdBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->maxLogIdBefore = (int) (DB::table('activity_logs')->max('log_id') ?? 0);

        $this->admin = $this->createTempUser(Role::SUPER_ADMIN, 'SuperAdminPass123!');
        $this->pegawai = $this->createTempUser(Role::PEGAWAI, 'PegawaiPass123!');
        $this->viewer = $this->createTempUser(Role::VIEWER_EKSEKUTIF, 'ViewerPass123!');

        $hsId = (int) (DB::table('master_hs')->value('hs_id') ?? 1);
        $negId = (int) (DB::table('master_negara')->value('negara_id') ?? 1);
        $provId = (int) (DB::table('master_provinsi')->value('provinsi_id') ?? 4);
        $pelId = (int) (DB::table('master_pelabuhan')->value('pelabuhan_id') ?? 1);

        $this->rilisBatchId = $this->createSampleBatch('p49_rilis.xlsx', BatchStatus::RILIS->value, 1, 1500.0, $hsId, $negId, $provId, $pelId);
        $this->privateBatchId = $this->createSampleBatch('p49_private.xlsx', BatchStatus::PRIVATE->value, 2, 4200.0, $hsId, $negId, $provId, $pelId);
    }

    protected function tearDown(): void
    {
        DB::table('activity_logs')->where('log_id', '>', $this->maxLogIdBefore)->delete();

        if (!empty($this->createdBatchIds)) {
            DB::table('comments')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
        }

        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }

        parent::tearDown();
    }

    private function createTempUser(int $roleId, string $password): User
    {
        $uname = "p49_r{$roleId}_" . str_replace('.', '', uniqid('', true));
        $id = DB::table('users')->insertGetId([
            'name' => "User Role {$roleId}",
            'nama' => "User Role {$roleId}",
            'username' => $uname,
            'email' => "{$uname}@bps.test",
            'password' => Hash::make($password),
            'role_id' => $roleId,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = $id;

        return User::findOrFail($id);
    }

    private function createSampleBatch(
        string $name,
        string $status,
        int $bulan,
        float $nilai,
        int $hsId,
        int $negId,
        int $provId,
        int $pelId
    ): int {
        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => $name,
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2097',
            'periode_bulan' => sprintf('%02d', $bulan),
            'ukuran_file' => 1.0,
            'status' => $status,
            'uploaded_by' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $batchId;

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => $hsId,
            'negara_id' => $negId,
            'provinsi_id' => $provId,
            'pelabuhan_id' => $pelId,
            'provorig' => '1471',
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => $bulan,
            'tahun' => 2097,
            'berat' => '25.000000',
            'nilai' => number_format($nilai, 6, '.', ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('monthly_trade_summaries')->insert([
            'batch_id' => $batchId,
            'status_visibilitas' => $status,
            'hs_id' => $hsId,
            'negara_id' => $negId,
            'provinsi_id' => $provId,
            'pelabuhan_id' => $pelId,
            'pelabuhan_key' => $pelId,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => $bulan,
            'hs2' => '01',
            'hs_code_raw' => '01012100',
            'mapping_status' => 'mapped',
            'is_migas' => 0,
            'sektor' => 'PERTANIAN',
            'bec_category' => 'Lainnya',
            'provorig_key' => '1471',
            'tahun' => 2097,
            'total_berat' => '25.000000',
            'total_nilai' => number_format($nilai, 6, '.', ''),
            'jumlah_transaksi' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $batchId;
    }

    public function test_valid_login_and_logout_flow_and_rate_limit_reset(): void
    {
        $secretAttempt = 'WrongSecret_999!';

        // 3 kali gagal masih diizinkan, kemudian login valid berhasil dan mereset hitungan
        for ($i = 0; $i < 3; $i++) {
            $failRes = $this->post('/login', [
                'username' => $this->pegawai->username,
                'password' => $secretAttempt,
            ]);
            $failRes->assertStatus(302);
            $failRes->assertSessionHasErrors('username');
        }

        $okRes = $this->post('/login', [
            'username' => $this->pegawai->username,
            'password' => 'PegawaiPass123!',
        ]);
        $okRes->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->pegawai);

        // Counter harus sudah di-clear oleh login sukses (5 percobaan gagal berikutnya belum langsung 429)
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();

        $afterResetRes = $this->post('/login', [
            'username' => $this->pegawai->username,
            'password' => $secretAttempt,
        ]);
        $afterResetRes->assertStatus(302);
    }

    public function test_login_rate_limiting_triggers_429_per_account_without_locking_other_accounts_or_leaking_passwords(): void
    {
        $leakedPasswordProbe = 'SangatRahasiaProbe_XYZZY_123!';
        $throttleKey = 'login:' . sha1(strtolower($this->pegawai->username) . '|127.0.0.1');
        RateLimiter::clear($throttleKey);

        // 5 percobaan gagal tidak membocorkan apakah username terdaftar
        for ($i = 0; $i < 5; $i++) {
            $res = $this->post('/login', [
                'username' => $this->pegawai->username,
                'password' => $leakedPasswordProbe,
            ]);
            $res->assertStatus(302);
            $res->assertSessionHasErrors('username');
        }

        // Percobaan ke-6 mendapat HTTP 429 untuk form HTML maupun JSON
        $blockedHtml = $this->post('/login', [
            'username' => $this->pegawai->username,
            'password' => $leakedPasswordProbe,
        ]);
        $blockedHtml->assertStatus(429);
        $blockedHtml->assertHeader('Retry-After');
        $blockedHtml->assertSee('Terlalu banyak percobaan login gagal');

        $blockedJson = $this->postJson('/login', [
            'username' => $this->pegawai->username,
            'password' => $leakedPasswordProbe,
        ]);
        $blockedJson->assertStatus(429);
        $blockedJson->assertJson([
            'success' => false,
        ]);

        // Akun lain dari IP yang sama tetap bisa login secara normal
        $viewerLogin = $this->post('/login', [
            'username' => $this->viewer->username,
            'password' => 'ViewerPass123!',
        ]);
        $viewerLogin->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->viewer);
        $this->post('/logout');

        // Akun yang belum terdaftar juga memberikan pesan generik identik & terkena limit tanpa info enumeration
        $ghostUser = 'nonexistent_' . uniqid();
        $ghostFirst = $this->post('/login', ['username' => $ghostUser, 'password' => $leakedPasswordProbe]);
        $ghostFirst->assertStatus(302);
        $ghostFirst->assertSessionHasErrors(['username' => 'Username atau password tidak sesuai.']);

        // Pastikan password mentah tidak pernah masuk ke cache maupun activity_logs
        $this->assertFalse(Cache::has($leakedPasswordProbe));
        $logsText = DB::table('activity_logs')->where('log_id', '>', $this->maxLogIdBefore)->pluck('deskripsi')->implode("\n");
        $this->assertStringNotContainsString($leakedPasswordProbe, $logsText);
    }

    public function test_boost_endpoint_is_disabled_in_non_local_and_default_configs(): void
    {
        $this->assertFalse((bool) config('boost.enabled'));
        $this->assertFalse((bool) config('boost.browser_logs_watcher'));
        $this->assertFalse(Route::has('boost.browser-logs'));

        $this->postJson('/_boost/browser-logs', ['logs' => [['type' => 'log', 'data' => ['probe']]]])
            ->assertStatus(404);

        // Simulasikan kondisi APP_ENV=production dan staging meski APP_DEBUG=true
        foreach (['production', 'staging'] as $envName) {
            config([
                'app.env' => $envName,
                'app.debug' => true,
                'boost.enabled' => true,
                'boost.browser_logs_watcher' => true,
            ]);

            $provider = new BoostServiceProvider($this->app);
            $appProvider = new \App\Providers\AppServiceProvider($this->app);
            $appProvider->register();
            $appProvider->boot();

            $this->assertFalse((bool) config('boost.enabled'), "boost.enabled harus false di environment {$envName}");
            $this->assertFalse((bool) config('boost.browser_logs_watcher'), "boost.browser_logs_watcher harus false di environment {$envName}");

            $ref = new \ReflectionMethod($provider, 'shouldRun');
            $ref->setAccessible(true);
            $this->assertFalse($ref->invoke($provider), "BoostServiceProvider::shouldRun() wajib false pada {$envName}");
        }

        // Kembalikan env config testing
        config(['app.env' => 'testing', 'app.debug' => false]);
    }

    public function test_security_response_headers_and_csp_are_present_without_blocking_assets_or_exports(): void
    {
        $assertBaseHeaders = function ($response): void {
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $response->assertHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
        };

        $assertHtmlCsp = function ($response) use ($assertBaseHeaders): void {
            $assertBaseHeaders($response);
            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertNotSame('', $csp);
            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertStringContainsString("frame-ancestors 'self'", $csp);
            $this->assertStringContainsString("object-src 'none'", $csp);
            $this->assertStringContainsString('https://cdn.jsdelivr.net', $csp);
            $this->assertStringContainsString('https://unpkg.com', $csp);
            $this->assertStringContainsString('https://*.tile.openstreetmap.org', $csp);
        };

        $loginRes = $this->get(route('login'));
        $loginRes->assertStatus(200);
        $assertHtmlCsp($loginRes);

        $dashRes = $this->actingAs($this->pegawai)->get(route('dashboard'));
        $dashRes->assertStatus(200);
        $assertHtmlCsp($dashRes);

        $filterRes = $this->actingAs($this->pegawai)->get(route('filtering-data'));
        $filterRes->assertStatus(200);
        $assertHtmlCsp($filterRes);

        $brsRes = $this->actingAs($this->pegawai)->get(route('analisis-perdagangan'));
        $brsRes->assertStatus(200);
        $assertHtmlCsp($brsRes);

        $exportExcelRes = $this->actingAs($this->pegawai)->get(route('dashboard.export.excel', [
            'table' => 'ts_bulan_fob',
            'tahun' => 2097,
            'jenis' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
        ]));
        $exportExcelRes->assertStatus(200);
        $assertBaseHeaders($exportExcelRes);
        $this->assertNull($exportExcelRes->headers->get('Content-Security-Policy'));
    }

    public function test_centralized_role_helpers_and_gates_enforce_official_rbac_matrix(): void
    {
        $this->assertTrue($this->admin->isSuperAdmin());
        $this->assertFalse($this->admin->isPegawai());
        $this->assertTrue($this->admin->canViewPrivateData());
        $this->assertTrue($this->admin->canManageComments());
        $this->assertTrue($this->admin->canManageData());

        $this->assertFalse($this->pegawai->isSuperAdmin());
        $this->assertTrue($this->pegawai->isPegawai());
        $this->assertFalse($this->pegawai->canViewPrivateData());
        $this->assertFalse($this->pegawai->canManageComments());
        $this->assertFalse($this->pegawai->canManageData());

        $this->assertFalse($this->viewer->isSuperAdmin());
        $this->assertTrue($this->viewer->isViewerEksekutif());
        $this->assertTrue($this->viewer->canViewPrivateData());
        $this->assertTrue($this->viewer->canManageComments());
        $this->assertFalse($this->viewer->canManageData());

        // Gate checks
        $this->assertTrue(Gate::forUser($this->admin)->allows('manage-data'));
        $this->assertTrue(Gate::forUser($this->admin)->allows('view-activity-logs'));
        $this->assertFalse(Gate::forUser($this->viewer)->allows('manage-data'));
        $this->assertFalse(Gate::forUser($this->viewer)->allows('view-activity-logs'));
        $this->assertTrue(Gate::forUser($this->viewer)->allows('view-private-data'));
        $this->assertTrue(Gate::forUser($this->viewer)->allows('manage-comments'));
        $this->assertFalse(Gate::forUser($this->pegawai)->allows('view-private-data'));
        $this->assertFalse(Gate::forUser($this->pegawai)->allows('manage-comments'));

        // Endpoint checks: PRIVATE isolation & administrative denial
        $this->actingAs($this->pegawai)->get(route('manajemen-data.show', $this->privateBatchId))->assertStatus(403);
        $this->actingAs($this->pegawai)->get(route('manajemen-data.export', $this->privateBatchId))->assertStatus(403);

        $this->actingAs($this->viewer)->get(route('manajemen-data.show', $this->privateBatchId))->assertStatus(200);
        $this->actingAs($this->viewer)->postJson(route('comments.store'), [
            'batch_id' => $this->privateBatchId,
            'komentar' => 'Catatan resmi Viewer P49',
        ])->assertStatus(201);
        $this->actingAs($this->viewer)->get(route('upload-data'))->assertStatus(403);
        $this->actingAs($this->viewer)->get(route('trash-data'))->assertStatus(403);
        $this->actingAs($this->viewer)->getJson(route('activity-logs'))->assertStatus(403);
        $this->actingAs($this->viewer)->get(route('activity-logs'))->assertRedirect(route('dashboard'));
    }
}
