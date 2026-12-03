<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FilteringController extends Controller
{
    /**
     * Menampilkan halaman filtering dan penelusuran data transaksi.
     */
    public function index(Request $request)
    {
        $provinsis = DB::table('master_provinsi')->orderBy('nama_provinsi')->get();
        $kabkotas = DB::table('master_kabkota')->orderBy('nama_kabkota')->get();
        $negaras = DB::table('master_negara')->orderBy('nama_negara')->get();
        $hs_codes = DB::table('master_hs')
            ->select('hs2', 'hs2_desc')
            ->whereNotNull('hs2')
            ->distinct()
            ->orderBy('hs2')
            ->get();

        $pelabahans = DB::table('master_pelabuhan')->orderBy('nama_pelabuhan')->get();

        return view('pages.filtering-data', compact('provinsis', 'kabkotas', 'negaras', 'hs_codes', 'pelabahans'));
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

            if ($isSuperAdmin) {
                $query->where('data_batches.status', $st);
                $filtersText[] = "Status: {$st}";
            }
        }

        if ($request->filled('jenis_transaksi')) {
            $query->where('t.jenis_transaksi', $request->jenis_transaksi);
            $filtersText[] = 'Jenis: ' . $request->jenis_transaksi;
        }

        if ($request->filled('tahun')) {
            $th = sprintf('%04d', (int) $request->tahun);
            $query->where('t.tahun', $th);
            $filtersText[] = "Tahun: {$th}";
        }

        if ($request->filled('bulan') && $request->bulan !== 'ALL' && $request->bulan !== '') {
            $bl = sprintf('%02d', (int) $request->bulan);
            $query->where('t.bulan', $bl);
            $filtersText[] = "Bulan: {$bl}";
        }

        if ($request->filled('triwulan') && $request->triwulan !== 'ALL' && $request->triwulan !== '') {
            $tw = (int) $request->triwulan;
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

        if ($request->filled('provinsi_id') && $request->provinsi_id !== 'ALL' && $request->provinsi_id !== '') {
            $query->where('t.provinsi_id', (int) $request->provinsi_id);
            $filtersText[] = 'Provinsi ID: ' . (int) $request->provinsi_id;
        }

        if ($request->filled('kabkota_id') && $request->kabkota_id !== 'ALL' && $request->kabkota_id !== '') {
            $query->where('t.kabkota_id', (int) $request->kabkota_id);
            $filtersText[] = 'Kab/Kota ID: ' . (int) $request->kabkota_id;
        }

        if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
            $query->where('t.negara_id', (int) $request->negara_id);
            $filtersText[] = 'Negara ID: ' . (int) $request->negara_id;
        }

        if ($request->filled('hs2') && $request->hs2 !== 'ALL') {
            $hs2Filter = trim((string) $request->hs2);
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

        if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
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
}
