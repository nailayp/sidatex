<?php

namespace App\Services;

use App\Support\PeriodYearHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Service analitik terpusat Dashboard Tunggal SIDATEX.
 * Menghasilkan payload 4 tab (Overview, Tabulasi Komoditas, Detail Wilayah/Peta, dan Neraca Perdagangan)
 * sebagai Single Source of Truth untuk endpoint JSON, ekspor PDF, dan ekspor Excel.
 */
class DashboardAnalyticsService
{
    public function __construct(
        protected StatisticsCalculationService $statService,
        protected ?HsMigasClassifier $migasClassifier = null
    ) {
        $this->migasClassifier = $migasClassifier ?? app(HsMigasClassifier::class);
    }

    /**
     * Ringkasan metodologi Distribusi vs Neraca dan statistik jumlah batch aktif
     * untuk kartu ikhtisar pada halaman awal Dashboard.
     *
     * @param array<int, string> $allowedStatuses
     * @return array<string, mixed>
     */
    public function getIndexOverviewData(array $allowedStatuses, bool $canViewPrivate): array
    {
        $distribusiSummary = $this->summarizeMethodologySource('distribusi_transactions', 'distribusi', $allowedStatuses);
        $neracaSummary = $this->summarizeMethodologySource('neraca_transactions', 'neraca', $allowedStatuses);

        $activeBatchQuery = function (string $source) {
            $query = DB::table('data_batches')->where('tipe_sumber', $source);
            $this->applyNotTrashedScope($query, 'batch_id');

            return $query;
        };

        $distRilis = $activeBatchQuery('distribusi')->where('status', 'RILIS')->count();
        $neracaRilis = $activeBatchQuery('neraca')->where('status', 'RILIS')->count();

        if ($canViewPrivate) {
            $batchStats = [
                'distribusi_total' => $activeBatchQuery('distribusi')->whereIn('status', $allowedStatuses)->count(),
                'distribusi_rilis' => $distRilis,
                'distribusi_private' => $activeBatchQuery('distribusi')->where('status', 'PRIVATE')->count(),
                'neraca_total' => $activeBatchQuery('neraca')->whereIn('status', $allowedStatuses)->count(),
                'neraca_rilis' => $neracaRilis,
                'neraca_private' => $activeBatchQuery('neraca')->where('status', 'PRIVATE')->count(),
            ];
        } else {
            // Pegawai (Role 2) tidak boleh menerima metadata jumlah batch PRIVATE/Trash
            $batchStats = [
                'distribusi_total' => $distRilis,
                'distribusi_rilis' => $distRilis,
                'distribusi_private' => 0,
                'neraca_total' => $neracaRilis,
                'neraca_rilis' => $neracaRilis,
                'neraca_private' => 0,
            ];
        }

        return [
            'distribusiSummary' => $distribusiSummary,
            'neracaSummary' => $neracaSummary,
            'batchStats' => $batchStats,
        ];
    }

    private function summarizeMethodologySource(string $txTable, string $tipeSumber, array $allowedStatuses)
    {
        return $this->newActiveTransactionQuery($txTable, $tipeSumber, $allowedStatuses)
            ->select(
                't.jenis_transaksi',
                DB::raw('COUNT(*) as total_records'),
                DB::raw('SUM(t.nilai) as total_nilai'),
                DB::raw('SUM(t.berat) as total_berat'),
                DB::raw('MAX(t.tahun) as max_tahun'),
                DB::raw('MAX(t.bulan) as max_bulan')
            )
            ->groupBy('t.jenis_transaksi')
            ->get()
            ->keyBy('jenis_transaksi');
    }

    private function applyNotTrashedScope($query, string $batchIdColumn = 't.batch_id'): void
    {
        $query->whereNotIn($batchIdColumn, function ($sub) {
            $sub->select('batch_id')->from('trash')->whereNull('restored_at');
        });
    }

    private function newActiveTransactionQuery(string $txTable, string $tipeSumber, array $allowedStatuses)
    {
        $query = DB::table($txTable . ' as t')
            ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
            ->whereIn('b.status', $allowedStatuses)
            ->where('t.tipe_sumber', $tipeSumber)
            ->where('b.tipe_sumber', $tipeSumber);

        $this->applyNotTrashedScope($query, 't.batch_id');

        return $query;
    }

    private function applyDimensionFilters($query, Request $request, string $tipeSumber, bool $forMts = false): void
    {
        $prefix = $forMts ? 'mts' : 't';

        if ($request->filled('komoditi') && $request->komoditi !== 'ALL') {
            $this->applyKomoditiFilter($query, (string) $request->komoditi, $tipeSumber, $forMts);
        }
        if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
            $query->where("{$prefix}.negara_id", (int) $request->negara_id);
        }
        if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
            $query->where("{$prefix}.pelabuhan_id", (int) $request->pelabuhan_id);
        }
        if ($request->filled('migas') && $request->migas !== 'ALL') {
            $this->migasClassifier->applyFilter($query, (string) $request->migas, 'h');
        }
    }

    /**
     * Kompilasi Data Terintegrasi Dashboard (Single Source of Truth untuk UI JSON, PDF Grafik, & Excel Tabel).
     *
     * @return array<string, mixed>
     */
    public function compilePayload(Request $request, $user, bool $fullTables = false): array
    {
        $tipeSumber = strtolower((string) $request->input('tipe_sumber', 'distribusi'));
        if (!in_array($tipeSumber, ['distribusi', 'neraca'], true)) {
            $tipeSumber = 'distribusi';
        }

        $jenis = $request->input('jenis', 'Ekspor');
        if (!in_array($jenis, ['Ekspor', 'Impor', 'Neraca', 'ALL'], true)) {
            $jenis = 'Ekspor';
        }

        $allowedStatuses = $this->statService->getAllowedStatusesForUser($user);
        $canViewPrivate = in_array('PRIVATE', $allowedStatuses, true);

        $periodeMode = strtolower(trim((string) $request->input('periode_mode', '')));
        if (!in_array($periodeMode, ['bulanan', 'triwulanan', 'tahunan'], true)) {
            $hasTriwulanReq = $request->filled('triwulan') && $request->triwulan !== 'ALL';
            $hasBulanReq = $request->filled('bulan') && $request->bulan !== 'ALL';
            $periodeMode = ($hasTriwulanReq && !$hasBulanReq) ? 'triwulanan' : 'bulanan';
        }

        $selectedTahun = PeriodYearHelper::normalizeYearParam($request->input('tahun'));
        $selectedBulan = ($request->filled('bulan') && $request->bulan !== 'ALL' && (int) $request->bulan >= 1 && (int) $request->bulan <= 12)
            ? (int) $request->bulan
            : null;
        $selectedTriwulan = $this->parseQuarterNumber($request->input('triwulan'));

        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';

        // Query dasar transaksi aktif
        $baseQuery = $this->newActiveTransactionQuery($txTable, $tipeSumber, $allowedStatuses)
            ->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id')
            ->leftJoin('master_negara as n', 't.negara_id', '=', 'n.negara_id')
            ->leftJoin('master_kabkota as k', 't.kabkota_id', '=', 'k.kabkota_id')
            ->leftJoin('master_pelabuhan as p', 't.pelabuhan_id', '=', 'p.pelabuhan_id');

        // Filter Tahun (kode VARCHAR(4))
        if ($selectedTahun !== null) {
            $baseQuery->where('t.tahun', sprintf('%04d', $selectedTahun));
        }

        // Pada mode triwulanan, bila triwulan belum dipilih eksplisit dan tidak ada filter bulan, gunakan triwulan terakhir yang memiliki data
        $activeJenisForScope = ($jenis === 'Neraca' || $jenis === 'ALL') ? 'Ekspor' : $jenis;
        if ($periodeMode === 'triwulanan' && $selectedTriwulan === null) {
            $maxBulanInScope = (clone $baseQuery)
                ->where('t.jenis_transaksi', $activeJenisForScope)
                ->max('t.bulan');
            if ($maxBulanInScope !== null) {
                $selectedTriwulan = (int) ceil(((int) $maxBulanInScope) / 3);
            }
        }

        // Terapkan filter bulan/triwulan sesuai periode_mode (tidak mencampur mode bulanan & triwulanan)
        if ($periodeMode === 'bulanan') {
            if ($selectedBulan !== null) {
                $baseQuery->where('t.bulan', sprintf('%02d', $selectedBulan));
            } elseif ($selectedTriwulan !== null) {
                $baseQuery->whereIn('t.bulan', $this->quarterMonthCodes($selectedTriwulan));
            }
        } elseif ($periodeMode === 'triwulanan' && $selectedTriwulan !== null) {
            $baseQuery->whereIn('t.bulan', $this->quarterMonthCodes($selectedTriwulan));
        }
        // Mode 'tahunan': akumulasi seluruh bulan pada tahun terpilih (abaikan bulan/triwulan)

        // Filter Provinsi (opsional jika diberikan)
        if ($request->filled('provinsi_id') && $request->provinsi_id !== 'ALL') {
            $baseQuery->where('t.provinsi_id', (int) $request->provinsi_id);
        }

        // Filter Wilayah Kab/Kota
        if ($request->filled('kabkota_id') && $request->kabkota_id !== 'ALL') {
            $baseQuery->where('t.kabkota_id', (int) $request->kabkota_id);
        }

        // Filter Komoditas, Negara Mitra, Pelabuhan, dan Kategori Migas / Non-Migas
        $this->applyDimensionFilters($baseQuery, $request, $tipeSumber, false);

        // ─────────────────────────────────────────────────────────────────
        // KOMPILASI DATA SPESIFIK TRANSAKSI (Default: Ekspor atau Impor)
        // ─────────────────────────────────────────────────────────────────
        $activeJenis = ($jenis === 'Neraca' || $jenis === 'ALL') ? 'Ekspor' : $jenis;
        $query = (clone $baseQuery)->where('t.jenis_transaksi', $activeJenis);

        // 1. KPI Ringkasan Utama Tab 1
        $totalFob = (float) (clone $query)->sum('t.nilai');
        $totalNetto = (float) (clone $query)->sum('t.berat');
        $totalRows = (int) (clone $query)->count();
        $avgPerTransaksi = $totalRows > 0 ? round($totalFob / $totalRows, 2) : 0;
        $totalNegara = (int) (clone $query)->distinct()->count('t.negara_id');
        $totalKomoditi = (int) (clone $query)->distinct()->count('t.hs_id');

        // Nilai & Berat Migas vs Non-Migas (konsisten dengan master_hs.oilgrp_code non-placeholder)
        $migasSqlCond = $this->migasClassifier->migasSqlCondition('h');
        $nonMigasSqlCond = $this->migasClassifier->nonMigasSqlCondition('h');
        $migasAgg = (clone $query)
            ->select(
                DB::raw("SUM(CASE WHEN {$migasSqlCond} THEN t.nilai ELSE 0 END) as migas_fob"),
                DB::raw("SUM(CASE WHEN {$nonMigasSqlCond} THEN t.nilai ELSE 0 END) as non_migas_fob"),
                DB::raw("SUM(CASE WHEN {$migasSqlCond} THEN t.berat ELSE 0 END) as migas_netto"),
                DB::raw("SUM(CASE WHEN {$nonMigasSqlCond} THEN t.berat ELSE 0 END) as non_migas_netto")
            )
            ->first();
        $migasFob = (float) ($migasAgg->migas_fob ?? 0);
        $nonMigasFob = (float) ($migasAgg->non_migas_fob ?? 0);
        $migasNetto = (float) ($migasAgg->migas_netto ?? 0);
        $nonMigasNetto = (float) ($migasAgg->non_migas_netto ?? 0);

        // 2. Agregasi Kronologis Bulanan (1-12)
        // Bedakan "bulan belum tersedia di sistem / di luar filter periode" (null)
        // vs "bulan tersedia namun bernilai 0 akibat filter dimensi" (0.0).
        $scopeMonthsQuery = $this->newActiveTransactionQuery($txTable, $tipeSumber, $allowedStatuses)
            ->where('t.jenis_transaksi', $activeJenis);
        if ($selectedTahun !== null) {
            $scopeMonthsQuery->where('t.tahun', sprintf('%04d', $selectedTahun));
        }
        $scopeExistingMonths = array_fill(1, 12, false);
        foreach ($scopeMonthsQuery->distinct()->pluck('t.bulan') as $bCode) {
            $mInt = (int) $bCode;
            if ($mInt >= 1 && $mInt <= 12) {
                $scopeExistingMonths[$mInt] = true;
            }
        }

        $allowedPeriodMonths = range(1, 12);
        if ($periodeMode === 'bulanan') {
            if ($selectedBulan !== null) {
                $allowedPeriodMonths = [$selectedBulan];
            } elseif ($selectedTriwulan !== null) {
                $allowedPeriodMonths = array_map('intval', $this->quarterMonthCodes($selectedTriwulan));
            }
        } elseif ($periodeMode === 'triwulanan' && $selectedTriwulan !== null) {
            $allowedPeriodMonths = array_map('intval', $this->quarterMonthCodes($selectedTriwulan));
        }

        $namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $bulanAgg = (clone $query)
            ->select(
                't.bulan',
                DB::raw('SUM(t.nilai) as fob'),
                DB::raw('SUM(t.berat) as netto'),
                DB::raw("SUM(CASE WHEN {$migasSqlCond} THEN t.nilai ELSE 0 END) as migas_fob"),
                DB::raw("SUM(CASE WHEN {$nonMigasSqlCond} THEN t.nilai ELSE 0 END) as non_migas_fob"),
                DB::raw("SUM(CASE WHEN {$migasSqlCond} THEN t.berat ELSE 0 END) as migas_netto"),
                DB::raw("SUM(CASE WHEN {$nonMigasSqlCond} THEN t.berat ELSE 0 END) as non_migas_netto")
            )
            ->groupBy('t.bulan')
            ->orderBy('t.bulan')
            ->get()
            ->keyBy(fn ($row) => (int) $row->bulan);

        $monthlyChronological = [
            'labels' => [],
            'availableMonths' => [],
            'fobValues' => [],
            'nettoValues' => [],
            'migasFob' => [],
            'nonMigasFob' => [],
            'migasNetto' => [],
            'nonMigasNetto' => []
        ];

        for ($m = 1; $m <= 12; $m++) {
            $monthlyChronological['labels'][] = $namaBulan[$m];
            $row = $bulanAgg->get($m);
            $isAvailable = (($scopeExistingMonths[$m] ?? false) && in_array($m, $allowedPeriodMonths, true)) || $row !== null;
            $monthlyChronological['availableMonths'][] = $isAvailable;
            if (!$isAvailable) {
                $monthlyChronological['fobValues'][] = null;
                $monthlyChronological['nettoValues'][] = null;
                $monthlyChronological['migasFob'][] = null;
                $monthlyChronological['nonMigasFob'][] = null;
                $monthlyChronological['migasNetto'][] = null;
                $monthlyChronological['nonMigasNetto'][] = null;
                continue;
            }
            $monthlyChronological['fobValues'][] = $row ? (float) $row->fob : 0.0;
            $monthlyChronological['nettoValues'][] = $row ? (float) $row->netto : 0.0;
            $monthlyChronological['migasFob'][] = $row ? (float) $row->migas_fob : 0.0;
            $monthlyChronological['nonMigasFob'][] = $row ? (float) $row->non_migas_fob : 0.0;
            $monthlyChronological['migasNetto'][] = $row ? (float) $row->migas_netto : 0.0;
            $monthlyChronological['nonMigasNetto'][] = $row ? (float) $row->non_migas_netto : 0.0;
        }

        // 3. Agregasi Triwulanan (Q1 - Q4)
        $sumQuarterSeries = static function (array $vals, array $avail, int $offset): ?float {
            $hasAny = false;
            $sum = 0.0;
            for ($i = $offset; $i < $offset + 3; $i++) {
                if (!empty($avail[$i]) && $vals[$i] !== null) {
                    $hasAny = true;
                    $sum += (float) $vals[$i];
                }
            }
            return $hasAny ? $sum : null;
        };

        $availMonths = $monthlyChronological['availableMonths'];
        $quarterMonthCounts = [];
        $availableQuarters = [];
        for ($qIdx = 0; $qIdx < 4; $qIdx++) {
            $cnt = 0;
            for ($i = $qIdx * 3; $i < ($qIdx + 1) * 3; $i++) {
                if (!empty($availMonths[$i])) {
                    $cnt++;
                }
            }
            $quarterMonthCounts[] = $cnt;
            $availableQuarters[] = $cnt > 0;
        }

        $quarterlyChronological = [
            'labels' => ['Triwulan I (Jan-Mar)', 'Triwulan II (Apr-Jun)', 'Triwulan III (Jul-Sep)', 'Triwulan IV (Okt-Des)'],
            'availableQuarters' => $availableQuarters,
            'quarterMonthCounts' => $quarterMonthCounts,
            'fobValues' => [
                $sumQuarterSeries($monthlyChronological['fobValues'], $availMonths, 0),
                $sumQuarterSeries($monthlyChronological['fobValues'], $availMonths, 3),
                $sumQuarterSeries($monthlyChronological['fobValues'], $availMonths, 6),
                $sumQuarterSeries($monthlyChronological['fobValues'], $availMonths, 9),
            ],
            'nettoValues' => [
                $sumQuarterSeries($monthlyChronological['nettoValues'], $availMonths, 0),
                $sumQuarterSeries($monthlyChronological['nettoValues'], $availMonths, 3),
                $sumQuarterSeries($monthlyChronological['nettoValues'], $availMonths, 6),
                $sumQuarterSeries($monthlyChronological['nettoValues'], $availMonths, 9),
            ],
            'migasFob' => [
                $sumQuarterSeries($monthlyChronological['migasFob'], $availMonths, 0),
                $sumQuarterSeries($monthlyChronological['migasFob'], $availMonths, 3),
                $sumQuarterSeries($monthlyChronological['migasFob'], $availMonths, 6),
                $sumQuarterSeries($monthlyChronological['migasFob'], $availMonths, 9),
            ],
            'nonMigasFob' => [
                $sumQuarterSeries($monthlyChronological['nonMigasFob'], $availMonths, 0),
                $sumQuarterSeries($monthlyChronological['nonMigasFob'], $availMonths, 3),
                $sumQuarterSeries($monthlyChronological['nonMigasFob'], $availMonths, 6),
                $sumQuarterSeries($monthlyChronological['nonMigasFob'], $availMonths, 9),
            ],
            'migasNetto' => [
                $sumQuarterSeries($monthlyChronological['migasNetto'], $availMonths, 0),
                $sumQuarterSeries($monthlyChronological['migasNetto'], $availMonths, 3),
                $sumQuarterSeries($monthlyChronological['migasNetto'], $availMonths, 6),
                $sumQuarterSeries($monthlyChronological['migasNetto'], $availMonths, 9),
            ],
            'nonMigasNetto' => [
                $sumQuarterSeries($monthlyChronological['nonMigasNetto'], $availMonths, 0),
                $sumQuarterSeries($monthlyChronological['nonMigasNetto'], $availMonths, 3),
                $sumQuarterSeries($monthlyChronological['nonMigasNetto'], $availMonths, 6),
                $sumQuarterSeries($monthlyChronological['nonMigasNetto'], $availMonths, 9),
            ],
        ];

        // 4. Top Komoditas Unggulan
        $komoditiItemSql = $tipeSumber === 'neraca'
            ? "COALESCE(h.hs2_desc, h.hs_desc, t.hs_desc_raw, 'Lain-lain') as item"
            : "COALESCE(h.hs2_desc, h.hs_desc, 'Lain-lain') as item";
        $topKomoditiQuery = (clone $query)
            ->select(
                DB::raw($komoditiItemSql),
                DB::raw('SUM(t.nilai) as fob'),
                DB::raw('SUM(t.berat) as netto')
            )
            ->groupBy('item')
            ->orderByDesc('fob');
        if (!$fullTables) {
            $topKomoditiQuery->limit(10);
        }
        $topKomoditi = $topKomoditiQuery->get();

        // 5. Top Negara Mitra
        $topNegaraQuery = (clone $query)
            ->select(
                DB::raw("COALESCE(n.nama_negara, 'Lainnya') as item"),
                DB::raw('SUM(t.nilai) as fob'),
                DB::raw('SUM(t.berat) as netto')
            )
            ->groupBy('item')
            ->orderByDesc('fob');
        if (!$fullTables) {
            $topNegaraQuery->limit(10);
        }
        $topNegara = $topNegaraQuery->get();

        // 6. Top Pelabuhan Muat/Bongkar
        $topPelabuhanQuery = (clone $query)
            ->select(
                DB::raw("COALESCE(p.nama_pelabuhan, 'Lainnya') as item"),
                DB::raw('SUM(t.nilai) as fob'),
                DB::raw('SUM(t.berat) as netto')
            )
            ->groupBy('item')
            ->orderByDesc('fob');
        if (!$fullTables) {
            $topPelabuhanQuery->limit(10);
        }
        $topPelabuhan = $topPelabuhanQuery->get();

        // 7. Distribusi per Kabupaten/Kota Riau (Peta Leaflet & Bar Chart)
        $kabkotaDistribusi = (clone $query)
            ->select(
                DB::raw("COALESCE(k.nama_kabkota, 'Daerah Lain') as kabkota"),
                DB::raw('SUM(t.nilai) as fob'),
                DB::raw('SUM(t.berat) as netto')
            )
            ->groupBy('kabkota')
            ->orderByDesc('fob')
            ->get();

        // 8. Tabulasi Time Series Komoditas (Tab 2: Bulanan & Triwulanan)
        $topCommoditiesQuery = (clone $query)
            ->select('h.hs2_desc as item', DB::raw('SUM(t.nilai) as total_fob'), DB::raw('SUM(t.berat) as total_netto'))
            ->whereNotNull('h.hs2_desc')
            ->groupBy('h.hs2_desc')
            ->orderByDesc('total_fob');
        if (!$fullTables) {
            $topCommoditiesQuery->limit(15);
        }
        $topCommodities = $topCommoditiesQuery->get();

        // Sekali query agregasi per (hs2_desc, bulan) untuk seluruh komoditas agar ekspor penuh bebas N+1
        $commMonthlyAll = (clone $query)
            ->whereNotNull('h.hs2_desc')
            ->select('h.hs2_desc', 't.bulan', DB::raw('SUM(t.nilai) as fob'), DB::raw('SUM(t.berat) as netto'))
            ->groupBy('h.hs2_desc', 't.bulan')
            ->get()
            ->groupBy('hs2_desc')
            ->map(fn ($grp) => $grp->keyBy(fn ($row) => (int) $row->bulan));

        $pivotBulanFob = [];
        $pivotBulanNetto = [];
        $pivotTriwulanFob = [];
        $pivotTriwulanNetto = [];

        foreach ($topCommodities as $commObj) {
            $comm = $commObj->item;
            $rowMonthsFob = [];
            $rowMonthsNetto = [];
            $rowQuartersFob = [null, null, null, null];
            $rowQuartersNetto = [null, null, null, null];

            $commData = $commMonthlyAll->get($comm, collect());

            $momGrowth = null;
            $latestCommMonth = null;

            for ($m = 1; $m <= 12; $m++) {
                $isMonthAvailable = !empty($availMonths[$m - 1]);
                if (!$isMonthAvailable) {
                    $rowMonthsFob[] = null;
                    $rowMonthsNetto[] = null;
                    continue;
                }

                $fobVal = $commData->has($m) ? (float) $commData->get($m)->fob : 0.0;
                $nettoVal = $commData->has($m) ? (float) $commData->get($m)->netto : 0.0;
                $rowMonthsFob[] = $fobVal;
                $rowMonthsNetto[] = $nettoVal;

                $qIdx = (int) floor(($m - 1) / 3);
                $rowQuartersFob[$qIdx] = ($rowQuartersFob[$qIdx] ?? 0.0) + $fobVal;
                $rowQuartersNetto[$qIdx] = ($rowQuartersNetto[$qIdx] ?? 0.0) + $nettoVal;

                if ($commData->has($m) && $fobVal > 0) {
                    $latestCommMonth = $m;
                }
            }

            // Hitung MoM komoditas HANYA terhadap bulan tepat sebelumnya ($latestCommMonth - 1)
            if ($latestCommMonth !== null && $latestCommMonth > 1 && $commData->has($latestCommMonth - 1)) {
                $currStr = bcadd((string) $commData->get($latestCommMonth)->fob, '0', 6);
                $prevStr = bcadd((string) $commData->get($latestCommMonth - 1)->fob, '0', 6);
                $momGrowth = $this->statService->calcBpsGrowth($currStr, $prevStr);
            }

            $pivotBulanFob[] = [
                'komoditi' => $comm,
                'values' => $rowMonthsFob,
                'total' => array_sum(array_map(fn ($v) => $v ?? 0.0, $rowMonthsFob)),
                'mom_growth' => $momGrowth
            ];

            $pivotBulanNetto[] = [
                'komoditi' => $comm,
                'values' => $rowMonthsNetto,
                'total' => array_sum(array_map(fn ($v) => $v ?? 0.0, $rowMonthsNetto))
            ];

            $pivotTriwulanFob[] = [
                'komoditi' => $comm,
                'values' => $rowQuartersFob,
                'total' => array_sum(array_map(fn ($v) => $v ?? 0.0, $rowQuartersFob))
            ];

            $pivotTriwulanNetto[] = [
                'komoditi' => $comm,
                'values' => $rowQuartersNetto,
                'total' => array_sum(array_map(fn ($v) => $v ?? 0.0, $rowQuartersNetto))
            ];
        }

        // 9. Tabel Analisis Pertumbuhan (Tab 3: MoM & QoQ sesuai metodologi BPS dan Kebijakan B)
        $growthMomTable = [];
        $runningCumulativeMom = '0.000000';
        for ($m = 1; $m <= 12; $m++) {
            $currRow = $bulanAgg->get($m);
            $isMonthAvail = !empty($availMonths[$m - 1]);
            if ($isMonthAvail && $currRow !== null) {
                $valStr = bcadd((string) $currRow->fob, '0', 6);
                $runningCumulativeMom = bcadd($runningCumulativeMom, $valStr, 6);
                // MoM wajib membandingkan terhadap bulan tepat sebelumnya ($m - 1), bukan bulan non-nol terpisah
                $prevRow = ($m > 1) ? $bulanAgg->get($m - 1) : null;
                $prevStr = $prevRow ? bcadd((string) $prevRow->fob, '0', 6) : null;
                $growthPct = ($prevStr !== null && bccomp($prevStr, '0', 6) > 0)
                    ? $this->statService->calcBpsGrowth($valStr, $prevStr)
                    : null;

                $momReason = null;
                if ($growthPct === null) {
                    if ($m === 1) {
                        $momReason = 'Bulan awal tahun kalender pada seri tabel tahun berjalan';
                    } elseif ($prevRow === null) {
                        $momReason = "Bulan pembanding ({$namaBulan[$m - 1]}) belum tersedia";
                    } else {
                        $momReason = "Nilai bulan pembanding ({$namaBulan[$m - 1]}) bernilai nol";
                    }
                }

                $growthMomTable[] = [
                    'periode' => $namaBulan[$m],
                    'nilai' => (float) $valStr,
                    'growth' => $growthPct,
                    'growth_reason' => $momReason,
                    'kumulatif' => (float) $runningCumulativeMom
                ];
            }
        }

        // QoQ (Kebijakan B): Valid HANYA jika triwulan berjalan DAN triwulan tepat sebelumnya sama-sama lengkap 3 bulan
        $quarterComplete = [];
        $quarterHasAny = [];
        $quarterSumStr = [];
        for ($qIdx = 0; $qIdx < 4; $qIdx++) {
            $qStart = ($qIdx * 3) + 1;
            $qEnd = $qStart + 2;
            $isFull = true;
            $hasAnyMonth = false;
            $qSum = '0.000000';
            for ($mm = $qStart; $mm <= $qEnd; $mm++) {
                $mRow = $bulanAgg->get($mm);
                if ($mRow === null || empty($availMonths[$mm - 1])) {
                    $isFull = false;
                } else {
                    $hasAnyMonth = true;
                    $qSum = bcadd($qSum, bcadd((string) $mRow->fob, '0', 6), 6);
                }
            }
            $quarterComplete[$qIdx] = $isFull;
            $quarterHasAny[$qIdx] = $hasAnyMonth;
            $quarterSumStr[$qIdx] = $qSum;
        }

        $growthQoqTable = [];
        $runningCumulativeQoq = '0.000000';
        foreach ($quarterlyChronological['labels'] as $idx => $label) {
            if (!empty($quarterHasAny[$idx])) {
                $qStr = $quarterSumStr[$idx];
                $runningCumulativeQoq = bcadd($runningCumulativeQoq, $qStr, 6);
                $qGrowth = ($idx > 0 && $quarterComplete[$idx] && $quarterComplete[$idx - 1])
                    ? $this->statService->calcBpsGrowth($qStr, $quarterSumStr[$idx - 1])
                    : null;

                $qoqReason = null;
                if ($qGrowth === null) {
                    if ($idx === 0) {
                        $qoqReason = 'Triwulan I merupakan periode awal pada tabel tahun berjalan';
                    } elseif (!$quarterComplete[$idx]) {
                        $qoqReason = 'Triwulan berjalan belum lengkap 3 bulan penuh';
                    } elseif (!$quarterComplete[$idx - 1]) {
                        $qoqReason = 'Triwulan pembanding sebelumnya belum lengkap 3 bulan penuh';
                    } else {
                        $qoqReason = 'Nilai triwulan pembanding bernilai nol';
                    }
                }

                $growthQoqTable[] = [
                    'periode' => $label,
                    'nilai' => (float) $qStr,
                    'growth' => $qGrowth,
                    'growth_reason' => $qoqReason,
                    'kumulatif' => (float) $runningCumulativeQoq
                ];
            }
        }

        // 10. Data Neraca Perdagangan Terintegrasi (Tab 4: Trade Balance)
        $eksporQuery = (clone $baseQuery)->where('t.jenis_transaksi', 'Ekspor');
        $imporQuery = (clone $baseQuery)->where('t.jenis_transaksi', 'Impor');

        $totalEksporFob = (float) (clone $eksporQuery)->sum('t.nilai');
        $totalImporCif = (float) (clone $imporQuery)->sum('t.nilai');

        $hasEkspor = $totalEksporFob > 0;
        $hasImpor = $totalImporCif > 0;
        $hasCompleteTradeBalance = ($hasEkspor && $hasImpor);

        $netTrade = $hasCompleteTradeBalance ? ($totalEksporFob - $totalImporCif) : null;
        if ($hasCompleteTradeBalance) {
            $tradeStatus = $netTrade > 0 ? 'Surplus' : ($netTrade < 0 ? 'Defisit' : 'Seimbang');
        } else {
            if ($hasEkspor && !$hasImpor) {
                $tradeStatus = 'Data Impor Belum Tersedia';
            } elseif (!$hasEkspor && $hasImpor) {
                $tradeStatus = 'Data Ekspor Belum Tersedia';
            } else {
                $tradeStatus = 'Data Belum Tersedia';
            }
        }

        // Breakdown Neraca Bulanan (Ekspor vs Impor per bulan)
        $eksporMonthlyAgg = (clone $eksporQuery)
            ->select('t.bulan', DB::raw('SUM(t.nilai) as nilai'))
            ->groupBy('t.bulan')
            ->pluck('nilai', 'bulan')
            ->mapWithKeys(fn ($val, $key) => [(int) $key => $val]);

        $imporMonthlyAgg = (clone $imporQuery)
            ->select('t.bulan', DB::raw('SUM(t.nilai) as nilai'))
            ->groupBy('t.bulan')
            ->pluck('nilai', 'bulan')
            ->mapWithKeys(fn ($val, $key) => [(int) $key => $val]);

        $monthlyTradeBalance = [];
        $runningBalanceStr = '0.000000';
        for ($m = 1; $m <= 12; $m++) {
            $hasE = $eksporMonthlyAgg->has($m);
            $hasI = $imporMonthlyAgg->has($m);
            $eStr = $hasE ? bcadd((string) $eksporMonthlyAgg[$m], '0', 6) : '0.000000';
            $iStr = $hasI ? bcadd((string) $imporMonthlyAgg[$m], '0', 6) : '0.000000';

            if ($hasE || $hasI) {
                // Perlindungan single-sided NULL: neraca bulanan hanya dihitung bila Ekspor & Impor keduanya tersedia
                $isCompleteMonth = ($hasE && $hasI);
                $bal = null;
                $kumulatif = null;

                if ($isCompleteMonth) {
                    $balStr = bcsub($eStr, $iStr, 6);
                    $runningBalanceStr = bcadd($runningBalanceStr, $balStr, 6);
                    $bal = (float) $balStr;
                    $kumulatif = (float) $runningBalanceStr;
                    $mStatus = bccomp($balStr, '0', 6) > 0
                        ? 'Surplus'
                        : (bccomp($balStr, '0', 6) < 0 ? 'Defisit' : 'Seimbang');
                } else {
                    $mStatus = $hasE ? 'Data Impor Belum Tersedia' : 'Data Ekspor Belum Tersedia';
                }

                $monthlyTradeBalance[] = [
                    'bulan' => $m,
                    'nama_bulan' => $namaBulan[$m],
                    'ekspor' => $hasE ? (float) $eStr : null,
                    'impor' => $hasI ? (float) $iStr : null,
                    'neraca' => $bal,
                    'status' => $mStatus,
                    'has_complete' => $isCompleteMonth,
                    'kumulatif' => $kumulatif
                ];
            }
        }

        // Metadata Periode Kumulatif & Deteksi Asimetri Ekspor vs Impor (Remediasi F-03)
        $isCumulativeFilter = (!$request->filled('bulan') || $request->bulan === 'ALL') &&
                              (!$request->filled('triwulan') || $request->triwulan === 'ALL');

        $eksporMonthsWithData = [];
        foreach ($eksporMonthlyAgg as $mVal => $val) {
            if (bccomp(bcadd((string) $val, '0', 6), '0', 6) > 0) {
                $eksporMonthsWithData[] = (int) $mVal;
            }
        }
        $imporMonthsWithData = [];
        foreach ($imporMonthlyAgg as $mVal => $val) {
            if (bccomp(bcadd((string) $val, '0', 6), '0', 6) > 0) {
                $imporMonthsWithData[] = (int) $mVal;
            }
        }

        $maxEksporMonth = !empty($eksporMonthsWithData) ? max($eksporMonthsWithData) : null;
        $maxImporMonth = !empty($imporMonthsWithData) ? max($imporMonthsWithData) : null;

        $isAsymmetricCumulative = false;
        if ($isCumulativeFilter && $maxEksporMonth !== null && $maxImporMonth !== null) {
            $isAsymmetricCumulative = ($maxEksporMonth !== $maxImporMonth);
        }

        // Metrik pertumbuhan M-to-M, Q-to-Q, Y-on-Y (FOB & Volume), C-to-C, serta analisis YoY Triwulanan/Tahunan terfilter
        $metricsOfficial = $this->statService->getOfficialDashboardMetrics(
            $selectedTahun,
            $activeJenis,
            $tipeSumber,
            $allowedStatuses
        );

        $effectiveTahun = $selectedTahun ?? (int) ($metricsOfficial['tahun'] ?? date('Y'));
        $periodAnalysis = $this->buildFilteredPeriodAnalysis(
            $request,
            $txTable,
            $tipeSumber,
            $activeJenis,
            $allowedStatuses,
            $periodeMode,
            $effectiveTahun,
            $selectedBulan,
            $selectedTriwulan,
            $metricsOfficial
        );

        if ($selectedTahun === null && $bulanAgg->isNotEmpty()) {
            $periodAnalysis['is_partial'] = true;
            $baseNote = trim((string) ($periodAnalysis['comparison_note'] ?? ''));
            $multiYearNote = "Mode Semua Tahun menjumlahkan lintas tahun dengan cakupan bulan yang tidak seragam. Indikator pertumbuhan acuan menampilkan tahun terbaru ({$effectiveTahun}); pilih satu tahun spesifik untuk analisis pertumbuhan tahunan resmi.";
            $periodAnalysis['comparison_note'] = $baseNote !== '' ? "{$multiYearNote} {$baseNote}" : $multiYearNote;
        }

        $allScopesCompleteness = $this->statService->getAllScopesPeriodSummary($effectiveTahun, $allowedStatuses);
        $periodCompleteness = $periodAnalysis['period_completeness'] ?? ($metricsOfficial['period_completeness'] ?? null);

        $filterContext = $this->buildFilterContext($request, $tipeSumber, $jenis, $periodeMode, $selectedTahun, $selectedBulan, $selectedTriwulan, $allowedStatuses, $namaBulan);

        return [
            'success' => true,
            'tipe_sumber' => $tipeSumber,
            'jenis' => $activeJenis,
            'periode_mode' => $periodeMode,
            'filter_context' => $filterContext,
            'period_completeness' => $periodCompleteness,
            'all_scopes_completeness' => $allScopesCompleteness,
            'summary' => [
                'total_fob' => $totalFob,
                'total_netto' => $totalNetto,
                'avg_per_transaksi' => $avgPerTransaksi,
                'total_negara' => $totalNegara,
                'total_komoditi' => $totalKomoditi,
                'migas_fob' => $migasFob,
                'non_migas_fob' => $nonMigasFob,
                'migas_netto' => $migasNetto,
                'non_migas_netto' => $nonMigasNetto,
                'mtom' => $periodeMode === 'bulanan' ? ($periodAnalysis['mtom'] ?? null) : null,
                'mtom_volume' => $periodeMode === 'bulanan' ? ($periodAnalysis['mtom_volume'] ?? null) : null,
                'qtoq' => in_array($periodeMode, ['bulanan', 'triwulanan'], true) ? ($periodAnalysis['qtoq'] ?? null) : null,
                'qtoq_volume' => in_array($periodeMode, ['bulanan', 'triwulanan'], true) ? ($periodAnalysis['qtoq_volume'] ?? null) : null,
                'yony' => $periodAnalysis['yony_fob'] ?? null,
                'yony_volume' => $periodAnalysis['yony_volume'] ?? null,
                'volume_unit' => 'kg',
                'ctoc' => $periodeMode === 'bulanan' ? ($periodAnalysis['ctoc'] ?? null) : null,
                'ctoc_volume' => $periodeMode === 'bulanan' ? ($periodAnalysis['ctoc_volume'] ?? null) : null,
            ],
            'growth_highlights' => $periodAnalysis['growth_highlights'] ?? null,
            'period_analysis' => $periodAnalysis,
            'quarterly_yoy' => $periodAnalysis['quarterly_yoy'],
            'monthly' => $monthlyChronological,
            'quarterly' => $quarterlyChronological,
            'top_komoditi' => $topKomoditi,
            'top_negara' => $topNegara,
            'top_pelabuhan' => $topPelabuhan,
            'kabkota_distribusi' => $kabkotaDistribusi,
            'pivot_bulan_fob' => $pivotBulanFob,
            'pivot_bulan_netto' => $pivotBulanNetto,
            'pivot_triwulan_fob' => $pivotTriwulanFob,
            'pivot_triwulan_netto' => $pivotTriwulanNetto,
            'growth_tables' => [
                'mom' => $growthMomTable,
                'qoq' => $growthQoqTable,
            ],
            'trade_balance' => [
                'total_ekspor' => $totalEksporFob,
                'total_impor' => $totalImporCif,
                'net_trade' => $netTrade,
                'status' => $tradeStatus,
                'has_complete' => $hasCompleteTradeBalance,
                'monthly' => $monthlyTradeBalance,
                'is_asymmetric_cumulative' => $isAsymmetricCumulative,
                'max_ekspor_bulan' => $maxEksporMonth,
                'max_impor_bulan' => $maxImporMonth,
                'max_ekspor_nama_bulan' => $maxEksporMonth ? ($namaBulan[$maxEksporMonth] ?? null) : null,
                'max_impor_nama_bulan' => $maxImporMonth ? ($namaBulan[$maxImporMonth] ?? null) : null,
            ]
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFilterContext(
        Request $request,
        string $tipeSumber,
        string $jenis,
        string $periodeMode,
        ?int $selectedTahun,
        ?int $selectedBulan,
        ?int $selectedTriwulan,
        array $allowedStatuses,
        array $namaBulan
    ): array {
        $tahunLabel = $selectedTahun !== null ? sprintf('%04d', $selectedTahun) : 'Semua Tahun';
        $bulanLabel = $selectedBulan !== null ? ($namaBulan[$selectedBulan] ?? 'Semua Bulan') : 'Semua Bulan';
        $twRomans = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];

        if ($periodeMode === 'bulanan' && $selectedBulan !== null) {
            $periodeLabel = $bulanLabel . ($selectedTahun !== null ? " {$tahunLabel}" : '');
            $periodeSlug = str_replace(' ', '_', $periodeLabel);
        } elseif ($selectedTriwulan !== null) {
            $twLbl = 'Triwulan ' . ($twRomans[$selectedTriwulan] ?? $selectedTriwulan);
            $periodeLabel = $twLbl . ($selectedTahun !== null ? " {$tahunLabel}" : '');
            $periodeSlug = str_replace(' ', '_', $periodeLabel);
        } else {
            $periodeLabel = $selectedTahun !== null ? "Tahun {$tahunLabel} (" . ucfirst($periodeMode) . ')' : 'Semua Periode';
            $periodeSlug = $selectedTahun !== null ? $tahunLabel : 'Semua_Tahun';
        }

        $filters = [];
        $optionalTags = [];

        if ($periodeMode === 'bulanan' && $selectedBulan !== null && isset($namaBulan[$selectedBulan])) {
            $filters[] = 'Bulan: ' . $namaBulan[$selectedBulan];
            $optionalTags[] = ['key' => 'bulan', 'label' => $namaBulan[$selectedBulan], 'color' => '#2563eb'];
        } elseif ($periodeMode !== 'tahunan' && $selectedTriwulan !== null) {
            $twTag = 'Triwulan ' . ($twRomans[$selectedTriwulan] ?? $selectedTriwulan);
            $filters[] = $twTag;
            $optionalTags[] = ['key' => 'triwulan', 'label' => $twTag, 'color' => '#2563eb'];
        }

        if ($request->filled('migas') && $request->migas !== 'ALL') {
            $migasVal = (string) $request->migas;
            $filters[] = 'Kategori: ' . $migasVal;
            $optionalTags[] = [
                'key' => 'migas',
                'label' => $migasVal,
                'color' => $migasVal === 'Migas' ? '#c45824' : '#017a87',
            ];
        }
        if ($request->filled('kabkota_id') && $request->kabkota_id !== 'ALL') {
            $kName = DB::table('master_kabkota')->where('kabkota_id', (int) $request->kabkota_id)->value('nama_kabkota');
            if ($kName) {
                $filters[] = 'Wilayah: ' . $kName;
                $optionalTags[] = ['key' => 'kabkota_id', 'label' => $kName, 'color' => '#1d4ed8'];
            }
        }
        if ($request->filled('komoditi') && $request->komoditi !== 'ALL') {
            $hDesc = DB::table('master_hs')->where('hs2', (string) $request->komoditi)->value('hs2_desc');
            $filters[] = 'Komoditas: HS ' . $request->komoditi . ($hDesc ? ' (' . \Illuminate\Support\Str::limit($hDesc, 24) . ')' : '');
            $optionalTags[] = ['key' => 'komoditi', 'label' => 'HS ' . $request->komoditi, 'color' => '#0284c7'];
        }
        if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
            $nName = DB::table('master_negara')->where('negara_id', (int) $request->negara_id)->value('nama_negara');
            if ($nName) {
                $filters[] = 'Negara: ' . $nName;
                $optionalTags[] = ['key' => 'negara_id', 'label' => $nName, 'color' => '#059669'];
            }
        }
        if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
            $pName = DB::table('master_pelabuhan')->where('pelabuhan_id', (int) $request->pelabuhan_id)->value('nama_pelabuhan');
            if ($pName) {
                $filters[] = 'Pelabuhan: ' . $pName;
                $optionalTags[] = ['key' => 'pelabuhan_id', 'label' => $pName, 'color' => '#7c3aed'];
            }
        }

        // Indikator konteks aktif hanya muncul jika ada filter kustom / perubahan cakupan dari kondisi default
        $activeFilters = [];
        $hasCustomState = !empty($optionalTags)
            || $jenis !== 'Ekspor'
            || $tipeSumber !== 'distribusi'
            || $periodeMode !== 'bulanan';

        if ($hasCustomState) {
            if ($tipeSumber === 'neraca') {
                $activeFilters[] = ['key' => 'tipe_sumber', 'label' => 'Neraca', 'color' => '#c45824'];
            } elseif (!empty($optionalTags)) {
                $activeFilters[] = ['key' => 'tipe_sumber', 'label' => 'Distribusi', 'color' => '#017a87'];
            }

            if ($jenis === 'Impor') {
                $activeFilters[] = ['key' => 'jenis', 'label' => 'Impor', 'color' => '#c45824'];
            } elseif ($jenis === 'Ekspor') {
                $activeFilters[] = ['key' => 'jenis', 'label' => 'Ekspor', 'color' => '#0d425a'];
            }

            if ($periodeMode === 'triwulanan') {
                $activeFilters[] = ['key' => 'periode_mode', 'label' => 'Triwulanan', 'color' => '#4f46e5'];
            } elseif ($periodeMode === 'tahunan') {
                $activeFilters[] = ['key' => 'periode_mode', 'label' => 'Tahunan', 'color' => '#4f46e5'];
            }

            $activeFilters = array_merge($activeFilters, $optionalTags);
        }

        $jenisFileSlug = match ($jenis) {
            'Impor' => 'Impor',
            'Neraca' => 'Neraca',
            default => 'Ekspor',
        };

        $sourceScope = in_array('PRIVATE', $allowedStatuses, true) ? 'Data RILIS & PRIVATE' : 'Data RILIS';

        return [
            'tipe_sumber_label' => $tipeSumber === 'neraca' ? 'Neraca (PROVORIG/KPPBC)' : 'Distribusi (POD/KDPROV)',
            'jenis_label' => $jenis === 'Impor' ? 'Impor (CIF)' : ($jenis === 'Neraca' ? 'Neraca Perdagangan' : 'Ekspor (FOB)'),
            'periode_label' => $periodeLabel,
            'periode_slug' => $periodeSlug,
            'filename_slug' => "{$jenisFileSlug}_{$periodeSlug}",
            'filter_summary' => empty($filters) ? 'Semua Wilayah, Komoditas, Negara, & Pelabuhan' : implode(' | ', $filters),
            'active_filters' => $activeFilters,
            'source_label' => "SIDATEX BPS Provinsi Riau ({$sourceScope})",
            'exported_at' => now()->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
        ];
    }

    private function parseQuarterNumber(mixed $raw): ?int
    {
        return PeriodYearHelper::parseQuarterNumber($raw);
    }

    /**
     * @return array<int, string>
     */
    private function quarterMonthCodes(int $quarter): array
    {
        return PeriodYearHelper::quarterMonthCodes($quarter);
    }

    /**
     * Membangun analisis pertumbuhan YoY (FOB & Volume) terfilter sesuai mode periode
     * (Bulanan, Triwulanan, atau Tahunan) tanpa mencampur pertumbuhan antar mode.
     *
     * @return array<string, mixed>
     */
    private function buildFilteredPeriodAnalysis(
        Request $request,
        string $txTable,
        string $tipeSumber,
        string $activeJenis,
        array $allowedStatuses,
        string $periodeMode,
        int $tahun,
        ?int $selectedBulan,
        ?int $selectedTriwulan,
        array $metricsOfficial
    ): array {
        $hasKabkotaFilter = $request->filled('kabkota_id') && $request->kabkota_id !== 'ALL';
        $hasProvinsiFilter = $request->filled('provinsi_id') && $request->provinsi_id !== 'ALL';
        $hasDimensionalFilter = $hasKabkotaFilter
            || $hasProvinsiFilter
            || ($request->filled('komoditi') && $request->komoditi !== 'ALL')
            || ($request->filled('negara_id') && $request->negara_id !== 'ALL')
            || ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL')
            || ($request->filled('migas') && $request->migas !== 'ALL');

        $tahunStr = sprintf('%04d', $tahun);
        $prevTahunStr = sprintf('%04d', $tahun - 1);

        $nilaiCurr = array_fill(1, 12, '0.000000');
        $beratCurr = array_fill(1, 12, '0.000000');
        $nilaiPrev = array_fill(1, 12, '0.000000');
        $beratPrev = array_fill(1, 12, '0.000000');
        $hasCurr = array_fill(1, 12, false);
        $hasPrev = array_fill(1, 12, false);

        if (!$hasKabkotaFilter && !$hasProvinsiFilter) {
            // Gunakan monthly_trade_summaries untuk menjaga cakupan historis tahun sebelumnya (< 2026) sekaligus dimensi HS/Negara/Pelabuhan/Migas
            $mtsQuery = DB::table('monthly_trade_summaries as mts')
                ->leftJoin('master_hs as h', 'mts.hs_id', '=', 'h.hs_id')
                ->where('mts.jenis_transaksi', $activeJenis)
                ->where('mts.tipe_sumber', $tipeSumber)
                ->whereIn('mts.tahun', [$tahunStr, $prevTahunStr]);

            $this->statService->applyMonthlySummaryVisibility($mtsQuery, $allowedStatuses, 'mts');

            if ($tipeSumber === 'distribusi') {
                $mtsQuery->where(function ($q) {
                    $q->where('mts.tahun', '<', '2026')
                        ->orWhere(function ($q2) {
                            $q2->where('mts.tahun', '2026')->where('mts.bulan', '<', '07');
                        })
                        ->orWhere('mts.pelabuhan_key', '>', 0);
                });
            }

            $this->applyDimensionFilters($mtsQuery, $request, $tipeSumber, true);

            $rows = $mtsQuery
                ->select('mts.tahun', 'mts.bulan', DB::raw('COUNT(*) as row_count'), DB::raw('SUM(mts.total_nilai) as fob'), DB::raw('SUM(mts.total_berat) as netto'))
                ->groupBy('mts.tahun', 'mts.bulan')
                ->get();
        } else {
            // Filter Kab/Kota atau Provinsi dievaluasi langsung pada tabel transaksi agar dimensi akurat
            $txCompQuery = $this->newActiveTransactionQuery($txTable, $tipeSumber, $allowedStatuses)
                ->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id')
                ->where('t.jenis_transaksi', $activeJenis)
                ->whereIn('t.tahun', [$tahunStr, $prevTahunStr]);

            if ($hasProvinsiFilter) {
                $txCompQuery->where('t.provinsi_id', (int) $request->provinsi_id);
            }
            if ($hasKabkotaFilter) {
                $txCompQuery->where('t.kabkota_id', (int) $request->kabkota_id);
            }

            $this->applyDimensionFilters($txCompQuery, $request, $tipeSumber, false);

            $rows = $txCompQuery
                ->select('t.tahun', 't.bulan', DB::raw('COUNT(*) as row_count'), DB::raw('SUM(t.nilai) as fob'), DB::raw('SUM(t.berat) as netto'))
                ->groupBy('t.tahun', 't.bulan')
                ->get();
        }

        foreach ($rows as $r) {
            $m = (int) $r->bulan;
            if ($m < 1 || $m > 12) {
                continue;
            }
            $val = bcadd((string) ($r->fob ?? '0'), '0', 6);
            $wgt = bcadd((string) ($r->netto ?? '0'), '0', 6);
            $hasRow = (int) ($r->row_count ?? 1) > 0;
            if ((int) $r->tahun === $tahun) {
                $nilaiCurr[$m] = bcadd($nilaiCurr[$m], $val, 6);
                $beratCurr[$m] = bcadd($beratCurr[$m], $wgt, 6);
                if ($hasRow || bccomp($val, '0', 6) > 0 || bccomp($wgt, '0', 6) > 0) {
                    $hasCurr[$m] = true;
                }
            } elseif ((int) $r->tahun === ($tahun - 1)) {
                $nilaiPrev[$m] = bcadd($nilaiPrev[$m], $val, 6);
                $beratPrev[$m] = bcadd($beratPrev[$m], $wgt, 6);
                if ($hasRow || bccomp($val, '0', 6) > 0 || bccomp($wgt, '0', 6) > 0) {
                    $hasPrev[$m] = true;
                }
            }
        }

        $quarterlyYoy = $this->statService->buildQuarterlyYoyComparison(
            $nilaiCurr,
            $beratCurr,
            $hasCurr,
            $nilaiPrev,
            $beratPrev,
            $hasPrev,
            $tahun
        );

        // Hitung perbandingan tahunan setara
        $currMonths = [];
        $prevMonths = [];
        $currAnnualFob = '0.000000';
        $currAnnualVol = '0.000000';
        for ($m = 1; $m <= 12; $m++) {
            if ($hasCurr[$m]) {
                $currMonths[] = $m;
                $currAnnualFob = bcadd($currAnnualFob, $nilaiCurr[$m], 6);
                $currAnnualVol = bcadd($currAnnualVol, $beratCurr[$m], 6);
            }
            if ($hasPrev[$m]) {
                $prevMonths[] = $m;
            }
        }
        $sharedAnnualMonths = array_values(array_intersect($currMonths, $prevMonths));
        $annualFobYoy = null;
        $annualVolYoy = null;
        $annualMatchedCurrF = null;
        $annualMatchedPrevF = null;
        $annualMatchedCurrV = null;
        $annualMatchedPrevV = null;
        $annualPartial = !empty($currMonths) && (count($currMonths) < 12 || count($prevMonths) < 12);
        $annualNote = '';

        if (empty($currMonths)) {
            $annualNote = "Data tahun {$tahun} belum tersedia.";
        } elseif (empty($sharedAnnualMonths)) {
            $annualNote = "Data pembanding tahun " . ($tahun - 1) . " belum tersedia.";
        } else {
            $currMatchedF = '0.000000';
            $prevMatchedF = '0.000000';
            $currMatchedV = '0.000000';
            $prevMatchedV = '0.000000';
            foreach ($sharedAnnualMonths as $m) {
                $currMatchedF = bcadd($currMatchedF, $nilaiCurr[$m], 6);
                $prevMatchedF = bcadd($prevMatchedF, $nilaiPrev[$m], 6);
                $currMatchedV = bcadd($currMatchedV, $beratCurr[$m], 6);
                $prevMatchedV = bcadd($prevMatchedV, $beratPrev[$m], 6);
            }
            $annualFobYoy = $this->statService->calcBpsGrowth($currMatchedF, $prevMatchedF);
            $annualVolYoy = $this->statService->calcBpsGrowth($currMatchedV, $prevMatchedV);
            $annualMatchedCurrF = (float) $currMatchedF;
            $annualMatchedPrevF = (float) $prevMatchedF;
            $annualMatchedCurrV = (float) $currMatchedV;
            $annualMatchedPrevV = (float) $prevMatchedV;
            $annualNote = ($currMonths === $prevMonths && count($currMonths) === 12)
                ? "Perbandingan tahun penuh {$tahun} terhadap " . ($tahun - 1) . "."
                : "Perbandingan tahunan berbasis " . count($sharedAnnualMonths) . " bulan setara ({$tahun} vs " . ($tahun - 1) . ").";
        }

        $namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $namaBulanSingkat = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $mtomVal = null;
        $mtomVol = null;
        $qtoqVal = null;
        $qtoqVol = null;
        $ctocVal = null;
        $ctocVol = null;
        $yonyFob = null;
        $yonyVol = null;
        $comparisonLabel = '';
        $mtomComparisonLabel = '';
        $qtoqComparisonLabel = 'Khusus periode Bulanan / Triwulanan';
        $ctocComparisonLabel = 'Khusus periode Bulanan';
        $qtoqDetail = ['curr_nilai' => null, 'prev_nilai' => null, 'curr_volume' => null, 'prev_volume' => null];
        $ctocDetail = ['curr_nilai' => null, 'prev_nilai' => null, 'curr_volume' => null, 'prev_volume' => null];
        $qtoqComputed = [];
        $ctocComputed = [];
        $comparisonNote = '';
        $isPartial = false;
        $isComparable = false;
        $activeQuarter = null;
        $currMonthNilai = null;
        $prevMonthNilaiMom = null;
        $prevMonthNilaiYoy = null;
        $currMonthVol = null;
        $prevMonthVolMom = null;
        $prevMonthVolYoy = null;

        if ($periodeMode === 'triwulanan') {
            $qNum = $selectedTriwulan;
            if ($qNum === null) {
                for ($q = 4; $q >= 1; $q--) {
                    if (!empty($quarterlyYoy[$q]['curr_months'])) {
                        $qNum = $q;
                        break;
                    }
                }
            }
            $qNum = $qNum ?? 1;
            $activeQuarter = $quarterlyYoy[$qNum];
            $yonyFob = $activeQuarter['fob_yoy'];
            $yonyVol = $activeQuarter['volume_yoy'];
            $qtoqComputed = $this->computeQuarterlyQtoq($qNum, $tahun, $nilaiCurr, $beratCurr, $hasCurr, $nilaiPrev, $beratPrev, $hasPrev);
            $qtoqVal = $qtoqComputed['fob'];
            $qtoqVol = $qtoqComputed['volume'];
            $qtoqComparisonLabel = $qtoqComputed['label'];
            $qtoqDetail = $qtoqComputed['detail'];
            $comparisonLabel = "{$activeQuarter['label']} {$tahun} vs " . ($tahun - 1);
            $mtomComparisonLabel = 'Khusus periode Bulanan (mode saat ini: Triwulanan)';
            $ctocComparisonLabel = 'Khusus periode Bulanan (mode saat ini: Triwulanan)';
            $comparisonNote = $activeQuarter['comparison_note'];
            $isPartial = $activeQuarter['is_partial'];
            $isComparable = !empty($activeQuarter['matched_months']);
            $currMonthNilai = $activeQuarter['curr_fob'] ?? null;
            $prevMonthNilaiYoy = $activeQuarter['prev_fob'] ?? null;
            $currMonthVol = $activeQuarter['curr_netto'] ?? null;
            $prevMonthVolYoy = $activeQuarter['prev_netto'] ?? null;
        } elseif ($periodeMode === 'tahunan') {
            $yonyFob = $annualFobYoy;
            $yonyVol = $annualVolYoy;
            $comparisonLabel = "Tahunan {$tahun} vs " . ($tahun - 1);
            $mtomComparisonLabel = 'Khusus periode Bulanan (mode saat ini: Tahunan)';
            $qtoqComparisonLabel = 'Khusus periode Bulanan / Triwulanan (mode saat ini: Tahunan)';
            $ctocComparisonLabel = 'Khusus periode Bulanan (mode saat ini: Tahunan)';
            $comparisonNote = $annualNote;
            $isPartial = $annualPartial;
            $isComparable = !empty($sharedAnnualMonths);
            $currMonthNilai = !empty($currMonths) ? (float) $currAnnualFob : null;
            $currMonthVol = !empty($currMonths) ? (float) $currAnnualVol : null;
        } else {
            // Mode Bulanan
            if (!$hasDimensionalFilter && $selectedBulan === null && $selectedTriwulan === null) {
                $mtomVal = $metricsOfficial['mtom'] ?? null;
                $mtomVol = $metricsOfficial['mtom_volume'] ?? null;
                $qtoqVal = $metricsOfficial['qtoq'] ?? null;
                $qtoqVol = $metricsOfficial['qtoq_volume'] ?? null;
                $ctocVal = $metricsOfficial['ctoc'] ?? null;
                $ctocVol = $metricsOfficial['ctoc_volume'] ?? null;
                $yonyFob = $metricsOfficial['yony'] ?? null;
                $yonyVol = $metricsOfficial['yony_volume'] ?? null;
                $hasOfficialData = (bool) ($metricsOfficial['has_data'] ?? false);
                $blnTerakhir = (int) ($metricsOfficial['bulan_terakhir'] ?? 1);
                $prevM = $blnTerakhir === 1 ? 12 : ($blnTerakhir - 1);
                $prevMYear = $blnTerakhir === 1 ? ($tahun - 1) : $tahun;
                $currPeriodName = ($namaBulan[$blnTerakhir] ?? 'Bulan') . " {$tahun}";
                $prevMomName = ($namaBulan[$prevM] ?? 'Bulan') . " {$prevMYear}";
                $comparisonLabel = "{$currPeriodName} vs " . ($tahun - 1);
                $mtomComparisonLabel = $hasOfficialData
                    ? "{$currPeriodName} vs {$prevMomName}"
                    : 'Data bulan berjalan belum tersedia';
                if ($hasOfficialData) {
                    $qActive = (int) ceil($blnTerakhir / 3);
                    $qtoqComputed = $this->computeQuarterlyQtoq($qActive, $tahun, $nilaiCurr, $beratCurr, $hasCurr, $nilaiPrev, $beratPrev, $hasPrev);
                    $qtoqComparisonLabel = $qtoqComputed['label'];
                    $qtoqDetail = $qtoqComputed['detail'];
                    $ctocComputed = $this->computeCumulativeCtoc($blnTerakhir, $tahun, $namaBulanSingkat, $nilaiCurr, $beratCurr, $hasCurr, $nilaiPrev, $beratPrev, $hasPrev);
                    $ctocComparisonLabel = $ctocComputed['label'];
                    $ctocDetail = $ctocComputed['detail'];
                } else {
                    $qtoqComparisonLabel = 'Data triwulan berjalan belum tersedia';
                    $ctocComparisonLabel = 'Data kumulatif belum tersedia';
                }
                $currMonthNilai = $metricsOfficial['latest_month_nilai'] ?? null;
                $prevMonthNilaiMom = $metricsOfficial['prev_month_nilai'] ?? null;
                $prevMonthNilaiYoy = $metricsOfficial['prev_year_month_nilai'] ?? null;
                $currMonthVol = $hasOfficialData ? ($metricsOfficial['latest_month_volume'] ?? null) : null;
                $prevMonthVolMom = $metricsOfficial['prev_month_volume'] ?? null;
                $prevMonthVolYoy = ($hasOfficialData && $yonyVol !== null) ? ($metricsOfficial['prev_year_month_volume'] ?? null) : null;
                $isComparable = ($yonyFob !== null || $yonyVol !== null);
                $comparisonNote = $isComparable
                    ? "Perbandingan YoY bulan {$namaBulan[$blnTerakhir]} {$tahun} terhadap {$namaBulan[$blnTerakhir]} " . ($tahun - 1) . "."
                    : "Data pembanding tahun " . ($tahun - 1) . " belum tersedia.";
            } else {
                $targetBulan = $selectedBulan;
                if ($targetBulan === null) {
                    $range = $selectedTriwulan ? array_map('intval', $this->quarterMonthCodes($selectedTriwulan)) : range(1, 12);
                    foreach (array_reverse($range) as $mCand) {
                        if ($hasCurr[$mCand]) {
                            $targetBulan = $mCand;
                            break;
                        }
                    }
                }
                if ($targetBulan !== null && $hasCurr[$targetBulan]) {
                    $yonyFob = $hasPrev[$targetBulan] ? $this->statService->calcBpsGrowth($nilaiCurr[$targetBulan], $nilaiPrev[$targetBulan]) : null;
                    $yonyVol = $hasPrev[$targetBulan] ? $this->statService->calcBpsGrowth($beratCurr[$targetBulan], $beratPrev[$targetBulan]) : null;
                    $currMonthNilai = (float) $nilaiCurr[$targetBulan];
                    $currMonthVol = (float) $beratCurr[$targetBulan];
                    if ($hasPrev[$targetBulan]) {
                        $prevMonthNilaiYoy = (float) $nilaiPrev[$targetBulan];
                        $prevMonthVolYoy = (float) $beratPrev[$targetBulan];
                    }

                    // M-to-M terfilter (Nilai & Volume)
                    $prevM = $targetBulan === 1 ? 12 : ($targetBulan - 1);
                    $prevMYear = $targetBulan === 1 ? ($tahun - 1) : $tahun;
                    $hasPrevM = $targetBulan === 1 ? $hasPrev[12] : $hasCurr[$prevM];
                    $valPrevM = $targetBulan === 1 ? $nilaiPrev[12] : $nilaiCurr[$prevM];
                    $volPrevM = $targetBulan === 1 ? $beratPrev[12] : $beratCurr[$prevM];
                    if ($hasPrevM) {
                        $mtomVal = $this->statService->calcBpsGrowth($nilaiCurr[$targetBulan], $valPrevM);
                        $mtomVol = $this->statService->calcBpsGrowth($beratCurr[$targetBulan], $volPrevM);
                        $prevMonthNilaiMom = (float) $valPrevM;
                        $prevMonthVolMom = (float) $volPrevM;
                    }
                    $mtomComparisonLabel = "{$namaBulan[$targetBulan]} {$tahun} vs {$namaBulan[$prevM]} {$prevMYear}";

                    // Q-to-Q terfilter Nilai & Volume (Kebijakan B: kedua triwulan harus lengkap 3 bulan)
                    $currQ = (int) ceil($targetBulan / 3);
                    $qtoqComputed = $this->computeQuarterlyQtoq($currQ, $tahun, $nilaiCurr, $beratCurr, $hasCurr, $nilaiPrev, $beratPrev, $hasPrev);
                    $qtoqVal = $qtoqComputed['fob'];
                    $qtoqVol = $qtoqComputed['volume'];
                    $qtoqComparisonLabel = $qtoqComputed['label'];
                    $qtoqDetail = $qtoqComputed['detail'];

                    // C-to-C terfilter Nilai & Volume (Jan..targetBulan tahun ini vs tahun lalu)
                    $ctocComputed = $this->computeCumulativeCtoc($targetBulan, $tahun, $namaBulanSingkat, $nilaiCurr, $beratCurr, $hasCurr, $nilaiPrev, $beratPrev, $hasPrev);
                    $ctocVal = $ctocComputed['fob'];
                    $ctocVol = $ctocComputed['volume'];
                    $ctocComparisonLabel = $ctocComputed['label'];
                    $ctocDetail = $ctocComputed['detail'];

                    $comparisonLabel = "{$namaBulan[$targetBulan]} {$tahun} vs " . ($tahun - 1);
                    $isComparable = $hasPrev[$targetBulan];
                    $comparisonNote = $isComparable
                        ? "Perbandingan YoY {$namaBulan[$targetBulan]} {$tahun} terhadap {$namaBulan[$targetBulan]} " . ($tahun - 1) . "."
                        : "Data pembanding {$namaBulan[$targetBulan]} " . ($tahun - 1) . " tidak tersedia.";
                } else {
                    $comparisonLabel = "Periode {$tahun} vs " . ($tahun - 1);
                    $mtomComparisonLabel = 'Data bulan berjalan belum tersedia';
                    $qtoqComparisonLabel = 'Data triwulan berjalan belum tersedia';
                    $ctocComparisonLabel = 'Data kumulatif belum tersedia';
                    $comparisonNote = "Data periode berjalan belum tersedia pada kombinasi filter aktif.";
                }
            }
        }

        $valUnit = ($activeJenis === 'Impor') ? 'US$ (CIF)' : 'US$ (FOB)';
        $volUnit = 'kg (Netto)';

        // Empat kartu pertumbuhan tambahan (Nilai M-to-M, Nilai YoY Bulanan, Volume M-to-M, Volume YoY Bulanan)
        // SELALU membandingkan level bulanan (M vs M-1 dan M tahun berjalan vs M tahun sebelumnya),
        // tidak diperluas ke YoY triwulan maupun tahunan.
        $hlMtomNilai = null;
        $hlMtomVol = null;
        $hlYoyNilai = null;
        $hlYoyVol = null;
        $hlCurrNilai = null;
        $hlPrevNilaiMom = null;
        $hlPrevNilaiYoy = null;
        $hlCurrVol = null;
        $hlPrevVolMom = null;
        $hlPrevVolYoy = null;
        $hlMomLabel = 'Data bulan berjalan belum tersedia';
        $hlYoyLabel = 'Data pembanding bulanan belum tersedia';

        if (!$hasDimensionalFilter && $selectedBulan === null && $selectedTriwulan === null) {
            $hasOfficialHl = (bool) ($metricsOfficial['has_data'] ?? false);
            $blnOfficial = (int) ($metricsOfficial['bulan_terakhir'] ?? 0);
            if ($hasOfficialHl && $blnOfficial >= 1 && $blnOfficial <= 12) {
                $prevMOfficial = $blnOfficial === 1 ? 12 : ($blnOfficial - 1);
                $prevMYearOfficial = $blnOfficial === 1 ? ($tahun - 1) : $tahun;
                $hlMtomNilai = $metricsOfficial['mtom'] ?? null;
                $hlMtomVol = $metricsOfficial['mtom_volume'] ?? null;
                $hlYoyNilai = $metricsOfficial['yony'] ?? null;
                $hlYoyVol = $metricsOfficial['yony_volume'] ?? null;
                $hlCurrNilai = $metricsOfficial['latest_month_nilai'] ?? null;
                $hlPrevNilaiMom = $metricsOfficial['prev_month_nilai'] ?? null;
                $hlPrevNilaiYoy = $metricsOfficial['prev_year_month_nilai'] ?? null;
                $hlCurrVol = $metricsOfficial['latest_month_volume'] ?? null;
                $hlPrevVolMom = $metricsOfficial['prev_month_volume'] ?? null;
                $hlPrevVolYoy = $hlYoyVol !== null ? ($metricsOfficial['prev_year_month_volume'] ?? null) : null;
                $hlMomLabel = "{$namaBulan[$blnOfficial]} {$tahun} vs {$namaBulan[$prevMOfficial]} {$prevMYearOfficial}";
                $hlYoyLabel = "{$namaBulan[$blnOfficial]} {$tahun} vs {$namaBulan[$blnOfficial]} " . ($tahun - 1);
            }
        } else {
            $hlBulan = $selectedBulan;
            if ($hlBulan === null) {
                $hlRange = $selectedTriwulan !== null
                    ? array_map('intval', $this->quarterMonthCodes($selectedTriwulan))
                    : range(1, 12);
                foreach (array_reverse($hlRange) as $mCand) {
                    if ($hasCurr[$mCand]) {
                        $hlBulan = $mCand;
                        break;
                    }
                }
            }

            if ($hlBulan !== null && $hasCurr[$hlBulan]) {
                $hlCurrNilai = (float) $nilaiCurr[$hlBulan];
                $hlCurrVol = (float) $beratCurr[$hlBulan];

                $prevM = $hlBulan === 1 ? 12 : ($hlBulan - 1);
                $prevMYear = $hlBulan === 1 ? ($tahun - 1) : $tahun;
                $hasPrevM = $hlBulan === 1 ? $hasPrev[12] : $hasCurr[$prevM];
                $valPrevM = $hlBulan === 1 ? $nilaiPrev[12] : $nilaiCurr[$prevM];
                $volPrevM = $hlBulan === 1 ? $beratPrev[12] : $beratCurr[$prevM];
                if ($hasPrevM) {
                    $hlMtomNilai = $this->statService->calcBpsGrowth($nilaiCurr[$hlBulan], $valPrevM);
                    $hlMtomVol = $this->statService->calcBpsGrowth($beratCurr[$hlBulan], $volPrevM);
                    $hlPrevNilaiMom = (float) $valPrevM;
                    $hlPrevVolMom = (float) $volPrevM;
                }
                $hlMomLabel = "{$namaBulan[$hlBulan]} {$tahun} vs {$namaBulan[$prevM]} {$prevMYear}";

                if ($hasPrev[$hlBulan]) {
                    $hlYoyNilai = $this->statService->calcBpsGrowth($nilaiCurr[$hlBulan], $nilaiPrev[$hlBulan]);
                    $hlYoyVol = $this->statService->calcBpsGrowth($beratCurr[$hlBulan], $beratPrev[$hlBulan]);
                    $hlPrevNilaiYoy = (float) $nilaiPrev[$hlBulan];
                    $hlPrevVolYoy = (float) $beratPrev[$hlBulan];
                }
                $hlYoyLabel = "{$namaBulan[$hlBulan]} {$tahun} vs {$namaBulan[$hlBulan]} " . ($tahun - 1);
            }
        }

        $buildHighlightCard = function (?float $pct, ?float $currV, ?float $prevV, string $periodLabel, string $unit, string $missingHint) {
            return [
                'growth' => $pct,
                'available' => $pct !== null,
                'direction' => $pct === null ? 'unavailable' : ($pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat')),
                'current_value' => $currV,
                'previous_value' => $prevV,
                'comparison_period' => $periodLabel,
                'unit' => $unit,
                'status_text' => $pct === null ? $missingHint : ($pct > 0 ? 'Naik' : ($pct < 0 ? 'Turun' : 'Tetap')),
            ];
        };

        $growthHighlights = [
            'nilai_mtom' => $buildHighlightCard(
                $hlMtomNilai,
                $hlCurrNilai,
                $hlPrevNilaiMom,
                $hlMomLabel,
                $valUnit,
                'Data pembanding belum tersedia'
            ),
            'nilai_yoy' => $buildHighlightCard(
                $hlYoyNilai,
                $hlCurrNilai,
                $hlPrevNilaiYoy,
                $hlYoyLabel,
                $valUnit,
                'Data pembanding belum tersedia'
            ),
            'volume_mtom' => $buildHighlightCard(
                $hlMtomVol,
                $hlCurrVol,
                $hlPrevVolMom,
                $hlMomLabel,
                $volUnit,
                'Data pembanding belum tersedia'
            ),
            'volume_yoy' => $buildHighlightCard(
                $hlYoyVol,
                $hlCurrVol,
                $hlPrevVolYoy,
                $hlYoyLabel,
                $volUnit,
                'Data pembanding belum tersedia'
            ),
        ];

        $periodCompleteness = $this->statService->buildCompletenessFromMonthFlags($hasCurr, $hasPrev, $tahun);

        $qtoqReasonText = $qtoqComputed['reason'] ?? (
            ($periodeMode === 'tahunan')
                ? 'Khusus periode Bulanan / Triwulanan (mode aktif: Tahunan)'
                : 'Triwulan berjalan atau pembanding belum lengkap 3 bulan penuh'
        );
        $ctocReasonText = $ctocComputed['reason'] ?? (
            ($periodeMode !== 'bulanan')
                ? "Khusus periode Bulanan (mode aktif: {$periodeMode})"
                : ($metricsOfficial['ctoc_reason'] ?? 'Tidak dapat dihitung karena data periode pembanding belum lengkap.')
        );
        $mtomReasonText = null;
        if ($mtomVal === null) {
            if ($periodeMode !== 'bulanan') {
                $mtomReasonText = "Khusus mode Bulanan (mode aktif: {$periodeMode})";
            } elseif ($currMonthNilai === null) {
                $mtomReasonText = "Data bulan berjalan tahun {$tahun} belum tersedia";
            } elseif ($prevMonthNilaiMom === null) {
                $mtomReasonText = "Data bulan pembanding ({$mtomComparisonLabel}) belum tersedia";
            } else {
                $mtomReasonText = 'Nilai pembanding bulan sebelumnya bernilai nol';
            }
        }
        $yonyReasonText = null;
        if ($yonyFob === null) {
            if ($periodeMode === 'triwulanan') {
                $yonyReasonText = 'Aktif pada kartu YoY Triwulanan';
            } elseif ($currMonthNilai === null) {
                $yonyReasonText = "Data periode berjalan tahun {$tahun} belum tersedia";
            } elseif (!$isComparable) {
                $yonyReasonText = "Data periode pembanding tahun " . ($tahun - 1) . " belum tersedia";
            } else {
                $yonyReasonText = 'Nilai periode pembanding tahun sebelumnya bernilai nol';
            }
        }
        $yonyTriwulanReasonText = null;
        $targetQCheck = $activeQuarter ?? ($quarterlyYoy[1] ?? null);
        if (is_array($targetQCheck) && ($targetQCheck['fob_yoy'] ?? null) === null) {
            $yonyTriwulanReasonText = $targetQCheck['comparison_note'] ?? ('Data triwulan pembanding tahun ' . ($tahun - 1) . ' belum tersedia');
        }

        $growthReasons = [
            'mtom' => $mtomVal === null ? $mtomReasonText : null,
            'qtoq' => $qtoqVal === null ? $qtoqReasonText : null,
            'yony' => $yonyFob === null ? $yonyReasonText : null,
            'yony_triwulan' => $yonyTriwulanReasonText,
            'ctoc' => $ctocVal === null ? $ctocReasonText : (($ctocComputed['is_incomplete_comparison'] ?? false) ? $ctocReasonText : null),
        ];

        $growthHighlights['nilai_mtom']['reason'] = $growthReasons['mtom'];
        $growthHighlights['nilai_yoy']['reason'] = $growthReasons['yony'];
        $growthHighlights['volume_mtom']['reason'] = $mtomVol === null ? ($growthReasons['mtom'] ?? 'Volume bulan pembanding belum tersedia atau nol') : null;
        $growthHighlights['volume_yoy']['reason'] = $yonyVol === null ? ($growthReasons['yony'] ?? 'Volume pembanding tahun sebelumnya belum tersedia atau nol') : null;

        return [
            'mode' => $periodeMode,
            'tahun' => $tahun,
            'prev_tahun' => $tahun - 1,
            'mtom' => $mtomVal,
            'mtom_volume' => $mtomVol,
            'qtoq' => $qtoqVal,
            'qtoq_volume' => $qtoqVol,
            'ctoc' => $ctocVal,
            'ctoc_volume' => $ctocVol,
            'yony_fob' => $yonyFob,
            'yony_volume' => $yonyVol,
            'volume_unit' => 'kg',
            'comparison_label' => $comparisonLabel,
            'mtom_comparison_label' => $mtomComparisonLabel,
            'qtoq_comparison_label' => $qtoqComparisonLabel,
            'ctoc_comparison_label' => $ctocComparisonLabel,
            'qtoq_detail' => $qtoqDetail,
            'ctoc_detail' => $ctocDetail,
            'comparison_note' => $comparisonNote,
            'is_partial' => $isPartial,
            'is_comparable' => $isComparable,
            'active_quarter' => $activeQuarter,
            'period_completeness' => $periodCompleteness,
            'growth_reasons' => $growthReasons,
            'growth_highlights' => $growthHighlights,
            'quarterly_yoy' => array_values($quarterlyYoy),
            'annual_yoy' => [
                'curr_fob' => (float) $currAnnualFob,
                'curr_netto' => (float) $currAnnualVol,
                'curr_fob_matched' => $annualMatchedCurrF,
                'prev_fob_matched' => $annualMatchedPrevF,
                'curr_netto_matched' => $annualMatchedCurrV,
                'prev_netto_matched' => $annualMatchedPrevV,
                'fob_yoy' => $annualFobYoy,
                'volume_yoy' => $annualVolYoy,
                'curr_months' => array_map(fn ($m) => sprintf('%02d', $m), $currMonths),
                'prev_months' => array_map(fn ($m) => sprintf('%02d', $m), $prevMonths),
                'matched_months' => array_map(fn ($m) => sprintf('%02d', $m), $sharedAnnualMonths),
                'is_partial' => $annualPartial,
                'comparison_note' => $annualNote,
            ],
        ];
    }

    /**
     * Menghitung pertumbuhan Q-to-Q (Nilai & Volume) dengan syarat Kebijakan B:
     * kedua triwulan berurutan harus lengkap 3 bulan penuh.
     *
     * @return array<string, mixed>
     */
    private function computeQuarterlyQtoq(
        int $currQ,
        int $tahun,
        array $nilaiCurr,
        array $beratCurr,
        array $hasCurr,
        array $nilaiPrev,
        array $beratPrev,
        array $hasPrev
    ): array {
        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];
        $prevQ = $currQ === 1 ? 4 : ($currQ - 1);
        $prevQYear = $currQ === 1 ? ($tahun - 1) : $tahun;
        $label = "Triwulan {$roman[$currQ]} {$tahun} vs Triwulan {$roman[$prevQ]} {$prevQYear}";

        $currQStart = ($currQ - 1) * 3 + 1;
        $currQComplete = true;
        $currFobSum = '0.000000';
        $currVolSum = '0.000000';
        for ($mm = $currQStart; $mm <= $currQStart + 2; $mm++) {
            if (empty($hasCurr[$mm])) {
                $currQComplete = false;
                break;
            }
            $currFobSum = bcadd($currFobSum, $nilaiCurr[$mm] ?? '0.000000', 6);
            $currVolSum = bcadd($currVolSum, $beratCurr[$mm] ?? '0.000000', 6);
        }

        $prevQStart = ($prevQ - 1) * 3 + 1;
        $prevQComplete = true;
        $prevFobSum = '0.000000';
        $prevVolSum = '0.000000';
        for ($mm = $prevQStart; $mm <= $prevQStart + 2; $mm++) {
            $hasM = $currQ === 1 ? !empty($hasPrev[$mm]) : !empty($hasCurr[$mm]);
            $valM = $currQ === 1 ? ($nilaiPrev[$mm] ?? '0.000000') : ($nilaiCurr[$mm] ?? '0.000000');
            $volM = $currQ === 1 ? ($beratPrev[$mm] ?? '0.000000') : ($beratCurr[$mm] ?? '0.000000');
            if (!$hasM) {
                $prevQComplete = false;
                break;
            }
            $prevFobSum = bcadd($prevFobSum, $valM, 6);
            $prevVolSum = bcadd($prevVolSum, $volM, 6);
        }

        if (!$currQComplete || !$prevQComplete) {
            $reason = !$currQComplete
                ? "Triwulan {$roman[$currQ]} {$tahun} belum lengkap 3 bulan penuh"
                : "Triwulan {$roman[$prevQ]} {$prevQYear} belum lengkap 3 bulan penuh";
            return [
                'fob' => null,
                'volume' => null,
                'label' => $label,
                'reason' => $reason,
                'detail' => ['curr_nilai' => null, 'prev_nilai' => null, 'curr_volume' => null, 'prev_volume' => null],
            ];
        }

        $qtoqFob = $this->statService->calcBpsGrowth($currFobSum, $prevFobSum);
        return [
            'fob' => $qtoqFob,
            'volume' => $this->statService->calcBpsGrowth($currVolSum, $prevVolSum),
            'label' => $label,
            'reason' => $qtoqFob === null ? "Nilai Triwulan {$roman[$prevQ]} {$prevQYear} bernilai nol" : null,
            'detail' => [
                'curr_nilai' => (float) $currFobSum,
                'prev_nilai' => (float) $prevFobSum,
                'curr_volume' => (float) $currVolSum,
                'prev_volume' => (float) $prevVolSum,
            ],
        ];
    }

    /**
     * Menghitung pertumbuhan C-to-C (Nilai & Volume) kumulatif Jan s.d. bulan target
     * dibandingkan periode kumulatif yang sama pada tahun sebelumnya.
     *
     * @return array<string, mixed>
     */
    private function computeCumulativeCtoc(
        int $targetBulan,
        int $tahun,
        array $namaBulanSingkat,
        array $nilaiCurr,
        array $beratCurr,
        array $hasCurr,
        array $nilaiPrev,
        array $beratPrev,
        array $hasPrev
    ): array {
        $prevTahun = $tahun - 1;
        $endMonthName = $namaBulanSingkat[$targetBulan] ?? (string) $targetBulan;
        $rangeText = $targetBulan === 1 ? 'Jan' : "Jan–{$endMonthName}";
        $label = "{$rangeText} {$tahun} vs {$rangeText} {$prevTahun}";

        $cumCurrF = '0.000000';
        $cumPrevF = '0.000000';
        $cumCurrV = '0.000000';
        $cumPrevV = '0.000000';
        $currMissing = [];
        $prevMissing = [];

        for ($mm = 1; $mm <= $targetBulan; $mm++) {
            if (!empty($hasCurr[$mm])) {
                $cumCurrF = bcadd($cumCurrF, $nilaiCurr[$mm] ?? '0.000000', 6);
                $cumCurrV = bcadd($cumCurrV, $beratCurr[$mm] ?? '0.000000', 6);
            } else {
                $currMissing[] = $namaBulanSingkat[$mm] ?? (string) $mm;
            }
            if (!empty($hasPrev[$mm])) {
                $cumPrevF = bcadd($cumPrevF, $nilaiPrev[$mm] ?? '0.000000', 6);
                $cumPrevV = bcadd($cumPrevV, $beratPrev[$mm] ?? '0.000000', 6);
            } else {
                $prevMissing[] = $namaBulanSingkat[$mm] ?? (string) $mm;
            }
        }

        if (!empty($prevMissing)) {
            $prevMissTxt = implode(', ', $prevMissing);
            $currExtra = !empty($currMissing) ? "; {$tahun}: " . implode(', ', $currMissing) : '';
            return [
                'fob' => null,
                'volume' => null,
                'label' => $label,
                'is_incomplete_comparison' => true,
                'reason' => "Tidak dapat dihitung karena data periode pembanding belum lengkap (kosong {$prevTahun}: {$prevMissTxt}{$currExtra}).",
                'detail' => ['curr_nilai' => !empty($currMissing) ? null : (float) $cumCurrF, 'prev_nilai' => null, 'curr_volume' => !empty($currMissing) ? null : (float) $cumCurrV, 'prev_volume' => null],
            ];
        }

        if (!empty($currMissing)) {
            $missingTxt = implode(', ', $currMissing);
            return [
                'fob' => null,
                'volume' => null,
                'label' => $label,
                'is_incomplete_comparison' => true,
                'reason' => "Tidak dapat dihitung karena data periode berjalan belum lengkap (kosong {$tahun}: {$missingTxt}).",
                'detail' => ['curr_nilai' => null, 'prev_nilai' => (float) $cumPrevF, 'curr_volume' => null, 'prev_volume' => (float) $cumPrevV],
            ];
        }

        $ctocFob = $this->statService->calcBpsGrowth($cumCurrF, $cumPrevF);
        $reason = null;
        if ($ctocFob === null) {
            $reason = "Tidak dapat dihitung karena nilai kumulatif pembanding {$rangeText} {$prevTahun} bernilai nol.";
        }

        return [
            'fob' => $ctocFob,
            'volume' => $this->statService->calcBpsGrowth($cumCurrV, $cumPrevV),
            'label' => $label,
            'is_incomplete_comparison' => false,
            'reason' => $reason,
            'detail' => [
                'curr_nilai' => (float) $cumCurrF,
                'prev_nilai' => (float) $cumPrevF,
                'curr_volume' => (float) $cumCurrV,
                'prev_volume' => (float) $cumPrevV,
            ],
        ];
    }

    /**
     * Terapkan filter komoditas secara eksak untuk kode digit (HS2/HS8 dengan leading zero)
     * agar tidak mencocokkan deskripsi komoditas lain yang kebetulan memuat angka tersebut.
     */
    private function applyKomoditiFilter($query, string $kom, string $tipeSumber, bool $forMts = false): void
    {
        $kom = trim($kom);
        $isExactCode = preg_match('/^\d{2,10}$/', $kom) === 1;

        $query->where(function ($q) use ($kom, $tipeSumber, $forMts, $isExactCode) {
            if ($forMts) {
                $q->where('mts.hs2', $kom)
                    ->orWhere('h.hs2', $kom)
                    ->orWhere('h.hs_code', $kom);
                if (!$isExactCode) {
                    $q->orWhere('h.hs2_desc', 'like', "%{$kom}%");
                }
                return;
            }

            $q->where('h.hs2', $kom)
                ->orWhere('h.hs_code', $kom);
            if (!$isExactCode) {
                $q->orWhere('h.hs2_desc', 'like', "%{$kom}%");
            }
            if ($tipeSumber === 'neraca') {
                $q->orWhere(function ($sub) use ($kom, $isExactCode) {
                    $sub->whereNull('t.hs_id')
                        ->where(function ($raw) use ($kom, $isExactCode) {
                            $raw->whereRaw('SUBSTR(t.hs_code_raw, 1, 2) = ?', [$kom])
                                ->orWhere('t.hs_code_raw', $kom);
                            if (!$isExactCode) {
                                $raw->orWhere('t.hs_desc_raw', 'like', "%{$kom}%");
                            }
                        });
                });
            }
        });
    }
}
