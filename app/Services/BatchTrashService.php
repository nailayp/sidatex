<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mengelola siklus hidup Trash batch data SIDATEX (soft delete, restore,
 * dan penghapusan permanen beserta sinkronisasi Data Mart dan arsip fisik).
 */
class BatchTrashService
{
    public function __construct(
        protected ?BrsAggregationService $aggregationService = null,
        protected ?ExcelDistribusiWorkbookService $workbookService = null
    ) {
        $this->aggregationService = $aggregationService ?? app(BrsAggregationService::class);
        $this->workbookService = $workbookService ?? app(ExcelDistribusiWorkbookService::class);
    }

    /**
     * Memindahkan satu batch aktif ke Trash secara atomik bersama pelepasan agregasi Data Mart.
     *
     * @return array{ok:bool, status:int, message:string, nama_file:?string}
     */
    public function moveToTrash(int $batchId, int $userId, ?string $ipAddress): array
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
            $this->aggregationService->removeBatchAggregation($batchId);

            ActivityLogger::logMandatory(
                'Hapus Data Batch ke Trash',
                'Manajemen Data',
                "Memindahkan batch #{$batchId} ({$batch->nama_file}) ke Trash",
                $userId,
                $ipAddress
            );

            DB::commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Dokumen '{$batch->nama_file}' berhasil dipindahkan ke Trash.",
                'nama_file' => $batch->nama_file,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            logger()->error('Gagal menghapus batch ke trash.', [
                'batch_id' => $batchId,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Gagal memindahkan data batch ke Trash karena kesalahan internal sistem.',
                'nama_file' => $batch->nama_file,
            ];
        }
    }

    /**
     * Memulihkan satu batch dari Trash sekaligus membangun ulang Data Mart jika berstatus PRIVATE/RILIS.
     *
     * @return array{ok:bool, status:int, message:string, nama_file:?string}
     */
    public function restoreFromTrash(int $batchId, int $userId, ?string $ipAddress): array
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

        // Cegah tabrakan periode aktif saat memulihkan batch (termasuk batch multi-periode) dari Trash
        if ($batch) {
            $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
            $jenisData = (string) ($batch->jenis_data ?? '');
            $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';

            if ($batch->periode_tahun !== null && $batch->periode_bulan !== null) {
                $restorePeriods = [['tahun' => $batch->periode_tahun, 'bulan' => $batch->periode_bulan]];
                $conflictLabel = "{$batch->periode_bulan}/{$batch->periode_tahun}";
            } else {
                $restorePeriods = DB::table($txTable)
                    ->where('batch_id', $batchId)
                    ->select('tahun', 'bulan')
                    ->distinct()
                    ->orderBy('tahun')
                    ->orderBy('bulan')
                    ->get()
                    ->map(fn ($p) => ['tahun' => (string) $p->tahun, 'bulan' => (string) $p->bulan])
                    ->all();
                $conflictLabel = !empty($restorePeriods)
                    ? implode(', ', array_map(fn ($p) => sprintf('%02d/%04d', (int) $p['bulan'], (int) $p['tahun']), array_slice($restorePeriods, 0, 4)))
                    : 'Multi-Periode';
            }

            $conflictingBatch = $this->workbookService
                ->findConflictingBatchForPeriods($tipeSumber, $jenisData, $restorePeriods, $batchId);

            if ($conflictingBatch) {
                $msgConflict = "Gagal memulihkan dokumen karena periode {$jenisData} ({$tipeSumber}) [{$conflictLabel}] bertabrakan dengan batch aktif (#{$conflictingBatch->batch_id}).";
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
                $this->aggregationService->aggregateBatch($batchId, $batchStatus);
            }

            ActivityLogger::logMandatory(
                'Pulihkan Data Batch dari Trash',
                'Manajemen Data',
                "Memulihkan batch #{$batchId} ({$namaFile}) dari Trash",
                $userId,
                $ipAddress
            );

            DB::commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => "Dokumen '{$namaFile}' berhasil dipulihkan dari Trash.",
                'nama_file' => $namaFile,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            logger()->error('Gagal memulihkan batch dari trash.', [
                'batch_id' => $batchId,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Gagal memulihkan data batch dari Trash karena kesalahan internal sistem.',
                'nama_file' => $namaFile,
            ];
        }
    }

    /**
     * Menghapus permanen satu batch yang berada di Trash, lalu membersihkan arsip fisik
     * hanya setelah transaksi database berhasil di-commit dan file tidak direferensikan batch lain.
     *
     * @return array{ok:bool, status:int, message:string, nama_file:?string}
     */
    public function permanentlyDelete(int $batchId, int $userId, ?string $ipAddress, string $alasanHapus = ''): array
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
            $sourceType = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
            $txTable = ($sourceType === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
            $deletedTxCount = DB::table($txTable)->where('batch_id', $batchId)->count();
            $jenisLabel = (string) ($batch->jenis_data ?? '-');
            $periodeLabel = (!empty($batch->periode_tahun) && !empty($batch->periode_bulan))
                ? sprintf('%04d-%02d', (int) $batch->periode_tahun, (int) $batch->periode_bulan)
                : 'Multi-Periode';
            $statusLabel = (string) ($batch->status ?? '-');
            $alasanText = trim($alasanHapus) !== '' ? trim($alasanHapus) : '-';

            // Pastikan seluruh baris mart milik batch ini bersih secara atomik sebelum menghapus data_batches
            $this->aggregationService->removeBatchAggregation($batchId);

            // Hapus referensi di tabel trash
            DB::table('trash')->where('batch_id', $batchId)->delete();

            // Hapus batch (cascade akan menghapus transaksi terkait di tabel distribusi_transactions / neraca_transactions)
            DB::table('data_batches')->where('batch_id', $batchId)->delete();

            ActivityLogger::logMandatory(
                'Hapus Permanen Data Batch',
                'Manajemen Data',
                "Menghapus permanen batch #{$batchId} ({$batch->nama_file}) | Sumber: {$sourceType} | Jenis: {$jenisLabel} | Periode: {$periodeLabel} | Status: {$statusLabel} | Transaksi terhapus: {$deletedTxCount} | Alasan: {$alasanText}",
                $userId,
                $ipAddress
            );

            DB::commit();

            // Bersihkan file fisik di private storage ('local') HANYA setelah commit sukses
            $this->cleanupPrivateArchiveAfterDelete($batchId, (string) ($batch->nama_file ?? ''));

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

    /**
     * Memindahkan daftar batch ke Trash secara massal.
     *
     * @param array<int, int> $batchIds
     * @return array<string, mixed>
     */
    public function bulkMoveToTrash(array $batchIds, int $userId, ?string $ipAddress): array
    {
        return $this->runBulk(
            $batchIds,
            'dipindahkan ke Trash',
            fn (int $batchId) => $this->moveToTrash($batchId, $userId, $ipAddress)
        );
    }

    /**
     * Memulihkan daftar batch dari Trash secara massal.
     *
     * @param array<int, int> $batchIds
     * @return array<string, mixed>
     */
    public function bulkRestoreFromTrash(array $batchIds, int $userId, ?string $ipAddress): array
    {
        return $this->runBulk(
            $batchIds,
            'dipulihkan dari Trash',
            fn (int $batchId) => $this->restoreFromTrash($batchId, $userId, $ipAddress)
        );
    }

    /**
     * Menghapus permanen daftar batch di Trash secara massal.
     *
     * @param array<int, int> $batchIds
     * @return array<string, mixed>
     */
    public function bulkPermanentlyDelete(array $batchIds, int $userId, ?string $ipAddress, string $alasanHapus): array
    {
        return $this->runBulk(
            $batchIds,
            'dihapus secara permanen',
            fn (int $batchId) => $this->permanentlyDelete($batchId, $userId, $ipAddress, $alasanHapus)
        );
    }

    /**
     * @param array<int, int> $batchIds
     * @return array<string, mixed>
     */
    private function runBulk(array $batchIds, string $actionVerb, callable $processor): array
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $batchIds)));

        $processedIds = [];
        $failedItems = [];
        $lastFailureStatus = 422;

        foreach ($normalizedIds as $batchId) {
            $res = $processor($batchId);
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

            return [
                'success' => false,
                'partial' => false,
                'http_status' => in_array($lastFailureStatus, [404, 409, 422], true) ? $lastFailureStatus : 422,
                'message' => "Gagal memproses data terpilih: {$firstError}",
                'processed_count' => 0,
                'failed_count' => $failedCount,
                'processed_ids' => [],
                'failed_items' => $failedItems,
                'total_trash' => $totalTrash,
            ];
        }

        $isPartial = $failedCount > 0;
        if ($isPartial) {
            $firstError = $failedItems[0]['message'] ?? 'Sebagian data tidak dapat diproses.';
            $message = "{$processedCount} data berhasil {$actionVerb}, {$failedCount} data dilewati ({$firstError}).";
        } else {
            $message = "{$processedCount} data berhasil {$actionVerb}.";
        }

        return [
            'success' => true,
            'partial' => $isPartial,
            'http_status' => 200,
            'message' => $message,
            'processed_count' => $processedCount,
            'failed_count' => $failedCount,
            'processed_ids' => $processedIds,
            'failed_items' => $failedItems,
            'total_trash' => $totalTrash,
        ];
    }

    private function cleanupPrivateArchiveAfterDelete(int $batchId, string $rawName): void
    {
        try {
            $safeFilename = basename($rawName);
            $isSafeFilename = $rawName !== ''
                && $safeFilename === $rawName
                && $safeFilename !== '.'
                && $safeFilename !== '..'
                && !str_contains($rawName, '..')
                && !str_contains($rawName, '/')
                && !str_contains($rawName, '\\');

            if (!$isSafeFilename) {
                return;
            }

            $stillReferenced = DB::table('data_batches')
                ->where('nama_file', $safeFilename)
                ->exists();

            if ($stillReferenced) {
                return;
            }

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
        } catch (\Throwable $fsErr) {
            logger()->warning("Batch #{$batchId} berhasil dihapus dari DB, namun gagal membersihkan arsip fisik: " . $fsErr->getMessage());
        }
    }
}
