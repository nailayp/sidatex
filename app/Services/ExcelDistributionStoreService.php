<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mengelola proses penyimpanan transaksi unggahan Excel (.xlsx) metodologi Distribusi:
 * penyimpanan arsip privat, transaksi database atomik, deteksi konflik periode,
 * agregasi Data Mart BRS, pencatatan aktivitas, dan cleanup arsip saat rollback.
 */
class ExcelDistributionStoreService
{
    public function __construct(
        protected ?ExcelDistribusiWorkbookService $workbookService = null,
        protected ?BrsAggregationService $aggregationService = null
    ) {
        $this->workbookService = $workbookService ?? app(ExcelDistribusiWorkbookService::class);
        $this->aggregationService = $aggregationService ?? app(BrsAggregationService::class);
    }

    /**
     * Menyimpan berkas Excel Distribusi beserta batch, transaksi, dan agregasi Data Mart secara atomik.
     *
     * @return array{batch_id:int, nama_file:string, safe_original_name:string, ukuran_file:float, status:string, total_transactions:int}
     *
     * @throws \InvalidArgumentException Jika struktur atau isi baris Excel tidak valid
     * @throws \DomainException Jika periode bertabrakan dengan batch aktif yang sudah ada
     * @throws \Throwable Jika terjadi kegagalan sistem saat transaksi database
     */
    public function store(
        ?UploadedFile $uploadedFile,
        ?string $stagedFilePath,
        string $originalName,
        int $fileSizeBytes,
        string $jenisData,
        string $statusDb,
        int $userId,
        ?string $ipAddress
    ): array {
        $rawOriginalName = basename($originalName ?: 'upload.xlsx');
        $safeOriginalName = preg_replace('/[^a-zA-Z0-9._\-\s()]/', '_', $rawOriginalName) ?: 'upload.xlsx';
        $safeOriginalName = str_replace('..', '_', $safeOriginalName);
        $storedFilename = time() . '_' . $safeOriginalName;
        $ukuranMB = round($fileSizeBytes / 1048576, 2);

        $releasedBy = ($statusDb === 'RILIS') ? $userId : null;
        $releasedAt = ($statusDb === 'RILIS') ? now() : null;

        // Simpan file fisik secara aman ke disk private ('local' -> storage/app/private)
        if ($uploadedFile) {
            $storedPath = $uploadedFile->storeAs('uploads/excel', $storedFilename, 'local');
        } else {
            $storedPath = 'uploads/excel/' . $storedFilename;
            Storage::disk('local')->put($storedPath, file_get_contents((string) $stagedFilePath));
        }
        $fullPath = Storage::disk('local')->path($storedPath);

        DB::beginTransaction();
        try {
            // A. Simpan data batch (terisolasi ketat ke metodologi Distribusi)
            $batchId = DB::table('data_batches')->insertGetId([
                'nama_file' => $storedFilename,
                'jenis_data' => $jenisData,
                'tipe_sumber' => 'distribusi',
                'ukuran_file' => $ukuranMB,
                'status' => $statusDb,
                'uploaded_by' => $userId,
                'uploaded_at' => now(),
                'released_by' => $releasedBy,
                'released_at' => $releasedAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // B. Parse baris Excel dan simpan ke tabel distribusi_transactions
            $parser = new ExcelTransactionParser();
            $totalInserted = $parser->parseAndInsert(
                $fullPath,
                $batchId,
                $jenisData,
                'distribusi'
            );

            $detectedExcelPeriods = DB::table('distribusi_transactions')
                ->where('batch_id', $batchId)
                ->select('tahun', 'bulan')
                ->distinct()
                ->orderBy('tahun')
                ->orderBy('bulan')
                ->get();

            $periodList = $detectedExcelPeriods->map(fn ($p) => ['tahun' => $p->tahun, 'bulan' => $p->bulan])->all();
            $existingExcelBatch = $this->workbookService
                ->findConflictingBatchForPeriods('distribusi', $jenisData, $periodList, $batchId);

            if ($existingExcelBatch) {
                $conflictLabel = sprintf(
                    '%02d/%04d',
                    (int) ($existingExcelBatch->periode_bulan ?: ($periodList[0]['bulan'] ?? 0)),
                    (int) ($existingExcelBatch->periode_tahun ?: ($periodList[0]['tahun'] ?? 0))
                );
                throw new \DomainException("Periode {$jenisData} distribusi Bulan {$conflictLabel} sudah pernah tersimpan di sistem (Batch #{$existingExcelBatch->batch_id}).");
            }

            if ($detectedExcelPeriods->count() === 1) {
                $singlePeriod = $detectedExcelPeriods->first();
                DB::table('data_batches')->where('batch_id', $batchId)->update([
                    'periode_tahun' => $singlePeriod->tahun,
                    'periode_bulan' => $singlePeriod->bulan,
                    'updated_at' => now(),
                ]);
            }

            // Bangun data mart dua tingkat + origin summaries secara atomik
            $this->aggregationService->aggregateBatch($batchId, $statusDb);

            $periodeDesc = $detectedExcelPeriods->count() === 1
                ? sprintf('%02d/%04d', (int) $detectedExcelPeriods->first()->bulan, (int) $detectedExcelPeriods->first()->tahun)
                : 'Multi-Periode';

            ActivityLogger::logMandatory(
                'Unggah Data Excel Distribusi',
                'Upload Data',
                "Mengunggah batch Excel #{$batchId} ({$storedFilename}) | Jenis: {$jenisData} | Periode: {$periodeDesc} | Status: {$statusDb} | Baris: {$totalInserted}",
                $userId,
                $ipAddress
            );

            // C. Commit transaksi jika semua berhasil
            DB::commit();

            return [
                'batch_id' => $batchId,
                'nama_file' => $storedFilename,
                'safe_original_name' => $safeOriginalName,
                'ukuran_file' => $ukuranMB,
                'status' => $statusDb,
                'total_transactions' => $totalInserted,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();

            // Hapus file dari private storage agar tidak meninggalkan berkas orphan saat rollback
            if (!empty($storedPath) && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $e;
        }
    }
}
