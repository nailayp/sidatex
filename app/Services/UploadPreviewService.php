<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mengelola logika bisnis pratinjau unggahan DBF dan Excel Distribusi SIDATEX:
 * query tren historis bulanan, simulasi dashboard DBF, streaming validasi baris Excel,
 * serta staging file sementara dengan token sesi berbatas TTL 2 jam.
 */
class UploadPreviewService
{
    public function __construct(
        protected StatisticsCalculationService $statService,
        protected ?ExcelDistribusiWorkbookService $workbookService = null,
        protected ?BrsDataProcessingService $brsService = null
    ) {
        $this->workbookService = $workbookService ?? app(ExcelDistribusiWorkbookService::class);
        $this->brsService = $brsService ?? app(BrsDataProcessingService::class);
    }

    /**
     * Membangun payload pratinjau DBF beserta tren historis 2 tahun dan simulasi dashboard.
     *
     * @return array<string, mixed>
     */
    public function buildDbfPreview(
        string $realPath,
        string $originalName,
        string $sumberStr,
        string $jenisStr,
        string $jenisRawInput
    ): array {
        $previewResult = $this->brsService->generatePreview(
            $realPath,
            $originalName,
            $sumberStr,
            $jenisStr,
            15
        );

        $meta = $previewResult['meta'];
        $kpi = $previewResult['kpi'];
        $unmapped = $previewResult['unmapped'];
        $sektorSummary = $previewResult['sektor_summary'];
        $becSummary = $previewResult['bec_summary'];
        $topHs2 = $previewResult['top_hs2'];
        $topNegara = $previewResult['top_negara'];
        $topPelabuhan = $previewResult['top_pelabuhan'];
        $topKabkota = $previewResult['top_kabkota'] ?? [];
        $sampleRows = $previewResult['sample_rows'];
        $detailedErrors = $previewResult['errors'];

        $tahun = (int) ($meta['tahun'] ?? date('Y'));
        $bulan = (int) ($meta['bulan'] ?? date('n'));
        $jenisCapitalized = ucfirst($jenisStr);

        [$historicalMonthly, $historicalHasData] = $this->getDbfHistoricalMonthly($sumberStr, $jenisCapitalized, $tahun);

        $tempFob = (float) $kpi['total_nilai_usd'];
        $historicalMonthly[$tahun][$bulan] = $tempFob;
        $historicalHasData[$tahun][$bulan] = true;

        $simulatedDashboard = $this->buildSimulatedDbfDashboard(
            $meta,
            $kpi,
            $unmapped,
            $sektorSummary,
            $becSummary,
            $topHs2,
            $topNegara,
            $topPelabuhan,
            $topKabkota,
            $tahun,
            $bulan,
            $historicalMonthly,
            $historicalHasData
        );

        $isAllDbfRowsValid = (((int) ($meta['baris_invalid'] ?? 0)) === 0 && ((int) ($meta['baris_valid'] ?? 0)) > 0);
        $previewToken = $isAllDbfRowsValid
            ? $this->stagePreviewFile($realPath, $originalName, 'dbf', $sumberStr, $jenisStr)
            : null;

        return [
            'success' => true,
            'format' => 'DBF',
            'preview_token' => $previewToken,
            'status_validasi' => $isAllDbfRowsValid ? 'VALID' : 'ERROR',
            'sumber_data' => $sumberStr,
            'jenis_data' => $jenisRawInput,
            'nama_file' => $originalName,
            'jumlah_baris' => $meta['baris_valid'],
            'tahun' => $meta['tahun'],
            'bulan' => $meta['bulan'],
            'total_nilai' => $kpi['total_nilai_juta_usd'],
            'total_berat' => $kpi['total_berat_ribu_ton'],
            'historical_monthly' => $historicalMonthly,
            'data' => [
                'nama_file' => $meta['nama_file'],
                'sumber_data' => $sumberStr,
                'jenis_transaksi' => $jenisStr,
                'tahun' => $meta['tahun'],
                'bulan' => $meta['bulan'],
                'total_baris' => $meta['total_baris'],
                'baris_valid' => $meta['baris_valid'],
                'baris_invalid' => $meta['baris_invalid'],
                'status_validasi' => $isAllDbfRowsValid ? 'VALID' : 'ERROR',
                'total_nilai_usd' => (float) $kpi['total_nilai_usd'],
                'total_berat_kg' => (float) $kpi['total_berat_kg'],
                'total_nilai_usd_exact' => $kpi['total_nilai_usd'],
                'total_berat_kg_exact' => $kpi['total_berat_kg'],
                'total_nilai_juta_usd' => $kpi['total_nilai_juta_usd'],
                'total_berat_ribu_ton' => $kpi['total_berat_ribu_ton'],
                'migas_nilai_usd' => (float) $kpi['migas_nilai_usd'],
                'non_migas_nilai_usd' => (float) $kpi['non_migas_nilai_usd'],
                'migas_nilai_usd_exact' => $kpi['migas_nilai_usd'],
                'non_migas_nilai_usd_exact' => $kpi['non_migas_nilai_usd'],
                'migas_berat_kg' => (float) ($kpi['migas_berat_kg'] ?? 0),
                'non_migas_berat_kg' => (float) ($kpi['non_migas_berat_kg'] ?? 0),
                'ringkasan_error' => $meta['ringkasan_error'] ?? [],
                'errors' => $detailedErrors,
                'preview_sample' => $sampleRows,
                'unmapped' => $unmapped,
                'sektor_summary' => $sektorSummary,
                'bec_summary' => $becSummary,
                'duplikasi_batch' => $meta['is_existing_batch'] ? [
                    'exists' => true,
                    'batch_id' => $meta['existing_batch_id'],
                ] : null,
            ],
            'simulated_dashboard' => $simulatedDashboard,
            'message' => 'Berkas DBF berhasil diproses oleh BRS Data Processing Engine dan siap dipratinjau.',
        ];
    }

    /**
     * Memvalidasi berkas Excel Distribusi secara streaming beserta agregasi sampel,
     * error, deteksi duplikasi periode, dan tren historis 3 tahun.
     *
     * @return array<string, mixed>
     */
    public function previewExcelDistribusi(
        string $realPath,
        string $originalName,
        string $sumberExcel,
        string $jenisData
    ): array {
        $indices = $this->workbookService->loadMasterIndices();
        $cols = [];

        $excelErrors = [];
        $validExcelRows = 0;
        $invalidExcelRows = 0;
        $totalExcelNilai = '0.000000';
        $totalExcelBerat = '0.000000';
        $excelSampleRows = [];
        $dataPreview = [];
        $detectedTahun = null;
        $detectedBulan = null;
        $detectedPeriods = [];

        $streamSummary = $this->workbookService->streamTargetWorksheetRows(
            $realPath,
            $jenisData,
            function (int $rowNum, array $rData) use (
                $jenisData,
                $indices,
                &$cols,
                &$excelErrors,
                &$validExcelRows,
                &$invalidExcelRows,
                &$totalExcelNilai,
                &$totalExcelBerat,
                &$excelSampleRows,
                &$dataPreview,
                &$detectedTahun,
                &$detectedBulan,
                &$detectedPeriods
            ): void {
                if (count($dataPreview) < 10) {
                    $dataPreview[] = $rData;
                }

                $parsed = $this->workbookService->parseAndValidateRow(
                    $rowNum,
                    $rData,
                    $cols,
                    $indices,
                    $jenisData,
                    false
                );

                if ($parsed['has_period']) {
                    if ($detectedTahun === null) {
                        $detectedTahun = $parsed['tahun'];
                        $detectedBulan = $parsed['bulan'];
                    }
                    $pKey = sprintf('%04d-%02d', $parsed['tahun'], $parsed['bulan']);
                    $detectedPeriods[$pKey] = ['tahun' => $parsed['tahun'], 'bulan' => $parsed['bulan']];
                } else {
                    if ($detectedTahun === null && $parsed['is_tahun_valid']) {
                        $detectedTahun = $parsed['tahun'];
                    }
                    if ($detectedBulan === null && $parsed['is_bulan_valid']) {
                        $detectedBulan = $parsed['bulan'];
                    }
                }

                $nilaiParsed = $parsed['nilai_parsed'];
                $beratParsed = $parsed['berat_parsed'];
                $rowErrs = $parsed['row_errors'];
                $isRowValid = $parsed['is_valid'];

                if ($isRowValid) {
                    $validExcelRows++;
                    $totalExcelNilai = bcadd($totalExcelNilai, (string) $nilaiParsed['value'], 6);
                    $totalExcelBerat = bcadd($totalExcelBerat, (string) $beratParsed['value'], 6);
                } else {
                    $invalidExcelRows++;
                    if (count($excelErrors) < 30) {
                        $excelErrors[] = [
                            'baris' => $rowNum - 1,
                            'alasan' => implode('; ', $rowErrs),
                        ];
                    }
                }

                if (count($excelSampleRows) < 15) {
                    $hsResult = $parsed['hs_result'];
                    $countryResult = $parsed['country_result'];
                    $portRes = $parsed['port_result'];
                    $regionRes = $parsed['region_result'];

                    $isMappedHs = ($hsResult['status'] === 'matched');
                    $hsRecord = $hsResult['record'] ?? null;
                    $hsDescFallback = $hsRecord ? ($hsRecord->comm_desc ?: ($hsRecord->hs2_desc ?: 'Komoditas Perdagangan')) : 'Komoditas Perdagangan';
                    $komoditasLabel = $parsed['uraian_raw'] !== '' ? $parsed['uraian_raw'] : $hsDescFallback;
                    $negLabel = $countryResult['nama_negara']
                        ?? (($parsed['ngr_raw'] !== '' ? $parsed['ngr_raw'] : $parsed['ngr_iso_raw']) ?: '—');

                    $pelLabel = ($parsed['pel_raw'] !== '' || $parsed['locode_raw'] !== '')
                        ? ($parsed['pel_raw'] ?: $parsed['locode_raw'])
                        : '—';
                    if ($portRes !== null && $portRes['status'] === 'matched' && !empty($portRes['nama_pelabuhan'])) {
                        $pelLabel = $portRes['nama_pelabuhan'];
                    }

                    $excelSampleRows[] = [
                        'baris' => $rowNum - 1,
                        'hs' => $parsed['hs_raw'] !== '' ? $parsed['hs_raw'] : '—',
                        'komoditas' => $komoditasLabel,
                        'mapping_status' => $isMappedHs ? 'mapped' : 'unmapped',
                        'is_mapped' => $isMappedHs,
                        'negara' => $negLabel,
                        'pelabuhan' => $pelLabel,
                        'provorig' => $regionRes['provorig'] ?? ($parsed['provorig_raw'] !== '' ? $parsed['provorig_raw'] : null),
                        'nilai_usd' => $nilaiParsed['status'] === 'ok' ? $nilaiParsed['value'] : null,
                        'berat_kg' => $beratParsed['status'] === 'ok' ? $beratParsed['value'] : null,
                        'nilai_status' => $nilaiParsed['status'],
                        'berat_status' => $beratParsed['status'],
                        'nilai_raw' => $nilaiParsed['raw'],
                        'berat_raw' => $beratParsed['raw'],
                        'status' => $isRowValid ? 'VALID' : 'ERROR',
                        'pesan' => implode('; ', $rowErrs),
                    ];
                }
            },
            function (array $headersOrdered, array $headersByCol, array $colByHeader) use ($jenisData, &$cols): void {
                $cols = $this->workbookService->resolveHeaderColumnMap($headersOrdered, $colByHeader, $jenisData);
            }
        );

        $headerTersedia = $streamSummary['headers_ordered'];
        $namaSheetDitemukan = $streamSummary['sheet_name'];

        $jumlahBaris = $validExcelRows + $invalidExcelRows;
        if (!$streamSummary['has_header'] || $jumlahBaris === 0) {
            return [
                'is_empty' => true,
            ];
        }

        $totalNilaiJuta = round((float) bcdiv($totalExcelNilai, '1000000', 6), 2);
        $totalBeratRibu = round((float) bcdiv($totalExcelBerat, '1000000', 6), 2);

        $existingExcelBatch = $this->workbookService->findConflictingBatchForPeriods(
            $sumberExcel,
            $jenisData,
            $detectedPeriods
        );

        $historicalMonthly = $this->getExcelHistoricalMonthly($sumberExcel, $jenisData, $detectedTahun);

        $isAllExcelRowsValid = ($invalidExcelRows === 0 && $validExcelRows > 0);
        $previewToken = $isAllExcelRowsValid
            ? $this->stagePreviewFile($realPath, $originalName, 'xlsx', $sumberExcel, strtolower($jenisData))
            : null;

        return [
            'is_empty' => false,
            'payload' => [
                'success' => true,
                'format' => 'EXCEL',
                'preview_token' => $previewToken,
                'status_validasi' => $isAllExcelRowsValid ? 'VALID' : 'ERROR',
                'sumber_data' => $sumberExcel,
                'jenis_data' => $jenisData,
                'nama_file' => $originalName,
                'nama_sheet' => $namaSheetDitemukan ?? $jenisData,
                'tahun' => $detectedTahun,
                'bulan' => $detectedBulan,
                'jumlah_baris' => $jumlahBaris,
                'total_nilai' => $totalNilaiJuta,
                'total_berat' => $totalBeratRibu,
                'kolom' => array_values($headerTersedia),
                'data_preview' => $dataPreview,
                'data' => [
                    'nama_file' => $originalName,
                    'sumber_data' => $sumberExcel,
                    'jenis_transaksi' => strtolower($jenisData),
                    'tahun' => $detectedTahun,
                    'bulan' => $detectedBulan,
                    'total_baris' => $jumlahBaris,
                    'baris_valid' => $validExcelRows,
                    'baris_invalid' => $invalidExcelRows,
                    'status_validasi' => $isAllExcelRowsValid ? 'VALID' : 'ERROR',
                    'total_nilai_usd' => (float) $totalExcelNilai,
                    'total_berat_kg' => (float) $totalExcelBerat,
                    'total_nilai_usd_exact' => $totalExcelNilai,
                    'total_berat_kg_exact' => $totalExcelBerat,
                    'total_nilai_juta_usd' => $totalNilaiJuta,
                    'total_berat_ribu_ton' => $totalBeratRibu,
                    'errors' => $excelErrors,
                    'preview_sample' => $excelSampleRows,
                    'duplikasi_batch' => $existingExcelBatch ? [
                        'exists' => true,
                        'batch_id' => $existingExcelBatch->batch_id,
                    ] : null,
                ],
                'historical_monthly' => $historicalMonthly,
                'message' => 'Struktur file Excel berhasil diperiksa.',
            ],
        ];
    }

    /**
     * Menyimpan salinan berkas hasil preview ke staging terisolasi agar tahap simpan
     * tidak gagal bila berkas asli dibuka/dikunci aplikasi lain (mis. DBF Viewer).
     */
    public function stagePreviewFile(
        string $realPath,
        string $originalName,
        string $ext,
        string $sumberData,
        string $jenisData
    ): ?string {
        try {
            $disk = Storage::disk('local');
            $existingTokens = session('upload_preview_tokens', []);
            $cutoff = time() - 7200;

            foreach ($existingTokens as $oldToken => $meta) {
                if (($meta['created_at'] ?? 0) < $cutoff) {
                    if (!empty($meta['relative_path']) && $disk->exists($meta['relative_path'])) {
                        $disk->delete($meta['relative_path']);
                    }
                    unset($existingTokens[$oldToken]);
                }
            }

            // Bersihkan file staging orphan yang terlepas dari sesi setelah batas TTL 2 jam
            foreach ($disk->files('temp_staging') as $stagedDiskFile) {
                if ($disk->lastModified($stagedDiskFile) < $cutoff) {
                    $disk->delete($stagedDiskFile);
                }
            }

            $token = (string) Str::uuid();
            $safeExt = preg_replace('/[^a-z0-9]/', '', strtolower($ext)) ?: 'bin';
            $relativePath = "temp_staging/preview_{$token}.{$safeExt}";
            $contents = @file_get_contents($realPath);
            if ($contents === false) {
                return null;
            }

            $disk->put($relativePath, $contents);
            $existingTokens[$token] = [
                'relative_path' => $relativePath,
                'original_name' => basename($originalName),
                'ext' => $safeExt,
                'sumber_data' => strtolower($sumberData),
                'jenis_data' => strtolower($jenisData),
                'size_bytes' => strlen($contents),
                'user_id' => Auth::id(),
                'created_at' => time(),
            ];
            session(['upload_preview_tokens' => $existingTokens]);

            return $token;
        } catch (\Throwable $e) {
            logger()->warning('Gagal menyimpan berkas staging pratinjau.', [
                'exception' => get_class($e),
            ]);

            return null;
        }
    }

    /**
     * Mengambil seri historis bulanan 2 tahun untuk DBF (Distribusi via Data Mart, Neraca via neraca_transactions).
     *
     * @return array{0:array<int, array<int, ?float>>, 1:array<int, array<int, bool>>}
     */
    private function getDbfHistoricalMonthly(string $sumberStr, string $jenisCapitalized, int $tahun): array
    {
        $historicalMonthly = [
            $tahun => array_fill(1, 12, null),
            $tahun - 1 => array_fill(1, 12, null),
        ];
        $historicalHasData = [
            $tahun => array_fill(1, 12, false),
            $tahun - 1 => array_fill(1, 12, false),
        ];

        if ($sumberStr === 'distribusi') {
            $summariesQuery = DB::table('monthly_trade_summaries as mts')
                ->where('mts.jenis_transaksi', $jenisCapitalized)
                ->where('mts.tipe_sumber', 'distribusi')
                ->whereIn('mts.tahun', [sprintf('%04d', $tahun), sprintf('%04d', $tahun - 1)]);
            $this->applyDistribusiSummaryCutoverFilter($summariesQuery, 'mts');
            $this->statService->applyMonthlySummaryVisibility($summariesQuery, ['RILIS'], 'mts');

            $summaries = $summariesQuery
                ->select('mts.bulan', 'mts.tahun', DB::raw('COUNT(*) as row_count'), DB::raw('SUM(mts.total_nilai) as nilai'))
                ->groupBy('mts.tahun', 'mts.bulan')
                ->get();

            foreach ($summaries as $s) {
                $y = (int) $s->tahun;
                $m = (int) $s->bulan;
                if (isset($historicalMonthly[$y]) && $m >= 1 && $m <= 12 && (int) ($s->row_count ?? 0) > 0) {
                    $historicalMonthly[$y][$m] = (float) $s->nilai;
                    $historicalHasData[$y][$m] = true;
                }
            }
        } else {
            // Sumber Neraca: ambil historis dari neraca_transactions
            $neracaSummaries = DB::table('neraca_transactions as t')
                ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
                ->where('b.status', 'RILIS')
                ->where('b.tipe_sumber', 'neraca')
                ->where('t.jenis_transaksi', $jenisCapitalized)
                ->whereIn('t.tahun', [sprintf('%04d', $tahun), sprintf('%04d', $tahun - 1)])
                ->whereNotIn('t.batch_id', function ($query) {
                    $query->select('batch_id')->from('trash')->whereNull('restored_at');
                })
                ->select('t.bulan', 't.tahun', DB::raw('COUNT(*) as row_count'), DB::raw('SUM(t.nilai) as nilai'))
                ->groupBy('t.tahun', 't.bulan')
                ->get();

            foreach ($neracaSummaries as $ns) {
                $y = (int) $ns->tahun;
                $m = (int) $ns->bulan;
                if (isset($historicalMonthly[$y]) && $m >= 1 && $m <= 12 && (int) ($ns->row_count ?? 0) > 0) {
                    $historicalMonthly[$y][$m] = (float) $ns->nilai;
                    $historicalHasData[$y][$m] = true;
                }
            }
        }

        return [$historicalMonthly, $historicalHasData];
    }

    /**
     * Mengambil tren historis bulanan 3 tahun untuk visualisasi komparatif simulasi Excel.
     *
     * @return array<int, array<int, ?float>>
     */
    private function getExcelHistoricalMonthly(string $sumberExcel, string $jenisData, ?int $detectedTahun): array
    {
        $historicalMonthly = [];
        $currentYear = $detectedTahun ?? (int) date('Y');
        $histYears = [$currentYear, $currentYear - 1, $currentYear - 2];
        $histYearCodes = array_map(fn ($yr) => sprintf('%04d', $yr), $histYears);

        $histRecordsQuery = DB::table('monthly_trade_summaries as mts')
            ->where('mts.jenis_transaksi', ucfirst(strtolower($jenisData)))
            ->where('mts.tipe_sumber', $sumberExcel)
            ->whereIn('mts.tahun', $histYearCodes);

        if ($sumberExcel === 'distribusi') {
            $this->applyDistribusiSummaryCutoverFilter($histRecordsQuery, 'mts');
        }
        $this->statService->applyMonthlySummaryVisibility($histRecordsQuery, ['RILIS'], 'mts');

        $histRecords = $histRecordsQuery
            ->select('mts.tahun', 'mts.bulan', DB::raw('SUM(mts.total_nilai) as total_fob'))
            ->groupBy('mts.tahun', 'mts.bulan')
            ->get();

        foreach ($histYears as $yr) {
            $historicalMonthly[$yr] = array_fill(1, 12, null);
        }
        foreach ($histRecords as $rec) {
            $historicalMonthly[(int) $rec->tahun][(int) $rec->bulan] = (float) $rec->total_fob;
        }

        return $historicalMonthly;
    }

    /**
     * Menjaga konsistensi cutover pelabuhan_key > 0 untuk agregasi Distribusi mulai periode 2026-07.
     */
    private function applyDistribusiSummaryCutoverFilter($query, string $alias = 'mts'): void
    {
        $query->where(function ($q) use ($alias) {
            $q->where("{$alias}.tahun", '<', '2026')
                ->orWhere(function ($q2) use ($alias) {
                    $q2->where("{$alias}.tahun", '2026')
                        ->where("{$alias}.bulan", '<', '07');
                })
                ->orWhere("{$alias}.pelabuhan_key", '>', 0);
        });
    }

    /**
     * Menyusun simulasi dashboard (MoM, QoQ, YoY, C-to-C, Top item, dan pivot) untuk pratinjau DBF.
     *
     * @return array<string, mixed>
     */
    private function buildSimulatedDbfDashboard(
        array $meta,
        array $kpi,
        array $unmapped,
        array $sektorSummary,
        array $becSummary,
        array $topHs2,
        array $topNegara,
        array $topPelabuhan,
        array $topKabkota,
        int $tahun,
        int $bulan,
        array $historicalMonthly,
        array $historicalHasData
    ): array {
        $tempFob = (float) $kpi['total_nilai_usd'];
        $tempNetto = (float) $kpi['total_berat_kg'];
        $tempMigasFob = (float) $kpi['migas_nilai_usd'];
        $tempNonMigasFob = (float) $kpi['non_migas_nilai_usd'];
        $tempMigasNetto = (float) ($kpi['migas_berat_kg'] ?? 0);
        $tempNonMigasNetto = (float) ($kpi['non_migas_berat_kg'] ?? 0);

        $namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $monthlyFob = array_fill(1, 12, null);
        $monthlyNetto = array_fill(1, 12, null);
        $monthlyMigasFob = array_fill(1, 12, null);
        $monthlyNonMigasFob = array_fill(1, 12, null);
        $monthlyMigasNetto = array_fill(1, 12, null);
        $monthlyNonMigasNetto = array_fill(1, 12, null);

        $monthlyFob[$bulan] = $tempFob;
        $monthlyNetto[$bulan] = $tempNetto;
        $monthlyMigasFob[$bulan] = $tempMigasFob;
        $monthlyNonMigasFob[$bulan] = $tempNonMigasFob;
        $monthlyMigasNetto[$bulan] = $tempMigasNetto;
        $monthlyNonMigasNetto[$bulan] = $tempNonMigasNetto;

        for ($m = 1; $m <= 12; $m++) {
            if ($m !== $bulan && !empty($historicalHasData[$tahun][$m])) {
                $monthlyFob[$m] = (float) $historicalMonthly[$tahun][$m];
            }
        }

        $prevM = ($bulan === 1) ? 12 : ($bulan - 1);
        $prevY = ($bulan === 1) ? ($tahun - 1) : $tahun;
        $hasCurrM = !empty($historicalHasData[$tahun][$bulan]);
        $hasPrevM = !empty($historicalHasData[$prevY][$prevM]);
        $valCurrM = $monthlyFob[$bulan] ?? 0.0;
        $valPrevM = ($prevY === $tahun) ? ($monthlyFob[$prevM] ?? 0.0) : ($historicalMonthly[$prevY][$prevM] ?? 0.0);
        $calcMtom = ($hasCurrM && $hasPrevM)
            ? $this->statService->calcBpsGrowth(bcadd((string) $valCurrM, '0', 6), bcadd((string) $valPrevM, '0', 6))
            : null;

        // Kebijakan B QoQ: Wajib 3 bulan penuh pada triwulan berjalan dan triwulan tepat sebelumnya
        $currQ = (int) ceil($bulan / 3);
        $qCurrStart = ($currQ - 1) * 3 + 1;
        $qCurrEnd = $currQ * 3;
        $qCurrComplete = true;
        $qCurrSum = '0.000000';
        for ($m = $qCurrStart; $m <= $qCurrEnd; $m++) {
            if (empty($historicalHasData[$tahun][$m])) {
                $qCurrComplete = false;
                break;
            }
            $mVal = (float) ($monthlyFob[$m] ?? 0);
            $qCurrSum = bcadd($qCurrSum, bcadd((string) $mVal, '0', 6), 6);
        }

        $prevQ = ($currQ === 1) ? 4 : ($currQ - 1);
        $prevQYear = ($currQ === 1) ? ($tahun - 1) : $tahun;
        $qPrevStart = ($prevQ - 1) * 3 + 1;
        $qPrevEnd = $prevQ * 3;
        $qPrevComplete = true;
        $qPrevSum = '0.000000';
        for ($m = $qPrevStart; $m <= $qPrevEnd; $m++) {
            if (empty($historicalHasData[$prevQYear][$m])) {
                $qPrevComplete = false;
                break;
            }
            $mVal = (float) (($prevQYear === $tahun) ? ($monthlyFob[$m] ?? 0) : ($historicalMonthly[$prevQYear][$m] ?? 0));
            $qPrevSum = bcadd($qPrevSum, bcadd((string) $mVal, '0', 6), 6);
        }

        $calcQtoq = ($qCurrComplete && $qPrevComplete)
            ? $this->statService->calcBpsGrowth($qCurrSum, $qPrevSum)
            : null;

        $hasPrevY = !empty($historicalHasData[$tahun - 1][$bulan]);
        $valLastYearSameM = $historicalMonthly[$tahun - 1][$bulan] ?? 0.0;
        $calcYony = ($hasCurrM && $hasPrevY)
            ? $this->statService->calcBpsGrowth(bcadd((string) $valCurrM, '0', 6), bcadd((string) $valLastYearSameM, '0', 6))
            : null;

        $cumCurr = '0.000000';
        $cumPrev = '0.000000';
        $currCumComplete = $hasCurrM;
        $prevCumComplete = true;
        for ($m = 1; $m <= $bulan; $m++) {
            if (empty($historicalHasData[$tahun][$m])) {
                $currCumComplete = false;
            } else {
                $cumCurr = bcadd($cumCurr, bcadd((string) ($monthlyFob[$m] ?? 0), '0', 6), 6);
            }
            if (empty($historicalHasData[$tahun - 1][$m])) {
                $prevCumComplete = false;
            } else {
                $cumPrev = bcadd($cumPrev, bcadd((string) ($historicalMonthly[$tahun - 1][$m] ?? 0), '0', 6), 6);
            }
        }
        $calcCtoc = ($currCumComplete && $prevCumComplete)
            ? $this->statService->calcBpsGrowth($cumCurr, $cumPrev)
            : null;

        $simTopKomoditi = array_map(function ($h) {
            return [
                'item' => $h['code'] . ' - ' . $h['desc'],
                'fob' => (float) $h['nilai_usd'],
                'netto' => (float) $h['volume_ribu_ton'] * 1000000,
                'code' => $h['code'],
                'desc' => $h['desc'],
                'nilai_juta_usd' => $h['nilai_juta_usd'],
                'volume_ribu_ton' => $h['volume_ribu_ton'],
                'share_pct' => $h['share_pct'],
            ];
        }, $topHs2);

        $simTopNegara = array_map(function ($n) {
            return [
                'item' => $n['item'],
                'fob' => (float) $n['nilai_usd'],
                'netto' => (float) $n['volume_ribu_ton'] * 1000000,
                'nilai_juta_usd' => $n['nilai_juta_usd'],
                'volume_ribu_ton' => $n['volume_ribu_ton'],
                'share_pct' => $n['share_pct'],
            ];
        }, $topNegara);

        $simTopPelabuhan = array_map(function ($p) {
            return [
                'item' => $p['item'],
                'fob' => (float) $p['nilai_usd'],
                'netto' => (float) $p['volume_ribu_ton'] * 1000000,
                'nilai_juta_usd' => $p['nilai_juta_usd'],
                'volume_ribu_ton' => $p['volume_ribu_ton'],
                'share_pct' => $p['share_pct'],
            ];
        }, $topPelabuhan);

        $simTopKabkota = array_map(function ($k) {
            return [
                'kabkota' => $k['kabkota'],
                'fob' => (float) $k['fob'],
                'netto' => (float) $k['netto'],
                'nilai_juta_usd' => $k['nilai_juta_usd'],
                'volume_ribu_ton' => $k['volume_ribu_ton'],
            ];
        }, $topKabkota);

        $pivotBulanFob = [];
        $pivotBulanNetto = [];
        $pivotTriwulanFob = [];

        foreach (array_slice($topHs2, 0, 10) as $h) {
            $fobVals = array_fill(0, 12, null);
            $nettoVals = array_fill(0, 12, null);
            for ($mIdx = 1; $mIdx <= 12; $mIdx++) {
                if (!empty($historicalHasData[$tahun][$mIdx])) {
                    $fobVals[$mIdx - 1] = ($mIdx === $bulan) ? (float) $h['nilai_usd'] : 0.0;
                    $nettoVals[$mIdx - 1] = ($mIdx === $bulan) ? ((float) $h['volume_ribu_ton'] * 1000000) : 0.0;
                }
            }

            $qVals = array_fill(0, 4, null);
            $currQIndex = max(0, min(3, (int) ceil($bulan / 3) - 1));
            $qVals[$currQIndex] = (float) $h['nilai_usd'];

            $pivotBulanFob[] = [
                'komoditi' => $h['code'] . ' - ' . $h['desc'],
                'values' => $fobVals,
                'total' => (float) $h['nilai_usd'],
                'mom_growth' => null,
            ];
            $pivotBulanNetto[] = [
                'komoditi' => $h['code'] . ' - ' . $h['desc'],
                'values' => $nettoVals,
                'total' => (float) $h['volume_ribu_ton'] * 1000000,
                'mom_growth' => null,
            ];
            $pivotTriwulanFob[] = [
                'komoditi' => $h['code'] . ' - ' . $h['desc'],
                'values' => $qVals,
                'total' => (float) $h['nilai_usd'],
            ];
        }

        return [
            'summary' => [
                'total_fob' => $tempFob,
                'total_netto' => $tempNetto,
                'avg_per_transaksi' => $meta['baris_valid'] > 0 ? round($tempFob / $meta['baris_valid'], 2) : 0,
                'total_negara' => count($topNegara),
                'total_komoditi' => count($topHs2),
                'migas_fob' => $tempMigasFob,
                'non_migas_fob' => $tempNonMigasFob,
                'migas_netto' => $tempMigasNetto,
                'non_migas_netto' => $tempNonMigasNetto,
                'mtom' => $calcMtom,
                'qtoq' => $calcQtoq,
                'yony' => $calcYony,
                'ctoc' => $calcCtoc,
            ],
            'monthly' => [
                'labels' => array_slice($namaBulan, 1),
                'fobValues' => array_values($monthlyFob),
                'nettoValues' => array_values($monthlyNetto),
                'migasFob' => array_values($monthlyMigasFob),
                'nonMigasFob' => array_values($monthlyNonMigasFob),
                'migasNetto' => array_values($monthlyMigasNetto),
                'nonMigasNetto' => array_values($monthlyNonMigasNetto),
            ],
            'top_komoditi' => $simTopKomoditi,
            'top_negara' => $simTopNegara,
            'top_pelabuhan' => $simTopPelabuhan,
            'kabkota_distribusi' => $simTopKabkota,
            'pivot_bulan_fob' => $pivotBulanFob,
            'pivot_bulan_netto' => $pivotBulanNetto,
            'pivot_triwulan_fob' => $pivotTriwulanFob,
            'sektor_summary' => $sektorSummary,
            'bec_summary' => $becSummary,
            'unmapped' => $unmapped,
        ];
    }
}
