<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\DashboardAnalyticsService;
use App\Services\HsMigasClassifier;
use App\Services\StatisticsCalculationService;
use App\Support\ExportFilename;
use App\Support\ExportTempDirectory;
use App\Support\PeriodYearHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    protected StatisticsCalculationService $statService;
    protected HsMigasClassifier $migasClassifier;
    protected DashboardAnalyticsService $analyticsService;

    public function __construct(
        StatisticsCalculationService $statService,
        ?HsMigasClassifier $migasClassifier = null,
        ?DashboardAnalyticsService $analyticsService = null
    ) {
        $this->statService = $statService;
        $this->migasClassifier = $migasClassifier ?? app(HsMigasClassifier::class);
        $this->analyticsService = $analyticsService ?? app(DashboardAnalyticsService::class);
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

        $filterOptions = $this->statService->getAvailableFilterOptions($allowedStatuses);

        $sourceOptions = $filterOptions['by_source'][$initialSumber] ?? [
            'years' => [],
            'years_by_jenis' => ['Ekspor' => [], 'Impor' => []],
            'komoditis' => [],
            'kabkotas' => [],
            'kabkotas_by_jenis' => ['Ekspor' => [], 'Impor' => []],
            'negaras' => [],
            'pelabuhans' => [],
            'migas_options' => $filterOptions['migas_options'] ?? [],
        ];

        $sourceYears = $sourceOptions['years'] ?? $filterOptions['years'];
        $jenisYears = in_array($initialJenis, ['Ekspor', 'Impor'], true)
            ? ($sourceOptions['years_by_jenis'][$initialJenis] ?? [])
            : [];
        $availableYears = !empty($jenisYears) ? $jenisYears : $sourceYears;
        $selectedTahun = PeriodYearHelper::resolveSelectedYear(
            $request->input('tahun'),
            $availableYears,
            true,
            $availableYears[0] ?? 'ALL'
        );

        $rawKabInitial = in_array($initialJenis, ['Ekspor', 'Impor'], true)
            ? ($sourceOptions['kabkotas_by_jenis'][$initialJenis] ?? [])
            : ($sourceOptions['kabkotas'] ?? []);

        $komoditis = collect($sourceOptions['komoditis'])->map(fn ($r) => (object) $r);
        $kabkotas = collect($rawKabInitial)->map(fn ($r) => (object) $r);
        $negaras = collect($sourceOptions['negaras'])->map(fn ($r) => (object) $r);
        $pelabahans = collect($sourceOptions['pelabuhans'])->map(fn ($r) => (object) $r);
        $filterOptionsBySource = $filterOptions['by_source'];
        $migasOptions = $sourceOptions['migas_options'] ?? ['Non-Migas', 'Migas'];

        // Ringkasan metodologi & statistik batch aktif didelegasikan ke DashboardAnalyticsService
        $overview = $this->analyticsService->getIndexOverviewData($allowedStatuses, $canViewPrivate);
        $distribusiSummary = $overview['distribusiSummary'];
        $neracaSummary = $overview['neracaSummary'];
        $batchStats = $overview['batchStats'];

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
        $tahun = PeriodYearHelper::normalizeYearParam($request->input('tahun'));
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
            $this->analyticsService->compilePayload($request, Auth::user(), false)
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

        $payload = $this->analyticsService->compilePayload($request, $user, false);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $ctx = $payload['filter_context'] ?? [];
        $filename = ExportFilename::dashboardPdf($chart, $payload);

        $binary = $pdfService->renderPdfBinary($payload, $chart);

        ActivityLogger::logMandatory(
            'Ekspor PDF Dashboard',
            'Dashboard',
            "Mengunduh PDF visualisasi ({$chart}) [Sumber: {$payload['tipe_sumber']}, Jenis: {$payload['jenis']}, Periode: " . ($ctx['periode_label'] ?? '-') . ']',
            (int) $user->id,
            $request->ip()
        );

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

        $payload = $this->analyticsService->compilePayload($request, $user, true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $ctx = $payload['filter_context'] ?? [];
        $filename = ExportFilename::dashboardExcel($table, $payload);

        $tempPath = null;
        try {
            $tempPath = ExportTempDirectory::createTempFile('sdx_dash_xlsx_', 'xlsx');
            $excelService->exportToPath($payload, $table, $tempPath);

            ActivityLogger::logMandatory(
                'Ekspor Excel Dashboard',
                'Dashboard',
                "Mengunduh Excel tabel ({$table}) [Sumber: {$payload['tipe_sumber']}, Jenis: {$payload['jenis']}, Periode: " . ($ctx['periode_label'] ?? '-') . ']',
                (int) $user->id,
                $request->ip()
            );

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
    /**
     * Kompilasi Data Terintegrasi Dashboard (delegator kompatibilitas ke DashboardAnalyticsService).
     *
     * @return array<string, mixed>
     */
    public function compileDashboardPayload(Request $request, $user, bool $fullTables = false): array
    {
        return $this->analyticsService->compilePayload($request, $user, $fullTables);
    }
}
