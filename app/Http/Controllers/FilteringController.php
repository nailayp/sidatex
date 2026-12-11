<?php

namespace App\Http\Controllers;

use App\Services\StatisticsCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FilteringController extends Controller
{
    public function __construct(
        private readonly StatisticsCalculationService $statService
    ) {
    }

    /**
     * Menampilkan halaman filtering dan penelusuran data transaksi.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $allowedStatuses = $this->statService->getAllowedStatusesForUser($user);
        $filterOptions = $this->statService->getAvailableFilterOptions($allowedStatuses);

        $availableYears = $filterOptions['years'];
        $defaultTahun = (string) ($availableYears[0] ?? date('Y'));

        $rawSumber = strtolower(trim((string) ($request->input('tipe_sumber') ?: $request->input('sumber', 'distribusi'))));
        $initialSumber = in_array($rawSumber, ['distribusi', 'neraca'], true) ? $rawSumber : 'distribusi';

        $rawMode = strtolower(trim((string) $request->input('periode_mode', 'bulanan')));
        $initialPeriodeMode = in_array($rawMode, ['bulanan', 'triwulanan', 'tahunan'], true) ? $rawMode : 'bulanan';

        $rawJenis = trim((string) ($request->input('jenis_transaksi') ?: $request->input('jenis', '')));
        if ($rawJenis === '' && !$request->boolean('from_dashboard') && !$request->hasAny(['tahun', 'bulan', 'triwulan', 'migas', 'komoditi', 'hs2', 'kabkota_id', 'negara_id', 'pelabuhan_id', 'tipe_sumber', 'sumber', 'jenis', 'jenis_transaksi'])) {
            $initialJenis = 'Ekspor';
        } elseif (in_array($rawJenis, ['Ekspor', 'Impor'], true)) {
            $initialJenis = $rawJenis;
        } else {
            $initialJenis = '';
        }

        $rawTahun = trim((string) $request->input('tahun', ''));
        if ($rawTahun === '') {
            $initialTahun = $defaultTahun;
        } elseif (strtoupper($rawTahun) === 'ALL') {
            $initialTahun = 'ALL';
        } elseif (preg_match('/^\d{4}$/', $rawTahun) === 1 && in_array((int) $rawTahun, $availableYears, true)) {
            $initialTahun = $rawTahun;
        } else {
            $initialTahun = $defaultTahun;
        }

        $initialBulan = '';
        if ($initialPeriodeMode === 'bulanan') {
            $rawBulan = trim((string) $request->input('bulan', ''));
            if ($rawBulan !== '' && strtoupper($rawBulan) !== 'ALL' && ctype_digit($rawBulan)) {
                $bInt = (int) $rawBulan;
                if ($bInt >= 1 && $bInt <= 12) {
                    $initialBulan = (string) $bInt;
                }
            }
        }

        $initialTriwulan = '';
        if ($initialPeriodeMode !== 'tahunan') {
            $twNum = $this->parseQuarterNumber($request->input('triwulan'));
            if ($twNum !== null) {
                $initialTriwulan = (string) $twNum;
            }
        }

        $rawMigas = trim((string) $request->input('migas', 'ALL'));
        $initialMigas = in_array($rawMigas, ['Migas', 'Non-Migas'], true) ? $rawMigas : 'ALL';

        $sourceOpts = $filterOptions['by_source'][$initialSumber] ?? [
            'komoditis' => [],
            'kabkotas' => [],
            'kabkotas_by_jenis' => ['Ekspor' => [], 'Impor' => []],
            'negaras' => [],
            'pelabuhans' => [],
            'migas_options' => $filterOptions['migas_options'] ?? [],
        ];

        $rawKabOptions = in_array($initialJenis, ['Ekspor', 'Impor'], true)
            ? ($sourceOpts['kabkotas_by_jenis'][$initialJenis] ?? [])
            : ($sourceOpts['kabkotas'] ?? []);

        $validKabIds = array_map(fn ($r) => (string) $r['kabkota_id'], $rawKabOptions);
        $rawKab = trim((string) $request->input('kabkota_id', 'ALL'));
        $initialKabkota = (ctype_digit($rawKab) && in_array($rawKab, $validKabIds, true)) ? $rawKab : 'ALL';

        $validHs2 = array_map(fn ($r) => (string) $r['hs2'], $sourceOpts['komoditis']);
        $rawHs2 = trim((string) ($request->filled('hs2') ? $request->input('hs2') : $request->input('komoditi', 'ALL')));
        $initialHs2 = ($rawHs2 !== '' && strtoupper($rawHs2) !== 'ALL' && in_array($rawHs2, $validHs2, true)) ? $rawHs2 : 'ALL';

        $validNegIds = array_map(fn ($r) => (string) $r['negara_id'], $sourceOpts['negaras']);
        $rawNeg = trim((string) $request->input('negara_id', 'ALL'));
        $initialNegara = (ctype_digit($rawNeg) && in_array($rawNeg, $validNegIds, true)) ? $rawNeg : 'ALL';

        $validPelIds = array_map(fn ($r) => (string) $r['pelabuhan_id'], $sourceOpts['pelabuhans']);
        $rawPel = trim((string) $request->input('pelabuhan_id', 'ALL'));
        $initialPelabuhan = (ctype_digit($rawPel) && in_array($rawPel, $validPelIds, true)) ? $rawPel : 'ALL';

        $initialFilters = [
            'tipe_sumber' => $initialSumber,
            'periode_mode' => $initialPeriodeMode,
            'jenis_transaksi' => $initialJenis,
            'tahun' => $initialTahun,
            'bulan' => $initialBulan,
            'triwulan' => $initialTriwulan,
            'migas' => $initialMigas,
            'kabkota_id' => $initialKabkota,
            'hs2' => $initialHs2,
            'negara_id' => $initialNegara,
            'pelabuhan_id' => $initialPelabuhan,
            'per_page' => in_array((int) $request->input('per_page', 10), [10, 25, 50, 100], true) ? (int) $request->input('per_page', 10) : 10,
            'from_dashboard' => $request->boolean('from_dashboard'),
        ];

        $provinsis = DB::table('master_provinsi')->orderBy('nama_provinsi')->get();
        $kabkotas = collect($rawKabOptions)->map(fn ($r) => (object) $r);
        $negaras = collect($sourceOpts['negaras'])->map(fn ($r) => (object) $r);
        $hs_codes = collect($sourceOpts['komoditis'])->map(fn ($r) => (object) $r);
        $pelabahans = collect($sourceOpts['pelabuhans'])->map(fn ($r) => (object) $r);
        $filterOptionsBySource = $filterOptions['by_source'];
        $migasOptions = $sourceOpts['migas_options'] ?? ['Non-Migas', 'Migas'];

        return view('pages.filtering-data', compact(
            'availableYears',
            'provinsis',
            'kabkotas',
            'negaras',
            'hs_codes',
            'pelabahans',
            'filterOptionsBySource',
            'migasOptions',
            'initialFilters'
        ));
    }

    /**
     * API Query penelusuran data transaksi berdasarkan kriteria filter.
     */
    public function query(Request $request)
    {
        $built = $this->buildFilteredTransactionQuery($request, Auth::user());
        if (isset($built['error_response'])) {
            return $built['error_response'];
        }

        $query = $built['query'];
        $tipeSumber = $built['tipe_sumber'];

        // Hitung total ringkasan dengan presisi DECIMAL(20,6) via BCMath
        $summaryAgg = (clone $query)
            ->selectRaw('COUNT(*) as total_rows, COALESCE(SUM(t.nilai), 0) as total_nilai, COALESCE(SUM(t.berat), 0) as total_berat')
            ->first();

        $totalRows = (int) ($summaryAgg->total_rows ?? 0);
        $totalNilaiExact = bcadd((string) ($summaryAgg->total_nilai ?? '0'), '0', 6);
        $totalBeratExact = bcadd((string) ($summaryAgg->total_berat ?? '0'), '0', 6);
        $totalNilaiJuta = round((float) bcdiv($totalNilaiExact, '1000000', 6), 2);
        $totalBeratRibuTon = round((float) bcdiv($totalBeratExact, '1000000', 6), 2);

        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->input('per_page', 10)
            : 10;

        $orderedQuery = $this->applySelectAndSorting($query, $request, $tipeSumber, false);

        // Ambil data dengan pagination dan urutan konsisten
        $results = $orderedQuery->paginate($perPage);

        $jenisFilter = strtolower(trim((string) $request->input('jenis_transaksi', '')));
        $nilaiLabel = match ($jenisFilter) {
            'ekspor' => 'FOB (US$)',
            'impor' => 'CIF (US$)',
            default => 'Campuran Ekspor (FOB) & Impor (CIF)',
        };

        return response()->json([
            'success' => true,
            'summary' => [
                'tipe_sumber' => $tipeSumber,
                'nilai_label' => $nilaiLabel,
                'total_rows' => $totalRows,
                'total_nilai_fob' => (float) $totalNilaiExact,
                'total_nilai_fob_exact' => $totalNilaiExact,
                'total_nilai_fob_juta' => $totalNilaiJuta,
                'total_berat_netto' => (float) $totalBeratExact,
                'total_berat_netto_exact' => $totalBeratExact,
                'total_berat_ribu_ton' => $totalBeratRibuTon,
            ],
            'data' => $results,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFilteredTransactionQuery(Request $request, $currentUser): array
    {
        $isSuperAdmin = $currentUser && ((int) $currentUser->role_id === 1);
        $isViewerEksekutif = $currentUser && ((int) $currentUser->role_id === 3 || ($currentUser->role && strtolower(trim((string) $currentUser->role->nama_role)) === 'viewer eksekutif'));

        $tipeSumber = strtolower((string) $request->input('tipe_sumber', 'distribusi'));
        if (!in_array($tipeSumber, ['distribusi', 'neraca'], true)) {
            return [
                'error_response' => response()->json([
                    'success' => false,
                    'message' => 'Parameter tipe_sumber tidak valid. Hanya menerima "distribusi" atau "neraca".',
                ], 422),
            ];
        }

        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';

        $query = DB::table("{$txTable} as t")
            ->join('data_batches', 't.batch_id', '=', 'data_batches.batch_id')
            ->leftJoin('master_hs', 't.hs_id', '=', 'master_hs.hs_id')
            ->leftJoin('master_negara', 't.negara_id', '=', 'master_negara.negara_id')
            ->leftJoin('master_provinsi', 't.provinsi_id', '=', 'master_provinsi.provinsi_id')
            ->leftJoin('master_kabkota', 't.kabkota_id', '=', 'master_kabkota.kabkota_id')
            ->leftJoin('master_pelabuhan', 't.pelabuhan_id', '=', 'master_pelabuhan.pelabuhan_id')
            ->where('t.tipe_sumber', $tipeSumber)
            ->where('data_batches.tipe_sumber', $tipeSumber)
            ->whereNotIn('t.batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            });

        $filtersText = [];

        if (!$isSuperAdmin) {
            if ($isViewerEksekutif) {
                $query->whereIn('data_batches.status', ['RILIS', 'PRIVATE']);
                $roleScope = 'Data RILIS & PRIVATE';
            } else {
                $query->where('data_batches.status', 'RILIS');
                $roleScope = 'Data RILIS';
            }
        } else {
            $roleScope = 'Semua Status Aktif';
        }

        if ($request->filled('status') && strtoupper(trim((string) $request->status)) !== 'ALL') {
            $st = strtoupper(trim((string) $request->status));
            if (!\App\Enums\BatchStatus::isValid($st)) {
                return [
                    'error_response' => response()->json([
                        'success' => false,
                        'message' => 'Parameter status tidak valid. Hanya status PRIVATE dan RILIS yang diizinkan.',
                    ], 422),
                ];
            }

            // Tetap terapkan filter status di atas cakupan peran: bagi Pegawai (sudah dikunci RILIS),
            // permintaan status=PRIVATE menghasilkan irisan kosong (0 baris, tidak pernah membocorkan PRIVATE).
            $query->where('data_batches.status', $st);
            $filtersText[] = "Status: {$st}";
        }

        $jenisInput = $request->filled('jenis_transaksi')
            ? trim((string) $request->jenis_transaksi)
            : ($request->filled('jenis') ? trim((string) $request->jenis) : '');
        if ($jenisInput !== '' && !in_array(strtoupper($jenisInput), ['ALL', 'NERACA'], true)) {
            if (!in_array($jenisInput, ['Ekspor', 'Impor'], true)) {
                return [
                    'error_response' => response()->json([
                        'success' => false,
                        'message' => 'Parameter jenis transaksi tidak valid.',
                    ], 422),
                ];
            }
            $query->where('t.jenis_transaksi', $jenisInput);
            $filtersText[] = 'Jenis: ' . $jenisInput;
        }

        if ($request->filled('tahun') && strtoupper(trim((string) $request->tahun)) !== 'ALL') {
            $thRaw = trim((string) $request->tahun);
            if (preg_match('/^\d{4}$/', $thRaw) !== 1) {
                return [
                    'error_response' => response()->json([
                        'success' => false,
                        'message' => 'Parameter tahun tidak valid.',
                    ], 422),
                ];
            }
            $th = sprintf('%04d', (int) $thRaw);
            $query->where('t.tahun', $th);
            $filtersText[] = "Tahun: {$th}";
        }

        $periodeMode = strtolower(trim((string) $request->input('periode_mode', 'bulanan')));

        if ($periodeMode !== 'triwulanan' && $periodeMode !== 'tahunan' && $request->filled('bulan') && strtoupper(trim((string) $request->bulan)) !== 'ALL' && $request->bulan !== '') {
            $blInt = (int) $request->bulan;
            if ($blInt >= 1 && $blInt <= 12) {
                $bl = sprintf('%02d', $blInt);
                $query->where('t.bulan', $bl);
                $filtersText[] = "Bulan: {$bl}";
            }
        }

        if ($periodeMode !== 'tahunan' && $request->filled('triwulan') && strtoupper(trim((string) $request->triwulan)) !== 'ALL' && $request->triwulan !== '') {
            $tw = $this->parseQuarterNumber($request->triwulan);
            $twMonths = match ($tw) {
                1 => ['01', '02', '03'],
                2 => ['04', '05', '06'],
                3 => ['07', '08', '09'],
                4 => ['10', '11', '12'],
                default => null,
            };
            if ($twMonths) {
                $query->whereIn('t.bulan', $twMonths);
                $filtersText[] = "Triwulan: {$tw}";
            }
        }

        if ($request->filled('migas') && strtoupper(trim((string) $request->migas)) !== 'ALL') {
            $migasVal = trim((string) $request->migas);
            if (!in_array($migasVal, ['Migas', 'Non-Migas'], true)) {
                return [
                    'error_response' => response()->json([
                        'success' => false,
                        'message' => 'Parameter kategori Migas tidak valid.',
                    ], 422),
                ];
            }
            $filtersText[] = "Kategori: {$migasVal}";
            if ($migasVal === 'Migas') {
                $query->where(function ($q) use ($tipeSumber) {
                    $q->where('master_hs.sektor', 'like', '%Gas%')
                        ->orWhere('master_hs.hs2', '27');
                    if ($tipeSumber === 'neraca') {
                        $q->orWhere(function ($raw) {
                            $raw->whereNull('t.hs_id')
                                ->whereRaw("SUBSTR(t.hs_code_raw, 1, 2) = '27'");
                        });
                    }
                });
            } else {
                $query->where(function ($q) {
                    $q->whereNull('master_hs.sektor')
                        ->orWhere('master_hs.sektor', 'not like', '%Gas%');
                })->where(function ($q2) {
                    $q2->whereNull('master_hs.hs2')
                        ->orWhere('master_hs.hs2', '!=', '27');
                });
                if ($tipeSumber === 'neraca') {
                    $query->where(function ($raw) {
                        $raw->whereNotNull('t.hs_id')
                            ->orWhereNull('t.hs_code_raw')
                            ->orWhereRaw("SUBSTR(t.hs_code_raw, 1, 2) != '27'");
                    });
                }
            }
        }

        if ($request->filled('provinsi_id') && strtoupper(trim((string) $request->provinsi_id)) !== 'ALL' && $request->provinsi_id !== '') {
            $query->where('t.provinsi_id', (int) $request->provinsi_id);
            $filtersText[] = 'Provinsi ID: ' . (int) $request->provinsi_id;
        }

        if ($request->filled('kabkota_id') && strtoupper(trim((string) $request->kabkota_id)) !== 'ALL' && $request->kabkota_id !== '') {
            $query->where('t.kabkota_id', (int) $request->kabkota_id);
            $filtersText[] = 'Kab/Kota ID: ' . (int) $request->kabkota_id;
        }

        if ($request->filled('negara_id') && strtoupper(trim((string) $request->negara_id)) !== 'ALL') {
            $query->where('t.negara_id', (int) $request->negara_id);
            $filtersText[] = 'Negara ID: ' . (int) $request->negara_id;
        }

        $hs2Raw = $request->filled('hs2')
            ? $request->input('hs2')
            : ($request->filled('komoditi') ? $request->input('komoditi') : null);
        if ($hs2Raw !== null && strtoupper(trim((string) $hs2Raw)) !== 'ALL' && trim((string) $hs2Raw) !== '') {
            $hs2Filter = trim((string) $hs2Raw);
            $filtersText[] = "HS2: {$hs2Filter}";
            if ($tipeSumber === 'neraca') {
                $query->where(function ($q) use ($hs2Filter) {
                    $q->where('master_hs.hs2', $hs2Filter)
                        ->orWhere(function ($sub) use ($hs2Filter) {
                            $sub->whereNull('t.hs_id')
                                ->whereRaw('SUBSTR(t.hs_code_raw, 1, 2) = ?', [$hs2Filter]);
                        });
                });
            } else {
                $query->where('master_hs.hs2', $hs2Filter);
            }
        }

        if ($request->filled('pelabuhan_id') && strtoupper(trim((string) $request->pelabuhan_id)) !== 'ALL') {
            $query->where('t.pelabuhan_id', (int) $request->pelabuhan_id);
            $filtersText[] = 'Pelabuhan ID: ' . (int) $request->pelabuhan_id;
        }

        return [
            'query' => $query,
            'tipe_sumber' => $tipeSumber,
            'role_scope' => $roleScope,
            'filter_summary' => empty($filtersText) ? 'Semua Transaksi' : implode(' | ', $filtersText),
        ];
    }

    private function applySelectAndSorting($query, Request $request, string $tipeSumber, bool $forExport)
    {
        $selectColumns = [
            't.transaction_id',
            't.batch_id',
            't.jenis_transaksi',
            't.bulan',
            't.tahun',
            't.berat',
            't.nilai',
            $tipeSumber === 'neraca'
                ? DB::raw('COALESCE(master_hs.hs_code, t.hs_code_raw) as hs_code')
                : 'master_hs.hs_code',
            'master_hs.hs2_desc',
            $tipeSumber === 'neraca'
                ? DB::raw('COALESCE(master_hs.hs_desc, t.hs_desc_raw) as hs_desc')
                : 'master_hs.hs_desc',
            'master_negara.kode_negara',
            'master_negara.nama_negara',
            'master_provinsi.nama_provinsi',
            'master_kabkota.nama_kabkota',
            'master_pelabuhan.nama_pelabuhan',
            'data_batches.nama_file',
            'data_batches.status as batch_status',
        ];

        if ($tipeSumber === 'neraca') {
            $selectColumns[] = 't.mapping_status';
            if ($forExport) {
                $selectColumns[] = 't.kode_kppbc';
                $selectColumns[] = 't.nama_kppbc';
            }
        } elseif ($forExport) {
            $selectColumns[] = 't.provorig';
        }

        $sortBy = (string) $request->input('sort_by', 'periode');
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $orderedQuery = $query->select($selectColumns);
        match ($sortBy) {
            'jenis' => $orderedQuery->orderBy('t.jenis_transaksi', $sortDir),
            'hs_code' => $orderedQuery->orderBy(
                $tipeSumber === 'neraca' ? DB::raw('COALESCE(master_hs.hs_code, t.hs_code_raw)') : 'master_hs.hs_code',
                $sortDir
            ),
            'komoditas' => $orderedQuery->orderBy(
                $tipeSumber === 'neraca' ? DB::raw('COALESCE(master_hs.hs_desc, t.hs_desc_raw)') : 'master_hs.hs_desc',
                $sortDir
            ),
            'negara' => $orderedQuery->orderBy('master_negara.nama_negara', $sortDir),
            'pelabuhan' => $orderedQuery->orderBy('master_pelabuhan.nama_pelabuhan', $sortDir),
            'berat' => $orderedQuery->orderBy('t.berat', $sortDir),
            'nilai' => $orderedQuery->orderBy('t.nilai', $sortDir),
            'status' => $orderedQuery->orderBy('data_batches.status', $sortDir),
            default => $orderedQuery->orderBy('t.tahun', $sortDir)->orderBy('t.bulan', $sortDir),
        };

        return $orderedQuery->orderBy('t.transaction_id', $sortDir);
    }

    private function parseQuarterNumber(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || strtoupper(trim((string) $raw)) === 'ALL') {
            return null;
        }

        return match (trim((string) $raw)) {
            '1', 'Tw-I', 'Triwulan I' => 1,
            '2', 'Tw-II', 'Triwulan II' => 2,
            '3', 'Tw-III', 'Triwulan III' => 3,
            '4', 'Tw-IV', 'Triwulan IV' => 4,
            default => null,
        };
    }
}
