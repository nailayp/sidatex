<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ExportTempDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class DirectPageExportTest extends TestCase
{
    use RefreshDatabase;

    private function loadXlsxResponse(\Illuminate\Testing\TestResponse $res): Spreadsheet
    {
        $bytes = $res->streamedContent();
        $this->assertGreaterThan(500, strlen($bytes), 'Berkas Excel terunduh tidak boleh kosong.');
        $tmp = ExportTempDirectory::createTempFile('sdx_t_xlsx_', 'xlsx');
        try {
            file_put_contents($tmp, $bytes);
            return IOFactory::load($tmp);
        } finally {
            ExportTempDirectory::cleanup($tmp);
        }
    }

    private User $admin;
    private User $pegawai;
    private User $viewer;

    private int $provId;
    private int $kabPkuId;
    private int $kabDumaiId;
    private int $pelId;
    private int $negCnId;
    private int $negJpId;
    private array $hsIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedFixtures();
    }

    private function seedFixtures(): void
    {
        DB::table('roles')->insertOrIgnore([
            ['role_id' => 1, 'nama_role' => 'Super Admin'],
            ['role_id' => 2, 'nama_role' => 'Pegawai'],
            ['role_id' => 3, 'nama_role' => 'Viewer Eksekutif'],
        ]);

        $this->admin = User::forceCreate([
            'name' => 'Super Admin Test',
            'nama' => 'Super Admin Test',
            'username' => 'admin_exp_test',
            'email' => 'admin_exp@sidatex.test',
            'password' => Hash::make('password123'),
            'role_id' => 1,
        ]);
        $this->pegawai = User::forceCreate([
            'name' => 'Pegawai Test',
            'nama' => 'Pegawai Test',
            'username' => 'pegawai_exp_test',
            'email' => 'pegawai_exp@sidatex.test',
            'password' => Hash::make('password123'),
            'role_id' => 2,
        ]);
        $this->viewer = User::forceCreate([
            'name' => 'Viewer Test',
            'nama' => 'Viewer Test',
            'username' => 'viewer_exp_test',
            'email' => 'viewer_exp@sidatex.test',
            'password' => Hash::make('password123'),
            'role_id' => 3,
        ]);

        $this->provId = DB::table('master_provinsi')->insertGetId([
            'kode_provinsi' => '14',
            'nama_provinsi' => 'Riau',
        ]);
        $this->kabPkuId = DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $this->provId,
            'kode_kabkota' => '1471',
            'nama_kabkota' => 'Pekanbaru',
        ]);
        $this->kabDumaiId = DB::table('master_kabkota')->insertGetId([
            'provinsi_id' => $this->provId,
            'kode_kabkota' => '1472',
            'nama_kabkota' => 'Dumai',
        ]);
        $this->pelId = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $this->kabDumaiId,
            'kode_pelabuhan' => 'IDDUM',
            'nama_pelabuhan' => 'Dumai',
        ]);
        $this->negCnId = DB::table('master_negara')->insertGetId([
            'kode_negara' => '0116',
            'nama_negara' => 'Tiongkok',
        ]);
        $this->negJpId = DB::table('master_negara')->insertGetId([
            'kode_negara' => '0111',
            'nama_negara' => 'Jepang',
        ]);

        // 16 komoditas untuk menguji multi-kategori & pagination tanpa batas limit 10/15 saat ekspor
        for ($i = 1; $i <= 16; $i++) {
            $hs2 = sprintf('%02d', $i);
            $this->hsIds[$i] = DB::table('master_hs')->insertGetId([
                'hs_code' => $hs2 . '011000',
                'hs2' => $hs2,
                'hs2_desc' => "Komoditas Kategori Sangat Panjang Nomor {$i} Sektor Agroindustri Riau",
                'hs_desc' => "Produk HS {$hs2}011000 Turunan {$i}",
                'sektor' => 'Industri Pengolahan',
            ]);
        }

        // Batch 1: Distribusi Ekspor RILIS (Agu & Sep 2026)
        $distAugId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'EKSPOR_DIST_AGU_2026.dbf',
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2026',
            'periode_bulan' => '08',
            'ukuran_file' => 1.25,
            'status' => 'RILIS',
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now()->subDays(2),
            'released_by' => $this->admin->id,
            'released_at' => now()->subDays(1),
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(1),
        ]);
        DB::table('distribusi_transactions')->insert([
            'batch_id' => $distAugId,
            'hs_id' => $this->hsIds[1],
            'negara_id' => $this->negCnId,
            'provinsi_id' => $this->provId,
            'kabkota_id' => $this->kabPkuId,
            'provorig' => '1471',
            'pelabuhan_id' => $this->pelId,
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '08',
            'tahun' => '2026',
            'berat' => '2000.000000',
            'nilai' => '100000.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $distSepId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'EKSPOR_DIST_SEP_2026.dbf',
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2026',
            'periode_bulan' => '09',
            'ukuran_file' => 2.50,
            'status' => 'RILIS',
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now()->subDay(),
            'released_by' => $this->admin->id,
            'released_at' => now(),
            'created_at' => now()->subDay(),
            'updated_at' => now(),
        ]);

        // 20 baris di Sep (16 komoditas berbeda + ekstra baris untuk uji pagination > 15)
        for ($i = 1; $i <= 20; $i++) {
            $hsIndex = (($i - 1) % 16) + 1;
            DB::table('distribusi_transactions')->insert([
                'batch_id' => $distSepId,
                'hs_id' => $this->hsIds[$hsIndex],
                'negara_id' => ($i % 2 === 0) ? $this->negJpId : $this->negCnId,
                'provinsi_id' => $this->provId,
                'kabkota_id' => ($i <= 12) ? $this->kabDumaiId : $this->kabPkuId,
                'provorig' => ($i <= 12) ? '1472' : '1471',
                'pelabuhan_id' => $this->pelId,
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '09',
                'tahun' => '2026',
                'berat' => (string) (1000 + $i * 10) . '.500000',
                'nilai' => (string) (50000 + $i * 1000) . '.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Batch 2: Distribusi Impor RILIS (Sep 2026) untuk Neraca Perdagangan lengkap
        $imporSepId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'IMPOR_DIST_SEP_2026.dbf',
            'jenis_data' => 'Impor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2026',
            'periode_bulan' => '09',
            'ukuran_file' => 0.75,
            'status' => 'RILIS',
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
            'released_by' => $this->admin->id,
            'released_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('distribusi_transactions')->insert([
            'batch_id' => $imporSepId,
            'hs_id' => $this->hsIds[1],
            'negara_id' => $this->negCnId,
            'provinsi_id' => $this->provId,
            'kabkota_id' => $this->kabDumaiId,
            'provorig' => '1472',
            'pelabuhan_id' => $this->pelId,
            'jenis_transaksi' => 'Impor',
            'tipe_sumber' => 'distribusi',
            'bulan' => '09',
            'tahun' => '2026',
            'berat' => '500.000000',
            'nilai' => '30000.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Batch 3: Neraca Impor PRIVATE (khusus uji RBAC & struktur Neraca KPPBC/unmapped HS)
        $neracaPrivId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'IMPOR_NERACA_PRIV_SEP_2026.dbf',
            'jenis_data' => 'Impor',
            'tipe_sumber' => 'neraca',
            'periode_tahun' => '2026',
            'periode_bulan' => '09',
            'ukuran_file' => 0.50,
            'status' => 'PRIVATE',
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('neraca_transactions')->insert([
            'batch_id' => $neracaPrivId,
            'hs_id' => null,
            'hs_code_raw' => '09876543',
            'hs_desc_raw' => 'MESIN KHUSUS UNMAPPED PRIVATE',
            'mapping_status' => 'unmapped',
            'negara_id' => $this->negJpId,
            'provinsi_id' => $this->provId,
            'kabkota_id' => $this->kabPkuId,
            'pelabuhan_id' => $this->pelId,
            'kode_kppbc' => '021200',
            'nama_kppbc' => 'KPPBC TMP B Pekanbaru',
            'jenis_transaksi' => 'Impor',
            'tipe_sumber' => 'neraca',
            'bulan' => '09',
            'tahun' => '2026',
            'berat' => '750.123456',
            'nilai' => '999999.000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_dedicated_export_page_and_filtering_excel_export_are_removed_and_apply_filter_is_present(): void
    {
        $this->actingAs($this->admin)->get('/ekspor-laporan')->assertStatus(404);
        $this->actingAs($this->admin)->get('/ekspor-laporan/download')->assertStatus(404);
        $this->actingAs($this->admin)->get('/filtering-data/export')->assertStatus(404);

        $dash = $this->actingAs($this->admin)->get(route('dashboard'));
        $dash->assertStatus(200)
            ->assertDontSee('Ekspor Laporan BRS')
            ->assertDontSee('/ekspor-laporan')
            ->assertSee('id="btnApplyDashboardFilter"', false)
            ->assertSee('Terapkan Filter')
            ->assertSee('id="filterStatusPill"', false)
            ->assertSee('Export Semua Visualisasi (PDF)')
            ->assertSee('Export PDF')
            ->assertSee('Export Excel');

        $filtering = $this->actingAs($this->admin)->get(route('filtering-data'));
        $filtering->assertStatus(200)
            ->assertDontSee('btnExportFilteringExcel')
            ->assertDontSee('exportFilteringExcel')
            ->assertDontSee('/filtering-data/export')
            ->assertSee('Terapkan Filter');

        $manajemen = $this->actingAs($this->admin)->get(route('manajemen-data'));
        $manajemen->assertStatus(200)
            ->assertDontSee('Ekspor Laporan BRS')
            ->assertDontSee('PowerPoint (.pptx)')
            ->assertSee('Export Daftar Batch (Excel)');
    }

    public function test_dashboard_pdf_export_supports_all_chart_types_empty_data_and_many_categories(): void
    {
        $charts = [
            'tren_nilai' => 'Tren_Nilai_Ekspor_September_2026_',
            'tren_netto' => 'Perkembangan_Volume_Ekspor_September_2026_',
            'migas_nilai' => 'Perbandingan_Nilai_Migas_Ekspor_September_2026_',
            'migas_netto' => 'Perbandingan_Volume_Migas_Ekspor_September_2026_',
            'top_negara' => 'Peringkat_Negara_Mitra_Ekspor_September_2026_',
            'top_komoditi' => 'Peringkat_Komoditas_Ekspor_September_2026_',
            'pertumbuhan_mom' => 'Pertumbuhan_MoM_Ekspor_September_2026_',
            'peta_kabkota' => 'Peta_Wilayah_Riau_Ekspor_September_2026_',
            'kabkota_bar' => 'Distribusi_KabKota_Riau_Ekspor_September_2026_',
            'neraca_compare' => 'Komparasi_Ekspor_Impor_September_2026_',
            'proporsi_migas' => 'Proporsi_Migas_Non_Migas_Ekspor_September_2026_',
            'all' => 'Dashboard_Ekspor_September_2026_',
        ];

        foreach ($charts as $chart => $expectedPrefix) {
            $res = $this->actingAs($this->admin)->get(
                route('dashboard.export.pdf', [
                    'tipe_sumber' => 'distribusi',
                    'jenis' => 'Ekspor',
                    'tahun' => 2026,
                    'bulan' => 9,
                    'chart' => $chart,
                ])
            );
            $res->assertStatus(200);
            $res->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $res->getContent(), "Chart PDF '{$chart}' harus menghasilkan binary PDF valid.");
            $disp = (string) $res->headers->get('content-disposition');
            $this->assertStringContainsString($expectedPrefix, $disp);
            $this->assertStringEndsWith('.pdf"', $disp);
        }

        // Data kosong (tahun tanpa data) harus tetap menghasilkan PDF bersih tanpa galat pembagian nol
        $emptyRes = $this->actingAs($this->pegawai)->get(
            route('dashboard.export.pdf', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'tahun' => 2099,
                'chart' => 'all',
            ])
        );
        $emptyRes->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $emptyRes->getContent());
    }

    public function test_dashboard_excel_export_matches_dashboard_data_and_includes_full_filtered_rows(): void
    {
        $dashJson = $this->actingAs($this->pegawai)->getJson(
            route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'tahun' => 2026,
            ])
        )->assertStatus(200)->json();

        // Uji seluruh 9 tabel Dashboard Excel
        $tables = [
            'ts_bulan_fob',
            'ts_bulan_netto',
            'ts_triwulan_fob',
            'negara_detail',
            'komoditi_detail',
            'pelabuhan_detail',
            'growth_mom',
            'growth_qoq',
            'trade_balance_monthly',
        ];

        foreach ($tables as $tbl) {
            $res = $this->actingAs($this->pegawai)->get(
                route('dashboard.export.excel', [
                    'tipe_sumber' => 'distribusi',
                    'jenis' => 'Ekspor',
                    'tahun' => 2026,
                    'table' => $tbl,
                ])
            );
            $res->assertStatus(200);
            $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

            $wb = $this->loadXlsxResponse($res);
            $sheet = $wb->getActiveSheet();

            $this->assertNotEmpty($sheet->getAutoFilter()->getRange(), "Tabel {$tbl} wajib memiliki AutoFilter.");
            $this->assertSame('A7', $sheet->getFreezePane(), "Tabel {$tbl} wajib membekukan baris header.");

            if ($tbl === 'komoditi_detail') {
                // Pastikan 16 komoditas (tidak terpotong limit 10 seperti grafik) semuanya terekspor!
                $this->assertGreaterThanOrEqual(22, $sheet->getHighestRow(), 'Ekspor komoditas harus memuat seluruh 16 komoditas.');
            }
            if ($tbl === 'ts_bulan_fob') {
                // Semua 16 komoditas terekspor (tidak dibatasi limit 15 di dashboard)
                $this->assertGreaterThanOrEqual(22, $sheet->getHighestRow(), 'Time series Excel tidak boleh terpotong limit 15.');
                // Angka baris pertama harus cocok persis dengan payload dashboard
                $this->assertEqualsWithDelta(
                    $dashJson['pivot_bulan_fob'][0]['total'],
                    (float) $sheet->getCell('O7')->getValue(),
                    0.01
                );
            }
        }
    }

    public function test_manajemen_data_batch_list_and_detail_batch_excel_respect_filters_schemas_and_leading_zeros(): void
    {
        // A. Export Daftar Batch dengan filter metode Distribusi
        $batchListRes = $this->actingAs($this->admin)->get(
            route('manajemen-data.export-list', [
                'tipe_sumber' => 'distribusi',
                'jenis_data' => 'Ekspor',
            ])
        );
        $batchListRes->assertStatus(200);
        $this->assertStringContainsString('Daftar_Batch_Data_Distribusi_Ekspor_', (string) $batchListRes->headers->get('content-disposition'));

        $wbList = $this->loadXlsxResponse($batchListRes);
        $shList = $wbList->getActiveSheet();
        $this->assertSame('EKSPOR_DIST_SEP_2026.dbf', (string) $shList->getCell('C6')->getValue());
        // Leading zero bulan '09' tetap string
        $this->assertSame('09', (string) $shList->getCell('F6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $shList->getCell('F6')->getDataType());
        $this->assertNotEmpty($shList->getAutoFilter()->getRange());

        // B. Halaman Detail Batch Distribusi (pagination 15 baris dari 20 transaksi) + Ekspor penuh terfilter
        $distSepId = DB::table('data_batches')->where('nama_file', 'EKSPOR_DIST_SEP_2026.dbf')->value('batch_id');
        $detailPage = $this->actingAs($this->pegawai)->get(
            route('manajemen-data.show', ['batchId' => $distSepId, 'per_page' => 15])
        );
        $detailPage->assertStatus(200)
            ->assertSee('EKSPOR_DIST_SEP_2026.dbf')
            ->assertSee('Export Excel Transaksi Batch')
            ->assertSee('Provorig')
            ->assertSee('20 baris');

        // Ekspor seluruh 20 transaksi (melampaui pagination 15) tanpa filter kabkota via PhpSpreadsheet XLSX valid
        $fullDistExp = $this->actingAs($this->pegawai)->get(route('manajemen-data.export', ['batchId' => $distSepId]));
        $fullDistExp->assertStatus(200);
        $this->assertStringContainsString("Transaksi_Ekspor_September_2026_Batch_{$distSepId}_", (string) $fullDistExp->headers->get('content-disposition'));
        $shDist = $this->loadXlsxResponse($fullDistExp)->getActiveSheet();
        // Header di baris 5, data baris 6..25 => 20 transaksi
        $this->assertSame(25, $shDist->getHighestRow());
        $this->assertSame('KODE PROVORIG', (string) $shDist->getCell('I5')->getValue());
        $this->assertSame('09', (string) $shDist->getCell('B6')->getValue());
        $this->assertSame('0116', (string) $shDist->getCell('G6')->getValue());

        // Ekspor dengan filter KabKota Pekanbaru => hanya 8 baris (i = 13..20)
        $filteredDistExp = $this->actingAs($this->pegawai)->get(
            route('manajemen-data.export', ['batchId' => $distSepId, 'kabkota_id' => $this->kabPkuId])
        );
        $shFilt = $this->loadXlsxResponse($filteredDistExp)->getActiveSheet();
        $this->assertSame(13, $shFilt->getHighestRow()); // baris 5 header + 8 data = 13

        // C. Detail & Ekspor Neraca (Viewer Eksekutif pada PRIVATE, struktur KPPBC & unmapped HS)
        $neracaId = DB::table('data_batches')->where('nama_file', 'IMPOR_NERACA_PRIV_SEP_2026.dbf')->value('batch_id');
        $this->actingAs($this->viewer)->get(route('manajemen-data.show', ['batchId' => $neracaId]))
            ->assertStatus(200)
            ->assertSee('KPPBC')
            ->assertSee('09876543');

        $neracaExp = $this->actingAs($this->viewer)->get(route('manajemen-data.export', ['batchId' => $neracaId]));
        $neracaExp->assertStatus(200);
        $this->assertStringContainsString("Transaksi_Impor_September_2026_Batch_{$neracaId}_", (string) $neracaExp->headers->get('content-disposition'));
        $shNer = $this->loadXlsxResponse($neracaExp)->getActiveSheet();
        $this->assertSame('KODE KPPBC', (string) $shNer->getCell('L5')->getValue());
        $this->assertSame('021200', (string) $shNer->getCell('L6')->getValue());
        $this->assertSame('09876543', (string) $shNer->getCell('E6')->getValue());
        $this->assertSame('CIF (US$)', (string) $shNer->getCell('P5')->getValue());
    }

    public function test_rbac_blocks_pegawai_from_downloading_private_data_across_all_export_endpoints(): void
    {
        $neracaPrivId = DB::table('data_batches')->where('status', 'PRIVATE')->value('batch_id');

        // Pegawai tidak boleh akses detail maupun ekspor batch PRIVATE via URL langsung
        $this->actingAs($this->pegawai)->get(route('manajemen-data.show', ['batchId' => $neracaPrivId]))->assertStatus(403);
        $this->actingAs($this->pegawai)->get(route('manajemen-data.export', ['batchId' => $neracaPrivId]))->assertStatus(403);

        // Pegawai yang mencoba filter status=PRIVATE di export daftar batch tetap hanya mendapat RILIS (0 baris PRIVATE bocor)
        $listAttempt = $this->actingAs($this->pegawai)->get(
            route('manajemen-data.export-list', ['status' => 'PRIVATE'])
        );
        $listAttempt->assertStatus(200);
        $sh = $this->loadXlsxResponse($listAttempt)->getActiveSheet();
        $this->assertStringNotContainsString('IMPOR_NERACA_PRIV_SEP_2026.dbf', (string) $sh->getCell('C6')->getValue());

        // Pegawai di Dashboard Neraca (hanya ada batch PRIVATE) -> Nilai harus 0 / tidak membocorkan 999,999 PRIVATE
        $pegawaiDashJson = $this->actingAs($this->pegawai)->getJson(
            route('dashboard.data', ['tipe_sumber' => 'neraca', 'jenis' => 'Impor', 'tahun' => 2026])
        )->json();
        $this->assertEquals(0.0, (float) $pegawaiDashJson['summary']['total_fob']);

        // Pegawai mencoba filter status=PRIVATE di Filtering Query API -> tidak boleh membocorkan baris PRIVATE
        $pegawaiFltQuery = $this->actingAs($this->pegawai)->getJson(
            route('filtering-data.query', ['tipe_sumber' => 'neraca', 'status' => 'PRIVATE'])
        )->assertStatus(200)->json();
        $this->assertSame(0, (int) $pegawaiFltQuery['summary']['total_rows']);

        // Viewer Eksekutif boleh mengekspor data PRIVATE Neraca di Dashboard Excel
        $viewerExcel = $this->actingAs($this->viewer)->get(
            route('dashboard.export.excel', ['tipe_sumber' => 'neraca', 'jenis' => 'Impor', 'tahun' => 2026, 'table' => 'negara_detail'])
        );
        $viewerExcel->assertStatus(200);
        $shV = $this->loadXlsxResponse($viewerExcel)->getActiveSheet();
        $this->assertEqualsWithDelta(999999.0, (float) $shV->getCell('C7')->getValue(), 0.01);
    }

    public function test_dashboard_and_filtering_multi_filter_combinations_match_database_totals(): void
    {
        // Kombinasi filter multi-dimensi pada Dashboard: Distribusi + Ekspor + 2026 + Sep + Pekanbaru + Jepang
        $dashRes = $this->actingAs($this->pegawai)->getJson(
            route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Ekspor',
                'tahun' => 2026,
                'bulan' => 9,
                'kabkota_id' => $this->kabPkuId,
                'negara_id' => $this->negJpId,
            ])
        )->assertStatus(200)->json();

        // Hitung ekspektasi langsung dari tabel distribusi_transactions (i=14,16,18,20)
        $dbAgg = DB::table('distribusi_transactions')
            ->where('bulan', '09')
            ->where('tahun', '2026')
            ->where('jenis_transaksi', 'Ekspor')
            ->where('kabkota_id', $this->kabPkuId)
            ->where('negara_id', $this->negJpId)
            ->selectRaw('COUNT(*) as c, SUM(nilai) as s_nilai, SUM(berat) as s_berat')
            ->first();

        $this->assertEqualsWithDelta((float) $dbAgg->s_nilai, (float) $dashRes['summary']['total_fob'], 0.01);
        $this->assertEqualsWithDelta((float) $dbAgg->s_berat, (float) $dashRes['summary']['total_netto'], 0.01);

        // Filtering Query harus menghasilkan angka identik dengan database dan kombinasi bulan+triwulan kontradiktif = 0 baris
        $fltMatch = $this->actingAs($this->pegawai)->getJson(
            route('filtering-data.query', [
                'tipe_sumber' => 'distribusi',
                'jenis_transaksi' => 'Ekspor',
                'tahun' => 2026,
                'bulan' => 9,
                'triwulan' => 3,
                'kabkota_id' => $this->kabPkuId,
                'negara_id' => $this->negJpId,
            ])
        )->assertStatus(200)->json();
        $this->assertSame((int) $dbAgg->c, (int) $fltMatch['summary']['total_rows']);
        $this->assertEqualsWithDelta((float) $dbAgg->s_nilai, (float) $fltMatch['summary']['total_nilai_fob'], 0.01);

        $fltContradict = $this->actingAs($this->pegawai)->getJson(
            route('filtering-data.query', [
                'tipe_sumber' => 'distribusi',
                'jenis_transaksi' => 'Ekspor',
                'tahun' => 2026,
                'bulan' => 9,
                'triwulan' => 1,
            ])
        )->assertStatus(200)->json();
        $this->assertSame(0, (int) $fltContradict['summary']['total_rows']);
    }

    public function test_export_temp_directory_and_dompdf_config_avoid_system_temp_dir_and_cleanup_cleanly(): void
    {
        $tmpDir = ExportTempDirectory::path();
        $fontsDir = ExportTempDirectory::fontsPath();

        $this->assertSame(realpath(storage_path('app/tmp')) ?: storage_path('app/tmp'), $tmpDir);
        $this->assertTrue(is_dir($tmpDir) && is_writable($tmpDir));
        $this->assertSame(realpath(storage_path('fonts')) ?: storage_path('fonts'), $fontsDir);
        $this->assertTrue(is_dir($fontsDir) && is_writable($fontsDir));

        $dompdfTemp = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, (string) config('dompdf.options.temp_dir'));
        $this->assertStringContainsString('storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'tmp', $dompdfTemp);

        $before = glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [];

        // Pastikan createTempFile berekstensi hanya menghasilkan 1 file unik (tanpa file .tmp 0-byte yatim)
        $created = ExportTempDirectory::createTempFile('sdx_unit_', 'xlsx');
        $during = glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [];
        $this->assertCount(1, array_diff($during, $before));
        $this->assertStringStartsWith($tmpDir, realpath(dirname($created)) ?: dirname($created));
        $this->assertStringEndsWith('.xlsx', $created);
        ExportTempDirectory::cleanup($created);

        // Jalankan seluruh endpoint unduhan PDF & Excel lalu pastikan tidak menyisakan file temporer
        $this->actingAs($this->admin)->get(
            route('dashboard.export.pdf', ['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => 2026, 'chart' => 'tren_nilai'])
        )->assertStatus(200);

        $responses = [
            $this->actingAs($this->admin)->get(route('dashboard.export.excel', ['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => 2026, 'table' => 'ts_bulan_fob'])),
            $this->actingAs($this->admin)->get(route('manajemen-data.export-list')),
        ];

        $batchId = DB::table('data_batches')->where('nama_file', 'EKSPOR_DIST_SEP_2026.dbf')->value('batch_id');
        if ($batchId) {
            $responses[] = $this->actingAs($this->admin)->get(route('manajemen-data.export', ['batchId' => $batchId]));
        }

        foreach ($responses as $res) {
            $res->assertStatus(200);
            $bytes = $res->streamedContent();
            $this->assertGreaterThan(500, strlen($bytes));
        }

        // Bebaskan objek response agar BinaryFileResponse::deleteFileAfterSend() mengeksekusi cleanup
        unset($responses, $res);
        gc_collect_cycles();

        $after = glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [];
        $this->assertSame([], array_values(array_diff($after, $before)), 'Tidak boleh ada file temporer tertinggal di storage/app/tmp.');
    }
}
