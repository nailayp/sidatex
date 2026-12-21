<?php

namespace App\Services;

use App\Enums\BatchStatus;
use App\Support\PeriodYearHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola logika bisnis Manajemen Data Batch SIDATEX:
 * daftar batch terfilter, detail transaksi, otorisasi ekspor,
 * toggle status RILIS/PRIVATE, serta pembaruan metadata batch.
 */
class BatchManagementService
{
    public function __construct(
        protected ?BrsAggregationService $aggregationService = null,
        protected ?ExcelDistribusiWorkbookService $workbookService = null
    ) {
        $this->aggregationService = $aggregationService ?? app(BrsAggregationService::class);
        $this->workbookService = $workbookService ?? app(ExcelDistribusiWorkbookService::class);
    }

    /**
     * Menyiapkan seluruh data halaman Manajemen Data sesuai hak akses role.
     *
     * @return array<string, mixed>
     */
    public function getManajemenPageData(Request $request, bool $isSuperAdmin, bool $isViewerEksekutif): array
    {
        $baseQuery = $this->buildActiveBatchBaseQuery($isSuperAdmin, $isViewerEksekutif);

        $totalFile = (clone $baseQuery)->count();
        $terverifikasi = (clone $baseQuery)->where('data_batches.status', 'RILIS')->count();
        $pending = (clone $baseQuery)->where('data_batches.status', 'PRIVATE')->count();

        $totalUkuranMB = (clone $baseQuery)->sum('data_batches.ukuran_file');
        $totalUkuranGB = $totalUkuranMB > 1024
            ? round($totalUkuranMB / 1024, 1) . ' GB'
            : round($totalUkuranMB, 1) . ' MB';

        $availableYears = PeriodYearHelper::distinctBatchYears($baseQuery, 'data_batches');

        // Daftar periode aktual dari database (YYYY-MM), dibatasi ketat sesuai visibilitas role & non-Trash
        $availablePeriods = (clone $baseQuery)
            ->whereNotNull('data_batches.periode_tahun')
            ->whereNotNull('data_batches.periode_bulan')
            ->select('data_batches.periode_tahun', 'data_batches.periode_bulan')
            ->distinct()
            ->orderByRaw('CAST(data_batches.periode_tahun AS SIGNED) DESC')
            ->orderByRaw('CAST(data_batches.periode_bulan AS SIGNED) DESC')
            ->get()
            ->map(function ($row) {
                $y = (int) ($row->periode_tahun ?? 0);
                $m = (int) ($row->periode_bulan ?? 0);
                return ($y >= 2000 && $m >= 1 && $m <= 12) ? sprintf('%04d-%02d', $y, $m) : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $batchListData = $this->buildFilteredBatchListQuery($request, $baseQuery);
        $filteredQuery = $batchListData['query'];
        $sortBy = $batchListData['sortBy'];
        $sortDir = $batchListData['sortDir'];

        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->input('per_page', 10)
            : 10;

        $dokumens = $filteredQuery
            ->paginate($perPage)
            ->withQueryString();

        // Ambil data Trash hanya untuk Super Admin agar metadata Trash tidak bocor ke Pegawai/Viewer
        if ($isSuperAdmin) {
            $trashedItems = DB::table('trash')
                ->whereNull('trash.restored_at')
                ->join('data_batches', 'trash.batch_id', '=', 'data_batches.batch_id')
                ->leftJoin('users as deleter', 'trash.deleted_by', '=', 'deleter.id')
                ->select(
                    'trash.*',
                    'data_batches.nama_file',
                    'data_batches.jenis_data',
                    'data_batches.ukuran_file',
                    'data_batches.status as batch_status',
                    'deleter.name as deleter_name'
                )
                ->orderBy('trash.deleted_at', 'desc')
                ->get();

            $totalTrash = $trashedItems->count();
        } else {
            $trashedItems = collect();
            $totalTrash = 0;
        }

        return [
            'totalFile' => $totalFile,
            'terverifikasi' => $terverifikasi,
            'pending' => $pending,
            'totalUkuranGB' => $totalUkuranGB,
            'dokumens' => $dokumens,
            'trashedItems' => $trashedItems,
            'totalTrash' => $totalTrash,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'availableYears' => $availableYears,
            'availablePeriods' => $availablePeriods,
        ];
    }

    /**
     * Mengambil daftar batch terfilter penuh beserta label wilayah untuk ekspor Excel.
     *
     * @return array<string, mixed>
     */
    public function getBatchListForExport(Request $request, bool $isSuperAdmin, bool $isViewerEksekutif): array
    {
        $baseQuery = $this->buildActiveBatchBaseQuery($isSuperAdmin, $isViewerEksekutif);
        $built = $this->buildFilteredBatchListQuery($request, $baseQuery);
        $batches = $built['query']->get();

        // Tambahkan ringkasan cakupan wilayah Riau untuk setiap batch secara efisien
        $batchIds = $batches->pluck('batch_id')->all();
        if (!empty($batchIds)) {
            $distProvs = DB::table('distribusi_transactions as t')
                ->leftJoin('master_provinsi as p', 't.provinsi_id', '=', 'p.provinsi_id')
                ->whereIn('t.batch_id', $batchIds)
                ->groupBy('t.batch_id')
                ->select('t.batch_id', DB::raw("MIN(COALESCE(p.nama_provinsi, 'Provinsi Riau')) as prov_name"))
                ->pluck('prov_name', 't.batch_id');
            $neracaProvs = DB::table('neraca_transactions as t')
                ->leftJoin('master_provinsi as p', 't.provinsi_id', '=', 'p.provinsi_id')
                ->whereIn('t.batch_id', $batchIds)
                ->groupBy('t.batch_id')
                ->select('t.batch_id', DB::raw("MIN(COALESCE(p.nama_provinsi, 'Provinsi Riau')) as prov_name"))
                ->pluck('prov_name', 't.batch_id');

            foreach ($batches as $b) {
                $pName = $b->tipe_sumber === 'neraca'
                    ? ($neracaProvs[$b->batch_id] ?? 'Provinsi Riau (14)')
                    : ($distProvs[$b->batch_id] ?? 'Provinsi Riau (14)');
                $b->wilayah_label = $pName;
            }
        }

        $roleScope = $isSuperAdmin ? 'Semua Status Aktif' : ($isViewerEksekutif ? 'Data RILIS & PRIVATE' : 'Data RILIS');

        return [
            'batches' => $batches,
            'filter_summary' => $built['filter_summary'],
            'role_scope' => $roleScope,
        ];
    }

    /**
     * Mengambil data halaman detail batch & paginasi transaksi terfilter dengan proteksi role dan Trash.
     *
     * @return array<string, mixed>
     */
    public function getBatchDetailData(Request $request, int $batchId, bool $isSuperAdmin, bool $isViewerEksekutif): array
    {
        $batch = DB::table('data_batches as b')
            ->leftJoin('users as u', 'b.uploaded_by', '=', 'u.id')
            ->where('b.batch_id', $batchId)
            ->select(
                'b.*',
                DB::raw("COALESCE(NULLIF(u.nama, ''), u.name, 'Administrator') as uploader_name")
            )
            ->first();

        if (!$batch) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Data dokumen tidak ditemukan.'];
        }

        $isTrashed = DB::table('trash')->where('batch_id', $batchId)->whereNull('restored_at')->exists();
        if ($isTrashed) {
            return ['ok' => false, 'http_status' => 403, 'message' => 'Akses ditolak. Data yang berada di Trash tidak dapat dilihat.'];
        }

        $status = strtoupper(trim((string) ($batch->status ?? '')));
        $allowedViewStatuses = ($isSuperAdmin || $isViewerEksekutif) ? ['RILIS', 'PRIVATE'] : ['RILIS'];

        if (!in_array($status, $allowedViewStatuses, true)) {
            return ['ok' => false, 'http_status' => 403, 'message' => "Akses ditolak. Anda tidak memiliki kewenangan melihat detail batch berstatus {$status}."];
        }

        $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
        $txTable = $tipeSumber === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';

        $select = [
            't.transaction_id',
            't.bulan',
            't.tahun',
            't.jenis_transaksi',
            $tipeSumber === 'neraca'
                ? DB::raw('COALESCE(master_hs.hs_code, t.hs_code_raw) as hs_code')
                : 'master_hs.hs_code',
            $tipeSumber === 'neraca'
                ? DB::raw('COALESCE(master_hs.hs_desc, t.hs_desc_raw) as hs_desc')
                : 'master_hs.hs_desc',
            'master_negara.kode_negara',
            'master_negara.nama_negara',
            'master_provinsi.nama_provinsi',
            'master_kabkota.nama_kabkota',
            'master_pelabuhan.nama_pelabuhan',
            't.berat',
            't.nilai',
        ];
        if ($tipeSumber === 'neraca') {
            $select[] = 't.mapping_status';
            $select[] = 't.kode_kppbc';
            $select[] = 't.nama_kppbc';
        } else {
            $select[] = 't.provorig';
        }

        $baseTxQuery = DB::table("{$txTable} as t")
            ->where('t.batch_id', $batchId)
            ->where('t.tipe_sumber', $tipeSumber)
            ->leftJoin('master_hs', 't.hs_id', '=', 'master_hs.hs_id')
            ->leftJoin('master_negara', 't.negara_id', '=', 'master_negara.negara_id')
            ->leftJoin('master_provinsi', 't.provinsi_id', '=', 'master_provinsi.provinsi_id')
            ->leftJoin('master_kabkota', 't.kabkota_id', '=', 'master_kabkota.kabkota_id')
            ->leftJoin('master_pelabuhan', 't.pelabuhan_id', '=', 'master_pelabuhan.pelabuhan_id');

        if ($request->filled('q')) {
            $kw = trim((string) $request->q);
            $baseTxQuery->where(function ($sub) use ($kw, $tipeSumber) {
                $sub->where('master_hs.hs_code', 'like', "%{$kw}%")
                    ->orWhere('master_hs.hs_desc', 'like', "%{$kw}%")
                    ->orWhere('master_negara.nama_negara', 'like', "%{$kw}%")
                    ->orWhere('master_kabkota.nama_kabkota', 'like', "%{$kw}%")
                    ->orWhere('master_pelabuhan.nama_pelabuhan', 'like', "%{$kw}%");
                if ($tipeSumber === 'neraca') {
                    $sub->orWhere('t.hs_code_raw', 'like', "%{$kw}%")
                        ->orWhere('t.hs_desc_raw', 'like', "%{$kw}%")
                        ->orWhere('t.kode_kppbc', 'like', "%{$kw}%")
                        ->orWhere('t.nama_kppbc', 'like', "%{$kw}%");
                } else {
                    $sub->orWhere('t.provorig', 'like', "%{$kw}%");
                }
            });
        }
        if ($request->filled('kabkota_id') && $request->kabkota_id !== 'ALL') {
            $baseTxQuery->where('t.kabkota_id', (int) $request->kabkota_id);
        }
        if ($request->filled('negara_id') && $request->negara_id !== 'ALL') {
            $baseTxQuery->where('t.negara_id', (int) $request->negara_id);
        }
        if ($request->filled('pelabuhan_id') && $request->pelabuhan_id !== 'ALL') {
            $baseTxQuery->where('t.pelabuhan_id', (int) $request->pelabuhan_id);
        }

        // Query ringkasan dipisahkan dari query detail agar kompatibel penuh dengan MySQL ONLY_FULL_GROUP_BY
        $summary = (clone $baseTxQuery)
            ->selectRaw('COUNT(*) as total_rows, COALESCE(SUM(t.nilai), 0) as total_nilai, COALESCE(SUM(t.berat), 0) as total_berat')
            ->first();

        $perPage = in_array((int) $request->input('per_page', 15), [15, 25, 50, 100], true)
            ? (int) $request->input('per_page', 15)
            : 15;

        $transactions = (clone $baseTxQuery)
            ->select($select)
            ->orderBy('t.transaction_id', 'asc')
            ->paginate($perPage)
            ->withQueryString();

        $kabkotas = DB::table('master_kabkota')->orderBy('nama_kabkota')->get();
        $negaras = DB::table('master_negara')->orderBy('nama_negara')->get();
        $pelabuhans = DB::table('master_pelabuhan')->orderBy('nama_pelabuhan')->get();

        return [
            'ok' => true,
            'data' => [
                'batch' => $batch,
                'tipeSumber' => $tipeSumber,
                'transactions' => $transactions,
                'summary' => $summary,
                'kabkotas' => $kabkotas,
                'negaras' => $negaras,
                'pelabuhans' => $pelabuhans,
                'canExport' => in_array($status, ['RILIS', 'PRIVATE'], true),
            ],
        ];
    }

    /**
     * Memeriksa keberadaan, status non-Trash, dan kewenangan role sebelum mengekspor detail batch.
     *
     * @return array<string, mixed>
     */
    public function authorizeBatchExport(int $batchId, bool $isSuperAdmin, bool $isViewerEksekutif): array
    {
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Data dokumen tidak ditemukan.'];
        }

        // Data yang berada di Trash dilarang diekspor untuk seluruh role
        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if ($isTrashed) {
            return ['ok' => false, 'http_status' => 403, 'message' => 'Akses ditolak. Data yang berada di Trash tidak dapat diekspor.'];
        }

        $status = strtoupper(trim((string) ($batch->status ?? '')));
        if (!in_array($status, ['RILIS', 'PRIVATE'], true)) {
            return ['ok' => false, 'http_status' => 403, 'message' => 'Akses ditolak. Hanya data berstatus RILIS atau PRIVATE yang dapat diekspor.'];
        }

        $allowedStatuses = ($isSuperAdmin || $isViewerEksekutif)
            ? ['RILIS', 'PRIVATE']
            : ['RILIS'];

        if (!in_array($status, $allowedStatuses, true)) {
            return ['ok' => false, 'http_status' => 403, 'message' => "Akses ditolak. Anda tidak memiliki kewenangan mengunduh data berstatus {$status}."];
        }

        return [
            'ok' => true,
            'batch' => $batch,
            'status' => $status,
            'allowed_statuses' => $allowedStatuses,
        ];
    }

    /**
     * Memeriksa apakah status batch saat ini RILIS (membutuhkan alasan penarikan).
     *
     * @return array{ok:bool, http_status?:int, message?:string, batch?:object, is_currently_released?:bool}
     */
    public function checkBatchForToggleRelease(int $batchId): array
    {
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Data dokumen tidak ditemukan.'];
        }

        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if ($isTrashed) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Status dokumen yang berada di Trash tidak dapat diubah.'];
        }

        return [
            'ok' => true,
            'batch' => $batch,
            'is_currently_released' => ($batch->status === 'RILIS'),
        ];
    }

    /**
     * Mengubah status visibilitas batch (PRIVATE <-> RILIS) beserta sinkronisasi Data Mart dan Activity Log.
     *
     * @return array<string, mixed>
     */
    public function toggleRelease(object $batch, bool $isCurrentlyReleased, string $alasanPenarikan, int $userId, ?string $ipAddress): array
    {
        $batchId = (int) $batch->batch_id;
        $newStatus = $isCurrentlyReleased ? 'PRIVATE' : 'RILIS';

        DB::beginTransaction();
        try {
            $updated = $this->aggregationService->updateBatchVisibility($batchId, $newStatus, $userId);

            if (!$updated) {
                throw new \RuntimeException("Gagal menyinkronkan status visibilitas batch #{$batchId}.");
            }

            $deskripsiLog = "Mengubah status batch #{$batchId} ({$batch->nama_file}) menjadi {$newStatus}";
            if ($isCurrentlyReleased) {
                $deskripsiLog .= " | Alasan penarikan: {$alasanPenarikan}";
            }

            ActivityLogger::logMandatory(
                $isCurrentlyReleased ? 'Tarik Publikasi Batch Data' : 'Rilis Publikasi Batch Data',
                'Manajemen Data',
                $deskripsiLog,
                $userId,
                $ipAddress
            );

            DB::commit();

            $labelStatus = $newStatus === 'RILIS' ? 'Rilis' : 'Private';

            return [
                'ok' => true,
                'message' => "Status data '{$batch->nama_file}' berhasil diubah menjadi {$labelStatus}.",
                'new_status' => $newStatus,
                'new_status_label' => $labelStatus,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            logger()->error("Gagal mengubah status rilis batch #{$batchId}: " . $e->getMessage());

            return [
                'ok' => false,
                'http_status' => 500,
                'message' => 'Gagal mengubah status publikasi data.',
            ];
        }
    }

    /**
     * Memeriksa kesiapan batch untuk pengeditan metadata (non-Trash dan non-RILIS).
     *
     * @return array{ok:bool, http_status?:int, message?:string, batch?:object}
     */
    public function checkBatchEditable(int $batchId): array
    {
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Data dokumen tidak ditemukan.'];
        }

        $isTrashedBeforeEdit = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();
        if ($isTrashedBeforeEdit) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Batch yang sedang berada di Trash tidak dapat diedit. Pulihkan batch terlebih dahulu jika ingin melakukan perubahan.',
            ];
        }

        $currentBatchStatus = strtoupper(trim((string) ($batch->status ?? '')));
        if ($currentBatchStatus === BatchStatus::RILIS->value) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Batch berstatus RILIS terkunci dan tidak dapat diedit secara langsung. Koreksi data harus melalui unggah ulang atau penarikan status rilis dengan alasan resmi sesuai prosedur.',
            ];
        }

        return ['ok' => true, 'batch' => $batch];
    }

    /**
     * Memperbarui metadata batch (nama_file dan jenis_data) serta menyinkronkan Data Mart bila jenis berubah.
     *
     * @return array<string, mixed>
     */
    public function updateMetadata(object $batch, string $namaFile, string $jenisData, int $userId, ?string $ipAddress): array
    {
        $batchId = (int) $batch->batch_id;
        $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
        $oldJenisData = (string) $batch->jenis_data;
        $jenisChanged = ($oldJenisData !== $jenisData);
        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();
        $batchStatus = strtoupper(trim((string) ($batch->status ?? '')));
        $shouldResyncMart = $jenisChanged && !$isTrashed && in_array($batchStatus, ['PRIVATE', 'RILIS'], true);

        // Cegah tabrakan periode aktif saat mengubah jenis_data (Ekspor <-> Impor) pada batch aktif
        if ($jenisChanged && !$isTrashed) {
            $targetJenisLower = strtolower(trim($jenisData));
            $candidatePeriods = [];
            if ($batch->periode_tahun !== null && $batch->periode_bulan !== null) {
                $candidatePeriods[] = [
                    'tahun' => sprintf('%04d', (int) $batch->periode_tahun),
                    'bulan' => sprintf('%02d', (int) $batch->periode_bulan),
                ];
            } else {
                $txPeriods = DB::table($txTable)
                    ->where('batch_id', $batchId)
                    ->select('tahun', 'bulan')
                    ->distinct()
                    ->get();
                foreach ($txPeriods as $tp) {
                    $candidatePeriods[] = [
                        'tahun' => sprintf('%04d', (int) $tp->tahun),
                        'bulan' => sprintf('%02d', (int) $tp->bulan),
                    ];
                }
            }

            foreach ($candidatePeriods as $period) {
                $conflictingBatch = DB::table('data_batches')
                    ->where('batch_id', '!=', $batchId)
                    ->where('tipe_sumber', $tipeSumber)
                    ->whereRaw('LOWER(jenis_data) = ?', [$targetJenisLower])
                    ->where('periode_tahun', $period['tahun'])
                    ->where('periode_bulan', $period['bulan'])
                    ->whereNotIn('batch_id', function ($sub) {
                        $sub->select('batch_id')->from('trash')->whereNull('restored_at');
                    })
                    ->first();

                if ($conflictingBatch) {
                    return [
                        'ok' => false,
                        'http_status' => 409,
                        'message' => "Gagal mengubah jenis data karena periode {$jenisData} ({$tipeSumber}) {$period['bulan']}/{$period['tahun']} sudah memiliki batch aktif (#{$conflictingBatch->batch_id}).",
                    ];
                }
            }
        }

        // Kumpulkan periode lama sebelum transaksi diubah agar origin summary jenis lama bersih tuntas
        $oldDistribusiPeriods = [];
        if ($shouldResyncMart && $tipeSumber === 'distribusi') {
            $oldDistribusiPeriods = DB::table($txTable)
                ->where('batch_id', $batchId)
                ->select('tahun', 'bulan')
                ->distinct()
                ->get()
                ->all();
        }

        DB::beginTransaction();
        try {
            // PERTAHANKAN STATUS ASLI: Status PRIVATE TIDAK BOLEH otomatis berubah menjadi RILIS!
            DB::table('data_batches')->where('batch_id', $batchId)->update([
                'nama_file' => $namaFile,
                'jenis_data' => $jenisData,
                'updated_at' => now(),
            ]);

            // Jika jenis data berubah, sinkronkan nilai jenis_transaksi pada tabel transaksi sesuai metodologi batch
            // SEBELUM membersihkan mart/origin lama agar syncOriginSummariesForPeriod tidak meng-insert ulang jenis lama.
            if ($jenisChanged) {
                DB::table($txTable)->where('batch_id', $batchId)->update([
                    'jenis_transaksi' => $jenisData,
                    'updated_at' => now(),
                ]);
            }

            if ($shouldResyncMart) {
                $this->aggregationService->removeBatchAggregation($batchId);

                // Segarkan origin summaries jenis lama (distribusi) setelah transaksi sudah berganti jenis baru
                if ($tipeSumber === 'distribusi') {
                    foreach ($oldDistribusiPeriods as $p) {
                        $this->aggregationService->syncOriginSummariesForPeriod((int) $p->tahun, (int) $p->bulan, $oldJenisData);
                    }
                }

                $this->aggregationService->aggregateBatch($batchId, $batchStatus);
            }

            ActivityLogger::logMandatory(
                'Edit Data Batch',
                'Manajemen Data',
                "Memperbarui informasi batch #{$batchId} (Nama: {$namaFile}, Jenis: {$jenisData})",
                $userId,
                $ipAddress
            );

            DB::commit();

            return [
                'ok' => true,
                'message' => "Data dokumen '{$namaFile}' berhasil diperbarui.",
                'data' => [
                    'batch_id' => $batchId,
                    'nama_file' => $namaFile,
                    'jenis_data' => $jenisData,
                    'status' => $batch->status,
                ],
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            logger()->error('Gagal mengedit batch.', [
                'batch_id' => $batchId,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'http_status' => 500,
                'message' => 'Gagal memperbarui data batch karena kesalahan internal sistem.',
            ];
        }
    }

    /**
     * Query dasar batch aktif (non-Trash) yang dibatasi sesuai hak akses visibilitas role.
     */
    private function buildActiveBatchBaseQuery(bool $isSuperAdmin, bool $isViewerEksekutif)
    {
        $trashedBatchIds = DB::table('trash')->whereNull('restored_at')->pluck('batch_id')->toArray();

        $baseQuery = DB::table('data_batches')->whereNotIn('data_batches.batch_id', $trashedBatchIds);

        // Isolasi status berdasarkan role (selaras dengan BatchStatus & Dashboard/Detail/Export):
        // - Pegawai (role 2): HANYA RILIS
        // - Viewer Eksekutif (role 3) & Super Admin (role 1): RILIS dan PRIVATE (status di luar standar dikecualikan)
        if (!$isSuperAdmin && !$isViewerEksekutif) {
            $baseQuery->where('data_batches.status', 'RILIS');
        } else {
            $baseQuery->whereIn('data_batches.status', BatchStatus::values());
        }

        return $baseQuery;
    }

    /**
     * Query builder terpusat untuk daftar batch terfilter + metadata pengunggah.
     *
     * @return array{query:\Illuminate\Database\Query\Builder, sortBy:string, sortDir:string, filter_summary:string}
     */
    private function buildFilteredBatchListQuery(Request $request, $baseQuery): array
    {
        $filteredQuery = clone $baseQuery;
        $activeFilters = [];

        if ($request->filled('q')) {
            $keyword = trim((string) $request->q);
            $activeFilters[] = "Pencarian: \"{$keyword}\"";
            $filteredQuery->where(function ($q) use ($keyword) {
                $q->where('data_batches.nama_file', 'like', "%{$keyword}%")
                    ->orWhere('data_batches.batch_id', 'like', "%{$keyword}%")
                    ->orWhere('data_batches.jenis_data', 'like', "%{$keyword}%");
                if (preg_match('/^(\d{4})-(\d{1,2})$/', $keyword, $pm)) {
                    $q->orWhere(function ($pq) use ($pm) {
                        $pq->whereRaw('CAST(COALESCE(data_batches.periode_tahun, 0) AS SIGNED) = ?', [(int) $pm[1]])
                            ->whereRaw('CAST(COALESCE(data_batches.periode_bulan, 0) AS SIGNED) = ?', [(int) $pm[2]]);
                    });
                } elseif (preg_match('/^\d{4}$/', $keyword) === 1) {
                    $q->orWhereRaw('CAST(COALESCE(data_batches.periode_tahun, 0) AS SIGNED) = ?', [(int) $keyword]);
                }
            });
        }

        $selectedTahun = PeriodYearHelper::normalizeYearParam($request->input('tahun'));
        if ($selectedTahun !== null) {
            $activeFilters[] = "Tahun: {$selectedTahun}";
            $filteredQuery->whereRaw('CAST(COALESCE(data_batches.periode_tahun, 0) AS SIGNED) = ?', [$selectedTahun]);
        }

        if ($request->filled('periode') && $request->periode !== 'ALL') {
            $periodeReq = trim((string) $request->periode);
            if (preg_match('/^(\d{4})-(\d{1,2})$/', $periodeReq, $pm)) {
                $tahunInt = (int) $pm[1];
                $bulanInt = (int) $pm[2];
                if ($tahunInt >= 2000 && $bulanInt >= 1 && $bulanInt <= 12) {
                    $formattedPeriode = sprintf('%04d-%02d', $tahunInt, $bulanInt);
                    $activeFilters[] = "Periode: {$formattedPeriode}";
                    $filteredQuery
                        ->whereRaw('CAST(COALESCE(data_batches.periode_tahun, 0) AS SIGNED) = ?', [$tahunInt])
                        ->whereRaw('CAST(COALESCE(data_batches.periode_bulan, 0) AS SIGNED) = ?', [$bulanInt]);
                }
            }
        }

        if ($request->filled('status') && $request->status !== 'ALL') {
            $statusReq = strtoupper(trim((string) $request->status));
            if (in_array($statusReq, BatchStatus::values(), true)) {
                $activeFilters[] = "Status: {$statusReq}";
                $filteredQuery->where('data_batches.status', $statusReq);
            }
        }

        if ($request->filled('tipe_sumber') && $request->tipe_sumber !== 'ALL') {
            $src = strtolower(trim((string) $request->tipe_sumber));
            if (in_array($src, ['distribusi', 'neraca'], true)) {
                $activeFilters[] = 'Metodologi: ' . ucfirst($src);
                $filteredQuery->where('data_batches.tipe_sumber', $src);
            }
        }

        if ($request->filled('jenis_data') && $request->jenis_data !== 'ALL') {
            $jns = ucfirst(strtolower(trim((string) $request->jenis_data)));
            if (in_array($jns, ['Ekspor', 'Impor'], true)) {
                $activeFilters[] = "Jenis: {$jns}";
                $filteredQuery->where('data_batches.jenis_data', $jns);
            }
        }

        $requestedSortBy = (string) $request->input('sort_by', 'periode');
        $sortBy = in_array($requestedSortBy, ['nama_file', 'periode', 'ukuran_file', 'status', 'created_at'], true)
            ? $requestedSortBy
            : 'periode';
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $orderedBatches = $filteredQuery
            ->leftJoin('users as uploader', 'data_batches.uploaded_by', '=', 'uploader.id')
            ->leftJoin('distribusi_transactions', function ($join) {
                $join->on('data_batches.batch_id', '=', 'distribusi_transactions.batch_id')
                    ->where('data_batches.tipe_sumber', '=', 'distribusi');
            })
            ->leftJoin('neraca_transactions', function ($join) {
                $join->on('data_batches.batch_id', '=', 'neraca_transactions.batch_id')
                    ->where('data_batches.tipe_sumber', '=', 'neraca');
            })
            ->select(
                'data_batches.*',
                DB::raw("COALESCE(MAX(NULLIF(uploader.nama, '')), MAX(uploader.name), 'Administrator') as uploader_name"),
                DB::raw('COALESCE(COUNT(distribusi_transactions.transaction_id), 0) + COALESCE(COUNT(neraca_transactions.transaction_id), 0) as total_transaksi')
            )
            ->groupBy('data_batches.batch_id');

        $sqlDir = $sortDir === 'asc' ? 'ASC' : 'DESC';
        match ($sortBy) {
            'nama_file' => $orderedBatches->orderBy('data_batches.nama_file', $sortDir),
            'ukuran_file' => $orderedBatches->orderBy('data_batches.ukuran_file', $sortDir),
            'status' => $orderedBatches->orderBy('data_batches.status', $sortDir),
            'created_at' => $orderedBatches->orderBy('data_batches.created_at', $sortDir),
            default => $orderedBatches
                ->orderByRaw('CAST(COALESCE(data_batches.periode_tahun, 0) AS SIGNED) ' . $sqlDir)
                ->orderByRaw('CAST(COALESCE(data_batches.periode_bulan, 0) AS SIGNED) ' . $sqlDir),
        };

        $orderedBatches->orderBy('data_batches.batch_id', $sortDir);

        return [
            'query' => $orderedBatches,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'filter_summary' => empty($activeFilters) ? 'Semua Batch Aktif' : implode(' | ', $activeFilters),
        ];
    }
}
