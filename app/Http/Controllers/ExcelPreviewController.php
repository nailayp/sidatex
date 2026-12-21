<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UploadPreviewService;
use App\Support\SafeExceptionMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ExcelPreviewController extends Controller
{
    public function __construct(
        protected ?UploadPreviewService $previewService = null
    ) {
        $this->previewService = $previewService ?? app(UploadPreviewService::class);
    }

    /**
     * Membaca dan memvalidasi struktur berkas DBF atau Excel sebelum diproses.
     * Pada tahap ini, data hanya dibaca untuk pratinjau dan belum disimpan ke database.
     */
    public function preview(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $currentUser = Auth::user();
        $isSuperAdmin = $currentUser instanceof User && $currentUser->isSuperAdmin();

        if (!$isSuperAdmin) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Pratinjau data hanya dapat diakses oleh Super Admin.'], 403);
            }
            abort(403, 'Akses ditolak. Pratinjau data hanya dapat diakses oleh Super Admin.');
        }

        $file = $request->file('excel_file_final');
        $originalName = $file ? $file->getClientOriginalName() : '';
        $ext = $file ? strtolower($file->getClientOriginalExtension()) : '';
        if (!$ext && $originalName) {
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        }

        // Jika ekstensi tidak terbaca (misal di Windows), cek byte header DBF langsung (hanya jika bukan .xlsx / .xls)
        $isDbf = ($ext === 'dbf');
        if (!$isDbf && !in_array($ext, ['xlsx', 'xls'], true) && $file && file_exists($file->getRealPath())) {
            $fp = @fopen($file->getRealPath(), 'rb');
            if ($fp) {
                $firstByte = ord(fread($fp, 1));
                fclose($fp);
                if (in_array($firstByte, [0x03, 0x83, 0x8B])) {
                    $isDbf = true;
                }
            }
        }

        if ($isDbf) {
            return $this->previewDbf($request, $file);
        }

        if ($ext === 'xls') {
            return response()->json([
                'success' => false,
                'message' => 'Format Excel .xls lama tidak didukung di /upload-data. Harap simpan ulang atau konversi berkas menjadi .xlsx terlebih dahulu.',
            ], 422);
        }

        return $this->previewExcel($request);
    }

    private function previewDbf(Request $request, $file): JsonResponse
    {
        $request->validate([
            'excel_file_final' => 'required|file|max:51200',
            'jenis_data_final' => 'required|in:Ekspor,Impor',
            'sumber_data_final' => 'nullable|in:Distribusi,Neraca,distribusi,neraca',
        ], [
            'excel_file_final.required' => 'File DBF wajib dipilih sebelum melakukan pratinjau.',
            'excel_file_final.max' => 'Ukuran file tidak boleh melebihi 50 MB.',
            'jenis_data_final.required' => 'Jenis data (Ekspor/Impor) wajib ditentukan.',
        ]);

        try {
            $jenisStr = strtolower((string) $request->input('jenis_data_final'));
            $sumberStr = strtolower((string) $request->input('sumber_data_final', 'distribusi'));
            if (!$sumberStr) {
                $sumberStr = 'distribusi';
            }

            $payload = $this->previewService->buildDbfPreview(
                $file->getRealPath(),
                $file->getClientOriginalName(),
                $sumberStr,
                $jenisStr,
                (string) $request->input('jenis_data_final')
            );

            return response()->json($payload);
        } catch (\Throwable $e) {
            report($e);
            logger()->error('Gagal membaca berkas DBF saat preview.', [
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            $safeDbfMsg = SafeExceptionMessage::sanitize(
                $e,
                'Terjadi kesalahan saat membaca struktur atau isi berkas DBF.',
                [\InvalidArgumentException::class, \DomainException::class, \Exception::class]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca berkas DBF: ' . $safeDbfMsg,
            ], 422);
        }
    }

    private function previewExcel(Request $request): JsonResponse
    {
        $request->validate([
            'excel_file_final' => 'required|file|extensions:xlsx|mimes:xlsx|max:51200', // max 50MB
            'jenis_data_final' => 'required|in:Ekspor,Impor',
        ], [
            'excel_file_final.required' => 'File Excel wajib dipilih sebelum melakukan pratinjau.',
            'excel_file_final.file' => 'Unggahan harus berupa file yang valid.',
            'excel_file_final.extensions' => 'Unggahan Excel di /upload-data hanya mendukung format .xlsx.',
            'excel_file_final.mimes' => 'Format konten file harus berupa dokumen Excel (.xlsx) yang valid.',
            'excel_file_final.max' => 'Ukuran file tidak boleh melebihi 50 MB.',
            'jenis_data_final.required' => 'Jenis data (Ekspor/Impor) wajib ditentukan.',
            'jenis_data_final.in' => 'Jenis data harus berupa Ekspor atau Impor.',
        ]);

        $file = $request->file('excel_file_final');
        $jenisData = (string) $request->input('jenis_data_final');
        $sumberExcel = strtolower(trim((string) $request->input('sumber_data_final', 'distribusi'))) ?: 'distribusi';

        if ($sumberExcel !== 'distribusi') {
            return response()->json([
                'success' => false,
                'message' => 'Unggahan file Excel umum di /upload-data hanya mendukung metodologi Distribusi. Untuk unggahan Excel resmi BRS (Olah Data BRS .xlsx) Neraca gunakan halaman /neraca/upload, sedangkan untuk DBF Neraca tetap pilih berkas .dbf di halaman ini.',
            ], 422);
        }

        try {
            $result = $this->previewService->previewExcelDistribusi(
                $file->getRealPath(),
                $file->getClientOriginalName(),
                $sumberExcel,
                $jenisData
            );

            if (!empty($result['is_empty'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada baris transaksi non-kosong yang ditemukan pada file Excel.',
                ], 422);
            }

            return response()->json($result['payload']);
        } catch (\InvalidArgumentException | \DomainException $e) {
            logger()->warning('Validasi struktur file Excel gagal saat preview.', [
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            $safeExcelMsg = SafeExceptionMessage::sanitize(
                $e,
                'Struktur atau isi file Excel tidak valid.',
                [\InvalidArgumentException::class, \DomainException::class]
            );

            return response()->json([
                'success' => false,
                'message' => $safeExcelMsg,
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat membaca file Excel.',
            ], 500);
        }
    }
}
