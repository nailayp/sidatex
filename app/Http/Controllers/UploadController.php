<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkBatchIdsRequest;
use App\Http\Requests\BulkForceDeleteBatchRequest;
use App\Http\Requests\ForceDeleteBatchRequest;
use App\Http\Requests\UpdateBatchRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BatchManagementService;
use App\Services\BatchTrashService;
use App\Services\ExcelDistributionStoreService;
use App\Support\ExportFilename;
use App\Support\ExportTempDirectory;
use App\Support\PeriodYearHelper;
use App\Support\SafeExceptionMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class UploadController extends Controller
{
    protected BatchTrashService $trashService;
    protected BatchManagementService $managementService;
    protected ExcelDistributionStoreService $excelStoreService;

    public function __construct(
        ?BatchTrashService $trashService = null,
        ?BatchManagementService $managementService = null,
        ?ExcelDistributionStoreService $excelStoreService = null
    ) {
        $this->trashService = $trashService ?? app(BatchTrashService::class);
        $this->managementService = $managementService ?? app(BatchManagementService::class);
        $this->excelStoreService = $excelStoreService ?? app(ExcelDistributionStoreService::class);
    }

    public function index(\App\Services\UploadTemplateService $templateService)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);

        if (!$isSuperAdmin) {
            abort(403, 'Akses ditolak. Fitur Upload Data hanya dapat diakses oleh Super Admin.');
        }

        // Mengambil semua data dari tabel master menggunakan DB Facade
        $provinsis = DB::table('master_provinsi')->orderBy('nama_provinsi', 'asc')->get();
        $kabkotas = DB::table('master_kabkota')->orderBy('nama_kabkota', 'asc')->get();
        $negaras = DB::table('master_negara')->orderBy('nama_negara', 'asc')->get();

        $hs_codes = DB::table('master_hs')
            ->select('hs2', 'hs2_desc')
            ->whereNotNull('hs2')
            ->distinct()
            ->orderBy('hs2', 'asc')
            ->get();

        $excelTemplateSpecs = $templateService->getExcelTemplateSpecs();
        $dbfColumnGuides = $templateService->getDbfColumnGuides();

        return view('upload-data', compact(
            'provinsis',
            'kabkotas',
            'negaras',
            'hs_codes',
            'excelTemplateSpecs',
            'dbfColumnGuides'
        ));
    }

    /**
     * Mengunduh template Excel (.xlsx) resmi yang telah disesuaikan dengan parser & validator SIDATEX.
     */
    public function downloadTemplate(Request $request, string $type, \App\Services\UploadTemplateService $templateService)
    {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            abort(403, 'Akses ditolak. Pengunduhan template upload hanya diizinkan bagi Super Admin.');
        }

        $normalizedType = strtolower(trim($type));
        if (!$templateService->hasTemplate($normalizedType)) {
            abort(404, 'Jenis template upload tidak ditemukan.');
        }

        $tempPath = null;
        try {
            $tempPath = ExportTempDirectory::createTempFile('sdx_tpl_', 'xlsx');
            $templateService->generateExcelTemplate($normalizedType, $tempPath);
            $filename = $templateService->getTemplateFilename($normalizedType);

            return response()->download($tempPath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            ExportTempDirectory::cleanup($tempPath);
            logger()->error('Gagal membuat template upload Excel: ' . $e->getMessage());
            abort(500, 'Gagal menyiapkan berkas template Excel.');
        }
    }

    public function store(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);

        if (!$isSuperAdmin) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Pengunggahan data hanya dapat dilakukan oleh Super Admin.'], 403);
            }
            abort(403, 'Akses ditolak. Pengunggahan data hanya dapat dilakukan oleh Super Admin.');
        }

        $file = $request->file('excel_file_final');
        $stagedToken = trim((string) $request->input('preview_token', ''));
        $stagedMeta = null;
        $resolvedFilePath = null;
        $originalName = '';
        $ext = '';
        $fileSizeBytes = 0;

        if ($file) {
            $resolvedFilePath = $file->getRealPath();
            $originalName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension());
            if (!$ext && $originalName) {
                $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            }
            $fileSizeBytes = (int) $file->getSize();
        } elseif ($stagedToken !== '') {
            $stagedTokens = session('upload_preview_tokens', []);
            $stagedMeta = $stagedTokens[$stagedToken] ?? null;

            if (
                !$stagedMeta
                || (int) ($stagedMeta['user_id'] ?? 0) !== (int) ($currentUser->id ?? 0)
                || empty($stagedMeta['relative_path'])
                || !Storage::disk('local')->exists($stagedMeta['relative_path'])
            ) {
                $expiredMsg = 'Sesi pratinjau berkas telah kedaluwarsa atau berkas staging tidak ditemukan. Silakan lakukan Pratinjau ulang sebelum menyimpan.';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $expiredMsg], 422);
                }
                return redirect()->back()->withInput()->with('error', $expiredMsg);
            }

            $reqJenis = strtolower(trim((string) $request->input('jenis_data_final', '')));
            $reqSumber = strtolower(trim((string) $request->input('sumber_data_final', '')));
            if (($reqJenis !== '' && $reqJenis !== ($stagedMeta['jenis_data'] ?? '')) || ($reqSumber !== '' && $reqSumber !== ($stagedMeta['sumber_data'] ?? ''))) {
                $mismatchMsg = 'Parameter sumber atau jenis data berubah setelah pratinjau. Silakan lakukan Pratinjau ulang sebelum menyimpan.';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $mismatchMsg], 422);
                }
                return redirect()->back()->withInput()->with('error', $mismatchMsg);
            }

            $resolvedFilePath = Storage::disk('local')->path($stagedMeta['relative_path']);
            $originalName = (string) ($stagedMeta['original_name'] ?? 'upload.dbf');
            $ext = strtolower((string) ($stagedMeta['ext'] ?? pathinfo($originalName, PATHINFO_EXTENSION)));
            $fileSizeBytes = file_exists($resolvedFilePath) ? (int) filesize($resolvedFilePath) : (int) ($stagedMeta['size_bytes'] ?? 0);
        }

        // Jika ekstensi tidak terbaca (misal di Windows), cek byte header DBF langsung (hanya jika bukan .xlsx / .xls)
        $isDbf = ($ext === 'dbf');
        if (!$isDbf && !in_array($ext, ['xlsx', 'xls'], true) && $resolvedFilePath && file_exists($resolvedFilePath)) {
            $fp = @fopen($resolvedFilePath, 'rb');
            if ($fp) {
                $firstByte = ord(fread($fp, 1));
                fclose($fp);
                if (in_array($firstByte, [0x03, 0x83, 0x8B])) {
                    $isDbf = true;
                }
            }
        }

        $consumeStagedPreview = function () use ($stagedToken, $stagedMeta): void {
            if ($stagedToken !== '' && $stagedMeta) {
                if (!empty($stagedMeta['relative_path']) && Storage::disk('local')->exists($stagedMeta['relative_path'])) {
                    Storage::disk('local')->delete($stagedMeta['relative_path']);
                }
                $tokens = session('upload_preview_tokens', []);
                unset($tokens[$stagedToken]);
                session(['upload_preview_tokens' => $tokens]);
            }
        };

        // JIKA BERKAS ADALAH RAW DBF (DISTRIBUSI / NERACA)
        if ($isDbf) {
            $statusRule = function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== null && trim((string) $value) !== '' && !\App\Enums\BatchStatus::isValid((string) $value)) {
                    $fail('Status data tidak valid. Hanya status PRIVATE dan RILIS yang diizinkan.');
                }
            };

            $dbfRules = [
                'jenis_data_final' => 'required|string',
                'sumber_data_final' => 'nullable|string',
                'status_final' => ['nullable', 'string', $statusRule],
            ];
            if (!$stagedMeta) {
                $dbfRules['excel_file_final'] = 'required|file|max:51200';
            }

            $request->validate($dbfRules, [
                'excel_file_final.required' => 'File DBF wajib dipilih sebelum menyimpan.',
                'excel_file_final.max' => 'Ukuran file tidak boleh melebihi 50 MB.',
                'jenis_data_final.required' => 'Jenis data (Ekspor/Impor) wajib ditentukan.',
            ]);

            $namaFile = $originalName;
            $jenis = strtolower($request->input('jenis_data_final'));
            $sumber = strtolower($request->input('sumber_data_final', 'distribusi'));
            if (!$sumber) {
                $sumber = 'distribusi';
            }

            $statusRaw = trim((string) $request->input('status_final', ''));
            $statusInput = $statusRaw !== '' ? strtoupper($statusRaw) : \App\Enums\BatchStatus::PRIVATE->value;
            $currentUser = Auth::user();
            $isAuthorizedToRelease = $this->isSuperAdminUser($currentUser);

            // Status default simpan: PRIVATE (tidak langsung RILIS kecuali dipilih Super Admin)
            $statusDb = ($statusInput === \App\Enums\BatchStatus::RILIS->value && $isAuthorizedToRelease)
                ? \App\Enums\BatchStatus::RILIS->value
                : \App\Enums\BatchStatus::PRIVATE->value;

            try {
                $brsService = app(\App\Services\BrsDataProcessingService::class);
                $result = $brsService->storeBatchAndTransactions(
                    $resolvedFilePath,
                    $namaFile,
                    $sumber,
                    $jenis,
                    (int) $currentUser->id,
                    $statusDb
                );

                $consumeStagedPreview();

                $pesanSukses = "File {$namaFile} (" . round($fileSizeBytes / 1048576, 2) . " MB) berhasil diproses dan disimpan ke basis data (Batch #{$result['batch_id']}) dengan status {$statusDb}. Agregasi Mart BRS selesai.";

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => true,
                        'message' => $pesanSukses,
                        'data' => [
                            'batch_id' => $result['batch_id'],
                            'nama_file' => $namaFile,
                            'sumber_data' => $sumber,
                            'status' => $statusDb,
                            'total_transactions' => $result['total_baris'] ?? 0,
                            'total_nilai_juta_usd' => $result['total_nilai_juta_usd'] ?? 0,
                            'total_berat_ribu_ton' => $result['total_berat_ribu_ton'] ?? 0,
                            'migas_juta_usd' => $result['migas_juta_usd'] ?? 0,
                            'non_migas_juta_usd' => $result['non_migas_juta_usd'] ?? 0,
                            'unmapped_count' => $result['unmapped_count'] ?? 0,
                            'aggregation' => $result['aggregation'] ?? null,
                        ],
                        'redirect_url' => route('manajemen-data'),
                    ]);
                }

                return redirect()->route('manajemen-data')->with('success', $pesanSukses);
            } catch (\DomainException $e) {
                logger()->warning('Penolakan duplikasi periode DBF BRS: ' . $e->getMessage());

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                    ], 409);
                }

                return redirect()->back()->withInput()->with('error', $e->getMessage());
            } catch (\Throwable $e) {
                report($e);
                logger()->error('Gagal memproses batch DBF BRS.', [
                    'exception' => get_class($e),
                    'error' => $e->getMessage(),
                ]);

                $safeDbfError = SafeExceptionMessage::sanitize(
                    $e,
                    'Gagal memproses berkas DBF. Periksa kembali struktur berkas atau hubungi administrator.'
                );

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => $safeDbfError,
                    ], 422);
                }

                return redirect()->back()->withInput()->with('error', $safeDbfError);
            }
        }

        if ($ext === 'xls') {
            $consumeStagedPreview();
            $xlsUnsupportedMsg = 'Format Excel .xls lama tidak didukung di /upload-data. Harap simpan ulang atau konversi berkas menjadi .xlsx terlebih dahulu.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $xlsUnsupportedMsg], 422);
            }
            return redirect()->back()->withInput()->with('error', $xlsUnsupportedMsg);
        }

        // 1. Validasi Input (Pastikan file yang diunggah benar-benar Excel .xlsx dengan MIME & ekstensi valid)
        $excelRules = [
            'jenis_data_final' => 'required|string',
            'status_final' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && trim((string) $value) !== '' && !\App\Enums\BatchStatus::isValid((string) $value)) {
                        $fail('Status data tidak valid. Hanya status PRIVATE dan RILIS yang diizinkan.');
                    }
                },
            ],
        ];
        if (!$stagedMeta) {
            $excelRules['excel_file_final'] = 'required|file|extensions:xlsx|mimes:xlsx|max:51200';
        } elseif ($ext !== 'xlsx') {
            $badExtMsg = 'Format berkas staging tidak valid. Harap pilih berkas .dbf atau .xlsx.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $badExtMsg], 422);
            }
            return redirect()->back()->withInput()->with('error', $badExtMsg);
        }

        $validated = $request->validate($excelRules, [
            'excel_file_final.required' => 'File Excel wajib dipilih sebelum menyimpan.',
            'excel_file_final.file' => 'Unggahan harus berupa file yang valid.',
            'excel_file_final.extensions' => 'Unggahan Excel di /upload-data hanya mendukung format .xlsx.',
            'excel_file_final.mimes' => 'Format konten file harus berupa dokumen Excel (.xlsx) yang valid.',
            'excel_file_final.max' => 'Ukuran file tidak boleh melebihi 50 MB.',
            'jenis_data_final.required' => 'Jenis data (Ekspor/Impor) wajib ditentukan.',
        ]);

        $sumberExcel = strtolower(trim((string) $request->input('sumber_data_final', 'distribusi'))) ?: 'distribusi';
        if ($sumberExcel !== 'distribusi') {
            $consumeStagedPreview();
            $excelNeracaMsg = 'Unggahan file Excel umum di /upload-data hanya mendukung metodologi Distribusi. Untuk unggahan Excel resmi BRS (Olah Data BRS .xlsx) Neraca gunakan halaman /neraca/upload, sedangkan untuk DBF Neraca tetap pilih berkas .dbf pada halaman ini.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $excelNeracaMsg], 422);
            }
            return redirect()->back()->withInput()->with('error', $excelNeracaMsg);
        }

        // Petakan status_final secara ketat ke status resmi ('PRIVATE' atau 'RILIS')
        $statusRaw = trim((string) $request->input('status_final', ''));
        $statusInput = $statusRaw !== '' ? strtoupper($statusRaw) : \App\Enums\BatchStatus::PRIVATE->value;
        $currentUser = Auth::user();
        $isAuthorizedToRelease = $this->isSuperAdminUser($currentUser);

        // Default adalah status 'PRIVATE' sesuai keputusan resmi BPS (hanya dilihat Super Admin & Viewer Eksekutif)
        $statusDb = ($statusInput === 'RILIS' && $isAuthorizedToRelease) ? 'RILIS' : 'PRIVATE';
        $effectiveUserId = (int) $currentUser->id;

        try {
            $result = $this->excelStoreService->store(
                $file,
                $resolvedFilePath,
                $originalName,
                $fileSizeBytes,
                (string) $request->jenis_data_final,
                $statusDb,
                $effectiveUserId,
                $request->ip()
            );

            $consumeStagedPreview();

            $pesanSukses = "File {$result['safe_original_name']} ({$result['ukuran_file']} MB) berhasil disimpan ke database beserta " .
                           number_format($result['total_transactions'], 0, ',', '.') .
                           " transaksi dengan status {$result['status']}.";

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $pesanSukses,
                    'data' => [
                        'batch_id' => $result['batch_id'],
                        'nama_file' => $result['nama_file'],
                        'ukuran_file' => $result['ukuran_file'],
                        'status' => $result['status'],
                        'total_transactions' => $result['total_transactions'],
                    ],
                    'redirect_url' => route('manajemen-data'),
                ]);
            }

            return redirect()->route('manajemen-data')->with('success', $pesanSukses);

        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        } catch (\DomainException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            logger()->error('Gagal menyimpan batch dan transaksi: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat menyimpan transaksi ke database. Silakan periksa kembali isi berkas atau hubungi administrator.',
                ], 500);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan saat menyimpan transaksi ke database.');
        }
    }

    /**
     * Endpoint read-only untuk mengecek apakah batch periode tertentu sudah tersimpan
     * (digunakan frontend ketika koneksi terputus di tengah proses agar tidak terjadi unggah ganda).
     */
    public function checkBatchStatus(Request $request)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        if (!$isSuperAdmin) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $sumber = strtolower(trim((string) $request->query('sumber_data', '')));
        $jenis = strtolower(trim((string) $request->query('jenis_data', '')));
        $tahun = (int) $request->query('tahun', 0);
        $bulan = (int) $request->query('bulan', 0);

        if (!in_array($sumber, ['distribusi', 'neraca'], true) || !in_array($jenis, ['ekspor', 'impor'], true) || $tahun <= 0 || $bulan < 1 || $bulan > 12) {
            return response()->json(['success' => true, 'exists' => false]);
        }

        $batch = DB::table('data_batches')
            ->where('tipe_sumber', $sumber)
            ->whereRaw('LOWER(jenis_data) = ?', [$jenis])
            ->where('periode_tahun', sprintf('%04d', $tahun))
            ->where('periode_bulan', sprintf('%02d', $bulan))
            ->whereNotIn('batch_id', function ($q) {
                $q->select('batch_id')->from('trash')->whereNull('restored_at');
            })
            ->orderByDesc('batch_id')
            ->first();

        if (!$batch) {
            return response()->json(['success' => true, 'exists' => false]);
        }

        $txTable = $sumber === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';
        $txSummary = DB::table($txTable)
            ->where('batch_id', $batch->batch_id)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(nilai), 0) as total_nilai')
            ->first();

        return response()->json([
            'success' => true,
            'exists' => true,
            'batch_id' => $batch->batch_id,
            'status' => $batch->status,
            'nama_file' => $batch->nama_file,
            'total_transactions' => (int) ($txSummary->cnt ?? 0),
            'total_nilai_juta_usd' => round(((float) ($txSummary->total_nilai ?? 0)) / 1000000, 2),
            'uploaded_at' => $batch->uploaded_at,
        ]);
    }

    public function manajemen(Request $request)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = $currentUser instanceof User && $currentUser->isViewerEksekutif();

        $data = $this->managementService->getManajemenPageData($request, $isSuperAdmin, $isViewerEksekutif);

        return view('manajemen-data', $data);
    }

    /**
     * Halaman Khusus Trash / Sampah Dokumen.
     */
    public function trash(Request $request)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);

        if (!$isSuperAdmin) {
            abort(403, 'Akses ditolak. Fitur Trash Data hanya dapat diakses oleh Super Admin.');
        }

        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->input('per_page', 10)
            : 10;

        $baseTrashQuery = DB::table('trash')
            ->whereNull('trash.restored_at')
            ->join('data_batches', 'trash.batch_id', '=', 'data_batches.batch_id')
            ->leftJoin('users as deleter', 'trash.deleted_by', '=', 'deleter.id');

        $availableYears = PeriodYearHelper::distinctBatchYears($baseTrashQuery, 'data_batches');

        $query = (clone $baseTrashQuery)
            ->select(
                'trash.*',
                'data_batches.nama_file',
                'data_batches.jenis_data',
                'data_batches.periode_tahun',
                'data_batches.periode_bulan',
                'data_batches.ukuran_file',
                'data_batches.status as batch_status',
                'deleter.name as deleter_name'
            );

        $selectedTahun = PeriodYearHelper::normalizeYearParam($request->input('tahun'));
        if ($selectedTahun !== null) {
            $query->whereRaw('CAST(COALESCE(data_batches.periode_tahun, 0) AS SIGNED) = ?', [$selectedTahun]);
        }

        if ($request->filled('q')) {
            $keyword = trim($request->q);
            $query->where(function ($q) use ($keyword) {
                $q->where('data_batches.nama_file', 'like', "%{$keyword}%")
                  ->orWhere('trash.batch_id', 'like', "%{$keyword}%")
                  ->orWhere('data_batches.jenis_data', 'like', "%{$keyword}%");
            });
        }

        $sortBy = (string) $request->input('sort_by', 'deleted_at');
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $totalTrash = (clone $query)->count();

        match ($sortBy) {
            'nama_file' => $query->orderBy('data_batches.nama_file', $sortDir),
            'deleter_name' => $query->orderBy('deleter.name', $sortDir),
            'ukuran_file' => $query->orderBy('data_batches.ukuran_file', $sortDir),
            'batch_status' => $query->orderBy('data_batches.status', $sortDir),
            default => $query->orderBy('trash.deleted_at', $sortDir),
        };

        $trashedItems = $query
            ->orderBy('trash.trash_id', $sortDir)
            ->paginate($perPage)
            ->withQueryString();

        return view('pages.trash-data', compact('trashedItems', 'totalTrash', 'sortBy', 'sortDir', 'availableYears'));
    }

    /**
     * Mengubah status rilis batch data (PRIVATE <-> RILIS).
     * Hanya akun berwenang (Super Admin / role_id 1) yang diizinkan melakukan aksi ini.
     */
    public function toggleRelease(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        $isAuthorized = $this->isSuperAdminUser($currentUser);

        if (!$isAuthorized) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya Super Admin / akun berwenang yang dapat merilis atau menarik data publik.',
                ], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak. Anda tidak memiliki kewenangan untuk merilis data.');
        }

        $check = $this->managementService->checkBatchForToggleRelease((int) $batchId);
        if (!$check['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $check['message']], $check['http_status']);
            }
            return redirect()->back()->with('error', $check['message']);
        }

        $isCurrentlyReleased = $check['is_currently_released'];
        $alasanPenarikan = trim((string) $request->input('alasan_penarikan', ''));

        if ($isCurrentlyReleased) {
            $request->merge(['alasan_penarikan' => $alasanPenarikan]);
            $request->validate([
                'alasan_penarikan' => 'required|string|min:10|max:500',
            ], [
                'alasan_penarikan.required' => 'Alasan penarikan batch RILIS ke PRIVATE wajib diisi.',
                'alasan_penarikan.min' => 'Alasan penarikan batch RILIS ke PRIVATE minimal 10 karakter.',
                'alasan_penarikan.max' => 'Alasan penarikan maksimal 500 karakter.',
            ]);
        }

        $result = $this->managementService->toggleRelease(
            $check['batch'],
            $isCurrentlyReleased,
            $alasanPenarikan,
            (int) $currentUser->id,
            $request->ip()
        );

        if (!$result['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $result['message']], $result['http_status']);
            }
            return redirect()->back()->with('error', $result['message']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'new_status' => $result['new_status'],
                'new_status_label' => $result['new_status_label'],
            ]);
        }

        return redirect()->route('manajemen-data')->with('success', $result['message']);
    }

    /**
     * Mengekspor daftar batch Manajemen Data terfilter penuh (tidak terbatas pagination) ke Excel (.xlsx).
     */
    public function exportBatchList(Request $request, \App\Services\ManajemenDataExcelService $excelService)
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = $currentUser instanceof User && $currentUser->isViewerEksekutif();

        $exportData = $this->managementService->getBatchListForExport($request, $isSuperAdmin, $isViewerEksekutif);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $context = [
            'filter_summary' => $exportData['filter_summary'],
            'source_label' => "SIDATEX BPS Provinsi Riau ({$exportData['role_scope']})",
            'exported_at' => now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
        ];

        $tempPath = null;
        try {
            $tempPath = ExportTempDirectory::createTempFile('sdx_batches_', 'xlsx');
            $count = $excelService->exportBatchListToPath($exportData['batches'], $context, $tempPath);

            ActivityLogger::logMandatory(
                'Ekspor Daftar Batch',
                'Manajemen Data',
                "Mengunduh Excel daftar batch sebanyak {$count} dokumen ({$exportData['filter_summary']})",
                (int) $currentUser->id,
                $request->ip()
            );

            $downloadFilename = ExportFilename::batchListExcel(
                $request->input('tipe_sumber'),
                $request->input('jenis_data'),
                $request->input('status')
            );

            return response()->download($tempPath, $downloadFilename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            ExportTempDirectory::cleanup($tempPath);
            logger()->error('Gagal ekspor daftar batch Excel: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Gagal mengekspor daftar batch.');
        }
    }

    /**
     * Halaman Detail Batch dan Penelusuran Transaksi Lengkap (Filterable + Paginated + Export Excel Penuh).
     */
    public function show(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = $currentUser instanceof User && $currentUser->isViewerEksekutif();

        $result = $this->managementService->getBatchDetailData($request, (int) $batchId, $isSuperAdmin, $isViewerEksekutif);
        if (!$result['ok']) {
            abort($result['http_status'], $result['message']);
        }

        return view('pages.batch-detail', $result['data']);
    }

    /**
     * Mengekspor data transaksi pada batch dalam format Excel (.xlsx).
     * Kebijakan RBAC (Server-Side):
     * - Super Admin (Role 1) & Viewer Eksekutif (Role 3): RILIS dan PRIVATE (aktif/non-Trash).
     * - Pegawai (Role 2): RILIS (aktif/non-Trash) saja.
     * - Data di luar RILIS/PRIVATE dan Trash: Ditolak (HTTP 403) untuk seluruh role.
     */
    public function export(Request $request, $batchId)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $currentUser = Auth::user();
        if (!$currentUser) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = $currentUser instanceof User && $currentUser->isViewerEksekutif();

        $authResult = $this->managementService->authorizeBatchExport((int) $batchId, $isSuperAdmin, $isViewerEksekutif);
        if (!$authResult['ok']) {
            abort($authResult['http_status'], $authResult['message']);
        }

        $batch = $authResult['batch'];
        $status = $authResult['status'];
        $allowedStatuses = $authResult['allowed_statuses'];

        // Lepaskan session lock sesegera mungkin agar navigasi halaman lain (Dashboard, Upload Data, dll.)
        // dapat diakses seketika secara paralel tanpa menunggu proses download selesai.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $downloadFilename = ExportFilename::batchDetailExcel($batch);

        // Path file temporer di server
        $tempExcelPath = null;

        try {
            $tempExcelPath = ExportTempDirectory::createTempFile('sidatex_exp_', 'xlsx');
            $exporter = new \App\Services\FastExcelExporter();
            $totalExported = $exporter->exportBatchToPath((int) $batchId, $tempExcelPath, [
                'q' => $request->input('q'),
                'kabkota_id' => $request->input('kabkota_id'),
                'negara_id' => $request->input('negara_id'),
                'pelabuhan_id' => $request->input('pelabuhan_id'),
                'source_scope' => in_array('PRIVATE', $allowedStatuses, true) ? 'RILIS / PRIVATE' : 'RILIS',
            ]);

            // Catat aktivitas ekspor secara wajib (jangan samarkan kegagalan log untuk ekspor PRIVATE)
            $tipeSumber = $batch->tipe_sumber ?? 'distribusi';
            ActivityLogger::logMandatory(
                'Ekspor Data Batch',
                'Manajemen Data',
                "Mengunduh data batch #{$batchId} ({$batch->nama_file}) [Status: {$status}, Sumber: {$tipeSumber}] sebanyak {$totalExported} transaksi",
                (int) $currentUser->id,
                $request->ip()
            );

            return response()->download($tempExcelPath, $downloadFilename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);

        } catch (\Throwable $e) {
            ExportTempDirectory::cleanup($tempExcelPath);
            logger()->error('Gagal mengekspor data Excel batch: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->back()->with('error', 'Gagal mengekspor data batch.');
        }
    }

    /**
     * Memperbarui informasi dokumen / batch data (Edit).
     * Memastikan data Pending tidak otomatis berubah menjadi Public.
     */
    public function update(UpdateBatchRequest $request, $batchId)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);

        if (!$isSuperAdmin) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Pengubahan data batch hanya diizinkan bagi Super Admin.'], 403);
            }
            abort(403, 'Akses ditolak. Pengubahan data batch hanya diizinkan bagi Super Admin.');
        }

        $check = $this->managementService->checkBatchEditable((int) $batchId);
        if (!$check['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $check['message']], $check['http_status']);
            }
            return redirect()->back()->with('error', $check['message']);
        }

        $validated = $request->validated();

        $result = $this->managementService->updateMetadata(
            $check['batch'],
            (string) $validated['nama_file'],
            (string) $validated['jenis_data'],
            (int) $currentUser->id,
            $request->ip()
        );

        if (!$result['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $result['message']], $result['http_status']);
            }
            return redirect()->back()->with('error', $result['message']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => $result['data'],
            ]);
        }

        return redirect()->route('manajemen-data')->with('success', $result['message']);
    }

    /**
     * Memindahkan data batch ke Trash (Soft Delete menggunakan tabel trash project).
     * Hanya Super Admin yang berwenang menghapus data.
     */
    public function destroy(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Hanya Super Admin yang berwenang menghapus data.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak. Hanya Super Admin yang berwenang menghapus data.');
        }

        $result = $this->trashService->moveToTrash((int) $batchId, (int) $currentUser->id, $request->ip());

        if (!$result['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $result['message']], $result['status']);
            }
            return redirect()->back()->with('error', $result['message']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $result['message']]);
        }

        return redirect()->route('manajemen-data')->with('success', $result['message']);
    }

    /**
     * Memindahkan beberapa batch sekaligus ke Trash (Soft Delete massal).
     * Hanya Super Admin yang berwenang.
     */
    public function bulkDestroy(BulkBatchIdsRequest $request)
    {
        return $this->executeBulkBatchAction(
            $request,
            $request->validated()['batch_ids'],
            fn (array $batchIds, int $userId, ?string $ip) => $this->trashService->bulkMoveToTrash($batchIds, $userId, $ip),
            'manajemen-data'
        );
    }

    /**
     * Memulihkan data batch dari Trash ke daftar aktif Manajemen Data.
     * Hanya Super Admin yang berwenang memulihkan data.
     */
    public function restore(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Hanya Super Admin yang berwenang memulihkan data.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak. Hanya Super Admin yang berwenang memulihkan data.');
        }

        $result = $this->trashService->restoreFromTrash((int) $batchId, (int) $currentUser->id, $request->ip());

        if (!$result['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $result['message']], $result['status']);
            }
            return redirect()->back()->with('error', $result['message']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $result['message']]);
        }

        return redirect()->route('manajemen-data')->with('success', $result['message']);
    }

    /**
     * Memulihkan beberapa batch sekaligus dari Trash ke Manajemen Data.
     * Hanya Super Admin yang berwenang.
     */
    public function bulkRestore(BulkBatchIdsRequest $request)
    {
        return $this->executeBulkBatchAction(
            $request,
            $request->validated()['batch_ids'],
            fn (array $batchIds, int $userId, ?string $ip) => $this->trashService->bulkRestoreFromTrash($batchIds, $userId, $ip),
            'trash-data'
        );
    }

    /**
     * Menghapus permanen data batch dari Trash dan database.
     * Hanya Super Admin yang berwenang.
     */
    public function forceDelete(ForceDeleteBatchRequest $request, $batchId)
    {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak.');
        }

        $alasanHapus = (string) $request->validated()['alasan_hapus'];

        $result = $this->trashService->permanentlyDelete((int) $batchId, (int) $currentUser->id, $request->ip(), $alasanHapus);

        if (!$result['ok']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $result['message']], $result['status']);
            }
            return redirect()->back()->with('error', $result['message']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $result['message']]);
        }

        return redirect()->route('manajemen-data')->with('success', $result['message']);
    }

    /**
     * Menghapus permanen beberapa batch sekaligus dari Trash.
     * Hanya Super Admin yang berwenang.
     */
    public function bulkForceDelete(BulkForceDeleteBatchRequest $request)
    {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya Super Admin yang dapat menghapus batch secara permanen.',
                ], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak.');
        }

        $validated = $request->validated();
        $alasanHapus = (string) $validated['alasan_hapus'];

        return $this->executeBulkBatchAction(
            $request,
            $validated['batch_ids'],
            fn (array $batchIds, int $userId, ?string $ip) => $this->trashService->bulkPermanentlyDelete($batchIds, $userId, $ip, $alasanHapus),
            'trash-data'
        );
    }

    private function isSuperAdminUser($user): bool
    {
        if ($user instanceof User) {
            return Gate::forUser($user)->allows('manage-data');
        }

        return (bool) ($user && (
            (int) ($user->role_id ?? 0) === 1
            || ($user->role && strtolower(trim((string) $user->role->nama_role)) === 'super admin')
        ));
    }

    private function executeBulkBatchAction(
        Request $request,
        array $batchIds,
        callable $bulkRunner,
        string $redirectRoute
    ) {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            $deniedMessage = 'Akses ditolak. Hanya Super Admin yang berwenang menjalankan aksi massal ini.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $deniedMessage], 403);
            }
            return redirect()->back()->with('error', $deniedMessage);
        }

        $summary = $bulkRunner($batchIds, (int) $currentUser->id, $request->ip());

        if (!$summary['success']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'partial' => false,
                    'message' => $summary['message'],
                    'processed_count' => 0,
                    'failed_count' => $summary['failed_count'],
                    'processed_ids' => [],
                    'failed_items' => $summary['failed_items'],
                    'total_trash' => $summary['total_trash'],
                ], $summary['http_status']);
            }

            return redirect()->back()->with('error', $summary['message']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'partial' => $summary['partial'],
                'message' => $summary['message'],
                'processed_count' => $summary['processed_count'],
                'failed_count' => $summary['failed_count'],
                'processed_ids' => $summary['processed_ids'],
                'failed_items' => $summary['failed_items'],
                'total_trash' => $summary['total_trash'],
            ]);
        }

        return redirect()->route($redirectRoute)->with('success', $summary['message']);
    }
}

