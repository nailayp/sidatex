<?php

namespace App\Http\Controllers;

use App\Services\StatisticsCalculationService;
use App\Support\ExportFilename;
use App\Support\ExportTempDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    protected StatisticsCalculationService $statService;

    public function __construct(StatisticsCalculationService $statService)
    {
        $this->statService = $statService;
    }

    /**
     * Halaman Dashboard Tunggal Terpadu Resmi SIDATEX.
     * Mengintegrasikan 4 Tab Analisis:
     * 1. Overview Global & Tren Perdagangan
     * 2. Tabulasi Time Series Komoditas
     * 3. Detail Analisis & Pemetaan Wilayah
     * 4. Neraca Perdagangan (Trade Balance)
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $allowedStatuses = $this->statService->getAllowedStatusesForUser($user);
        $canViewPrivate = in_array('PRIVATE', $allowedStatuses, true);

        $initialSumber = strtolower((string) $request->input('sumber', 'distribusi'));
        if (!in_array($initialSumber, ['distribusi', 'neraca'], true)) {
            $initialSumber = 'distribusi';
        }

        $initialJenis = $request->input('jenis', 'Ekspor');
        if (!in_array($initialJenis, ['Ekspor', 'Impor', 'Neraca'], true)) {
            $initialJenis = 'Ekspor';
        }

        $tahun = $request->filled('tahun') && $request->tahun !== 'ALL' ? (int) $request->tahun : null;

        $filterOptions = $this->statService->getAvailableFilterOptions($allowedStatuses);
        $availableYears = $filterOptions['years'];
        $selectedTahun = $tahun ?? (int) ($availableYears[0] ?? date('Y'));

        $sourceOptions = $filterOptions['by_source'][$initialSumber] ?? [
            'komoditis' => [],
            'kabkotas' => [],
            'kabkotas_by_jenis' => ['Ekspor' => [], 'Impor' => []],
            'negaras' => [],
            'pelabuhans' => [],
            'migas_options' => $filterOptions['migas_options'] ?? [],
        ];

        $rawKabInitial = in_array($initialJenis, ['Ekspor', 'Impor'], true)
            ? ($sourceOptions['kabkotas_by_jenis'][$initialJenis] ?? [])
            : ($sourceOptions['kabkotas'] ?? []);

        $komoditis = collect($sourceOptions['komoditis'])->map(fn ($r) => (object) $r);
        $kabkotas = collect($rawKabInitial)->map(fn ($r) => (object) $r);
        $negaras = collect($sourceOptions['negaras'])->map(fn ($r) => (object) $r);
        $pelabahans = collect($sourceOptions['pelabuhans'])->map(fn ($r) => (object) $r);
        $filterOptionsBySource = $filterOptions['by_source'];
        $migasOptions = $sourceOptions['migas_options'] ?? ['Non-Migas', 'Migas'];

        // Ringkasan ringkas berdampingan untuk kartu ikhtisar metodologi
        $distribusiSummary = DB::table('distribusi_transactions as t')
            ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
            ->whereIn('b.status', $allowedStatuses)
            ->where('t.tipe_sumber', 'distribusi')
            ->where('b.tipe_sumber', 'distribusi')
            ->whereNotIn('t.batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            })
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

        $neracaSummary = DB::table('neraca_transactions as t')
            ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
            ->whereIn('b.status', $allowedStatuses)
            ->where('t.tipe_sumber', 'neraca')
            ->where('b.tipe_sumber', 'neraca')
            ->whereNotIn('t.batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            })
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

        $activeBatchQuery = fn (string $source) => DB::table('data_batches')
            ->where('tipe_sumber', $source)
            ->whereNotIn('batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            });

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

        return view('dashboard', compact(
            'availableYears',
            'selectedTahun',
            'initialSumber',
            'initialJenis',
            'komoditis',
            'kabkotas',
            'negaras',
            'pelabahans',
            'filterOptionsBySource',
            'migasOptions',
            'distribusiSummary',
            'neracaSummary',
            'batchStats',
            'canViewPrivate'
        ));
    }

    /**
     * API JSON Ringkasan Metrik Resmi Dashboard.
     */
    public function metrics(Request $request): JsonResponse
    {
        $tahun = $request->filled('tahun') && $request->tahun !== 'ALL' ? (int) $request->tahun : null;
        $jenis = $request->input('jenis', 'Ekspor');
        $tipeSumber = strtolower((string) $request->input('tipe_sumber', 'distribusi'));
        $allowedStatuses = $this->statService->getAllowedStatusesForUser(Auth::user());

        $metrics = $this->statService->getOfficialDashboardMetrics($tahun, $jenis, $tipeSumber, $allowedStatuses);

        return response()->json([
            'success' => true,
            'data' => $metrics,
        ]);
    }

    /**
     * API JSON Data Lengkap Terfilter untuk 4 Tab Dashboard Tunggal SIDATEX.
     */
    public function data(Request $request): JsonResponse
    {
        return response()->json(
            $this->compileDashboardPayload($request, Auth::user(), false)
        );
    }

    /**
     * Ekspor Grafik / Seluruh Visualisasi Dashboard ke PDF Vektor Berkualitas Tinggi.
     */
    public function exportPdf(Request $request, \App\Services\DashboardPdfExportService $pdfService)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $user = Auth::user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $chart = strtolower(trim((string) $request->input('chart', 'all')));
        if ($chart !== 'all' && !array_key_exists($chart, \App\Services\DashboardPdfExportService::CHART_DEFINITIONS)) {
            abort(422, 'Parameter jenis visualisasi tidak valid.');
        }

        $payload = $this->compileDashboardPayload($request, $user, false);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $ctx = $payload['filter_context'] ?? [];
        $filename = ExportFilename::dashboardPdf($chart, $payload);

        $binary = $pdfService->renderPdfBinary($payload, $chart);

        DB::table('activity_logs')->insert([
            'user_id' => $user->id,
            'aktivitas' => 'Ekspor PDF Dashboard',
            'modul' => 'Dashboard',
            'deskripsi' => "Mengunduh PDF visualisasi ({$chart}) [Sumber: {$payload['tipe_sumber']}, Jenis: {$payload['jenis']}, Periode: " . ($ctx['periode_label'] ?? '-') . ']',
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Ekspor Tabel Dashboard Terfilter ke Excel (.xlsx) Menggunakan Sumber Data yang Sama.
     */
    public function exportExcel(Request $request, \App\Services\DashboardExcelExportService $excelService)
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $table = strtolower(trim((string) $request->input('table', 'ts_bulan_fob')));
        if (!array_key_exists($table, \App\Services\DashboardExcelExportService::TABLE_TITLES)) {
            abort(422, 'Parameter tabel ekspor tidak valid.');
        }

        $payload = $this->compileDashboardPayload($request, $user, true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $ctx = $payload['filter_context'] ?? [];
        $filename = ExportFilename::dashboardExcel($table, $payload);

        $tempPath = null;
        try {
            $tempPath = ExportTempDirectory::createTempFile('sdx_dash_xlsx_', 'xlsx');
            $excelService->exportToPath($payload, $table, $tempPath);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'aktivitas' => 'Ekspor Excel Dashboard',
                'modul' => 'Dashboard',
                'deskripsi' => "Mengunduh Excel tabel ({$table}) [Sumber: {$payload['tipe_sumber']}, Jenis: {$payload['jenis']}, Periode: " . ($ctx['periode_label'] ?? '-') . ']',
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            return response()->download($tempPath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            ExportTempDirectory::cleanup($tempPath);
            logger()->error('Gagal ekspor Excel Dashboard: ' . $e->getMessage());
            abort(500, 'Gagal mengekspor tabel Dashboard ke Excel.');
        }
    }

    /**
     * Kompilasi Data Terintegrasi Dashboard (Single Source of Truth untuk UI JSON, PDF Grafik, & Excel Tabel).
     *
     * @return array<string, mixed>
     */
    public function compileDashboardPayload(Request $request, $user, bool $fullTables = false): array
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

        $selectedTahun = $request->filled('tahun') && $request->tahun !== 'ALL' ? (int) $request->tahun : null;
        $selectedBulan = ($request->filled('bulan') && $request->bulan !== 'ALL' && (int) $request->bulan >= 1 && (int) $request->bulan <= 12)
            ? (int) $request->bulan
            : null;
        $selectedTriwulan = $this->parseQuarterNumber($request->input('triwulan'));

        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';

        // Query dasar transaksi aktif
        $baseQuery = DB::table($txTable . ' as t')
            ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
            ->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id')
            ->leftJoin('master_negara as n', 't.negara_id', '=', 'n.negara_id')
            ->leftJoin('master_kabkota as k', 't.kabkota_id', '=', 'k.kabkota_id')
            ->leftJoin('master_pelabuhan as p', 't.pelabuhan_id', '=', 'p.pelabuhan_id')
            ->whereIn('b.status', $allowedStatuses)
            ->where('t.tipe_sumber', $tipeSumber)
            ->where('b.tipe_sumber', $tipeSumber)
            ->whereNotIn('t.batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            });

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

        // Filter Komoditas (HS2 / Kode HS eksak, atau deskripsi bila input non-numerik; mendukung HS unmapped pada Neraca)
        if ($request->filled('komoditi') && $request->komoditi !== 'ALL') {
            $this->applyKomoditiFilter($baseQuery, (string) $request->komoditi, $tipeSumber, false);
        }

        // Filter Provinsi (opsional jika diberikan)
        if ($request->filled('provinsi_id') && $request->provinsi_id !== 'ALL') {
            $baseQuery->where('t.provinsi_id', (int) $request->provinsi_id);
        }

        // Filter Wilayah Kab/Kota
        if ($request->filled('kabkota_id') && $request->kabkota_id !== 'ALL') {
            $baseQuery->where('t.kabkota_id', (int) $request->kabkota_id);
        }

        // Filter Negara Mitra
        if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
            $baseQuery->where('t.negara_id', (int) $request->negara_id);
        }

        // Filter Pelabuhan
        if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
            $baseQuery->where('t.pelabuhan_id', (int) $request->pelabuhan_id);
        }

        // Filter Kategori Migas / Non-Migas (konsisten dengan definisi BPS SIDATEX, termasuk HS unmapped Neraca)
        if ($request->filled('migas') && $request->migas !== 'ALL') {
            if ($request->migas === 'Migas') {
                $baseQuery->where(function ($q) use ($tipeSumber) {
                    $q->where('h.sektor', 'like', '%Gas%')
                        ->orWhere('h.hs2', '27');
                    if ($tipeSumber === 'neraca') {
                        $q->orWhere(function ($raw) {
                            $raw->whereNull('t.hs_id')
                                ->whereRaw("SUBSTR(t.hs_code_raw, 1, 2) = '27'");
                        });
                    }
                });
            } else {
                $baseQuery->where(function ($q) {
                    $q->whereNull('h.sektor')->orWhere('h.sektor', 'not like', '%Gas%');
                })->where(function ($q2) {
                    $q2->whereNull('h.hs2')->orWhere('h.hs2', '!=', '27');
                });
                if ($tipeSumber === 'neraca') {
                    $baseQuery->where(function ($raw) {
                        $raw->whereNotNull('t.hs_id')
                            ->orWhereNull('t.hs_code_raw')
                            ->orWhereRaw("SUBSTR(t.hs_code_raw, 1, 2) != '27'");
                    });
                }
            }
        }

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

        // Nilai & Berat Migas vs Non-Migas (konsisten dengan filter Migas: HS2 = '27' atau sektor mengandung 'Gas')
        $migasFob = (float) (clone $query)
            ->where(function ($q) {
                $q->where('h.hs2', '27')->orWhere('h.sektor', 'like', '%Gas%');
            })
            ->sum('t.nilai');
        $nonMigasFob = max(0, $totalFob - $migasFob);
        $migasNetto = (float) (clone $query)
            ->where(function ($q) {
                $q->where('h.hs2', '27')->orWhere('h.sektor', 'like', '%Gas%');
            })
            ->sum('t.berat');
        $nonMigasNetto = max(0, $totalNetto - $migasNetto);

        // 2. Agregasi Kronologis Bulanan (1-12)
        $namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $migasSqlCond = "(h.hs2 = '27' OR h.sektor LIKE '%Gas%')";
        $nonMigasSqlCond = "((h.hs2 IS NULL OR h.hs2 != '27') AND (h.sektor IS NULL OR h.sektor NOT LIKE '%Gas%'))";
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
            $monthlyChronological['fobValues'][] = $row ? (float) $row->fob : 0;
            $monthlyChronological['nettoValues'][] = $row ? (float) $row->netto : 0;
            $monthlyChronological['migasFob'][] = $row ? (float) $row->migas_fob : 0;
            $monthlyChronological['nonMigasFob'][] = $row ? (float) $row->non_migas_fob : 0;
            $monthlyChronological['migasNetto'][] = $row ? (float) $row->migas_netto : 0;
            $monthlyChronological['nonMigasNetto'][] = $row ? (float) $row->non_migas_netto : 0;
        }

        // 3. Agregasi Triwulanan (Q1 - Q4)
        $quarterlyChronological = [
            'labels' => ['Triwulan I (Jan-Mar)', 'Triwulan II (Apr-Jun)', 'Triwulan III (Jul-Sep)', 'Triwulan IV (Okt-Des)'],
            'fobValues' => [
                array_sum(array_slice($monthlyChronological['fobValues'], 0, 3)),
                array_sum(array_slice($monthlyChronological['fobValues'], 3, 3)),
                array_sum(array_slice($monthlyChronological['fobValues'], 6, 3)),
                array_sum(array_slice($monthlyChronological['fobValues'], 9, 3)),
            ],
            'nettoValues' => [
                array_sum(array_slice($monthlyChronological['nettoValues'], 0, 3)),
                array_sum(array_slice($monthlyChronological['nettoValues'], 3, 3)),
                array_sum(array_slice($monthlyChronological['nettoValues'], 6, 3)),
                array_sum(array_slice($monthlyChronological['nettoValues'], 9, 3)),
            ],
            'migasFob' => [
                array_sum(array_slice($monthlyChronological['migasFob'], 0, 3)),
                array_sum(array_slice($monthlyChronological['migasFob'], 3, 3)),
                array_sum(array_slice($monthlyChronological['migasFob'], 6, 3)),
                array_sum(array_slice($monthlyChronological['migasFob'], 9, 3)),
            ],
            'nonMigasFob' => [
                array_sum(array_slice($monthlyChronological['nonMigasFob'], 0, 3)),
                array_sum(array_slice($monthlyChronological['nonMigasFob'], 3, 3)),
                array_sum(array_slice($monthlyChronological['nonMigasFob'], 6, 3)),
                array_sum(array_slice($monthlyChronological['nonMigasFob'], 9, 3)),
            ],
            'migasNetto' => [
                array_sum(array_slice($monthlyChronological['migasNetto'], 0, 3)),
                array_sum(array_slice($monthlyChronological['migasNetto'], 3, 3)),
                array_sum(array_slice($monthlyChronological['migasNetto'], 6, 3)),
                array_sum(array_slice($monthlyChronological['migasNetto'], 9, 3)),
            ],
            'nonMigasNetto' => [
                array_sum(array_slice($monthlyChronological['nonMigasNetto'], 0, 3)),
                array_sum(array_slice($monthlyChronological['nonMigasNetto'], 3, 3)),
                array_sum(array_slice($monthlyChronological['nonMigasNetto'], 6, 3)),
                array_sum(array_slice($monthlyChronological['nonMigasNetto'], 9, 3)),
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
            $rowQuartersFob = [0, 0, 0, 0];
            $rowQuartersNetto = [0, 0, 0, 0];

            $commData = $commMonthlyAll->get($comm, collect());

            $momGrowth = null;
            $latestCommMonth = null;

            for ($m = 1; $m <= 12; $m++) {
                $fobVal = $commData->has($m) ? (float) $commData->get($m)->fob : 0.0;
                $nettoVal = $commData->has($m) ? (float) $commData->get($m)->netto : 0.0;
                $rowMonthsFob[] = $fobVal;
                $rowMonthsNetto[] = $nettoVal;

                $qIdx = (int) floor(($m - 1) / 3);
                $rowQuartersFob[$qIdx] += $fobVal;
                $rowQuartersNetto[$qIdx] += $nettoVal;

                if ($fobVal > 0) {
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
                'total' => array_sum($rowMonthsFob),
                'mom_growth' => $momGrowth
            ];

            $pivotBulanNetto[] = [
                'komoditi' => $comm,
                'values' => $rowMonthsNetto,
                'total' => array_sum($rowMonthsNetto)
            ];

            $pivotTriwulanFob[] = [
                'komoditi' => $comm,
                'values' => $rowQuartersFob,
                'total' => array_sum($rowQuartersFob)
            ];

            $pivotTriwulanNetto[] = [
                'komoditi' => $comm,
                'values' => $rowQuartersNetto,
                'total' => array_sum($rowQuartersNetto)
            ];
        }

        // 9. Tabel Analisis Pertumbuhan (Tab 3: MoM & QoQ sesuai metodologi BPS dan Kebijakan B)
        $growthMomTable = [];
        $runningCumulativeMom = '0.000000';
        for ($m = 1; $m <= 12; $m++) {
            $currRow = $bulanAgg->get($m);
            $valStr = $currRow ? bcadd((string) $currRow->fob, '0', 6) : '0.000000';
            if (bccomp($valStr, '0', 6) > 0) {
                $runningCumulativeMom = bcadd($runningCumulativeMom, $valStr, 6);
                // MoM wajib membandingkan terhadap bulan tepat sebelumnya ($m - 1), bukan bulan non-nol terpisah
                $prevRow = ($m > 1) ? $bulanAgg->get($m - 1) : null;
                $prevStr = $prevRow ? bcadd((string) $prevRow->fob, '0', 6) : null;
                $growthPct = ($prevStr !== null && bccomp($prevStr, '0', 6) > 0)
                    ? $this->statService->calcBpsGrowth($valStr, $prevStr)
                    : null;

                $growthMomTable[] = [
                    'periode' => $namaBulan[$m],
                    'nilai' => (float) $valStr,
                    'growth' => $growthPct,
                    'kumulatif' => (float) $runningCumulativeMom
                ];
            }
        }

        // QoQ (Kebijakan B): Valid HANYA jika triwulan berjalan DAN triwulan tepat sebelumnya sama-sama lengkap 3 bulan
        $quarterComplete = [];
        $quarterSumStr = [];
        for ($qIdx = 0; $qIdx < 4; $qIdx++) {
            $qStart = ($qIdx * 3) + 1;
            $qEnd = $qStart + 2;
            $isFull = true;
            $qSum = '0.000000';
            for ($mm = $qStart; $mm <= $qEnd; $mm++) {
                $mRow = $bulanAgg->get($mm);
                $mStr = $mRow ? bcadd((string) $mRow->fob, '0', 6) : '0.000000';
                if (bccomp($mStr, '0', 6) <= 0) {
                    $isFull = false;
                } else {
                    $qSum = bcadd($qSum, $mStr, 6);
                }
            }
            $quarterComplete[$qIdx] = $isFull;
            $quarterSumStr[$qIdx] = $qSum;
        }

        $growthQoqTable = [];
        $runningCumulativeQoq = '0.000000';
        foreach ($quarterlyChronological['labels'] as $idx => $label) {
            $qStr = $quarterSumStr[$idx];
            if (bccomp($qStr, '0', 6) > 0) {
                $runningCumulativeQoq = bcadd($runningCumulativeQoq, $qStr, 6);
                $qGrowth = ($idx > 0 && $quarterComplete[$idx] && $quarterComplete[$idx - 1])
                    ? $this->statService->calcBpsGrowth($qStr, $quarterSumStr[$idx - 1])
                    : null;

                $growthQoqTable[] = [
                    'periode' => $label,
                    'nilai' => (float) $qStr,
                    'growth' => $qGrowth,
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
            $eStr = isset($eksporMonthlyAgg[$m]) ? bcadd((string) $eksporMonthlyAgg[$m], '0', 6) : '0.000000';
            $iStr = isset($imporMonthlyAgg[$m]) ? bcadd((string) $imporMonthlyAgg[$m], '0', 6) : '0.000000';
            $hasE = bccomp($eStr, '0', 6) > 0;
            $hasI = bccomp($iStr, '0', 6) > 0;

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
                    'ekspor' => (float) $eStr,
                    'impor' => (float) $iStr,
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

        $filterContext = $this->buildFilterContext($request, $tipeSumber, $jenis, $periodeMode, $selectedTahun, $selectedBulan, $selectedTriwulan, $allowedStatuses, $namaBulan);

        return [
            'success' => true,
            'tipe_sumber' => $tipeSumber,
            'jenis' => $activeJenis,
            'periode_mode' => $periodeMode,
            'filter_context' => $filterContext,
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
                'mtom' => $periodeMode === 'bulanan' ? ($periodAnalysis['mtom'] ?? $metricsOfficial['mtom']) : null,
                'mtom_volume' => $periodeMode === 'bulanan' ? ($periodAnalysis['mtom_volume'] ?? $metricsOfficial['mtom_volume'] ?? null) : null,
                'qtoq' => in_array($periodeMode, ['bulanan', 'triwulanan'], true) ? ($periodAnalysis['qtoq'] ?? ($periodeMode === 'bulanan' ? $metricsOfficial['qtoq'] : null)) : null,
                'qtoq_volume' => in_array($periodeMode, ['bulanan', 'triwulanan'], true) ? ($periodAnalysis['qtoq_volume'] ?? ($periodeMode === 'bulanan' ? ($metricsOfficial['qtoq_volume'] ?? null) : null)) : null,
                'yony' => $periodAnalysis['yony_fob'],
                'yony_volume' => $periodAnalysis['yony_volume'],
                'volume_unit' => 'kg',
                'ctoc' => $periodeMode === 'bulanan' ? ($periodAnalysis['ctoc'] ?? $metricsOfficial['ctoc']) : null,
                'ctoc_volume' => $periodeMode === 'bulanan' ? ($periodAnalysis['ctoc_volume'] ?? $metricsOfficial['ctoc_volume'] ?? null) : null,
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
        if ($raw === null || $raw === '' || $raw === 'ALL') {
            return null;
        }
        $val = trim((string) $raw);
        return match ($val) {
            '1', 'Tw-I', 'Triwulan I' => 1,
            '2', 'Tw-II', 'Triwulan II' => 2,
            '3', 'Tw-III', 'Triwulan III' => 3,
            '4', 'Tw-IV', 'Triwulan IV' => 4,
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function quarterMonthCodes(int $quarter): array
    {
        $start = ($quarter - 1) * 3 + 1;
        return [
            sprintf('%02d', $start),
            sprintf('%02d', $start + 1),
            sprintf('%02d', $start + 2),
        ];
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

            if ($request->filled('komoditi') && $request->komoditi !== 'ALL') {
                $this->applyKomoditiFilter($mtsQuery, (string) $request->komoditi, $tipeSumber, true);
            }
            if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
                $mtsQuery->where('mts.negara_id', (int) $request->negara_id);
            }
            if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
                $mtsQuery->where('mts.pelabuhan_id', (int) $request->pelabuhan_id);
            }
            if ($request->filled('migas') && $request->migas !== 'ALL') {
                if ($request->migas === 'Migas') {
                    $mtsQuery->where('mts.is_migas', true);
                } else {
                    $mtsQuery->where('mts.is_migas', false);
                }
            }

            $rows = $mtsQuery
                ->select('mts.tahun', 'mts.bulan', DB::raw('COUNT(*) as row_count'), DB::raw('SUM(mts.total_nilai) as fob'), DB::raw('SUM(mts.total_berat) as netto'))
                ->groupBy('mts.tahun', 'mts.bulan')
                ->get();
        } else {
            // Filter Kab/Kota atau Provinsi dievaluasi langsung pada tabel transaksi agar dimensi akurat
            $txCompQuery = DB::table($txTable . ' as t')
                ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
                ->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id')
                ->whereIn('b.status', $allowedStatuses)
                ->where('t.tipe_sumber', $tipeSumber)
                ->where('b.tipe_sumber', $tipeSumber)
                ->where('t.jenis_transaksi', $activeJenis)
                ->whereIn('t.tahun', [$tahunStr, $prevTahunStr])
                ->whereNotIn('t.batch_id', function ($sub) {
                    $sub->select('batch_id')->from('trash')->whereNull('restored_at');
                });

            if ($hasProvinsiFilter) {
                $txCompQuery->where('t.provinsi_id', (int) $request->provinsi_id);
            }
            if ($hasKabkotaFilter) {
                $txCompQuery->where('t.kabkota_id', (int) $request->kabkota_id);
            }

            if ($request->filled('komoditi') && $request->komoditi !== 'ALL') {
                $this->applyKomoditiFilter($txCompQuery, (string) $request->komoditi, $tipeSumber, false);
            }
            if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
                $txCompQuery->where('t.negara_id', (int) $request->negara_id);
            }
            if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
                $txCompQuery->where('t.pelabuhan_id', (int) $request->pelabuhan_id);
            }
            if ($request->filled('migas') && $request->migas !== 'ALL') {
                if ($request->migas === 'Migas') {
                    $txCompQuery->where(function ($q) {
                        $q->where('h.sektor', 'like', '%Gas%')->orWhere('h.hs2', '27');
                    });
                } else {
                    $txCompQuery->where(function ($q) {
                        $q->whereNull('h.sektor')->orWhere('h.sektor', 'not like', '%Gas%');
                    })->where(function ($q2) {
                        $q2->whereNull('h.hs2')->orWhere('h.hs2', '!=', '27');
                    });
                }
            }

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
            return [
                'fob' => null,
                'volume' => null,
                'label' => $label,
                'detail' => ['curr_nilai' => null, 'prev_nilai' => null, 'curr_volume' => null, 'prev_volume' => null],
            ];
        }

        return [
            'fob' => $this->statService->calcBpsGrowth($currFobSum, $prevFobSum),
            'volume' => $this->statService->calcBpsGrowth($currVolSum, $prevVolSum),
            'label' => $label,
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
        $hasAnyPrevCum = false;

        for ($mm = 1; $mm <= $targetBulan; $mm++) {
            if (!empty($hasCurr[$mm])) {
                $cumCurrF = bcadd($cumCurrF, $nilaiCurr[$mm] ?? '0.000000', 6);
                $cumCurrV = bcadd($cumCurrV, $beratCurr[$mm] ?? '0.000000', 6);
            }
            if (!empty($hasPrev[$mm])) {
                $cumPrevF = bcadd($cumPrevF, $nilaiPrev[$mm] ?? '0.000000', 6);
                $cumPrevV = bcadd($cumPrevV, $beratPrev[$mm] ?? '0.000000', 6);
                $hasAnyPrevCum = true;
            }
        }

        if (!$hasAnyPrevCum) {
            return [
                'fob' => null,
                'volume' => null,
                'label' => $label,
                'detail' => ['curr_nilai' => (float) $cumCurrF, 'prev_nilai' => null, 'curr_volume' => (float) $cumCurrV, 'prev_volume' => null],
            ];
        }

        return [
            'fob' => $this->statService->calcBpsGrowth($cumCurrF, $cumPrevF),
            'volume' => $this->statService->calcBpsGrowth($cumCurrV, $cumPrevV),
            'label' => $label,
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
