<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use App\Services\BrsDataProcessingService;
use App\Services\DashboardExcelExportService;
use App\Services\ExcelDistribusiWorkbookService;
use App\Services\StatisticsCalculationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Phase4DuplicationAndTimeSeriesGapTest extends TestCase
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

        $username = 'p4_user_' . $roleId . '_' . uniqid();
        $id = (int) DB::table('users')->insertGetId([
            'name' => 'Phase4 User ' . $roleId,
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

    /**
     * @param array<int, array{tahun:int, bulan:int, nilai:string, berat?:string, hs2?:string}> $rows
     */
    private function seedBatchWithRows(
        string $tipeSumber,
        string $jenisData,
        ?int $periodeTahun,
        ?int $periodeBulan,
        string $status,
        array $rows,
        bool $inTrash = false
    ): int {
        $now = now();
        $batchId = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => 'p4_' . uniqid() . '.xlsx',
            'jenis_data' => ucfirst(strtolower($jenisData)),
            'periode_tahun' => $periodeTahun !== null ? sprintf('%04d', $periodeTahun) : null,
            'periode_bulan' => $periodeBulan !== null ? sprintf('%02d', $periodeBulan) : null,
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
        $hs2 = $hsRow ? (string) $hsRow->hs2 : '15';
        $negaraId = (int) (DB::table('master_negara')->value('negara_id') ?? 1);
        $pelabuhanId = (int) (DB::table('master_pelabuhan')->whereNotNull('un_locode')->value('pelabuhan_id') ?? 1);

        $txTable = strtolower($tipeSumber) === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';
        foreach ($rows as $row) {
            $tStr = sprintf('%04d', (int) $row['tahun']);
            $bStr = sprintf('%02d', (int) $row['bulan']);
            $nilai = $row['nilai'];
            $berat = $row['berat'] ?? '1000.000000';

            $txPayload = [
                'batch_id' => $batchId,
                'hs_id' => $hsId,
                'negara_id' => $negaraId,
                'provinsi_id' => 4,
                'kabkota_id' => 12,
                'pelabuhan_id' => $pelabuhanId,
                'jenis_transaksi' => ucfirst(strtolower($jenisData)),
                'tipe_sumber' => strtolower($tipeSumber),
                'bulan' => $bStr,
                'tahun' => $tStr,
                'berat' => $berat,
                'nilai' => $nilai,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($txTable === 'distribusi_transactions') {
                $txPayload['provorig'] = '1472';
            } else {
                $txPayload['hs_code_raw'] = $hsRow ? $hsRow->hs_code : '15111000';
                $txPayload['hs_desc_raw'] = 'Sawit Uji';
                $txPayload['mapping_status'] = 'mapped';
            }
            DB::table($txTable)->insert($txPayload);
        }

        if (in_array($status, ['RILIS', 'PRIVATE'], true)) {
            app(BrsAggregationService::class)->aggregateBatch($batchId, $status);
        }

        if ($inTrash) {
            DB::table('trash')->insert([
                'batch_id' => $batchId,
                'deleted_by' => 1,
                'deleted_at' => $now,
                'restored_at' => null,
                'data_snapshot' => json_encode(['batch_id' => $batchId]),
            ]);
        }

        return $batchId;
    }

    public function test_conflict_detector_isolates_scopes_detects_multiperiod_and_blocks_trashed_overlap(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);
        $workbookSvc = app(ExcelDistribusiWorkbookService::class);

        // Batch multi-periode Excel Distribusi Ekspor (periode_tahun/bulan NULL di data_batches, isi 2091-01 & 2091-02)
        $multiBatchId = $this->seedBatchWithRows('distribusi', 'Ekspor', null, null, 'RILIS', [
            ['tahun' => 2091, 'bulan' => 1, 'nilai' => '1500000.000000'],
            ['tahun' => 2091, 'bulan' => 2, 'nilai' => '1750000.000000'],
        ]);

        // Scope yang berbeda (Impor atau Neraca Ekspor) TIDAK dianggap duplikat untuk 2091-02
        $this->assertNull($workbookSvc->findConflictingBatchForPeriods('distribusi', 'Impor', [['tahun' => 2091, 'bulan' => 2]]));
        $this->assertNull($workbookSvc->findConflictingBatchForPeriods('neraca', 'Ekspor', [['tahun' => 2091, 'bulan' => 2]]));

        // Scope sama (distribusi Ekspor 2091-02) wajib mendeteksi batch multi-periode walaupun periode_tahun NULL
        $conflict = $workbookSvc->findConflictingBatchForPeriods('distribusi', 'Ekspor', [['tahun' => 2091, 'bulan' => 2]]);
        $this->assertNotNull($conflict);
        $this->assertSame($multiBatchId, (int) $conflict->batch_id);

        // Validasi DBF pada periode 2091-02 wajib mendeteksi is_existing_batch terhadap batch multi-periode walaupun periode_tahun NULL
        $dbfPath = base_path('referensi_bps/ekspor_distribusi/2025/14_Atap_ekspor_2502_POD_based.dbf');
        $this->assertFileExists($dbfPath);
        $brsSvc = app(BrsDataProcessingService::class);
        $processed = $brsSvc->validateAndEnrich($dbfPath, '14_Atap_ekspor_9102_POD_based.dbf', 'distribusi', 'ekspor');
        $detectedYear = (int) ($processed['meta']['tahun'] ?? 0);
        $detectedMonth = (int) ($processed['meta']['bulan'] ?? 0);
        if ($detectedYear !== 2091 || $detectedMonth !== 2) {
            // Parser membaca tahun/bulan langsung dari kolom transaksi DBF (2025-02); uji konflik multi-periode dengan periode aktual DBF
            $existingActive = DB::table('data_batches')
                ->where('tipe_sumber', 'distribusi')
                ->whereRaw('LOWER(jenis_data) = ?', ['ekspor'])
                ->where('periode_tahun', sprintf('%04d', $detectedYear))
                ->where('periode_bulan', sprintf('%02d', $detectedMonth))
                ->pluck('batch_id')
                ->all();
            foreach ($existingActive as $exId) {
                DB::table('trash')->insert([
                    'batch_id' => $exId,
                    'deleted_by' => 1,
                    'deleted_at' => now(),
                    'restored_at' => null,
                    'data_snapshot' => json_encode(['batch_id' => $exId]),
                ]);
            }
            $multiDbfConflictId = $this->seedBatchWithRows('distribusi', 'Ekspor', null, null, 'RILIS', [
                ['tahun' => $detectedYear, 'bulan' => $detectedMonth, 'nilai' => '1500000.000000'],
            ]);
            $processed = $brsSvc->validateAndEnrich($dbfPath, '14_Atap_ekspor_2502_POD_based.dbf', 'distribusi', 'ekspor');
            $this->assertTrue((bool) ($processed['meta']['is_existing_batch'] ?? false));
            $this->assertSame($multiDbfConflictId, (int) ($processed['meta']['existing_batch_id'] ?? 0));
            foreach ($existingActive as $exId) {
                DB::table('trash')->where('batch_id', $exId)->whereNull('restored_at')->delete();
            }
        } else {
            $this->assertTrue((bool) ($processed['meta']['is_existing_batch'] ?? false));
            $this->assertSame($multiBatchId, (int) ($processed['meta']['existing_batch_id'] ?? 0));
        }

        // Coba restore batch multi-periode kedua di Trash yang memiliki bulan bertabrakan (2091-02) -> wajib ditolak 409!
        $trashedMultiId = $this->seedBatchWithRows('distribusi', 'Ekspor', null, null, 'PRIVATE', [
            ['tahun' => 2091, 'bulan' => 2, 'nilai' => '999.000000'],
            ['tahun' => 2091, 'bulan' => 3, 'nilai' => '888.000000'],
        ], true);

        $restoreConflict = $this->actingAs($admin)->postJson(route('manajemen-data.restore', ['batchId' => $trashedMultiId]));
        $restoreConflict->assertStatus(409);
        $this->assertStringContainsString("#{$multiBatchId}", (string) $restoreConflict->json('message'));

        // Neraca preview juga mendeteksi konflik periode aktif secara read-only
        $this->seedBatchWithRows('neraca', 'Ekspor', 2091, 1, 'RILIS', [
            ['tahun' => 2091, 'bulan' => 1, 'nilai' => '2100000.000000'],
        ]);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'sidatex_neraca_dup_') . '.xlsx';
        $this->tempFiles[] = $tmpXlsx;
        $wb = new Spreadsheet();
        $sheet = $wb->getActiveSheet();
        $sheet->setTitle('RawDataEkspor');
        $sheet->fromArray([
            ['BULAN', 'TAHUN', 'PROPINSI', 'HS', 'NEGARA', 'BERAT', 'NILAI', 'PROPASAL'],
            ['01', '2091', '1472', '15111000', '103', 1000, 2500, '1472'],
        ], null, 'A1');
        (new Xlsx($wb))->save($tmpXlsx);

        $uploaded = new UploadedFile($tmpXlsx, 'neraca_dup_2091_01.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $previewRes = $this->actingAs($admin)->post(route('neraca.upload.preview'), [
            'file' => $uploaded,
            'source_type' => 'ekspor',
        ], ['Accept' => 'application/json']);
        $previewRes->assertStatus(200);
        $this->assertTrue((bool) $previewRes->json('preview.conflicting_batch.exists'));
    }

    public function test_dashboard_separates_four_scopes_preserves_real_zero_and_explains_missing_growth_reasons(): void
    {
        $admin = $this->getOrCreateUserWithRole(1);
        $pegawai = $this->getOrCreateUserWithRole(2);

        $year = 2092;
        $prevYear = 2091;

        // Tahun 2091 Distribusi Ekspor: Jan, Feb, Apr (Maret kosong -> gap internal)
        $this->seedBatchWithRows('distribusi', 'Ekspor', $prevYear, 1, 'RILIS', [['tahun' => $prevYear, 'bulan' => 1, 'nilai' => '1000.000000']]);
        $this->seedBatchWithRows('distribusi', 'Ekspor', $prevYear, 2, 'RILIS', [['tahun' => $prevYear, 'bulan' => 2, 'nilai' => '1000.000000']]);
        $this->seedBatchWithRows('distribusi', 'Ekspor', $prevYear, 4, 'RILIS', [['tahun' => $prevYear, 'bulan' => 4, 'nilai' => '1000.000000']]);

        // Tahun 2092 Distribusi Ekspor:
        // - Jan = 2000 (RILIS)
        // - Feb = 0.000000 (RILIS, real zero!)
        // - Mar KOSONG (tidak ada batch -> null!)
        // - Apr = 2500 (PRIVATE -> terlihat Super Admin, tersembunyi untuk Pegawai)
        $this->seedBatchWithRows('distribusi', 'Ekspor', $year, 1, 'RILIS', [['tahun' => $year, 'bulan' => 1, 'nilai' => '2000.000000']]);
        $this->seedBatchWithRows('distribusi', 'Ekspor', $year, 2, 'RILIS', [['tahun' => $year, 'bulan' => 2, 'nilai' => '0.000000', 'berat' => '0.000000']]);
        $this->seedBatchWithRows('distribusi', 'Ekspor', $year, 4, 'PRIVATE', [['tahun' => $year, 'bulan' => 4, 'nilai' => '2500.000000']]);

        // Scope Impor berbeda tidak boleh bercampur (hanya ada di Mei 2092)
        $this->seedBatchWithRows('distribusi', 'Impor', $year, 5, 'RILIS', [['tahun' => $year, 'bulan' => 5, 'nilai' => '900.000000']]);

        // 1. Audit kelengkapan 4 scope terpisah via StatisticsCalculationService
        /** @var StatisticsCalculationService $statSvc */
        $statSvc = app(StatisticsCalculationService::class);
        $scopesAdmin = $statSvc->getAllScopesPeriodSummary($year, ['RILIS', 'PRIVATE']);
        $this->assertSame([1, 2, 4], $scopesAdmin['distribusi_ekspor']['current']['available_months']);
        $this->assertSame('partial', $scopesAdmin['distribusi_ekspor']['current']['quarters'][0]['status']);
        $this->assertSame([5], $scopesAdmin['distribusi_impor']['current']['available_months']);
        $this->assertSame([], $scopesAdmin['neraca_ekspor']['current']['available_months']);

        // RBAC: Pegawai tidak boleh melihat bulan PRIVATE (4) dalam period completeness
        $scopesPegawai = $statSvc->getAllScopesPeriodSummary($year, ['RILIS']);
        $this->assertSame([1, 2], $scopesPegawai['distribusi_ekspor']['current']['available_months']);

        // 2. Super Admin mengakses Dashboard 2092 Distribusi Ekspor (Bulan Mar kosong, Apr terisi)
        $resAdmin = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => (string) $year,
            'periode_mode' => 'bulanan',
        ]));
        $resAdmin->assertStatus(200);

        $monthlyFob = $resAdmin->json('monthly.fobValues');
        // Jan=2000, Feb=0.0 (real zero!), Mar=null (missing!), Apr=2500
        $this->assertEquals(2000.0, $monthlyFob[0]);
        $this->assertSame(0, (int) $monthlyFob[1]);
        $this->assertIsNumeric($monthlyFob[1]);
        $this->assertNull($monthlyFob[2], 'Bulan Maret yang kosong wajib null, bukan 0!');
        $this->assertEquals(2500.0, $monthlyFob[3]);

        // Pivot time-series komoditas juga harus menjaga null vs real zero
        $pivotRow = $resAdmin->json('pivot_bulan_fob.0');
        $this->assertEquals(2000.0, $pivotRow['values'][0]);
        $this->assertIsNumeric($pivotRow['values'][1]);
        $this->assertNull($pivotRow['values'][2], 'Pivot komoditas bulan Maret yang kosong wajib null!');

        // Pertumbuhan MoM, QoQ, C-to-C untuk bulan terakhir (Apr) wajib null karena Maret kosong!
        $this->assertNull($resAdmin->json('summary.mtom'), 'MoM April wajib null karena Maret kosong');
        $this->assertNull($resAdmin->json('summary.qtoq'), 'QoQ Q2 wajib null karena hanya April');
        $this->assertNull($resAdmin->json('summary.ctoc'), 'C-to-C Jan-Apr wajib null karena Maret 2092 kosong!');
        $this->assertEquals(150.0, $resAdmin->json('summary.yony'), 'YoY April vs April 2091 tetap valid (+150%)');

        // Alasan ketidaktersediaan pertumbuhan wajib tampil jelas
        $reasons = $resAdmin->json('period_analysis.growth_reasons');
        $this->assertNotEmpty($reasons['mtom']);
        $this->assertStringContainsString('belum tersedia', strtolower((string) $reasons['mtom']));
        $this->assertNotEmpty($reasons['qtoq']);
        $this->assertNotEmpty($reasons['ctoc']);
        $this->assertStringContainsString('Mar', (string) $reasons['ctoc']);

        // 3. Filter tahun=ALL harus menandai is_partial=true dan memberi catatan lintas tahun
        $resAllYears = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => 'ALL',
            'periode_mode' => 'bulanan',
        ]));
        $resAllYears->assertStatus(200);
        $this->assertTrue((bool) $resAllYears->json('period_analysis.is_partial'));
        $this->assertStringContainsString('Semua Tahun', (string) $resAllYears->json('period_analysis.comparison_note'));

        // 4. Ekspor Excel ts_bulan_fob harus mempertahankan 0 numerik pada Feb (bulan tersedia) dan blank pada Mar (null)
        $tmpExport = tempnam(sys_get_temp_dir(), 'sidatex_p4_xls_') . '.xlsx';
        $this->tempFiles[] = $tmpExport;
        app(DashboardExcelExportService::class)->exportToPath($resAdmin->json(), 'ts_bulan_fob', $tmpExport);

        $exportedWb = IOFactory::load($tmpExport);
        $exportedSheet = $exportedWb->getActiveSheet();
        // Header row 6, data row 7: col C=Jan(3), D=Feb(4), E=Mar(5)
        $this->assertEquals(2000.0, (float) $exportedSheet->getCell('C7')->getValue());
        $this->assertSame(0.0, (float) $exportedSheet->getCell('D7')->getValue());
        $this->assertSame('—', $exportedSheet->getCell('E7')->getValue(), 'Sel Maret pada Excel wajib berpenanda tidak tersedia (—), bukan 0!');

        // 5. Pegawai pada tahun 2092 Distribusi Ekspor hanya melihat Jan & Feb (Apr PRIVATE tersembunyi)
        $resPegawai = $this->actingAs($pegawai)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Ekspor',
            'tahun' => (string) $year,
            'periode_mode' => 'bulanan',
        ]));
        $resPegawai->assertStatus(200);
        $this->assertNull($resPegawai->json('monthly.fobValues.3'), 'April PRIVATE tidak boleh terlihat Pegawai!');
        $this->assertSame([1, 2], $resPegawai->json('period_completeness.current.available_months'));
    }
}
