<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class FastExcelExporter
{
    /**
     * Menghasilkan workbook Excel (.xlsx) valid via PhpSpreadsheet untuk transaksi satu batch
     * sesuai metodologi (Distribusi vs Neraca), mempertahankan leading zero, metadata header,
     * AutoFilter, Freeze Panes, serta dukungan filter aktif dari halaman Detail Batch.
     *
     * @param array<string, mixed> $filters
     */
    public function exportBatchToPath(int $batchId, string $destinationPath, array $filters = []): int
    {
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            throw new \Exception('Data batch tidak ditemukan.');
        }

        $tipeSumber = strtolower(trim((string) ($batch->tipe_sumber ?? 'distribusi')));
        $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
        $isImpor = strtolower(trim((string) ($batch->jenis_data ?? ''))) === 'impor';
        $nilaiHeader = $isImpor ? 'CIF (US$)' : 'FOB (US$)';

        $query = $this->baseTransactionQuery($txTable, $tipeSumber)
            ->where('t.batch_id', $batchId);

        $activeFilters = [];
        if (!empty($filters['q'])) {
            $kw = trim((string) $filters['q']);
            $activeFilters[] = "Pencarian: \"{$kw}\"";
            $query->where(function ($sub) use ($kw, $tipeSumber) {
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
        if (!empty($filters['kabkota_id']) && $filters['kabkota_id'] !== 'ALL') {
            $kabName = DB::table('master_kabkota')->where('kabkota_id', (int) $filters['kabkota_id'])->value('nama_kabkota');
            $activeFilters[] = 'Kab/Kota: ' . ($kabName ?: $filters['kabkota_id']);
            $query->where('t.kabkota_id', (int) $filters['kabkota_id']);
        }
        if (!empty($filters['negara_id']) && $filters['negara_id'] !== 'ALL') {
            $negName = DB::table('master_negara')->where('negara_id', (int) $filters['negara_id'])->value('nama_negara');
            $activeFilters[] = 'Negara: ' . ($negName ?: $filters['negara_id']);
            $query->where('t.negara_id', (int) $filters['negara_id']);
        }
        if (!empty($filters['pelabuhan_id']) && $filters['pelabuhan_id'] !== 'ALL') {
            $pelName = DB::table('master_pelabuhan')->where('pelabuhan_id', (int) $filters['pelabuhan_id'])->value('nama_pelabuhan');
            $activeFilters[] = 'Pelabuhan: ' . ($pelName ?: $filters['pelabuhan_id']);
            $query->where('t.pelabuhan_id', (int) $filters['pelabuhan_id']);
        }

        $query->orderBy('t.transaction_id', 'asc');

        $bulanStr = !empty($batch->periode_bulan) ? sprintf('%02d', (int) $batch->periode_bulan) : '—';
        $tahunStr = !empty($batch->periode_tahun) ? sprintf('%04d', (int) $batch->periode_tahun) : '—';
        $statusStr = strtoupper(trim((string) ($batch->status ?? '')));

        $meta = [
            'sheet_name' => $this->sanitizeSheetTitle((string) ($batch->jenis_data ?? 'Transaksi Batch')),
            'title' => 'DATA TRANSAKSI BATCH #' . $batchId . ' (' . strtoupper($tipeSumber) . ' — ' . strtoupper((string) ($batch->jenis_data ?? 'EKSPOR')) . ')',
            'subtitle' => "Periode: {$bulanStr}/{$tahunStr}  |  Status: {$statusStr}",
            'source_line' => 'Sumber Data: SIDATEX BPS Provinsi Riau (' . ($filters['source_scope'] ?? "Batch #{$batchId} {$statusStr}") . ')  |  Filter: ' . (empty($activeFilters) ? 'Semua Transaksi Batch' : implode(' ; ', $activeFilters)) . '  |  Diekspor: ' . now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
            'tipe_sumber' => $tipeSumber,
            'nilai_header' => $nilaiHeader,
        ];

        return $this->writeSpreadsheetFromQuery($query, $meta, $destinationPath);
    }

    private function baseTransactionQuery(string $txTable, string $tipeSumber): Builder
    {
        $select = [
            't.transaction_id',
            't.batch_id',
            't.bulan',
            't.tahun',
            't.jenis_transaksi',
            $tipeSumber === 'neraca'
                ? DB::raw('COALESCE(master_hs.hs_code, t.hs_code_raw) as hs_code')
                : 'master_hs.hs_code',
            $tipeSumber === 'neraca'
                ? DB::raw('COALESCE(master_hs.hs_desc, t.hs_desc_raw) as hs_desc')
                : 'master_hs.hs_desc',
            'master_hs.hs2_desc',
            'master_negara.kode_negara',
            'master_negara.nama_negara',
            'master_provinsi.kode_provinsi',
            'master_provinsi.nama_provinsi',
            'master_kabkota.kode_kabkota',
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

        return DB::table("{$txTable} as t")
            ->where('t.tipe_sumber', $tipeSumber)
            ->leftJoin('master_hs', 't.hs_id', '=', 'master_hs.hs_id')
            ->leftJoin('master_negara', 't.negara_id', '=', 'master_negara.negara_id')
            ->leftJoin('master_provinsi', 't.provinsi_id', '=', 'master_provinsi.provinsi_id')
            ->leftJoin('master_kabkota', 't.kabkota_id', '=', 'master_kabkota.kabkota_id')
            ->leftJoin('master_pelabuhan', 't.pelabuhan_id', '=', 'master_pelabuhan.pelabuhan_id')
            ->select($select);
    }

    /**
     * Tulis hasil query transaksi ke file XLSX resmi menggunakan PhpSpreadsheet
     * agar kompatibel penuh dengan Microsoft Excel tanpa peringatan pemulihan konten.
     *
     * @param array<string, string> $meta
     */
    private function writeSpreadsheetFromQuery(Builder $query, array $meta, string $destinationPath): int
    {
        $tipeSumber = strtolower((string) ($meta['tipe_sumber'] ?? 'distribusi'));
        $isNeraca = ($tipeSumber === 'neraca');
        $nilaiHeader = (string) ($meta['nilai_header'] ?? 'Nilai (US$)');

        if ($isNeraca) {
            $columns = [
                ['col' => 'A', 'w' => 8, 'title' => 'No'],
                ['col' => 'B', 'w' => 9, 'title' => 'BULAN'],
                ['col' => 'C', 'w' => 9, 'title' => 'TAHUN'],
                ['col' => 'D', 'w' => 11, 'title' => 'JENIS'],
                ['col' => 'E', 'w' => 14, 'title' => 'KODE HS'],
                ['col' => 'F', 'w' => 36, 'title' => 'DESKRIPSI HS'],
                ['col' => 'G', 'w' => 15, 'title' => 'STATUS MAPPING'],
                ['col' => 'H', 'w' => 13, 'title' => 'KODE NEGARA'],
                ['col' => 'I', 'w' => 22, 'title' => 'NEGARA MITRA'],
                ['col' => 'J', 'w' => 18, 'title' => 'PROVINSI ASAL'],
                ['col' => 'K', 'w' => 22, 'title' => 'KABUPATEN/KOTA ASAL'],
                ['col' => 'L', 'w' => 13, 'title' => 'KODE KPPBC'],
                ['col' => 'M', 'w' => 25, 'title' => 'KANTOR PABEAN (KPPBC)'],
                ['col' => 'N', 'w' => 22, 'title' => 'PELABUHAN'],
                ['col' => 'O', 'w' => 18, 'title' => 'NETTO (KG)'],
                ['col' => 'P', 'w' => 18, 'title' => $nilaiHeader],
            ];
            $lastCol = 'P';
        } else {
            $columns = [
                ['col' => 'A', 'w' => 8, 'title' => 'No'],
                ['col' => 'B', 'w' => 9, 'title' => 'BULAN'],
                ['col' => 'C', 'w' => 9, 'title' => 'TAHUN'],
                ['col' => 'D', 'w' => 11, 'title' => 'JENIS'],
                ['col' => 'E', 'w' => 14, 'title' => 'KODE HS'],
                ['col' => 'F', 'w' => 36, 'title' => 'DESKRIPSI HS'],
                ['col' => 'G', 'w' => 13, 'title' => 'KODE NEGARA'],
                ['col' => 'H', 'w' => 22, 'title' => 'NEGARA TUJUAN / ASAL'],
                ['col' => 'I', 'w' => 14, 'title' => 'KODE PROVORIG'],
                ['col' => 'J', 'w' => 18, 'title' => 'PROVINSI'],
                ['col' => 'K', 'w' => 22, 'title' => 'KABUPATEN/KOTA'],
                ['col' => 'L', 'w' => 24, 'title' => 'PELABUHAN MUAT / BONGKAR'],
                ['col' => 'M', 'w' => 18, 'title' => 'NETTO (KG)'],
                ['col' => 'N', 'w' => 18, 'title' => $nilaiHeader],
            ];
            $lastCol = 'N';
        }

        $wb = new Spreadsheet();
        $sheet = $wb->getActiveSheet();
        $sheet->setTitle($this->sanitizeSheetTitle((string) ($meta['sheet_name'] ?? 'Transaksi')));

        $sheet->setCellValueExplicit('A1', $this->cleanText((string) ($meta['title'] ?? 'DATA TRANSAKSI SIDATEX')), DataType::TYPE_STRING);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F1E3D']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValueExplicit('A2', $this->cleanText((string) ($meta['subtitle'] ?? '')), DataType::TYPE_STRING);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 9.5, 'color' => ['rgb' => '334155']],
        ]);

        $sheet->setCellValueExplicit('A3', $this->cleanText((string) ($meta['source_line'] ?? '')), DataType::TYPE_STRING);
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '64748B']],
        ]);

        $headerRow = 5;
        foreach ($columns as $colCfg) {
            $col = $colCfg['col'];
            $sheet->setCellValueExplicit("{$col}{$headerRow}", $colCfg['title'], DataType::TYPE_STRING);
            $sheet->getColumnDimension($col)->setWidth($colCfg['w']);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F1E3D']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);

        $r = $headerRow + 1;
        $totalRows = 0;

        foreach ($query->cursor() as $t) {
            $totalRows++;

            $bulanCode = sprintf('%02d', (int) ($t->bulan ?? 0));
            $tahunCode = sprintf('%04d', (int) ($t->tahun ?? 0));
            $beratFloat = (float) bcadd((string) ($t->berat ?? '0'), '0', 6);
            $nilaiFloat = (float) bcadd((string) ($t->nilai ?? '0'), '0', 6);

            $sheet->setCellValueExplicit("A{$r}", $totalRows, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("B{$r}", $bulanCode, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", $tahunCode, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", $this->cleanText((string) ($t->jenis_transaksi ?? '')), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$r}", $this->cleanText((string) ($t->hs_code ?? '')), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$r}", $this->cleanText((string) ($t->hs_desc ?? '')), DataType::TYPE_STRING);

            if ($isNeraca) {
                $sheet->setCellValueExplicit("G{$r}", strtoupper($this->cleanText((string) ($t->mapping_status ?? 'mapped'))), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("H{$r}", $this->cleanText((string) ($t->kode_negara ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("I{$r}", $this->cleanText((string) ($t->nama_negara ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("J{$r}", $this->cleanText((string) ($t->nama_provinsi ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("K{$r}", $this->cleanText((string) ($t->nama_kabkota ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("L{$r}", $this->cleanText((string) ($t->kode_kppbc ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("M{$r}", $this->cleanText((string) ($t->nama_kppbc ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("N{$r}", $this->cleanText((string) ($t->nama_pelabuhan ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("O{$r}", $beratFloat, DataType::TYPE_NUMERIC);
                $sheet->setCellValueExplicit("P{$r}", $nilaiFloat, DataType::TYPE_NUMERIC);
            } else {
                $sheet->setCellValueExplicit("G{$r}", $this->cleanText((string) ($t->kode_negara ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("H{$r}", $this->cleanText((string) ($t->nama_negara ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("I{$r}", $this->cleanText((string) ($t->provorig ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("J{$r}", $this->cleanText((string) ($t->nama_provinsi ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("K{$r}", $this->cleanText((string) ($t->nama_kabkota ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("L{$r}", $this->cleanText((string) ($t->nama_pelabuhan ?? '')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("M{$r}", $beratFloat, DataType::TYPE_NUMERIC);
                $sheet->setCellValueExplicit("N{$r}", $nilaiFloat, DataType::TYPE_NUMERIC);
            }

            $r++;
        }

        if ($totalRows === 0) {
            $sheet->setCellValueExplicit("A{$r}", 'Tidak ada data transaksi yang sesuai dengan filter aktif.', DataType::TYPE_STRING);
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $lastDataRow = $r;
        } else {
            $lastDataRow = $r - 1;
            $sheet->getStyle("A6:D{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            if ($isNeraca) {
                $sheet->getStyle("G6:H{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("L6:L{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("O6:O{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0.000');
                $sheet->getStyle("O6:O{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("P6:P{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle("P6:P{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } else {
                $sheet->getStyle("G6:G{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("I6:I{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("M6:M{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0.000');
                $sheet->getStyle("M6:M{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("N6:N{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle("N6:N{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $autoFilterLastRow = $totalRows === 0 ? $headerRow : $lastDataRow;
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$autoFilterLastRow}");
        $sheet->freezePane('A' . ($headerRow + 1));

        (new Xlsx($wb))->save($destinationPath);
        $wb->disconnectWorksheets();
        unset($wb);

        return $totalRows;
    }

    private function cleanText(string $value): string
    {
        $stripped = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $value);
        if ($stripped === null) {
            $stripped = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $value) ?? $value;
        }

        return trim($stripped);
    }

    private function sanitizeSheetTitle(string $title): string
    {
        $clean = str_replace(['\\', '/', '?', '*', ':', '[', ']'], ' ', $this->cleanText($title));
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? 'Data');
        if ($clean === '') {
            $clean = 'Transaksi';
        }

        return mb_substr($clean, 0, 31, 'UTF-8');
    }
}
