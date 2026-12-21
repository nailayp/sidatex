<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StatisticsCalculationService;
use App\Support\ExportTempDirectory;
use App\Support\PeriodYearHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/**
 * Pengujian komprehensif Global Year Filter lintas seluruh modul SIDATEX
 * (Dashboard, Analisis Perdagangan, Filtering Data, Manajemen Data, Trash Data,
 * Log Aktivitas, Statistik/Growth, Ekspor, & RBAC 3 Role) di atas SQLite :memory:.
 */
class GlobalYearFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $pegawai;
    private User $viewer;

    private int $provId;
    private int $kabId;
    private int $pelId;
    private int $negId;
    private int $hsId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedUsersAndMasters();
    }

    private function seedUsersAndMasters(): void
    {
        DB::table('roles')->insertOrIgnore([
            ['role_id' => 1, 'nama_role' => 'Super Admin'],
            ['role_id' => 2, 'nama_role' => 'Pegawai'],
            ['role_id' => 3, 'nama_role' => 'Viewer Eksekutif'],
        ]);

        $this->admin = User::forceCreate([
            'name' => 'Super Admin Year Test',
            'nama' => 'Super Admin Year Test',
            'username' => 'admin_yr_test',
            'email' => 'admin_yr@sidatex.test',
            'password' => Hash::make('password123'),
            'role_id' => 1,
        ]);
        $this->pegawai = User::forceCreate([
            'name' => 'Pegawai Year Test',
            'nama' => 'Pegawai Year Test',
            'username' => 'pegawai_yr_test',
            'email' => 'pegawai_yr@sidatex.test',
            'password' => Hash::make('password123'),
            'role_id' => 2,
        ]);
        $this->viewer = User::forceCreate([
            'name' => 'Viewer Year Test',
            'nama' => 'Viewer Year Test',
            'username' => 'viewer_yr_test',
            'email' => 'viewer_yr@sidatex.test',
            'password' => Hash::make('password123'),
            'role_id' => 3,
        ]);

        $this->provId = DB::table('master_provinsi')->insertGetId([
            'kode_provinsi' => '14',
            'nama_provinsi' => 'Riau',
        ]);
        $this->kabId = DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $this->provId,
            'kode_kabkota' => '1471',
            'nama_kabkota' => 'Pekanbaru',
        ]);
        $this->pelId = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $this->kabId,
            'kode_pelabuhan' => 'IDPKU',
            'nama_pelabuhan' => 'Pekanbaru',
        ]);
        $this->negId = DB::table('master_negara')->insertGetId([
            'kode_negara' => '0116',
            'nama_negara' => 'Tiongkok',
        ]);
        $this->hsId = DB::table('master_hs')->insertGetId([
            'hs_code' => '15111000',
            'hs2' => '15',
            'hs2_desc' => 'Lemak dan minyak hewani/nabati',
            'hs_desc' => 'Crude palm oil',
            'sektor' => 'Industri Pengolahan',
            'oilgrp_code' => 0,
        ]);
    }

    private function createBatchWithTx(
        string $sourceType,
        string $jenis,
        int $tahun,
        int $bulan,
        string $status,
        string $nilai,
        string $berat = '500.000000',
        bool $inTrash = false
    ): int {
        $now = now();
        $tahunStr = sprintf('%04d', $tahun);
        $bulanStr = sprintf('%02d', $bulan);
        $batchId = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => "yr_{$sourceType}_{$jenis}_{$tahunStr}_{$bulanStr}_{$status}_" . uniqid() . '.dbf',
            'jenis_data' => $jenis,
            'tipe_sumber' => $sourceType,
            'periode_tahun' => $tahunStr,
            'periode_bulan' => $bulanStr,
            'ukuran_file' => 1.5,
            'status' => $status,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => $now,
            'released_by' => $status === 'RILIS' ? $this->admin->id : null,
            'released_at' => $status === 'RILIS' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $txTable = $sourceType === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';
        $txRow = [
            'batch_id' => $batchId,
            'hs_id' => $this->hsId,
            'negara_id' => $this->negId,
            'provinsi_id' => $this->provId,
            'kabkota_id' => $sourceType === 'distribusi' ? $this->kabId : null,
            'pelabuhan_id' => $this->pelId,
            'jenis_transaksi' => $jenis,
            'tipe_sumber' => $sourceType,
            'bulan' => $bulanStr,
            'tahun' => $tahunStr,
            'berat' => $berat,
            'nilai' => $nilai,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if ($sourceType === 'distribusi') {
            $txRow['provorig'] = '1471';
        } else {
            $txRow['hs_code_raw'] = '15111000';
            $txRow['mapping_status'] = 'mapped';
        }
        DB::table($txTable)->insert($txRow);

        DB::table('monthly_trade_summaries')->insert([
            'batch_id' => $batchId,
            'status_visibilitas' => $status,
            'tipe_sumber' => $sourceType,
            'jenis_transaksi' => $jenis,
            'tahun' => $tahunStr,
            'bulan' => $bulanStr,
            'hs_id' => $this->hsId,
            'hs2' => '15',
            'mapping_status' => 'mapped',
            'is_migas' => 0,
            'sektor' => 'Industri Pengolahan',
            'provinsi_id' => $this->provId,
            'negara_id' => $this->negId,
            'pelabuhan_id' => $this->pelId,
            'pelabuhan_key' => $this->pelId,
            'total_nilai' => $nilai,
            'total_berat' => $berat,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inTrash) {
            DB::table('trash')->insert([
                'batch_id' => $batchId,
                'deleted_by' => $this->admin->id,
                'deleted_at' => $now,
                'restored_at' => null,
                'data_snapshot' => json_encode(['batch_id' => $batchId]),
            ]);
        }

        return $batchId;
    }

    private function loadXlsxResponse(\Illuminate\Testing\TestResponse $res): Spreadsheet
    {
        $bytes = $res->streamedContent();
        $this->assertGreaterThan(500, strlen($bytes));
        $tmp = ExportTempDirectory::createTempFile('sdx_yr_xlsx_', 'xlsx');
        try {
            file_put_contents($tmp, $bytes);
            return IOFactory::load($tmp);
        } finally {
            ExportTempDirectory::cleanup($tmp);
        }
    }

    public function test_period_year_helper_and_empty_db_do_not_fabricate_years(): void
    {
        $this->assertSame([2026, 2025], PeriodYearHelper::sanitizeSortedYears(['2025', null, 'abc', 2026, '2025', 1899]));
        $this->assertNull(PeriodYearHelper::normalizeYearParam('ALL'));
        $this->assertNull(PeriodYearHelper::normalizeYearParam('all'));
        $this->assertNull(PeriodYearHelper::normalizeYearParam('abc'));
        $this->assertSame(2025, PeriodYearHelper::normalizeYearParam('2025'));

        $this->assertSame('ALL', PeriodYearHelper::resolveSelectedYear('ALL', [2026, 2025], true));
        $this->assertSame('2025', PeriodYearHelper::resolveSelectedYear('2025', [2026, 2025], true));
        $this->assertSame('2026', PeriodYearHelper::resolveSelectedYear('2099', [2026, 2025], true));
        $this->assertSame('ALL', PeriodYearHelper::resolveSelectedYear(null, [], true));

        // DB kosong sama sekali tidak boleh menampilkan tahun palsu [2026, 2025, 2024, 2023]
        $opts = app(StatisticsCalculationService::class)->getAvailableFilterOptions(['RILIS', 'PRIVATE']);
        $this->assertSame([], $opts['years']);
        $this->assertSame([], $opts['by_source']['distribusi']['years']);
        $this->assertSame([], $opts['by_source']['neraca']['years']);

        $resDash = $this->actingAs($this->admin)->get(route('dashboard'));
        $resDash->assertStatus(200);
        $this->assertSame([], $resDash->viewData('availableYears'));
        $this->assertSame('ALL', $resDash->viewData('selectedTahun'));
    }

    public function test_dashboard_year_filter_supports_specific_years_all_mode_exports_and_rbac(): void
    {
        $this->createBatchWithTx('distribusi', 'Ekspor', 2025, 1, 'RILIS', '1000000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2026, 1, 'RILIS', '2500000.000000');
        $this->createBatchWithTx('distribusi', 'Impor', 2025, 2, 'RILIS', '400000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2024, 3, 'PRIVATE', '900000.000000');
        $this->createBatchWithTx('neraca', 'Ekspor', 2023, 4, 'RILIS', '700000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2022, 5, 'RILIS', '500000.000000', '100.000000', true);

        // Pegawai: hanya RILIS non-trash; di sumber distribusi Ekspor = [2026, 2025] (tanpa 2024 PRIVATE, 2023 Neraca, 2022 Trash)
        $resPegawai = $this->actingAs($this->pegawai)->get(route('dashboard'));
        $resPegawai->assertStatus(200);
        $this->assertSame([2026, 2025], $resPegawai->viewData('availableYears'));

        // Admin & Viewer: mencakup 2024 PRIVATE -> [2026, 2025, 2024], namun tetap mengecualikan 2022 Trash
        foreach ([$this->admin, $this->viewer] as $privUser) {
            $resPriv = $this->actingAs($privUser)->get(route('dashboard', ['tahun' => 'ALL']));
            $resPriv->assertStatus(200);
            $this->assertSame([2026, 2025, 2024], $resPriv->viewData('availableYears'));
            $this->assertSame('ALL', $resPriv->viewData('selectedTahun'));
        }

        // Data terfilter per tahun 2025 vs 2026 vs ALL + non-existent 2099
        $d2025 = $this->actingAs($this->pegawai)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => '2025',
        ]))->assertStatus(200);
        $this->assertEqualsWithDelta(1000000.0, (float) $d2025->json('summary.total_fob'), 0.01);

        $d2026 = $this->actingAs($this->pegawai)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => '2026',
        ]))->assertStatus(200);
        $this->assertEqualsWithDelta(2500000.0, (float) $d2026->json('summary.total_fob'), 0.01);

        $dAllPegawai = $this->actingAs($this->pegawai)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => 'ALL',
        ]))->assertStatus(200);
        $this->assertEqualsWithDelta(3500000.0, (float) $dAllPegawai->json('summary.total_fob'), 0.01);

        // Tahun tanpa data -> 0 / null pertumbuhan (tidak ada pertumbuhan palsu -100%)
        $d2099 = $this->actingAs($this->pegawai)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => '2099',
        ]))->assertStatus(200);
        $this->assertEqualsWithDelta(0.0, (float) $d2099->json('summary.total_fob'), 0.01);
        $this->assertNull($d2099->json('summary.yony'));

        // Ekspor Excel & PDF mengikuti tahun terpilih
        $xls2025 = $this->actingAs($this->pegawai)->get(route('dashboard.export.excel', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => '2025',
            'table' => 'komoditi_detail',
        ]));
        $xls2025->assertStatus(200);
        $this->assertStringContainsString('2025', (string) $xls2025->headers->get('content-disposition'));
        $wbDash = $this->loadXlsxResponse($xls2025);
        $this->assertStringContainsString('Tahun 2025', (string) $wbDash->getActiveSheet()->getCell('A2')->getValue());
        $dashVal2025 = (float) $wbDash->getActiveSheet()->getCell('C7')->getValue();
        $this->assertEqualsWithDelta(1000000.0, $dashVal2025, 0.01);

        $pdfAll = $this->actingAs($this->pegawai)->get(route('dashboard.export.pdf', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => 'ALL',
            'chart' => 'tren_nilai',
        ]));
        $pdfAll->assertStatus(200);
        $this->assertStringContainsString('Semua_Tahun', (string) $pdfAll->headers->get('content-disposition'));
    }

    public function test_analisis_perdagangan_year_filter_supports_all_years_jenis_split_and_rbac(): void
    {
        $this->createBatchWithTx('distribusi', 'Ekspor', 2025, 1, 'RILIS', '1200000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2026, 2, 'RILIS', '1800000.000000');
        $this->createBatchWithTx('distribusi', 'Impor', 2025, 3, 'RILIS', '600000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2024, 4, 'PRIVATE', '500000.000000');

        // View Pegawai: hanya RILIS -> Ekspor [2026, 2025], Impor [2025]
        $resPeg = $this->actingAs($this->pegawai)->get(route('analisis-perdagangan', ['tahun' => 'ALL']));
        $resPeg->assertStatus(200)
            ->assertSee('<option value="ALL" selected>Semua Tahun</option>', false);
        $this->assertSame([2026, 2025], $resPeg->viewData('availableYears'));
        $this->assertSame([2025], $resPeg->viewData('yearsByJenis')['Impor']);

        // Admin & Viewer: menyertakan 2024 PRIVATE
        $resAdmin = $this->actingAs($this->admin)->get(route('analisis-perdagangan'));
        $resAdmin->assertStatus(200);
        $this->assertSame([2026, 2025, 2024], $resAdmin->viewData('availableYears'));

        // Mode ALL untuk Pegawai menjumlahkan 2025 + 2026 saja (tanpa 2024 PRIVATE) & growth = null
        $allPeg = $this->actingAs($this->pegawai)->getJson(route('analisis-perdagangan.data', [
            'tahun' => 'ALL',
            'jenis' => 'Ekspor',
        ]))->assertStatus(200);
        $this->assertSame('ALL', $allPeg->json('tahun'));
        $this->assertEqualsWithDelta(3000000.0, (float) $allPeg->json('grand_total_fob'), 0.01);
        $this->assertNull($allPeg->json('growth.yony'));

        // Mode ALL untuk Viewer menjumlahkan 2024 PRIVATE + 2025 + 2026
        $allViewer = $this->actingAs($this->viewer)->getJson(route('analisis-perdagangan.data', [
            'tahun' => 'ALL',
            'jenis' => 'Ekspor',
        ]))->assertStatus(200);
        $this->assertEqualsWithDelta(3500000.0, (float) $allViewer->json('grand_total_fob'), 0.01);
    }

    public function test_filtering_data_respects_source_years_all_years_period_combinations_and_rbac(): void
    {
        $this->createBatchWithTx('distribusi', 'Ekspor', 2026, 1, 'RILIS', '1500000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2025, 2, 'RILIS', '1000000.000000');
        $this->createBatchWithTx('neraca', 'Ekspor', 2025, 3, 'RILIS', '800000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2024, 1, 'PRIVATE', '400000.000000');

        // Saat initial page dibuka dengan sumber=neraca, Blade availableYears harus khusus Neraca ([2025])
        $resNeracaView = $this->actingAs($this->pegawai)->get(route('filtering-data', ['sumber' => 'neraca']));
        $resNeracaView->assertStatus(200);
        $this->assertSame([2025], $resNeracaView->viewData('availableYears'));
        $this->assertSame('2025', $resNeracaView->viewData('initialFilters')['tahun']);

        // Query ALL tahun + bulan=2 pada Pegawai (hanya RILIS)
        $resAll = $this->actingAs($this->pegawai)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'jenis_transaksi' => 'Ekspor',
            'tahun' => 'ALL',
        ]))->assertStatus(200);
        $this->assertSame(2, (int) $resAll->json('summary.total_rows'));
        $this->assertEqualsWithDelta(2500000.0, (float) $resAll->json('summary.total_nilai_fob'), 0.01);

        // Query tahun tanpa data mengembalikan 0 baris bersih
        $resEmpty = $this->actingAs($this->pegawai)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'tahun' => '2098',
        ]))->assertStatus(200);
        $this->assertSame(0, (int) $resEmpty->json('summary.total_rows'));

        // Parameter tahun invalid tetap ditolak 422
        $this->actingAs($this->pegawai)->getJson(route('filtering-data.query', [
            'tipe_sumber' => 'distribusi',
            'tahun' => 'abc',
        ]))->assertStatus(422);
    }

    public function test_manajemen_data_and_export_list_filter_by_year_with_rbac_and_trash_isolation(): void
    {
        $this->createBatchWithTx('distribusi', 'Ekspor', 2025, 11, 'RILIS', '1000000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2026, 1, 'RILIS', '2000000.000000');
        $this->createBatchWithTx('neraca', 'Impor', 2024, 5, 'PRIVATE', '500000.000000');
        $this->createBatchWithTx('distribusi', 'Ekspor', 2022, 6, 'RILIS', '300000.000000', '100.000000', true);

        // Pegawai hanya melihat tahun batch RILIS non-trash [2026, 2025]
        $resPeg = $this->actingAs($this->pegawai)->get(route('manajemen-data'));
        $resPeg->assertStatus(200)->assertSee('id="tahun"', false);
        $this->assertSame([2026, 2025], $resPeg->viewData('availableYears'));

        // Super Admin & Viewer melihat [2026, 2025, 2024], tidak melihat 2022 Trash
        foreach ([$this->admin, $this->viewer] as $privUser) {
            $resPriv = $this->actingAs($privUser)->get(route('manajemen-data', ['tahun' => '2024']));
            $resPriv->assertStatus(200);
            $this->assertSame([2026, 2025, 2024], $resPriv->viewData('availableYears'));
            $this->assertSame(1, $resPriv->viewData('dokumens')->total());
            $this->assertSame('2024', (string) $resPriv->viewData('dokumens')->items()[0]->periode_tahun);
        }

        // Filter tahun=2025 pada Manajemen Data + Export List hanya mengembalikan batch 2025
        $res2025 = $this->actingAs($this->admin)->get(route('manajemen-data', ['tahun' => '2025']));
        $res2025->assertStatus(200);
        $this->assertSame(1, $res2025->viewData('dokumens')->total());
        $this->assertSame('2025', (string) $res2025->viewData('dokumens')->items()[0]->periode_tahun);

        $exp2025 = $this->actingAs($this->admin)->get(route('manajemen-data.export-list', ['tahun' => '2025']));
        $exp2025->assertStatus(200);
        $wb = $this->loadXlsxResponse($exp2025);
        $sh = $wb->getActiveSheet();
        $this->assertStringContainsString('Tahun: 2025', (string) $sh->getCell('A2')->getValue());
        $this->assertSame('2025', (string) $sh->getCell('G6')->getValue());
        $this->assertSame('2025-11', (string) $sh->getCell('H6')->getValue());
        $this->assertSame('', trim((string) $sh->getCell('C7')->getValue()));
    }

    public function test_trash_data_year_filter_works_for_super_admin_only(): void
    {
        $this->createBatchWithTx('distribusi', 'Ekspor', 2025, 7, 'RILIS', '1000000.000000', '100.000000', true);
        $this->createBatchWithTx('neraca', 'Impor', 2024, 8, 'PRIVATE', '2000000.000000', '200.000000', true);
        $this->createBatchWithTx('distribusi', 'Ekspor', 2026, 1, 'RILIS', '3000000.000000', '300.000000', false);

        $resAll = $this->actingAs($this->admin)->get(route('trash-data'));
        $resAll->assertStatus(200)->assertSee('id="tahun"', false);
        // Hanya tahun batch yang benar-benar ada di Trash (2025, 2024), bukan 2026 aktif
        $this->assertSame([2025, 2024], $resAll->viewData('availableYears'));
        $this->assertSame(2, $resAll->viewData('totalTrash'));

        $res2024 = $this->actingAs($this->admin)->get(route('trash-data', ['tahun' => '2024']));
        $res2024->assertStatus(200);
        $this->assertSame(1, $res2024->viewData('totalTrash'));
        $this->assertSame('2024', (string) $res2024->viewData('trashedItems')->items()[0]->periode_tahun);

        $this->actingAs($this->pegawai)->get(route('trash-data'))->assertStatus(403);
        $this->actingAs($this->viewer)->get(route('trash-data'))->assertStatus(403);
    }

    public function test_activity_logs_year_filter_works_with_other_filters_and_enforces_rbac(): void
    {
        DB::table('activity_logs')->insert([
            [
                'user_id' => $this->admin->id,
                'aktivitas' => 'Unggah Data',
                'modul' => 'Upload',
                'deskripsi' => 'Log tahun 2025',
                'ip_address' => '127.0.0.1',
                'created_at' => '2025-11-15 10:00:00',
            ],
            [
                'user_id' => $this->admin->id,
                'aktivitas' => 'Rilis Batch',
                'modul' => 'Manajemen Data',
                'deskripsi' => 'Log tahun 2026',
                'ip_address' => '127.0.0.1',
                'created_at' => '2026-02-10 09:30:00',
            ],
        ]);

        $resAll = $this->actingAs($this->admin)->get(route('activity-logs'));
        $resAll->assertStatus(200)->assertSee('id="tahun"', false);
        $this->assertSame([2026, 2025], $resAll->viewData('availableYears'));
        $this->assertSame(2, $resAll->viewData('logs')->total());

        $res2025 = $this->actingAs($this->admin)->get(route('activity-logs', ['tahun' => '2025']));
        $res2025->assertStatus(200)
            ->assertSee('Log tahun 2025')
            ->assertDontSee('Log tahun 2026');
        $this->assertSame(1, $res2025->viewData('logs')->total());

        // Kombinasi tahun=2025 + modul tidak cocok -> hasil kosong bersih
        $resMismatch = $this->actingAs($this->admin)->get(route('activity-logs', [
            'tahun' => '2025',
            'modul' => 'Manajemen Data',
        ]));
        $resMismatch->assertStatus(200);
        $this->assertSame(0, $resMismatch->viewData('logs')->total());

        // RBAC non-Super Admin tetap diblokir
        $this->actingAs($this->pegawai)->get(route('activity-logs'))->assertStatus(403);
        $this->actingAs($this->viewer)->get(route('activity-logs'))->assertStatus(302);
        $this->actingAs($this->viewer)->getJson(route('activity-logs'))->assertStatus(403);
    }
}
