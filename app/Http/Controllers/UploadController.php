<?php

namespace App\Http\Controllers;

use App\Support\ExportFilename;
use App\Support\ExportTempDirectory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class UploadController extends Controller
{
    public function index()
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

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

        return view('upload-data', compact('provinsis', 'kabkotas', 'negaras', 'hs_codes'));
    }

    public function store(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $currentUser = Auth::user();
        $isSuperAdmin = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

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

        // Jika ekstensi tidak terbaca (misal di Windows), cek byte header DBF langsung (0x03)
        $isDbf = ($ext === 'dbf');
        if (!$isDbf && $resolvedFilePath && file_exists($resolvedFilePath)) {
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
            $isAuthorizedToRelease = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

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
                    Auth::id() ?? 1,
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
            } catch (\Throwable $e) {
                logger()->error('Gagal memproses batch DBF BRS: ' . $e->getMessage());

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal memproses berkas DBF: ' . $e->getMessage(),
                    ], 422);
                }

                return redirect()->back()->withInput()->with('error', 'Gagal memproses berkas DBF: ' . $e->getMessage());
            }
        }

        // 1. Validasi Input (Pastikan file yang diunggah benar-benar Excel dengan MIME & ekstensi valid)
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
            $excelRules['excel_file_final'] = 'required|file|extensions:xlsx,xls|mimes:xlsx,xls|max:51200';
        } elseif (!in_array($ext, ['xlsx', 'xls'], true)) {
            $badExtMsg = 'Format berkas staging tidak valid. Harap pilih berkas .dbf, .xlsx, atau .xls.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $badExtMsg], 422);
            }
            return redirect()->back()->withInput()->with('error', $badExtMsg);
        }

        $validated = $request->validate($excelRules, [
            'excel_file_final.required' => 'File Excel wajib dipilih sebelum menyimpan.',
            'excel_file_final.file' => 'Unggahan harus berupa file yang valid.',
            'excel_file_final.extensions' => 'File harus berekstensi .xlsx atau .xls.',
            'excel_file_final.mimes' => 'Format konten file harus berupa dokumen Excel (.xlsx atau .xls) yang valid.',
            'excel_file_final.max' => 'Ukuran file tidak boleh melebihi 50 MB.',
            'jenis_data_final.required' => 'Jenis data (Ekspor/Impor) wajib ditentukan.',
        ]);

        $rawOriginalName = basename($originalName ?: 'upload.xlsx');
        $safeOriginalName = preg_replace('/[^a-zA-Z0-9._\-\s()]/', '_', $rawOriginalName) ?: 'upload.xlsx';
        $safeOriginalName = str_replace('..', '_', $safeOriginalName);
        $storedFilename = time() . '_' . $safeOriginalName;
        $ukuranMB = round($fileSizeBytes / 1048576, 2);

        // Petakan status_final secara ketat ke status resmi ('PRIVATE' atau 'RILIS')
        $statusRaw = trim((string) $request->input('status_final', ''));
        $statusInput = $statusRaw !== '' ? strtoupper($statusRaw) : \App\Enums\BatchStatus::PRIVATE->value;
        $currentUser = Auth::user();
        $isAuthorizedToRelease = $currentUser && ((int) $currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

        // Jika user memilih 'RILIS' dan berwenang, maka status 'RILIS'
        if ($statusInput === 'RILIS' && $isAuthorizedToRelease) {
            $statusDb = 'RILIS';
            $releasedBy = $currentUser ? $currentUser->id : 1;
            $releasedAt = now();
        } else {
            // Default adalah status 'PRIVATE' sesuai keputusan resmi BPS (hanya dilihat Super Admin & Viewer Eksekutif)
            $statusDb = 'PRIVATE';
            $releasedBy = null;
            $releasedAt = null;
        }

        // Simpan file fisik secara aman ke disk private ('local' -> storage/app/private)
        if ($file) {
            $storedPath = $file->storeAs('uploads/excel', $storedFilename, 'local');
        } else {
            $storedPath = 'uploads/excel/' . $storedFilename;
            Storage::disk('local')->put($storedPath, file_get_contents($resolvedFilePath));
        }
        $fullPath = Storage::disk('local')->path($storedPath);

        // 2. Gunakan Database Transaction agar penyimpanan data_batches dan transactions konsisten
        DB::beginTransaction();
        try {
            // A. Simpan data batch
            $sumberExcel = strtolower((string) $request->input('sumber_data_final', 'distribusi')) ?: 'distribusi';
            $batchId = DB::table('data_batches')->insertGetId([
                'nama_file' => $storedFilename,
                'jenis_data' => $request->jenis_data_final,
                'tipe_sumber' => $sumberExcel,
                'ukuran_file' => $ukuranMB,
                'status' => $statusDb,
                'uploaded_by' => Auth::id() ?? 1,
                'uploaded_at' => now(),
                'released_by' => $releasedBy,
                'released_at' => $releasedAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // B. Parse baris Excel dan simpan ke tabel distribusi_transactions
            $parser = new \App\Services\ExcelTransactionParser();
            $totalInserted = $parser->parseAndInsert(
                $fullPath,
                $batchId,
                $request->jenis_data_final
            );

            $detectedExcelPeriod = DB::table('distribusi_transactions')
                ->where('batch_id', $batchId)
                ->select('tahun', 'bulan')
                ->first();

            if ($detectedExcelPeriod && $detectedExcelPeriod->tahun && $detectedExcelPeriod->bulan) {
                $existingExcelBatch = DB::table('data_batches')
                    ->where('batch_id', '!=', $batchId)
                    ->where('tipe_sumber', $sumberExcel)
                    ->whereRaw('LOWER(jenis_data) = ?', [strtolower((string) $request->jenis_data_final)])
                    ->where('periode_tahun', $detectedExcelPeriod->tahun)
                    ->where('periode_bulan', $detectedExcelPeriod->bulan)
                    ->whereNotIn('batch_id', function ($query) {
                        $query->select('batch_id')->from('trash')->whereNull('restored_at');
                    })
                    ->first();

                if ($existingExcelBatch) {
                    throw new \Exception("Periode {$request->jenis_data_final} {$sumberExcel} Bulan {$detectedExcelPeriod->bulan}/{$detectedExcelPeriod->tahun} sudah pernah tersimpan di sistem (Batch #{$existingExcelBatch->batch_id}).");
                }

                DB::table('data_batches')->where('batch_id', $batchId)->update([
                    'periode_tahun' => $detectedExcelPeriod->tahun,
                    'periode_bulan' => $detectedExcelPeriod->bulan,
                    'updated_at' => now(),
                ]);
            }

            // C. Commit transaksi jika semua berhasil
            DB::commit();
            $consumeStagedPreview();

            $pesanSukses = "File {$safeOriginalName} ({$ukuranMB} MB) berhasil disimpan ke database beserta " .
                           number_format($totalInserted, 0, ',', '.') .
                           " transaksi dengan status {$statusDb}.";

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $pesanSukses,
                    'data' => [
                        'batch_id' => $batchId,
                        'nama_file' => $storedFilename,
                        'ukuran_file' => $ukuranMB,
                        'status' => $statusDb,
                        'total_transactions' => $totalInserted,
                    ],
                    'redirect_url' => route('manajemen-data'),
                ]);
            }

            return redirect()->route('manajemen-data')->with('success', $pesanSukses);

        } catch (\Throwable $e) {
            DB::rollBack();

            // Hapus file dari private storage agar tidak meninggalkan berkas orphan saat rollback
            if (!empty($storedPath) && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            logger()->error('Gagal menyimpan batch dan transaksi: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan transaksi ke database: ' . $e->getMessage(),
                ], 500);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menyimpan transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Endpoint read-only untuk mengecek apakah batch periode tertentu sudah tersimpan
     * (digunakan frontend ketika koneksi terputus di tengah proses agar tidak terjadi unggah ganda).
     */
    public function checkBatchStatus(Request $request)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));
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
        // Ambil ID batch yang sedang berada di Trash (belum dipulihkan)
        $trashedBatchIds = DB::table('trash')->whereNull('restored_at')->pluck('batch_id')->toArray();

        $currentUser = Auth::user();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = $currentUser && ((int) $currentUser->role_id === 3 || ($currentUser->role && strtolower(trim((string) $currentUser->role->nama_role)) === 'viewer eksekutif'));

        // Query dasar batch aktif (tidak di Trash)
        $baseQuery = DB::table('data_batches')->whereNotIn('data_batches.batch_id', $trashedBatchIds);

        // Isolasi status berdasarkan role:
        // - Pegawai (role 2): HANYA RILIS
        // - Viewer Eksekutif (role 3): RILIS dan PRIVATE
        // - Super Admin (role 1): SEMUA STATUS
        if (!$isSuperAdmin) {
            if ($isViewerEksekutif) {
                $baseQuery->whereIn('data_batches.status', ['RILIS', 'PRIVATE']);
            } else {
                $baseQuery->where('data_batches.status', 'RILIS');
            }
        }

        $totalFile = (clone $baseQuery)->count();
        $terverifikasi = (clone $baseQuery)->where('data_batches.status', 'RILIS')->count();
        $pending = (clone $baseQuery)->where('data_batches.status', 'PRIVATE')->count();

        $totalUkuranMB = (clone $baseQuery)->sum('data_batches.ukuran_file');
        $totalUkuranGB = $totalUkuranMB > 1024
                            ? round($totalUkuranMB / 1024, 1).' GB'
                            : round($totalUkuranMB, 1).' MB';

        // Query dengan filter pencarian dan status jika diberikan
        $batchListData = $this->buildFilteredBatchListQuery($request, $baseQuery, $currentUser);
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

        return view('manajemen-data', compact(
            'totalFile',
            'terverifikasi',
            'pending',
            'totalUkuranGB',
            'dokumens',
            'trashedItems',
            'totalTrash',
            'sortBy',
            'sortDir'
        ));
    }

    /**
     * Halaman Khusus Trash / Sampah Dokumen.
     */
    public function trash(Request $request)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

        if (!$isSuperAdmin) {
            abort(403, 'Akses ditolak. Fitur Trash Data hanya dapat diakses oleh Super Admin.');
        }

        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->input('per_page', 10)
            : 10;

        $query = DB::table('trash')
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
            );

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

        return view('pages.trash-data', compact('trashedItems', 'totalTrash', 'sortBy', 'sortDir'));
    }

    /**
     * Mengubah status rilis batch data (PRIVATE <-> RILIS).
     * Hanya akun berwenang (Super Admin / role_id 1) yang diizinkan melakukan aksi ini.
     */
    public function toggleRelease(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        $isAuthorized = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

        if (!$isAuthorized) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya Super Admin / akun berwenang yang dapat merilis atau menarik data publik.',
                ], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak. Anda tidak memiliki kewenangan untuk merilis data.');
        }

        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Data dokumen tidak ditemukan.'], 404);
            }
            return redirect()->back()->with('error', 'Data dokumen tidak ditemukan.');
        }

        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if ($isTrashed) {
            $msgTrashed = 'Status dokumen yang berada di Trash tidak dapat diubah.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msgTrashed], 422);
            }
            return redirect()->back()->with('error', $msgTrashed);
        }

        $isCurrentlyReleased = ($batch->status === 'RILIS');
        $newStatus = $isCurrentlyReleased ? 'PRIVATE' : 'RILIS';

        DB::beginTransaction();
        try {
            $brsAggregation = app(\App\Services\BrsAggregationService::class);
            $updated = $brsAggregation->updateBatchVisibility((int) $batchId, $newStatus, (int) $currentUser->id);

            if (!$updated) {
                throw new \RuntimeException("Gagal menyinkronkan status visibilitas batch #{$batchId}.");
            }

            DB::table('activity_logs')->insert([
                'user_id' => $currentUser->id,
                'aktivitas' => $isCurrentlyReleased ? 'Tarik Publikasi Batch Data' : 'Rilis Publikasi Batch Data',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Mengubah status batch #{$batchId} ({$batch->nama_file}) menjadi {$newStatus}",
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            logger()->error("Gagal mengubah status rilis batch #{$batchId}: " . $e->getMessage());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Gagal mengubah status publikasi data.'], 500);
            }
            return redirect()->back()->with('error', 'Gagal mengubah status publikasi data.');
        }

        $labelStatus = $newStatus === 'RILIS' ? 'Rilis' : 'Private';
        $pesan = "Status data '{$batch->nama_file}' berhasil diubah menjadi {$labelStatus}.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $pesan,
                'new_status' => $newStatus,
                'new_status_label' => $labelStatus,
            ]);
        }

        return redirect()->route('manajemen-data')->with('success', $pesan);
    }

    /**
     * Query builder terpusat untuk daftar batch terfilter + metadata pengunggah (dipakai oleh tampilan tabel & ekspor Excel daftar batch).
     *
     * @return array{query:\Illuminate\Database\Query\Builder, sortBy:string, sortDir:string, filter_summary:string}
     */
    private function buildFilteredBatchListQuery(Request $request, $baseQuery, $currentUser): array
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
            });
        }

        if ($request->filled('status') && $request->status !== 'ALL') {
            $statusReq = strtoupper(trim((string) $request->status));
            if (in_array($statusReq, \App\Enums\BatchStatus::values(), true)) {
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

        $sortBy = (string) $request->input('sort_by', 'created_at');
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

        match ($sortBy) {
            'nama_file' => $orderedBatches->orderBy('data_batches.nama_file', $sortDir),
            'ukuran_file' => $orderedBatches->orderBy('data_batches.ukuran_file', $sortDir),
            'status' => $orderedBatches->orderBy('data_batches.status', $sortDir),
            default => $orderedBatches->orderBy('data_batches.created_at', $sortDir),
        };

        $orderedBatches->orderBy('data_batches.batch_id', $sortDir);

        return [
            'query' => $orderedBatches,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'filter_summary' => empty($activeFilters) ? 'Semua Batch Aktif' : implode(' | ', $activeFilters),
        ];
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

        $trashedBatchIds = DB::table('trash')->whereNull('restored_at')->pluck('batch_id')->toArray();
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = $currentUser && ((int) $currentUser->role_id === 3 || ($currentUser->role && strtolower(trim((string) $currentUser->role->nama_role)) === 'viewer eksekutif'));

        $baseQuery = DB::table('data_batches')->whereNotIn('data_batches.batch_id', $trashedBatchIds);
        if (!$isSuperAdmin) {
            if ($isViewerEksekutif) {
                $baseQuery->whereIn('data_batches.status', ['RILIS', 'PRIVATE']);
            } else {
                $baseQuery->where('data_batches.status', 'RILIS');
            }
        }

        $built = $this->buildFilteredBatchListQuery($request, $baseQuery, $currentUser);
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

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $roleScope = $isSuperAdmin ? 'Semua Status Aktif' : ($isViewerEksekutif ? 'Data RILIS & PRIVATE' : 'Data RILIS');
        $context = [
            'filter_summary' => $built['filter_summary'],
            'source_label' => "SIDATEX BPS Provinsi Riau ({$roleScope})",
            'exported_at' => now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
        ];

        $tempPath = null;
        try {
            $tempPath = ExportTempDirectory::createTempFile('sdx_batches_', 'xlsx');
            $count = $excelService->exportBatchListToPath($batches, $context, $tempPath);

            DB::table('activity_logs')->insert([
                'user_id' => $currentUser->id,
                'aktivitas' => 'Ekspor Daftar Batch',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Mengunduh Excel daftar batch sebanyak {$count} dokumen ({$built['filter_summary']})",
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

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

        $batch = DB::table('data_batches as b')
            ->leftJoin('users as u', 'b.uploaded_by', '=', 'u.id')
            ->where('b.batch_id', $batchId)
            ->select(
                'b.*',
                DB::raw("COALESCE(NULLIF(u.nama, ''), u.name, 'Administrator') as uploader_name")
            )
            ->first();

        if (!$batch) {
            abort(404, 'Data dokumen tidak ditemukan.');
        }

        $isTrashed = DB::table('trash')->where('batch_id', $batchId)->whereNull('restored_at')->exists();
        if ($isTrashed) {
            abort(403, 'Akses ditolak. Data yang berada di Trash tidak dapat dilihat.');
        }

        $status = strtoupper(trim((string) ($batch->status ?? '')));
        $isSuperAdmin = $this->isSuperAdminUser($currentUser);
        $isViewerEksekutif = (int) $currentUser->role_id === 3 || ($currentUser->role && strtolower(trim((string) $currentUser->role->nama_role)) === 'viewer eksekutif');
        $allowedViewStatuses = ($isSuperAdmin || $isViewerEksekutif) ? ['RILIS', 'PRIVATE'] : ['RILIS'];

        if (!in_array($status, $allowedViewStatuses, true)) {
            abort(403, "Akses ditolak. Anda tidak memiliki kewenangan melihat detail batch berstatus {$status}.");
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

        return view('pages.batch-detail', [
            'batch' => $batch,
            'tipeSumber' => $tipeSumber,
            'transactions' => $transactions,
            'summary' => $summary,
            'kabkotas' => $kabkotas,
            'negaras' => $negaras,
            'pelabuhans' => $pelabuhans,
            'canExport' => in_array($status, ['RILIS', 'PRIVATE'], true),
        ]);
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

        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            abort(404, 'Data dokumen tidak ditemukan.');
        }

        // Data yang berada di Trash dilarang diekspor untuk seluruh role
        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if ($isTrashed) {
            abort(403, 'Akses ditolak. Data yang berada di Trash tidak dapat diekspor.');
        }

        $status = strtoupper(trim((string) ($batch->status ?? '')));
        if (!in_array($status, ['RILIS', 'PRIVATE'], true)) {
            abort(403, 'Akses ditolak. Hanya data berstatus RILIS atau PRIVATE yang dapat diekspor.');
        }

        $roleId = (int) $currentUser->role_id;
        $roleName = strtolower(trim((string) ($currentUser->role->nama_role ?? '')));
        $isSuperAdmin = ($roleId === 1 || $roleName === 'super admin');
        $isViewerEksekutif = ($roleId === 3 || $roleName === 'viewer eksekutif');

        $allowedStatuses = ($isSuperAdmin || $isViewerEksekutif)
            ? ['RILIS', 'PRIVATE']
            : ['RILIS'];

        if (!in_array($status, $allowedStatuses, true)) {
            abort(403, "Akses ditolak. Anda tidak memiliki kewenangan mengunduh data berstatus {$status}.");
        }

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
            DB::table('activity_logs')->insert([
                'user_id' => $currentUser->id,
                'aktivitas' => 'Ekspor Data Batch',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Mengunduh data batch #{$batchId} ({$batch->nama_file}) [Status: {$status}, Sumber: {$tipeSumber}] sebanyak {$totalExported} transaksi",
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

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
    public function update(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        $isSuperAdmin = $currentUser && ($currentUser->role_id === 1 || ($currentUser->role && $currentUser->role->nama_role === 'Super Admin'));

        if (!$isSuperAdmin) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Pengubahan data batch hanya diizinkan bagi Super Admin.'], 403);
            }
            abort(403, 'Akses ditolak. Pengubahan data batch hanya diizinkan bagi Super Admin.');
        }

        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Data dokumen tidak ditemukan.'], 404);
            }
            return redirect()->back()->with('error', 'Data dokumen tidak ditemukan.');
        }

        $request->validate([
            'nama_file' => [
                'required',
                'string',
                'max:255',
                'regex:/^[^\/\\\\]+$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (str_contains((string) $value, '..')) {
                        $fail('Nama dokumen tidak boleh mengandung karakter traversal (..).');
                    }
                },
            ],
            'jenis_data' => 'required|in:Ekspor,Impor',
            'status' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && trim((string) $value) !== '' && !\App\Enums\BatchStatus::isValid((string) $value)) {
                        $fail('Status data tidak valid. Hanya status PRIVATE dan RILIS yang diizinkan.');
                    }
                },
            ],
        ], [
            'nama_file.required' => 'Nama dokumen tidak boleh kosong.',
            'nama_file.regex' => 'Nama dokumen tidak boleh mengandung karakter pemisah path (/ atau \\).',
            'jenis_data.required' => 'Jenis data wajib dipilih.',
            'jenis_data.in' => 'Jenis data harus berupa Ekspor atau Impor.',
        ]);

        $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
        $oldJenisData = (string) $batch->jenis_data;
        $jenisChanged = ($oldJenisData !== $request->jenis_data);
        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();
        $batchStatus = strtoupper(trim((string) ($batch->status ?? '')));
        $shouldResyncMart = $jenisChanged && !$isTrashed && in_array($batchStatus, ['PRIVATE', 'RILIS'], true);

        // Cegah tabrakan periode aktif saat mengubah jenis_data (Ekspor <-> Impor) pada batch aktif
        if ($jenisChanged && !$isTrashed) {
            $targetJenisLower = strtolower(trim((string) $request->jenis_data));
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
                    $msgConflict = "Gagal mengubah jenis data karena periode {$request->jenis_data} ({$tipeSumber}) {$period['bulan']}/{$period['tahun']} sudah memiliki batch aktif (#{$conflictingBatch->batch_id}).";
                    if ($request->expectsJson() || $request->ajax()) {
                        return response()->json(['success' => false, 'message' => $msgConflict], 409);
                    }
                    return redirect()->back()->with('error', $msgConflict);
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
            $brsAggregation = $shouldResyncMart ? app(\App\Services\BrsAggregationService::class) : null;

            // PERTAHANKAN STATUS ASLI: Status Pending TIDAK BOLEH otomatis berubah menjadi Public!
            DB::table('data_batches')->where('batch_id', $batchId)->update([
                'nama_file' => $request->nama_file,
                'jenis_data' => $request->jenis_data,
                'updated_at' => now(),
            ]);

            // Jika jenis data berubah, sinkronkan nilai jenis_transaksi pada tabel transaksi sesuai metodologi batch
            // SEBELUM membersihkan mart/origin lama agar syncOriginSummariesForPeriod tidak meng-insert ulang jenis lama.
            if ($jenisChanged) {
                DB::table($txTable)->where('batch_id', $batchId)->update([
                    'jenis_transaksi' => $request->jenis_data,
                    'updated_at' => now(),
                ]);
            }

            if ($shouldResyncMart && $brsAggregation !== null) {
                $brsAggregation->removeBatchAggregation((int) $batchId);

                // Segarkan origin summaries jenis lama (distribusi) setelah transaksi sudah berganti jenis baru
                if ($tipeSumber === 'distribusi') {
                    foreach ($oldDistribusiPeriods as $p) {
                        $brsAggregation->syncOriginSummariesForPeriod((int) $p->tahun, (int) $p->bulan, $oldJenisData);
                    }
                }

                $brsAggregation->aggregateBatch((int) $batchId, $batchStatus);
            }

            // Catat log aktivitas
            DB::table('activity_logs')->insert([
                'user_id' => $currentUser ? $currentUser->id : 1,
                'aktivitas' => 'Edit Data Batch',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Memperbarui informasi batch #{$batchId} (Nama: {$request->nama_file}, Jenis: {$request->jenis_data})",
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            DB::commit();

            $pesan = "Data dokumen '{$request->nama_file}' berhasil diperbarui.";
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $pesan,
                    'data' => [
                        'batch_id' => $batchId,
                        'nama_file' => $request->nama_file,
                        'jenis_data' => $request->jenis_data,
                        'status' => $batch->status,
                    ],
                ]);
            }

            return redirect()->route('manajemen-data')->with('success', $pesan);

        } catch (\Throwable $e) {
            DB::rollBack();
            logger()->error('Gagal mengedit batch: ' . $e->getMessage());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Gagal memperbarui data: ' . $e->getMessage()], 500);
            }

            return redirect()->back()->with('error', 'Gagal memperbarui data: ' . $e->getMessage());
        }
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

        $result = $this->moveBatchToTrash((int) $batchId, (int) $currentUser->id, $request->ip());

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
    public function bulkDestroy(Request $request)
    {
        return $this->executeBulkBatchAction(
            $request,
            'dipindahkan ke Trash',
            fn (int $batchId, int $userId, ?string $ip) => $this->moveBatchToTrash($batchId, $userId, $ip),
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

        $result = $this->restoreBatchFromTrash((int) $batchId, (int) $currentUser->id, $request->ip());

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
    public function bulkRestore(Request $request)
    {
        return $this->executeBulkBatchAction(
            $request,
            'dipulihkan dari Trash',
            fn (int $batchId, int $userId, ?string $ip) => $this->restoreBatchFromTrash($batchId, $userId, $ip),
            'trash-data'
        );
    }

    /**
     * Menghapus permanen data batch dari Trash dan database.
     * Hanya Super Admin yang berwenang.
     */
    public function forceDelete(Request $request, $batchId)
    {
        $currentUser = Auth::user();
        if (!$this->isSuperAdminUser($currentUser)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak.');
        }

        $result = $this->permanentlyDeleteBatch((int) $batchId, (int) $currentUser->id, $request->ip());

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
    public function bulkForceDelete(Request $request)
    {
        return $this->executeBulkBatchAction(
            $request,
            'dihapus secara permanen',
            fn (int $batchId, int $userId, ?string $ip) => $this->permanentlyDeleteBatch($batchId, $userId, $ip),
            'trash-data'
        );
    }

    private function isSuperAdminUser($user): bool
    {
        return (bool) ($user && (
            (int) $user->role_id === 1
            || ($user->role && strtolower(trim((string) $user->role->nama_role)) === 'super admin')
        ));
    }

    private function executeBulkBatchAction(
        Request $request,
        string $actionVerb,
        callable $processor,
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

        $validated = $request->validate([
            'batch_ids' => ['required', 'array', 'min:1', 'max:500'],
            'batch_ids.*' => ['required', 'integer', 'min:1'],
        ], [
            'batch_ids.required' => 'Pilih minimal 1 data untuk diproses.',
            'batch_ids.array' => 'Format daftar ID data tidak valid.',
            'batch_ids.min' => 'Pilih minimal 1 data untuk diproses.',
            'batch_ids.max' => 'Maksimal 500 data dapat diproses dalam satu kali aksi massal.',
            'batch_ids.*.integer' => 'Terdapat ID data yang tidak valid.',
            'batch_ids.*.min' => 'Terdapat ID data yang tidak valid.',
        ]);

        $batchIds = array_values(array_unique(array_map('intval', $validated['batch_ids'])));

        $processedIds = [];
        $failedItems = [];
        $lastFailureStatus = 422;

        foreach ($batchIds as $batchId) {
            $res = $processor($batchId, (int) $currentUser->id, $request->ip());
            if ($res['ok']) {
                $processedIds[] = $batchId;
            } else {
                $lastFailureStatus = (int) ($res['status'] ?? 422);
                $failedItems[] = [
                    'batch_id' => $batchId,
                    'nama_file' => $res['nama_file'] ?? null,
                    'message' => $res['message'],
                ];
            }
        }

        $processedCount = count($processedIds);
        $failedCount = count($failedItems);
        $totalTrash = DB::table('trash')->whereNull('restored_at')->count();

        if ($processedCount === 0) {
            $firstError = $failedItems[0]['message'] ?? 'Tidak ada data valid yang dapat diproses.';
            $message = "Gagal memproses data terpilih: {$firstError}";
            $httpStatus = in_array($lastFailureStatus, [404, 409, 422], true) ? $lastFailureStatus : 422;

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'partial' => false,
                    'message' => $message,
                    'processed_count' => 0,
                    'failed_count' => $failedCount,
                    'processed_ids' => [],
                    'failed_items' => $failedItems,
                    'total_trash' => $totalTrash,
                ], $httpStatus);
            }

            return redirect()->back()->with('error', $message);
        }

        $isPartial = $failedCount > 0;
        if ($isPartial) {
            $firstError = $failedItems[0]['message'] ?? 'Sebagian data tidak dapat diproses.';
            $message = "{$processedCount} data berhasil {$actionVerb}, {$failedCount} data dilewati ({$firstError}).";
        } else {
            $message = "{$processedCount} data berhasil {$actionVerb}.";
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'partial' => $isPartial,
                'message' => $message,
                'processed_count' => $processedCount,
                'failed_count' => $failedCount,
                'processed_ids' => $processedIds,
                'failed_items' => $failedItems,
                'total_trash' => $totalTrash,
            ]);
        }

        return redirect()->route($redirectRoute)->with('success', $message);
    }

    private function moveBatchToTrash(int $batchId, int $userId, ?string $ipAddress): array
    {
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            return ['ok' => false, 'status' => 404, 'message' => 'Data dokumen tidak ditemukan.', 'nama_file' => null];
        }

        $alreadyTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if ($alreadyTrashed) {
            return ['ok' => false, 'status' => 409, 'message' => 'Dokumen sudah berada di Trash.', 'nama_file' => $batch->nama_file];
        }

        $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
        $totalTransaksi = DB::table($txTable)->where('batch_id', $batchId)->count();

        DB::beginTransaction();
        try {
            $snapshot = [
                'batch_id' => $batch->batch_id,
                'nama_file' => $batch->nama_file,
                'jenis_data' => $batch->jenis_data,
                'tipe_sumber' => $tipeSumber,
                'ukuran_file' => $batch->ukuran_file,
                'status' => $batch->status,
                'uploaded_by' => $batch->uploaded_by,
                'uploaded_at' => $batch->uploaded_at,
                'total_transaksi' => $totalTransaksi,
            ];

            DB::table('trash')->insert([
                'batch_id' => $batchId,
                'data_snapshot' => json_encode($snapshot),
                'deleted_by' => $userId,
                'deleted_at' => now(),
                'restored_by' => null,
                'restored_at' => null,
            ]);

            // Keluarkan agregasi batch dari Analytical Mart secara atomik (tanpa menyentuh baris historis batch_id IS NULL)
            app(\App\Services\BrsAggregationService::class)->removeBatchAggregation($batchId);

            DB::table('activity_logs')->insert([
                'user_id' => $userId,
                'aktivitas' => 'Hapus Data Batch ke Trash',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Memindahkan batch #{$batchId} ({$batch->nama_file}) ke Trash",
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            DB::commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Dokumen '{$batch->nama_file}' berhasil dipindahkan ke Trash.",
                'nama_file' => $batch->nama_file,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            logger()->error('Gagal menghapus batch ke trash: ' . $e->getMessage());

            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Gagal menghapus data: ' . $e->getMessage(),
                'nama_file' => $batch->nama_file,
            ];
        }
    }

    private function restoreBatchFromTrash(int $batchId, int $userId, ?string $ipAddress): array
    {
        $trashRecord = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->orderBy('trash_id', 'desc')
            ->first();

        if (!$trashRecord) {
            return ['ok' => false, 'status' => 404, 'message' => 'Dokumen tidak ditemukan di Trash.', 'nama_file' => null];
        }

        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        $namaFile = $batch ? $batch->nama_file : 'Dokumen';

        // Cegah tabrakan periode aktif saat memulihkan batch dari Trash
        if ($batch && $batch->periode_tahun !== null && $batch->periode_bulan !== null) {
            $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
            $jenisLower = strtolower(trim((string) ($batch->jenis_data ?? '')));
            $conflictingBatch = DB::table('data_batches')
                ->where('batch_id', '!=', $batchId)
                ->where('tipe_sumber', $tipeSumber)
                ->whereRaw('LOWER(jenis_data) = ?', [$jenisLower])
                ->where('periode_tahun', $batch->periode_tahun)
                ->where('periode_bulan', $batch->periode_bulan)
                ->whereNotIn('batch_id', function ($sub) {
                    $sub->select('batch_id')->from('trash')->whereNull('restored_at');
                })
                ->first();

            if ($conflictingBatch) {
                $msgConflict = "Gagal memulihkan dokumen karena periode {$batch->jenis_data} ({$tipeSumber}) {$batch->periode_bulan}/{$batch->periode_tahun} sudah memiliki batch aktif (#{$conflictingBatch->batch_id}).";
                return ['ok' => false, 'status' => 409, 'message' => $msgConflict, 'nama_file' => $namaFile];
            }
        }

        DB::beginTransaction();
        try {
            DB::table('trash')->where('trash_id', $trashRecord->trash_id)->update([
                'restored_by' => $userId,
                'restored_at' => now(),
            ]);

            // Jika status batch adalah PRIVATE atau RILIS, bangun ulang Two-Tier Analytical Mart secara atomik (tanpa menelan error)
            $batchStatus = $batch ? strtoupper(trim((string) ($batch->status ?? ''))) : '';
            if ($batch && in_array($batchStatus, ['PRIVATE', 'RILIS'], true)) {
                app(\App\Services\BrsAggregationService::class)->aggregateBatch($batchId, $batchStatus);
            }

            DB::table('activity_logs')->insert([
                'user_id' => $userId,
                'aktivitas' => 'Pulihkan Data Batch dari Trash',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Memulihkan batch #{$batchId} ({$namaFile}) dari Trash",
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            DB::commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Dokumen '{$namaFile}' berhasil dipulihkan dari Trash.",
                'nama_file' => $namaFile,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            logger()->error('Gagal memulihkan batch: ' . $e->getMessage());

            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Gagal memulihkan data: ' . $e->getMessage(),
                'nama_file' => $namaFile,
            ];
        }
    }

    private function permanentlyDeleteBatch(int $batchId, int $userId, ?string $ipAddress): array
    {
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            return ['ok' => false, 'status' => 404, 'message' => 'Data tidak ditemukan.', 'nama_file' => null];
        }

        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if (!$isTrashed) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Hapus permanen hanya diizinkan untuk dokumen yang berada di Trash.',
                'nama_file' => $batch->nama_file,
            ];
        }

        DB::beginTransaction();
        try {
            // Pastikan seluruh baris mart milik batch ini bersih secara atomik sebelum menghapus data_batches
            app(\App\Services\BrsAggregationService::class)->removeBatchAggregation($batchId);

            // Hapus referensi di tabel trash
            DB::table('trash')->where('batch_id', $batchId)->delete();

            // Hapus batch (cascade akan menghapus transaksi terkait di tabel distribusi_transactions / neraca_transactions)
            DB::table('data_batches')->where('batch_id', $batchId)->delete();

            DB::table('activity_logs')->insert([
                'user_id' => $userId,
                'aktivitas' => 'Hapus Permanen Data Batch',
                'modul' => 'Manajemen Data',
                'deskripsi' => "Menghapus permanen batch #{$batchId} ({$batch->nama_file}) beserta transaksi terkait",
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            DB::commit();

            // Bersihkan file fisik di private storage ('local') HANYA setelah commit sukses
            try {
                $rawName = (string) ($batch->nama_file ?? '');
                $safeFilename = basename($rawName);
                $isSafeFilename = $rawName !== ''
                    && $safeFilename === $rawName
                    && $safeFilename !== '.'
                    && $safeFilename !== '..'
                    && !str_contains($rawName, '..')
                    && !str_contains($rawName, '/')
                    && !str_contains($rawName, '\\');

                if ($isSafeFilename) {
                    $stillReferenced = DB::table('data_batches')
                        ->where('nama_file', $safeFilename)
                        ->exists();

                    if (!$stillReferenced) {
                        $allowedPrivateDirs = [
                            'uploads/excel',
                            'uploads/raw_distribusi',
                            'uploads/raw_neraca',
                        ];

                        foreach ($allowedPrivateDirs as $relDir) {
                            $relPath = $relDir . '/' . $safeFilename;
                            if (!Storage::disk('local')->exists($relPath)) {
                                continue;
                            }

                            $realBase = realpath(Storage::disk('local')->path($relDir));
                            $realTarget = realpath(Storage::disk('local')->path($relPath));

                            if (
                                $realBase !== false
                                && $realTarget !== false
                                && str_starts_with($realTarget, $realBase . DIRECTORY_SEPARATOR)
                                && is_file($realTarget)
                            ) {
                                Storage::disk('local')->delete($relPath);
                            }
                        }
                    }
                }
            } catch (\Throwable $fsErr) {
                logger()->warning("Batch #{$batchId} berhasil dihapus dari DB, namun gagal membersihkan arsip fisik: " . $fsErr->getMessage());
            }

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Dokumen '{$batch->nama_file}' berhasil dihapus secara permanen.",
                'nama_file' => $batch->nama_file,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            logger()->error('Gagal hapus permanen batch: ' . $e->getMessage());

            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Gagal menghapus permanen batch.',
                'nama_file' => $batch->nama_file,
            ];
        }
    }
}

