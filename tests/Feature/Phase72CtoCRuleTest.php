<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use App\Services\DashboardExcelExportService;
use App\Services\DashboardPdfExportService;
use App\Services\DistributionStatisticsService;
use App\Services\StatisticsCalculationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class Phase72CtoCRuleTest extends TestCase
{
    /** @var array<int, int> */
    private array $createdBatchIds = [];

    /** @var array<int, int> */
    private array $createdUserIds = [];

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if ($activeDriver !== 'sqlite' || $activeDb !== ':memory:') {
            $this->fail("UNSAFE TEST DATABASE: {$activeDriver} / {$activeDb}");
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && file_exists($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        if (!empty($this->createdBatchIds)) {
            DB::table('brs_indicator_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_origin_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('neraca_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
            $this->createdBatchIds = [];
        }

        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
            $this->createdUserIds = [];
        }

        parent::tearDown();
    }

    private function getOrCreateUserWithRole(int $roleId): User
    {
        $existing = User::where('role_id', $roleId)->first();
        if ($existing) {
            return $existing;
        }

        $username = 'p72_user_' . $roleId . '_' . uniqid();
        $id = (int) DB::table('users')->insertGetId([
            'name' => 'Phase72 User ' . $roleId,
            'username' => $username,
            'email' => "{$username}@sidatex.test",
            'password' => Hash::make('SecretPass123!'),
            'role_id' => $roleId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = $id;

        return User::findOrFail($id);
    }

    private function seedMonthBatch(
        string $tipeSumber,
        string $jenisData,
        int $tahun,
        int $bulan,
        string $status,
        string $nilai,
        string $berat = '100.000000',
        ?int $negaraId = null,
        int $kabkotaId = 12
    ): int {
        $now = now();
        $batchId = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => "p72_{$tipeSumber}_{$jenisData}_{$tahun}_{$bulan}_" . uniqid() . '.dbf',
            'jenis_data' => ucfirst(strtolower($jenisData)),
            'periode_tahun' => sprintf('%04d', $tahun),
            'periode_bulan' => sprintf('%02d', $bulan),
            'tipe_sumber' => strtolower($tipeSumber),
            'ukuran_file' => '0.10',
            'status' => $status,
            'uploaded_by' => 1,
            'uploaded_at' => $now,
            'released_by' => $status === 'RILIS' ? 1 : null,
            'released_at' => $status === 'RILIS' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdBatchIds[] = $batchId;

        $hsRow = DB::table('master_hs')->where('is_placeholder', false)->first();
        $hsId = $hsRow ? (int) $hsRow->hs_id : 1;
        $negara = $negaraId ?? (int) (DB::table('master_negara')->value('negara_id') ?? 1);
        $pelabuhanId = (int) (DB::table('master_pelabuhan')->whereNotNull('un_locode')->value('pelabuhan_id') ?? 1);

        $txTable = strtolower($tipeSumber) === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';
        $payload = [
            'batch_id' => $batchId,
            'hs_id' => $hsId,
            'negara_id' => $negara,
            'provinsi_id' => 4,
            'kabkota_id' => $kabkotaId,
            'pelabuhan_id' => $pelabuhanId,
            'jenis_transaksi' => ucfirst(strtolower($jenisData)),
            'tipe_sumber' => strtolower($tipeSumber),
            'bulan' => sprintf('%02d', $bulan),
            'tahun' => sprintf('%04d', $tahun),
            'berat' => $berat,
            'nilai' => $nilai,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if ($txTable === 'distribusi_transactions') {
            $payload['provorig'] = '1472';
        } else {
            $payload['hs_code_raw'] = $hsRow ? $hsRow->hs_code : '15111000';
            $payload['hs_desc_raw'] = 'Sawit Uji';
            $payload['mapping_status'] = 'mapped';
        }
        DB::table($txTable)->insert($payload);

        app(BrsAggregationService::class)->aggregateBatch($batchId, $status);

        return $batchId;
    }

    public function test_1_both_years_complete_computes_ctoc_across_all_services_dashboard_and_exports(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);
        $prevYear = 2081;
        $currYear = 2082;

        // Kedua tahun lengkap Jan–Sep (bulan 1..9):
        // Prev: 100 USD / 100 kg per bulan -> Jan-Sep = 900 USD / 900 kg
        // Curr: 150 USD / 125 kg per bulan -> Jan-Sep = 1350 USD (+50.00%) / 1125 kg (+25.00%)
        for ($m = 1; $m <= 9; $m++) {
            $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, $m, 'RILIS', '100.000000', '100.000000');
            $lastBatchId = $this->seedMonthBatch('distribusi', 'Ekspor', $currYear, $m, 'RILIS', '150.000000', '125.000000');
        }

        $statSvc = app(StatisticsCalculationService::class);
        $official = $statSvc->getOfficialDashboardMetrics($currYear, 'Ekspor', 'distribusi', ['RILIS']);
        $this->assertEquals(50.0, $official['ctoc']);
        $this->assertEquals(25.0, $official['ctoc_volume']);
        $this->assertNull($official['ctoc_reason']);

        $distSvc = app(DistributionStatisticsService::class);
        $distMetrics = $distSvc->getSummaryMetrics($currYear, 9, 'ekspor');
        $this->assertEquals(50.0, $distMetrics['pertumbuhan']['ctoc_total']);
        $this->assertNull($distMetrics['pertumbuhan']['ctoc_reason']);

        // Tier-2 mart batch ke-9 juga terisi +50.0%
        $tier2Total = DB::table('brs_indicator_summaries')
            ->where('batch_id', $lastBatchId)
            ->where('kategori_dimensi', 'TOTAL')
            ->where('kode_dimensi', 'TOTAL')
            ->first();
        $this->assertEquals(50.0, (float) $tier2Total->growth_ctc);

        // Dashboard, Excel, dan PDF konsisten
        $dashRes = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => (string) $currYear,
            'bulan' => '9',
        ]))->assertStatus(200);
        $this->assertEquals(50.0, $dashRes->json('summary.ctoc'));
        $this->assertEquals(25.0, $dashRes->json('summary.ctoc_volume'));

        $tmpXls = tempnam(sys_get_temp_dir(), 'p72_xls_ok_') . '.xlsx';
        $this->tempFiles[] = $tmpXls;
        app(DashboardExcelExportService::class)->exportToPath($dashRes->json(), 'growth_mom', $tmpXls);
        $sheet = IOFactory::load($tmpXls)->getActiveSheet();
        $this->assertStringContainsString('+50,00%', (string) $sheet->getCell('A5')->getValue());

        $pdfSec = app(DashboardPdfExportService::class)->buildChartSection($dashRes->json(), 'pertumbuhan_mom');
        $this->assertStringContainsString('+50,00%', $pdfSec['subtitle']);
    }

    public function test_2_current_complete_but_previous_year_missing_one_month_returns_null_everywhere(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);
        $prevYear = 2083;
        $currYear = 2084;

        // Skenario eksplisit BPS:
        // Tahun pembanding: Januari–Agustus tersedia (September TIDAK tersedia)
        // Tahun berjalan: Januari–September lengkap
        for ($m = 1; $m <= 8; $m++) {
            $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, $m, 'RILIS', '100.000000', '100.000000');
        }
        for ($m = 1; $m <= 9; $m++) {
            $lastBatchId = $this->seedMonthBatch('distribusi', 'Ekspor', $currYear, $m, 'RILIS', '150.000000', '125.000000');
        }

        $statSvc = app(StatisticsCalculationService::class);
        $official = $statSvc->getOfficialDashboardMetrics($currYear, 'Ekspor', 'distribusi', ['RILIS']);
        $this->assertNull($official['ctoc'], 'C-to-C wajib null ketika Sep Y-1 kosong.');
        $this->assertNull($official['ctoc_volume']);
        $this->assertSame('Tidak dapat dihitung karena data periode pembanding belum lengkap.', $official['ctoc_reason']);
        // MoM September vs Agustus tahun berjalan harus tetap valid (0.0%)!
        $this->assertSame(0.0, $official['mtom']);

        $distMetrics = app(DistributionStatisticsService::class)->getSummaryMetrics($currYear, 9, 'ekspor');
        $this->assertNull($distMetrics['pertumbuhan']['ctoc_total']);
        $this->assertNull($distMetrics['pertumbuhan']['ctoc_nonmigas']);
        $this->assertSame('Tidak dapat dihitung karena data periode pembanding belum lengkap.', $distMetrics['pertumbuhan']['ctoc_reason']);
        $this->assertSame(0.0, $distMetrics['pertumbuhan']['mtom_total']);

        // Tier-2 mart batch bulan ke-9 wajib NULL
        $tier2Total = DB::table('brs_indicator_summaries')
            ->where('batch_id', $lastBatchId)
            ->where('kategori_dimensi', 'TOTAL')
            ->where('kode_dimensi', 'TOTAL')
            ->first();
        $this->assertNull($tier2Total->growth_ctc);

        // AnalisisController JSON juga null
        $analisisRes = $this->actingAs($admin)->getJson(route('analisis-perdagangan.data', [
            'tahun' => $currYear,
            'jenis' => 'Ekspor',
        ]))->assertStatus(200);
        $this->assertNull($analisisRes->json('growth.ctoc'));
        $this->assertStringContainsString('periode pembanding belum lengkap', (string) $analisisRes->json('growth_reasons.ctoc'));

        // Dashboard, Excel, & PDF konsisten null + keterangan lengkap
        $dashRes = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => (string) $currYear,
            'bulan' => '9',
        ]))->assertStatus(200);
        $this->assertNull($dashRes->json('summary.ctoc'));
        $this->assertNull($dashRes->json('summary.ctoc_volume'));
        $this->assertStringContainsString(
            'Tidak dapat dihitung karena data periode pembanding belum lengkap',
            (string) $dashRes->json('period_analysis.growth_reasons.ctoc')
        );

        $tmpXls = tempnam(sys_get_temp_dir(), 'p72_xls_gap_') . '.xlsx';
        $this->tempFiles[] = $tmpXls;
        app(DashboardExcelExportService::class)->exportToPath($dashRes->json(), 'growth_mom', $tmpXls);
        $sheetA5 = (string) IOFactory::load($tmpXls)->getActiveSheet()->getCell('A5')->getValue();
        $this->assertStringContainsString('—', $sheetA5);
        $this->assertStringContainsString('Tidak dapat dihitung karena data periode pembanding belum lengkap', $sheetA5);

        $pdfSec = app(DashboardPdfExportService::class)->buildChartSection($dashRes->json(), 'pertumbuhan_mom');
        $this->assertStringContainsString('—', $pdfSec['subtitle']);
        $this->assertStringContainsString('Tidak dapat dihitung karena data periode pembanding belum lengkap', $pdfSec['subtitle']);
    }

    public function test_3_and_4_current_missing_or_both_years_missing_return_null(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);

        // Uji 3: Pembanding lengkap Jan–Mar 2071, Tahun berjalan Jan & Mar 2072 (Feb 2072 kosong)
        foreach ([1, 2, 3] as $m) {
            $this->seedMonthBatch('neraca', 'Impor', 2071, $m, 'RILIS', '100.000000');
        }
        foreach ([1, 3] as $m) {
            $this->seedMonthBatch('neraca', 'Impor', 2072, $m, 'RILIS', '200.000000');
        }
        $res3 = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Impor',
            'tahun' => '2072',
            'bulan' => '3',
        ]))->assertStatus(200);
        $this->assertNull($res3->json('summary.ctoc'));
        $this->assertNull($res3->json('summary.ctoc_volume'));
        $this->assertStringContainsString('periode berjalan belum lengkap', (string) $res3->json('period_analysis.growth_reasons.ctoc'));

        // Uji 4: Kedua tahun kehilangan bulan berbeda (2073 hilang Feb, 2074 hilang Mar pada target Apr)
        foreach ([1, 3, 4] as $m) {
            $this->seedMonthBatch('neraca', 'Ekspor', 2073, $m, 'RILIS', '100.000000');
        }
        foreach ([1, 2, 4] as $m) {
            $this->seedMonthBatch('neraca', 'Ekspor', 2074, $m, 'RILIS', '120.000000');
        }
        $res4 = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2074',
            'bulan' => '4',
        ]))->assertStatus(200);
        $this->assertNull($res4->json('summary.ctoc'));
        $this->assertNull($res4->json('summary.ctoc_volume'));
        $this->assertStringContainsString('periode pembanding belum lengkap', (string) $res4->json('period_analysis.growth_reasons.ctoc'));
    }

    public function test_5_real_zero_month_counts_as_valid_period_for_ctoc(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);
        $prevYear = 2075;
        $currYear = 2076;

        // Prev: Jan=100, Feb=0.000000 (batch RILIS nyata!), Mar=100 => Cum=200
        // Curr: Jan=150, Feb=0.000000 (batch RILIS nyata!), Mar=150 => Cum=300 (+50.00%)
        $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, 1, 'RILIS', '100.000000', '50.000000');
        $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, 2, 'RILIS', '0.000000', '0.000000');
        $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, 3, 'RILIS', '100.000000', '50.000000');

        $this->seedMonthBatch('distribusi', 'Ekspor', $currYear, 1, 'RILIS', '150.000000', '60.000000');
        $this->seedMonthBatch('distribusi', 'Ekspor', $currYear, 2, 'RILIS', '0.000000', '0.000000');
        $this->seedMonthBatch('distribusi', 'Ekspor', $currYear, 3, 'RILIS', '150.000000', '60.000000');

        $statSvc = app(StatisticsCalculationService::class);
        $official = $statSvc->getOfficialDashboardMetrics($currYear, 'Ekspor', 'distribusi', ['RILIS']);
        $this->assertEquals(50.0, $official['ctoc']);
        $this->assertEquals(20.0, $official['ctoc_volume']);
        $this->assertNull($official['ctoc_reason']);

        $dashRes = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => (string) $currYear,
            'bulan' => '3',
        ]))->assertStatus(200);
        $this->assertEquals(50.0, $dashRes->json('summary.ctoc'));
        $this->assertEquals(20.0, $dashRes->json('summary.ctoc_volume'));
    }

    public function test_6_filters_by_trade_type_source_dimension_and_role_visibility_do_not_cross_contaminate(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);
        $pegawai = $this->getOrCreateUserWithRole(2);
        $negIds = DB::table('master_negara')->orderBy('negara_id')->limit(2)->pluck('negara_id')->all();
        $negA = (int) ($negIds[0] ?? 1);
        $negB = (int) ($negIds[1] ?? 2);

        $prevYear = 2077;
        $currYear = 2078;

        // Distribusi Ekspor 2077 lengkap Jan-Mar untuk Negara A, namun Negara B hanya Jan-Feb (Mar hanya di Negara A)
        $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, 1, 'RILIS', '100.000000', '100.000000', $negB);
        $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, 2, 'RILIS', '100.000000', '100.000000', $negB);
        $this->seedMonthBatch('distribusi', 'Ekspor', $prevYear, 3, 'RILIS', '100.000000', '100.000000', $negA);

        // 2078: Bulan 3 Ekspor hanya RILIS, sementara bulan 1-2 lengkap di Negara B (Mar 2078 juga Negara B),
        // dan Distribusi Impor 2077 lengkap Jan-Mar sementara Impor 2078 hanya Jan-Feb + Mar berstatus PRIVATE
        foreach ([1, 2, 3] as $m) {
            $this->seedMonthBatch('distribusi', 'Ekspor', $currYear, $m, 'RILIS', '200.000000', '200.000000', $negB);
            $this->seedMonthBatch('distribusi', 'Impor', $prevYear, $m, 'RILIS', '300.000000', '300.000000', $negA);
        }
        $this->seedMonthBatch('distribusi', 'Impor', $currYear, 1, 'RILIS', '450.000000', '450.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', $currYear, 2, 'RILIS', '450.000000', '450.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', $currYear, 3, 'PRIVATE', '450.000000', '450.000000', $negA);

        // Filter Negara B pada Ekspor Mar 2078: Maret 2077 untuk Negara B kosong -> wajib null (tidak boleh ambil Maret Negara A!)
        $resNegB = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => (string) $currYear,
            'bulan' => '3',
            'negara_id' => (string) $negB,
        ]))->assertStatus(200);
        $this->assertNull($resNegB->json('summary.ctoc'));
        $this->assertStringContainsString('periode pembanding belum lengkap', (string) $resNegB->json('period_analysis.growth_reasons.ctoc'));

        // Neraca Ekspor tidak tercampur oleh data Distribusi Ekspor -> harus null
        $resNeraca = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => (string) $currYear,
            'bulan' => '3',
        ]))->assertStatus(200);
        $this->assertNull($resNeraca->json('summary.ctoc'));

        // RBAC Impor Mar 2078: Super Admin melihat bulan 3 PRIVATE (+50%), Pegawai tidak melihat bulan 3 PRIVATE sehingga target jatuh ke Feb (+50% Jan-Feb)!
        // Dan bila Impor 2077 Mar berstatus PRIVATE: bagi Pegawai Mar 2077 kosong -> Pegawai pada Mar 2078 mendapat C-to-C null!
        $this->seedMonthBatch('distribusi', 'Impor', $prevYear, 3, 'PRIVATE', '300.000000', '300.000000', $negA); // hanya untuk uji visibilitas tidak mengubah data RILIS lama
        // Reset ulang bulan 3 Impor 2077 dengan RILIS + PRIVATE terpisah pada tahun terisolasi 2079-2080:
        $this->seedMonthBatch('distribusi', 'Impor', 2079, 1, 'RILIS', '100.000000', '100.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', 2079, 2, 'RILIS', '100.000000', '100.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', 2079, 3, 'PRIVATE', '100.000000', '100.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', 2080, 1, 'RILIS', '150.000000', '150.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', 2080, 2, 'RILIS', '150.000000', '150.000000', $negA);
        $this->seedMonthBatch('distribusi', 'Impor', 2080, 3, 'RILIS', '150.000000', '150.000000', $negA);

        $resPegawaiPrivPrev = $this->actingAs($pegawai)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Impor',
            'tahun' => '2080',
            'bulan' => '3',
        ]))->assertStatus(200);
        $this->assertNull($resPegawaiPrivPrev->json('summary.ctoc'), 'Mar 2079 PRIVATE tersembunyi untuk Pegawai -> C-to-C wajib null.');

        $resAdminPrivPrev = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Impor',
            'tahun' => '2080',
            'bulan' => '3',
        ]))->assertStatus(200);
        $this->assertEquals(50.0, $resAdminPrivPrev->json('summary.ctoc'), 'Super Admin berhak melihat Mar 2079 PRIVATE sehingga C-to-C +50%.');
    }
}
