<?php

namespace App\Http\Controllers;

use App\Services\StatisticsCalculationService;
use App\Support\PeriodYearHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnalisisController extends Controller
{
    protected StatisticsCalculationService $statService;

    public function __construct(StatisticsCalculationService $statService)
    {
        $this->statService = $statService;
    }

    /**
     * Menampilkan antarmuka analisis perdagangan ekspor-impor.
     */
    public function index(Request $request)
    {
        $allowedStatuses = $this->statService->getAllowedStatusesForUser(Auth::user());
        $filterOptions = $this->statService->getAvailableFilterOptions($allowedStatuses);
        $distOpts = $filterOptions['by_source']['distribusi'] ?? [
            'years' => [],
            'years_by_jenis' => ['Ekspor' => [], 'Impor' => []],
        ];

        $rawJenis = trim((string) $request->input('jenis', 'Ekspor'));
        $selectedJenis = in_array($rawJenis, ['Ekspor', 'Impor'], true) ? $rawJenis : 'Ekspor';

        $yearsByJenis = [
            'Ekspor' => !empty($distOpts['years_by_jenis']['Ekspor'])
                ? $distOpts['years_by_jenis']['Ekspor']
                : ($distOpts['years'] ?? []),
            'Impor' => !empty($distOpts['years_by_jenis']['Impor'])
                ? $distOpts['years_by_jenis']['Impor']
                : ($distOpts['years'] ?? []),
        ];
        $availableYears = $yearsByJenis[$selectedJenis] ?? ($distOpts['years'] ?? []);
        $selectedYear = PeriodYearHelper::resolveSelectedYear(
            $request->input('tahun'),
            $availableYears,
            true,
            $availableYears[0] ?? 'ALL'
        );

        return view('pages.analisis-perdagangan', compact('availableYears', 'yearsByJenis', 'selectedYear', 'selectedJenis'));
    }

    /**
     * API JSON menyajikan data analitik agregat (Top Komoditas, Top Negara, Pelabuhan).
     */
    public function getData(Request $request)
    {
        $allowedStatuses = $this->statService->getAllowedStatusesForUser(Auth::user());
        $rawJenis = trim((string) $request->input('jenis', 'Ekspor'));
        $jenis = in_array($rawJenis, ['Ekspor', 'Impor'], true) ? $rawJenis : 'Ekspor';

        $rawTahun = trim((string) $request->input('tahun', ''));
        $isAllYears = strtoupper($rawTahun) === 'ALL';
        $tahunInt = null;

        if (!$isAllYears) {
            if ($rawTahun === '') {
                $filterOptions = $this->statService->getAvailableFilterOptions($allowedStatuses);
                $distOpts = $filterOptions['by_source']['distribusi'] ?? ['years' => [], 'years_by_jenis' => []];
                $yearsForJenis = !empty($distOpts['years_by_jenis'][$jenis])
                    ? $distOpts['years_by_jenis'][$jenis]
                    : ($distOpts['years'] ?? []);
                if (!empty($yearsForJenis)) {
                    $tahunInt = (int) $yearsForJenis[0];
                } else {
                    $isAllYears = true;
                }
            } else {
                $tahunInt = PeriodYearHelper::normalizeYearParam($rawTahun);
                if ($tahunInt === null) {
                    $tahunInt = (int) date('Y');
                }
            }
        }

        // Query dasar transaksi sesuai visibilitas peran & isolasi sumber Distribusi
        $baseQuery = DB::table('distribusi_transactions')
            ->join('data_batches', 'distribusi_transactions.batch_id', '=', 'data_batches.batch_id')
            ->whereIn('data_batches.status', $allowedStatuses)
            ->where('distribusi_transactions.tipe_sumber', 'distribusi')
            ->where('data_batches.tipe_sumber', 'distribusi')
            ->whereNotIn('distribusi_transactions.batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            })
            ->where('distribusi_transactions.jenis_transaksi', $jenis);

        if (!$isAllYears && $tahunInt !== null) {
            $baseQuery->where('distribusi_transactions.tahun', sprintf('%04d', $tahunInt));
        }

        $rawGrandTotalFob = (float) ((clone $baseQuery)->sum('distribusi_transactions.nilai') ?? 0.0);
        $grandTotalDivisor = $rawGrandTotalFob > 0.0 ? $rawGrandTotalFob : 1.0;

        // 1. Top 10 Komoditas berdasarkan Golongan HS (hs2_desc)
        $topKomoditas = (clone $baseQuery)
            ->leftJoin('master_hs', 'distribusi_transactions.hs_id', '=', 'master_hs.hs_id')
            ->select(
                DB::raw("COALESCE(master_hs.hs2, 'LAIN') as hs2"),
                DB::raw("COALESCE(master_hs.hs2_desc, 'Lain-lain') as komoditas"),
                DB::raw("SUM(distribusi_transactions.nilai) as total_fob"),
                DB::raw("SUM(distribusi_transactions.berat) as total_berat")
            )
            ->groupBy('hs2', 'komoditas')
            ->orderByDesc('total_fob')
            ->limit(10)
            ->get()
            ->map(function ($item) use ($grandTotalDivisor) {
                $item->total_fob = (float) $item->total_fob;
                $item->total_fob_juta = round($item->total_fob / 1000000, 2);
                $item->share_persen = round(($item->total_fob / $grandTotalDivisor) * 100, 2);
                return $item;
            });

        // 2. Top 10 Negara Mitra Dagang Utama
        $topNegara = (clone $baseQuery)
            ->leftJoin('master_negara', 'distribusi_transactions.negara_id', '=', 'master_negara.negara_id')
            ->select(
                DB::raw("COALESCE(master_negara.nama_negara, 'Lainnya') as negara"),
                DB::raw("COALESCE(master_negara.kode_negara, 'OTH') as kode_negara"),
                DB::raw("SUM(distribusi_transactions.nilai) as total_fob"),
                DB::raw("SUM(distribusi_transactions.berat) as total_berat")
            )
            ->groupBy('negara', 'kode_negara')
            ->orderByDesc('total_fob')
            ->limit(10)
            ->get()
            ->map(function ($item) use ($grandTotalDivisor) {
                $item->total_fob = (float) $item->total_fob;
                $item->total_fob_juta = round($item->total_fob / 1000000, 2);
                $item->share_persen = round(($item->total_fob / $grandTotalDivisor) * 100, 2);
                return $item;
            });

        // 3. Kontribusi Pelabuhan Muat/Bongkar
        $topPelabuhan = (clone $baseQuery)
            ->leftJoin('master_pelabuhan', 'distribusi_transactions.pelabuhan_id', '=', 'master_pelabuhan.pelabuhan_id')
            ->select(
                DB::raw("COALESCE(master_pelabuhan.nama_pelabuhan, 'Lainnya') as pelabuhan"),
                DB::raw("SUM(distribusi_transactions.nilai) as total_fob"),
                DB::raw("SUM(distribusi_transactions.berat) as total_berat")
            )
            ->groupBy('pelabuhan')
            ->orderByDesc('total_fob')
            ->limit(5)
            ->get()
            ->map(function ($item) use ($grandTotalDivisor) {
                $item->total_fob = (float) $item->total_fob;
                $item->total_fob_juta = round($item->total_fob / 1000000, 2);
                $item->share_persen = round(($item->total_fob / $grandTotalDivisor) * 100, 2);
                return $item;
            });

        // 4. Metrik resmi Dashboard (sesuai visibilitas peran & non-Trash; pertumbuhan tidak dihitung lintas tahun pada mode ALL)
        if ($isAllYears || $tahunInt === null) {
            $growth = [
                'mtom' => null,
                'qtoq' => null,
                'yony' => null,
                'ctoc' => null,
            ];
            $growthReasons = [
                'ctoc' => 'Perbandingan pertumbuhan tidak dihitung pada mode Semua Tahun.',
            ];
            $monthlyTrend = [];
        } else {
            $metrics = $this->statService->getOfficialDashboardMetrics($tahunInt, $jenis, 'distribusi', $allowedStatuses);
            $growth = [
                'mtom' => $metrics['mtom'],
                'qtoq' => $metrics['qtoq'],
                'yony' => $metrics['yony'],
                'ctoc' => $metrics['ctoc'],
            ];
            $growthReasons = [
                'ctoc' => $metrics['ctoc_reason'] ?? null,
            ];
            $monthlyTrend = $metrics['monthly_trend'];
        }

        return response()->json([
            'success' => true,
            'tahun' => $isAllYears ? 'ALL' : $tahunInt,
            'jenis' => $jenis,
            'grand_total_fob' => $rawGrandTotalFob,
            'grand_total_fob_juta' => round($rawGrandTotalFob / 1000000, 2),
            'top_komoditas' => $topKomoditas,
            'top_negara' => $topNegara,
            'top_pelabuhan' => $topPelabuhan,
            'growth' => $growth,
            'growth_reasons' => $growthReasons,
            'monthly_trend' => $monthlyTrend,
        ]);
    }
}
