<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian Integrasi Revisi SIDATEX (Hasil Pemaparan):
 * 1. Kartu Indikator Pertumbuhan Tambahan (2x2 Nilai & Volume M-to-M / YoY, tanpa C-to-C)
 * 2. Konsistensi Filter Dashboard & Filtering Data berbasis data DB aktual
 * 3. Active Filter Context Badges (.viz-filter-tags) & Filter Sidebar terpisah
 * 4. Integrasi Dashboard -> Filtering Data Tab Baru (query string & RBAC)
 * 5. Pop-up Loading Tunggal (#sdxGlobalLoadingDialog) & UX Login / Welcome Toast
 */
class RevisionFeedbackIntegrationTest extends TestCase
{
    /** @var int[] */
    private array $createdBatchIds = [];

    /** @var int[] */
    private array $createdUserIds = [];

    /** @var int[] */
    private array $createdCommentIds = [];

    private int $maxLogIdBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if ($activeDriver !== 'sqlite' || $activeDb !== ':memory:') {
            $this->fail("UNSAFE TEST DATABASE: {$activeDriver} / {$activeDb}");
        }

        $this->maxLogIdBefore = (int) (DB::table('activity_logs')->max('log_id') ?? 0);
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdCommentIds)) {
            DB::table('comments')->whereIn('comment_id', $this->createdCommentIds)->delete();
        }
        if (!empty($this->createdBatchIds)) {
            DB::table('comments')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('neraca_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
        }

        DB::table('activity_logs')->where('log_id', '>', $this->maxLogIdBefore)->delete();

        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }

        parent::tearDown();
    }

    private function getOrCreateUser(int $roleId): User
    {
        $existing = User::where('role_id', $roleId)->first();
        if ($existing) {
            return $existing;
        }

        $username = "rev_test_r{$roleId}_" . uniqid();
        $id = DB::table('users')->insertGetId([
            'name' => "Tester Role {$roleId}",
            'username' => $username,
            'email' => "{$username}@sidatex.test",
            'password' => Hash::make('TestPass123!'),
            'role_id' => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = (int) $id;

        return User::findOrFail($id);
    }

    private function createTempLoginUser(int $roleId, string $name, string $password): User
    {
        $username = "rev_login_r{$roleId}_" . uniqid();
        $id = DB::table('users')->insertGetId([
            'name' => $name,
            'username' => $username,
            'email' => "{$username}@sidatex.test",
            'password' => Hash::make($password),
            'role_id' => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = (int) $id;

        return User::findOrFail($id);
    }

    private function seedBatchWithTransaction(
        string $sourceType,
        string $jenis,
        int $tahun,
        int $bulan,
        string $status,
        string $nilai,
        string $berat,
        ?object $hs = null,
        bool $inTrash = false
    ): int {
        $hs = $hs ?? DB::table('master_hs')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();
        $kabkota = ($sourceType === 'distribusi') ? DB::table('master_kabkota')->first() : null;
        $now = now();

        $tahunCode = sprintf('%04d', $tahun);
        $bulanCode = sprintf('%02d', $bulan);

        $batchId = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => "rev_{$sourceType}_{$jenis}_{$tahunCode}_{$bulanCode}_" . uniqid() . '.DBF',
            'jenis_data' => $jenis,
            'periode_tahun' => $tahunCode,
            'periode_bulan' => $bulanCode,
            'tipe_sumber' => $sourceType,
            'ukuran_file' => '0.12',
            'status' => $status,
            'uploaded_by' => 1,
            'uploaded_at' => $now,
            'released_by' => $status === 'RILIS' ? 1 : null,
            'released_at' => $status === 'RILIS' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdBatchIds[] = $batchId;

        $txTable = ($sourceType === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
        $txRow = [
            'batch_id' => $batchId,
            'hs_id' => $hs?->hs_id,
            'negara_id' => $negara?->negara_id,
            'provinsi_id' => 4,
            'kabkota_id' => $kabkota?->kabkota_id,
            'pelabuhan_id' => $pelabuhan?->pelabuhan_id,
            'jenis_transaksi' => $jenis,
            'tipe_sumber' => $sourceType,
            'bulan' => $bulanCode,
            'tahun' => $tahunCode,
            'berat' => $berat,
            'nilai' => $nilai,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if ($sourceType === 'distribusi') {
            $txRow['provorig'] = '1471';
        } else {
            $txRow['hs_code_raw'] = $hs?->hs_code ?? '27090010';
            $txRow['mapping_status'] = $hs ? 'mapped' : 'unmapped';
        }
        DB::table($txTable)->insert($txRow);

        $isMigas = app(\App\Services\HsMigasClassifier::class)->isMigas($hs);
        DB::table('monthly_trade_summaries')->insert([
            'batch_id' => $batchId,
            'status_visibilitas' => $status === 'RILIS' ? 'RILIS' : 'PRIVATE',
            'tipe_sumber' => $sourceType,
            'jenis_transaksi' => $jenis,
            'tahun' => $tahunCode,
            'bulan' => $bulanCode,
            'hs_id' => $hs?->hs_id,
            'hs2' => $hs?->hs2,
            'mapping_status' => $hs ? 'mapped' : 'unmapped',
            'is_migas' => $isMigas ? 1 : 0,
            'sektor' => $hs?->sektor ?? 'INDUSTRI PENGOLAHAN',
            'bec_category' => $hs?->bec_desc,
            'provorig_key' => '1471',
            'negara_id' => $negara?->negara_id,
            'provinsi_id' => 4,
            'pelabuhan_id' => $pelabuhan?->pelabuhan_id,
            'pelabuhan_key' => $pelabuhan?->pelabuhan_id ?? 0,
            'total_nilai' => $nilai,
            'total_berat' => $berat,
            'jumlah_transaksi' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inTrash) {
            DB::table('trash')->insert([
                'batch_id' => $batchId,
                'deleted_by' => 1,
                'deleted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $batchId;
    }

    public function test_dashboard_growth_highlights_compute_nilai_and_volume_mtom_and_yoy_accurately(): void
    {
        $admin = $this->getOrCreateUser(1);
        $hsNonMigas = DB::table('master_hs')->where('hs2', '!=', '27')->first();

        // Tahun 2097-2098 terisolasi penuh:
        // Des 2097: Nilai 100, Berat 200
        // Jan 2098: Nilai 150, Berat 200 (YoY unavailable krn Jan 2097 kosong; M-to-M Jan vs Des: Nilai +50%, Volume 0.0% Tetap)
        // Feb 2097: Nilai 200, Berat 500
        // Feb 2098: Nilai 300 (+100% M-to-M vs Jan 2098, +50% YoY vs Feb 2097), Berat 150 (-25% M-to-M vs Jan 2098, -70% YoY vs Feb 2097)
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2097, 12, 'RILIS', '100.000000', '200.000000', $hsNonMigas);
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2098, 1, 'RILIS', '150.000000', '200.000000', $hsNonMigas);
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2097, 2, 'RILIS', '200.000000', '500.000000', $hsNonMigas);
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2098, 2, 'RILIS', '300.000000', '150.000000', $hsNonMigas);

        // Feb 2098: Naik Nilai & Turun Volume
        $resFeb = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => 2098,
            'bulan' => 2,
            'periode_mode' => 'bulanan',
        ]));
        $resFeb->assertStatus(200);
        $hlFeb = $resFeb->json('growth_highlights');

        $this->assertTrue($hlFeb['nilai_mtom']['available']);
        $this->assertEquals(100.0, $hlFeb['nilai_mtom']['growth']);
        $this->assertEquals('up', $hlFeb['nilai_mtom']['direction']);

        $this->assertTrue($hlFeb['nilai_yoy']['available']);
        $this->assertEquals(50.0, $hlFeb['nilai_yoy']['growth']);
        $this->assertEquals('up', $hlFeb['nilai_yoy']['direction']);

        $this->assertTrue($hlFeb['volume_mtom']['available']);
        $this->assertEquals(-25.0, $hlFeb['volume_mtom']['growth']);
        $this->assertEquals('down', $hlFeb['volume_mtom']['direction']);

        $this->assertTrue($hlFeb['volume_yoy']['available']);
        $this->assertEquals(-70.0, $hlFeb['volume_yoy']['growth']);
        $this->assertEquals('down', $hlFeb['volume_yoy']['direction']);

        // Jan 2098: Rollover M-to-M terhadap Des 2097 (Nilai +50%, Volume 0% Tetap) & YoY Tidak Tersedia (bukan 0!)
        $resJan = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => 2098,
            'bulan' => 1,
            'periode_mode' => 'bulanan',
        ]));
        $resJan->assertStatus(200);
        $hlJan = $resJan->json('growth_highlights');

        $this->assertTrue($hlJan['nilai_mtom']['available']);
        $this->assertEquals(50.0, $hlJan['nilai_mtom']['growth']);
        $this->assertTrue($hlJan['volume_mtom']['available']);
        $this->assertSame(0.0, (float) $hlJan['volume_mtom']['growth']);
        $this->assertEquals('flat', $hlJan['volume_mtom']['direction']);

        $this->assertFalse($hlJan['nilai_yoy']['available']);
        $this->assertNull($hlJan['nilai_yoy']['growth']);
        $this->assertEquals('unavailable', $hlJan['nilai_yoy']['direction']);

        $this->assertFalse($hlJan['volume_yoy']['available']);
        $this->assertNull($hlJan['volume_yoy']['growth']);
        $this->assertEquals('unavailable', $hlJan['volume_yoy']['direction']);

        // Audit cakupan kartu tambahan: meskipun mode periode diubah ke triwulanan atau tahunan,
        // 4 kartu tambahan tetap ketat membandingkan YoY bulanan (Feb 2098 vs Feb 2097) & M-to-M (Feb vs Jan 2098),
        // tidak diperluas menjadi YoY triwulan atau tahunan.
        foreach (['triwulanan', 'tahunan'] as $nonMonthlyMode) {
            $resMode = $this->actingAs($admin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'tahun' => 2098,
                'periode_mode' => $nonMonthlyMode,
            ]));
            $resMode->assertStatus(200);
            $hlMode = $resMode->json('growth_highlights');

            $this->assertEquals(100.0, $hlMode['nilai_mtom']['growth']);
            $this->assertEquals(50.0, $hlMode['nilai_yoy']['growth']);
            $this->assertEquals('Februari 2098 vs Februari 2097', $hlMode['nilai_yoy']['comparison_period']);
            $this->assertEquals(-25.0, $hlMode['volume_mtom']['growth']);
            $this->assertEquals(-70.0, $hlMode['volume_yoy']['growth']);
            $this->assertEquals('Februari 2098 vs Februari 2097', $hlMode['volume_yoy']['comparison_period']);
        }
    }

    public function test_dashboard_renders_new_growth_section_preserves_existing_cards_and_separates_filter_sidebar(): void
    {
        $pegawai = $this->getOrCreateUser(2);

        $response = $this->actingAs($pegawai)->get(route('dashboard'));
        $response->assertStatus(200);
        $html = $response->getContent();

        // Bagian kartu pertumbuhan baru: 2 kelompok terpisah (5 Kartu Nilai + 5 Kartu Volume), tanpa blok duplikat
        $response->assertSee('id="sectionGrowthHighlights"', false);
        $response->assertSee('id="groupGrowthNilai"', false);
        $response->assertSee('id="groupGrowthVolume"', false);

        // 5 Kartu Pertumbuhan Nilai
        $response->assertSee('id="cardGrowthNilaiMtom"', false);
        $response->assertSee('id="cardGrowthNilaiQtoq"', false);
        $response->assertSee('id="cardGrowthNilaiYoy"', false);
        $response->assertSee('id="cardGrowthNilaiYoyQtr"', false);
        $response->assertSee('id="cardGrowthNilaiCtoc"', false);

        // 5 Kartu Pertumbuhan Volume (Netto KG)
        $response->assertSee('id="cardGrowthVolMtom"', false);
        $response->assertSee('id="cardGrowthVolQtoq"', false);
        $response->assertSee('id="cardGrowthVolYoy"', false);
        $response->assertSee('id="cardGrowthVolYoyQtr"', false);
        $response->assertSee('id="cardGrowthVolCtoc"', false);

        // Blok kartu duplikat lama sudah dihapus
        $this->assertStringNotContainsString('id="growthKpiGrid"', $html);
        $this->assertStringNotContainsString('id="cardQuarterlyYoyOverview"', $html);

        // Pastikan tiap ID kartu pertumbuhan hanya muncul sekali
        foreach ([
            'cardGrowthNilaiMtom', 'cardGrowthNilaiQtoq', 'cardGrowthNilaiYoy', 'cardGrowthNilaiYoyQtr', 'cardGrowthNilaiCtoc',
            'cardGrowthVolMtom', 'cardGrowthVolQtoq', 'cardGrowthVolYoy', 'cardGrowthVolYoyQtr', 'cardGrowthVolCtoc',
        ] as $cardId) {
            $this->assertSame(1, substr_count($html, 'id="' . $cardId . '"'), "Kartu {$cardId} tidak boleh duplikat.");
        }

        $response->assertSee('id="kpiCtoc"', false);
        $response->assertSee('id="kpiCtocVolume"', false);
        $response->assertSee('id="p1KpiFob"', false);

        // Sidebar khusus filter terpisah dari sidebar navigasi utama + tombol tab baru
        $response->assertSee('id="dashboardFilterSidebar"', false);
        $response->assertSee('id="btnToggleDashFilterSidebar"', false);
        $response->assertSee('id="btnViewFilteredData"', false);
        $response->assertSee('Lihat Data yang Sudah Difilter', false);

        // Slot keterangan filter aktif di judul visualisasi & tidak membocorkan menu admin ke Pegawai
        $response->assertSee('id="tagsChartTrenNilai"', false);
        $response->assertSee('id="tagsChartMigasNilai"', false);
        $response->assertSee('id="tagsMapRiau"', false);
        $this->assertStringNotContainsString('href="' . route('upload-data') . '"', $html);
    }

    public function test_dashboard_filter_context_active_tags_only_appear_for_custom_filters(): void
    {
        $admin = $this->getOrCreateUser(1);

        // Tanpa filter kustom -> active_filters kosong
        $resDefault = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => '2026',
            'bulan' => 'ALL',
            'triwulan' => 'ALL',
            'migas' => 'ALL',
        ]));
        $resDefault->assertStatus(200);
        $this->assertSame([], $resDefault->json('filter_context.active_filters'));

        // Dengan filter kustom (Migas + Impor + Bulan Februari) -> label berwarna muncul
        $resFiltered = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Impor',
            'tahun' => '2026',
            'bulan' => '2',
            'migas' => 'Migas',
        ]));
        $resFiltered->assertStatus(200);
        $labels = collect($resFiltered->json('filter_context.active_filters'))->pluck('label')->all();
        $this->assertContains('Impor', $labels);
        $this->assertContains('Migas', $labels);
        $this->assertContains('Februari', $labels);
    }

    public function test_dashboard_and_filtering_data_share_consistent_data_backed_options_and_rbac(): void
    {
        $pegawai = $this->getOrCreateUser(2);
        $admin = $this->getOrCreateUser(1);

        // Batch PRIVATE tahun 2099 tidak boleh muncul pada dropdown Pegawai
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2099, 7, 'PRIVATE', '999.000000', '100.000000');

        $dashPegawai = $this->actingAs($pegawai)->get(route('dashboard'));
        $filterPegawai = $this->actingAs($pegawai)->get(route('filtering-data'));
        $dashPegawai->assertStatus(200);
        $filterPegawai->assertStatus(200);

        $dashOptsP = $dashPegawai->viewData('filterOptionsBySource');
        $filterOptsP = $filterPegawai->viewData('filterOptionsBySource');

        // Kedua halaman wajib konsisten 100% dan tidak membocorkan tahun PRIVATE 2099
        $this->assertSame($dashOptsP['distribusi']['years'], $filterOptsP['distribusi']['years']);
        $this->assertSame($dashOptsP['neraca']['years'], $filterOptsP['neraca']['years']);
        $this->assertSame($dashOptsP['distribusi']['migas_options'], $filterOptsP['distribusi']['migas_options']);
        $this->assertSame($dashOptsP['distribusi']['kabkotas_by_jenis'], $filterOptsP['distribusi']['kabkotas_by_jenis']);
        $this->assertSame($dashOptsP['neraca']['kabkotas_by_jenis'], $filterOptsP['neraca']['kabkotas_by_jenis']);
        $this->assertNotEmpty($filterOptsP['distribusi']['kabkotas_by_jenis']['Ekspor']);
        $this->assertSame([], $filterOptsP['neraca']['kabkotas_by_jenis']['Impor']);
        $this->assertNotContains(2099, $filterOptsP['distribusi']['years']);

        // Super Admin melihat tahun 2099 secara konsisten di kedua halaman
        $dashAdmin = $this->actingAs($admin)->get(route('dashboard'));
        $filterAdmin = $this->actingAs($admin)->get(route('filtering-data'));
        $this->assertContains(2099, $dashAdmin->viewData('filterOptionsBySource')['distribusi']['years']);
        $this->assertContains(2099, $filterAdmin->viewData('filterOptionsBySource')['distribusi']['years']);

        // RBAC ketat pada /filtering-data/query: Pegawai yang meminta status PRIVATE tidak pernah mendapat data PRIVATE (0 baris)
        $pegawaiPrivRes = $this->actingAs($pegawai)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'status' => 'PRIVATE',
        ]))->assertStatus(200)->json();
        $this->assertSame(0, (int) $pegawaiPrivRes['summary']['total_rows']);

        // Pegawai juga tidak mendapat batch PRIVATE tahun 2099 ketika status=ALL
        $pegawaiAllRes = $this->actingAs($pegawai)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'tahun' => 2099,
        ]))->assertStatus(200)->json();
        $this->assertSame(0, (int) $pegawaiAllRes['summary']['total_rows']);
    }

    public function test_dashboard_to_filtering_data_query_handoff_prepopulates_and_filters_accurately(): void
    {
        $admin = $this->getOrCreateUser(1);
        $hsMigas = DB::table('master_hs')->where('oilgrp_code', 1)->where('is_placeholder', false)->first();
        $hsNonMigas = DB::table('master_hs')->where('oilgrp_code', 0)->where('hs2', '!=', '27')->where('is_placeholder', false)->first();

        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2097, 2, 'RILIS', '500.000000', '100.000000', $hsMigas);
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2097, 2, 'RILIS', '700.000000', '200.000000', $hsNonMigas);

        // Buka halaman /filtering-data dengan query parameter dari Dashboard
        $page = $this->actingAs($admin)->get(route('filtering-data', [
            'tipe_sumber' => 'distribusi',
            'jenis_transaksi' => 'Ekspor',
            'tahun' => '2097',
            'triwulan' => '1',
            'migas' => 'Migas',
            'hs2' => $hsMigas->hs2,
            'from_dashboard' => '1',
        ]));
        $page->assertStatus(200);
        $initial = $page->viewData('initialFilters');
        $this->assertSame('distribusi', $initial['tipe_sumber']);
        $this->assertSame('Ekspor', $initial['jenis_transaksi']);
        $this->assertSame('2097', $initial['tahun']);
        $this->assertSame('1', $initial['triwulan']);
        $this->assertSame('Migas', $initial['migas']);
        $this->assertSame((string) $hsMigas->hs2, $initial['hs2']);
        $this->assertTrue($initial['from_dashboard']);

        // Endpoint AJAX /filtering-data/query hanya mengembalikan transaksi Migas saja
        $queryRes = $this->actingAs($admin)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'jenis_transaksi' => 'Ekspor',
            'tahun' => '2097',
            'triwulan' => '1',
            'migas' => 'Migas',
            'hs2' => $hsMigas->hs2,
        ]));
        $queryRes->assertStatus(200);
        $this->assertSame(1, $queryRes->json('summary.total_rows'));
        $this->assertEquals(500.0, (float) $queryRes->json('summary.total_nilai_fob'));

        // Mode tahun=ALL juga bekerja dengan benar pada Filtering Data
        $queryAllYears = $this->actingAs($admin)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'tahun' => 'ALL',
            'migas' => 'Migas',
            'hs2' => $hsMigas->hs2,
        ]));
        $queryAllYears->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, $queryAllYears->json('summary.total_rows'));
    }

    public function test_login_welcome_copy_singleton_loading_dialog_and_welcome_toast_per_role(): void
    {
        $loginPage = $this->get(route('login'));
        $loginPage->assertStatus(200);
        $loginPage->assertSee('Selamat Datang di SIDATEX');
        $loginPage->assertSee('Sistem Informasi Data Ekspor-Impor BPS Provinsi Riau');
        $loginPage->assertSee('SidatexUI?.showLoading', false);

        $appJsContent = file_get_contents(resource_path('js/app.js')) ?: '';
        $this->assertStringContainsString('sdxGlobalLoadingDialog', $appJsContent);

        // Login gagal TIDAK memicu welcome_toast
        $failedRes = $this->post('/login', [
            'username' => 'user_tidak_valid',
            'password' => 'salah_total',
        ]);
        $failedRes->assertSessionMissing('welcome_toast');

        // Login sukses memicu welcome_toast untuk semua peran (Role 1, 2, 3) & layout menyertakan trigger toast + logout hook
        $roles = [
            1 => ['Budi Admin', 'AdminPass!99'],
            2 => ['Sari Pegawai', 'PegawaiPass!99'],
            3 => ['Dewi Viewer', 'ViewerPass!99'],
        ];

        foreach ($roles as $roleId => [$displayName, $password]) {
            $user = $this->createTempLoginUser($roleId, $displayName, $password);
            $loginRes = $this->post('/login', [
                'username' => $user->username,
                'password' => $password,
            ]);
            $loginRes->assertSessionHas('welcome_toast', "Selamat datang, {$displayName}!");

            $dash = $this->get(route('dashboard'));
            $dash->assertStatus(200);
            $dash->assertSee("Selamat datang, {$displayName}!", false);
            $dash->assertSee('waitForLoading: true', false);
            $dash->assertSee('data-sdx-logout-form', false);

            $this->post('/logout');
        }
    }

    public function test_viewer_eksekutif_rbac_boundaries_and_comment_permissions(): void
    {
        $admin = $this->getOrCreateUser(1);
        $viewer = $this->getOrCreateUser(3);

        $rilisId = $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2096, 5, 'RILIS', '320.000000', '40.000000');
        $privateId = $this->seedBatchWithTransaction('neraca', 'Ekspor', 2096, 5, 'PRIVATE', '640.000000', '80.000000');

        // Viewer boleh melihat PRIVATE & RILIS serta mengakses ekspor PDF/Excel Dashboard & detail batch PRIVATE
        $this->actingAs($viewer)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => 2096,
        ]))->assertStatus(200)->assertJsonPath('summary.total_fob', 640);

        $this->actingAs($viewer)->get(route('dashboard.export.pdf', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => 2096,
            'chart' => 'tren_nilai',
        ]))->assertStatus(200);

        $this->actingAs($viewer)->get(route('dashboard.export.excel', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => 2096,
            'table' => 'ts_bulan_fob',
        ]))->assertStatus(200);

        $this->actingAs($viewer)->get(route('manajemen-data.show', ['batchId' => $privateId]))->assertStatus(200);
        $this->actingAs($viewer)->get(route('manajemen-data.export', ['batchId' => $privateId]))->assertStatus(200);

        // Viewer dapat membaca & menambah komentar pada batch PRIVATE serta menghapus komentar miliknya sendiri
        $this->actingAs($viewer)->getJson(route('comments.batch', ['batchId' => $privateId]))->assertStatus(200);
        $commentRes = $this->actingAs($viewer)->postJson(route('comments.store'), [
            'batch_id' => $privateId,
            'komentar' => 'Catatan telaah Viewer Eksekutif',
        ]);
        $commentRes->assertStatus(201);
        $viewerCommentId = (int) $commentRes->json('data.comment_id');
        $this->createdCommentIds[] = $viewerCommentId;

        // Viewer ditolak (403) saat mencoba menghapus komentar milik pengguna lain (Admin)
        $adminCommentId = (int) DB::table('comments')->insertGetId([
            'batch_id' => $privateId,
            'user_id' => $admin->id,
            'komentar' => 'Komentar milik Super Admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdCommentIds[] = $adminCommentId;
        $this->actingAs($viewer)->deleteJson(route('comments.destroy', ['commentId' => $adminCommentId]))->assertStatus(403);
        $this->actingAs($viewer)->deleteJson(route('comments.destroy', ['commentId' => $viewerCommentId]))->assertStatus(200);

        // Viewer ditolak (403) pada seluruh endpoint upload & mutasi batch khusus Super Admin
        $this->actingAs($viewer)->get(route('upload-data'))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('upload.preview'))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('upload.process'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('neraca.upload'))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('neraca.upload.preview'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('trash-data'))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.toggle-release', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.update', ['batchId' => $rilisId]), ['nama_file' => 'x.dbf', 'jenis_data' => 'Ekspor'])->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.destroy', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.bulk-delete'), ['batch_ids' => [$rilisId]])->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.restore', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('manajemen-data.force-delete', ['batchId' => $rilisId]))->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('trash-data.bulk-restore'), ['batch_ids' => [$rilisId]])->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('trash-data.bulk-force-delete'), ['batch_ids' => [$rilisId]])->assertStatus(403);

        // Viewer mengakses /activity-logs: tetap dialihkan ke /dashboard dan menerima notifikasi akses ditolak yang jelas
        $logRedirectRes = $this->actingAs($viewer)->get(route('activity-logs'));
        $logRedirectRes->assertRedirect(route('dashboard'));
        $logRedirectRes->assertSessionHas('error', 'Akses ditolak. Halaman Log Aktivitas hanya dapat diakses oleh Super Admin.');

        $followedDash = $this->actingAs($viewer)->followingRedirects()->get(route('activity-logs'));
        $followedDash->assertStatus(200)
            ->assertSee('id="dashboardSessionErrorAlert"', false)
            ->assertSee('Akses ditolak. Halaman Log Aktivitas hanya dapat diakses oleh Super Admin.');
    }

    public function test_topbar_semantic_breadcrumb_markup_consistent_across_key_pages(): void
    {
        $pegawai = $this->getOrCreateUser(2);

        foreach ([
            route('dashboard') => 'Analisis Utama',
            route('filtering-data') => 'Analisis &amp; Eksplorasi',
            route('analisis-perdagangan') => 'Analisis &amp; Eksplorasi',
            route('manajemen-data') => 'Pengelolaan Data',
        ] as $url => $expectedCrumb) {
            $res = $this->actingAs($pegawai)->get($url);
            $res->assertStatus(200)
                ->assertSee('class="topbar-crumb-list"', false)
                ->assertSee('class="topbar-crumb-root"', false)
                ->assertSee('class="topbar-crumb-current"', false)
                ->assertSee($expectedCrumb, false);
        }
    }

    private function extractPdfReadableText(string $pdfBinary): string
    {
        $rawText = '';
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBinary, $matches)) {
            foreach ($matches[1] as $streamData) {
                $decoded = @gzuncompress($streamData);
                $chunk = ($decoded !== false) ? $decoded : $streamData;
                if (preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)\s*Tj|\[(.*?)\]\s*TJ/s', $chunk, $textMatches)) {
                    foreach ($textMatches[1] as $tj) {
                        $rawText .= $tj . ' ';
                    }
                    foreach ($textMatches[2] as $tjArray) {
                        if (preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)/', $tjArray, $sub)) {
                            $rawText .= implode('', $sub[1]) . ' ';
                        }
                    }
                }
            }
        }

        // DomPDF menuliskan karakter UTF-16BE dengan byte null antar-huruf di beberapa blok teks
        $clean = str_replace("\0", '', $rawText);
        $clean = str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $clean);

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    public function test_dashboard_pdf_export_content_matches_active_filters_and_role_visibility(): void
    {
        $pegawai = $this->getOrCreateUser(2);
        $viewer = $this->getOrCreateUser(3);

        $hsMigas = DB::table('master_hs')->where('oilgrp_code', 1)->where('is_placeholder', false)->first();
        $hsNonMigas = DB::table('master_hs')->where('oilgrp_code', 0)->where('hs2', '!=', '27')->where('is_placeholder', false)->first();

        // Data terisolasi tahun 2094:
        // - Distribusi Ekspor RILIS Migas Mar 2094 = 25 Juta
        // - Distribusi Ekspor RILIS Non-Migas Apr 2094 = 99 Juta
        // - Distribusi Ekspor PRIVATE Migas Agu 2094 = 77 Juta
        // - Neraca Impor PRIVATE Non-Migas Mei 2094 = 44 Juta
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2094, 3, 'RILIS', '25000000.000000', '1000.000000', $hsMigas);
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2094, 4, 'RILIS', '99000000.000000', '2000.000000', $hsNonMigas);
        $this->seedBatchWithTransaction('distribusi', 'Ekspor', 2094, 8, 'PRIVATE', '77000000.000000', '3000.000000', $hsMigas);
        $this->seedBatchWithTransaction('neraca', 'Impor', 2094, 5, 'PRIVATE', '44000000.000000', '4000.000000', $hsNonMigas);

        // 1. Pegawai BPS mengekspor PDF tren_nilai dengan filter Distribusi + Ekspor + 2094 + Migas
        $resPegawaiPdf = $this->actingAs($pegawai)->get(route('dashboard.export.pdf', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => 2094,
            'migas' => 'Migas',
            'chart' => 'tren_nilai',
        ]));
        $resPegawaiPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $resPegawaiPdf->headers->get('content-type'));

        $pegawaiBinary = $resPegawaiPdf->getContent();
        $this->assertIsString($pegawaiBinary);
        $this->assertStringStartsWith('%PDF-', $pegawaiBinary);

        $pegawaiPdfText = $this->extractPdfReadableText($pegawaiBinary);
        $this->assertStringContainsString('Distribusi (POD/KDPROV)', $pegawaiPdfText);
        $this->assertStringContainsString('Tahun 2094 (Bulanan)', $pegawaiPdfText);
        $this->assertStringContainsString('Ekspor (FOB)', $pegawaiPdfText);
        $this->assertStringContainsString('Kategori: Migas', $pegawaiPdfText);
        $this->assertStringContainsString('SIDATEX BPS Provinsi Riau (Data RILIS)', $pegawaiPdfText);
        $this->assertStringContainsString('25,00 Jt', $pegawaiPdfText);
        $this->assertStringNotContainsString('Data RILIS & PRIVATE', $pegawaiPdfText);
        $this->assertStringNotContainsString('77,00 Jt', $pegawaiPdfText);
        $this->assertStringNotContainsString('99,00 Jt', $pegawaiPdfText);

        // 2. Viewer Eksekutif mengekspor PDF Neraca Impor 2094 (memuat batch PRIVATE & label CIF)
        $resViewerPdf = $this->actingAs($viewer)->get(route('dashboard.export.pdf', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Impor',
            'tahun' => 2094,
            'chart' => 'tren_nilai',
        ]));
        $resViewerPdf->assertStatus(200);
        $viewerBinary = $resViewerPdf->getContent();
        $this->assertIsString($viewerBinary);
        $this->assertStringStartsWith('%PDF-', $viewerBinary);

        $viewerPdfText = $this->extractPdfReadableText($viewerBinary);
        $this->assertStringContainsString('Neraca (PROVORIG/KPPBC)', $viewerPdfText);
        $this->assertStringContainsString('Impor (CIF)', $viewerPdfText);
        $this->assertStringContainsString('SIDATEX BPS Provinsi Riau (Data RILIS & PRIVATE)', $viewerPdfText);
        $this->assertStringContainsString('44,00 Jt', $viewerPdfText);

        // 3. Pegawai BPS mengekspor PDF Neraca Impor 2094 (hanya ada PRIVATE) -> kosong & tidak membocorkan 44 Jt
        $resPegawaiNeracaPdf = $this->actingAs($pegawai)->get(route('dashboard.export.pdf', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Impor',
            'tahun' => 2094,
            'chart' => 'tren_nilai',
        ]));
        $resPegawaiNeracaPdf->assertStatus(200);
        $pegawaiNeracaText = $this->extractPdfReadableText((string) $resPegawaiNeracaPdf->getContent());
        $this->assertStringContainsString('SIDATEX BPS Provinsi Riau (Data RILIS)', $pegawaiNeracaText);
        $this->assertStringContainsString('Data tren belum tersedia', $pegawaiNeracaText);
        $this->assertStringNotContainsString('44,00 Jt', $pegawaiNeracaText);
    }
}
