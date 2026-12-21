<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ExcelTransactionParser
{
    protected MasterLookupService $masterLookup;
    protected ExcelDistribusiWorkbookService $workbookService;

    public function __construct(
        ?MasterLookupService $masterLookup = null,
        ?ExcelDistribusiWorkbookService $workbookService = null
    ) {
        $this->masterLookup = $masterLookup ?? app(MasterLookupService::class);
        $this->workbookService = $workbookService ?? app(ExcelDistribusiWorkbookService::class);
    }

    /**
     * Memproses file Excel (.xlsx) secara streaming dan menyimpan baris transaksi ke tabel distribusi_transactions.
     * Mengembalikan jumlah baris transaksi yang berhasil disimpan.
     */
    public function parseAndInsert(string $filePath, int $batchId, string $jenisTransaksi, string $sumberData = 'distribusi'): int
    {
        $normalizedSource = strtolower(trim($sumberData));
        if ($normalizedSource !== 'distribusi') {
            throw new \InvalidArgumentException("Parser Excel transaksi umum hanya diizinkan untuk metodologi Distribusi, tidak untuk '{$normalizedSource}'.");
        }

        $batchRecord = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batchRecord) {
            throw new \InvalidArgumentException("Data batch #{$batchId} tidak ditemukan.");
        }
        $batchSource = strtolower(trim((string) ($batchRecord->tipe_sumber ?? '')));
        if ($batchSource !== 'distribusi') {
            throw new \InvalidArgumentException("Batch #{$batchId} bertipe '{$batchSource}' tidak boleh disimpan ke tabel transaksi distribusi.");
        }

        if (!file_exists($filePath)) {
            throw new \InvalidArgumentException("File Excel tidak ditemukan pada path: {$filePath}");
        }

        // Preload data master terpusat ke memori sekali per proses (anti N+1)
        $indices = $this->workbookService->loadMasterIndices();

        $chunk = [];
        $totalInserted = 0;
        $now = now();
        $cols = [];

        $this->workbookService->streamTargetWorksheetRows(
            $filePath,
            $jenisTransaksi,
            function (int $rowNum, array $rowData) use (
                $batchId,
                $jenisTransaksi,
                $indices,
                $now,
                &$cols,
                &$chunk,
                &$totalInserted
            ): void {
                $parsed = $this->workbookService->parseAndValidateRow(
                    $rowNum,
                    $rowData,
                    $cols,
                    $indices,
                    $jenisTransaksi,
                    true
                );

                $regionRes = $parsed['region_result'];
                $portRes = $parsed['port_result'];

                $chunk[] = [
                    'batch_id' => $batchId,
                    'hs_id' => $parsed['hs_result']['hs_id'],
                    'negara_id' => $parsed['country_result']['negara_id'],
                    'provinsi_id' => $regionRes['provinsi_id'],
                    'kabkota_id' => $regionRes['kabkota_id'],
                    'provorig' => $regionRes['provorig'],
                    'pelabuhan_id' => ($portRes !== null && $portRes['status'] === 'matched') ? $portRes['pelabuhan_id'] : null,
                    'jenis_transaksi' => $jenisTransaksi,
                    'tipe_sumber' => 'distribusi',
                    'bulan' => sprintf('%02d', $parsed['bulan']),
                    'tahun' => sprintf('%04d', $parsed['tahun']),
                    'berat' => $parsed['berat_parsed']['value'],
                    'nilai' => $parsed['nilai_parsed']['value'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($chunk) >= 1000) {
                    DB::table('distribusi_transactions')->insert($chunk);
                    $totalInserted += count($chunk);
                    $chunk = [];
                }
            },
            function (array $headersOrdered, array $headersByCol, array $colByHeader) use ($jenisTransaksi, &$cols): void {
                $cols = $this->workbookService->resolveHeaderColumnMap($headersOrdered, $colByHeader, $jenisTransaksi);
            }
        );

        // Insert sisa baris
        if (!empty($chunk)) {
            DB::table('distribusi_transactions')->insert($chunk);
            $totalInserted += count($chunk);
        }

        if ($totalInserted === 0) {
            throw new \InvalidArgumentException('Tidak ada baris transaksi valid yang ditemukan pada file Excel.');
        }

        return $totalInserted;
    }
}
