<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ManajemenDataExcelService
{
    /**
     * Ekspor daftar batch Manajemen Data terfilter penuh ke Excel (.xlsx).
     *
     * @param iterable<int, object> $batches
     * @param array<string, string> $context
     */
    public function exportBatchListToPath(iterable $batches, array $context, string $destinationPath): int
    {
        $wb = new Spreadsheet();
        $sheet = $wb->getActiveSheet();
        $sheet->setTitle('Daftar Batch');

        $headers = [
            'No',
            'ID Batch',
            'Nama Batch / File',
            'Metodologi',
            'Jenis Data',
            'Bulan',
            'Tahun',
            'Periode',
            'Wilayah',
            'Status Data',
            'Jumlah Data',
            'Ukuran Berkas (MB)',
            'Pengunggah',
            'Tanggal Upload (WIB)',
            'Status Proses / Validasi',
        ];

        $colCount = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        $sheet->setCellValue('A1', 'DAFTAR BATCH DATA SIDATEX — BPS PROVINSI RIAU');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F1E3D']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValue('A2', 'Filter Aktif: ' . ($context['filter_summary'] ?? 'Semua Batch Aktif'));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 9.5, 'color' => ['rgb' => '334155']],
        ]);

        $sheet->setCellValue('A3', 'Sumber Data: ' . ($context['source_label'] ?? 'SIDATEX BPS Provinsi Riau') . '   |   Tanggal Ekspor: ' . ($context['exported_at'] ?? ''));
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '64748B']],
        ]);

        $headerRow = 5;
        foreach ($headers as $idx => $title) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$colLetter}{$headerRow}", $title, DataType::TYPE_STRING);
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
        $sheet->getRowDimension($headerRow)->setRowHeight(25);

        $namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $r = $headerRow + 1;
        $totalExported = 0;

        foreach ($batches as $batch) {
            $totalExported++;
            $bulanInt = (int) ($batch->periode_bulan ?? 0);
            $tahunInt = (int) ($batch->periode_tahun ?? 0);
            $bulanCode = $bulanInt >= 1 && $bulanInt <= 12 ? sprintf('%02d', $bulanInt) : '—';
            $tahunStr = $tahunInt >= 2000 ? sprintf('%04d', $tahunInt) : '—';
            $periodeLbl = ($bulanInt >= 1 && $bulanInt <= 12 && $tahunInt >= 2000)
                ? sprintf('%04d-%02d', $tahunInt, $bulanInt)
                : '—';

            $statusUpper = \App\Enums\BatchStatus::normalize($batch->status ?? null);
            $validationStatus = match ($statusUpper) {
                'RILIS' => 'Terverifikasi & Dirilis (Rilis)',
                default => 'Menunggu Publikasi / Telaah (Private)',
            };

            $metodologi = strtolower((string) ($batch->tipe_sumber ?? 'distribusi')) === 'neraca' ? 'Neraca' : 'Distribusi';
            $uploadedAt = !empty($batch->uploaded_at ?? $batch->created_at)
                ? Carbon::parse($batch->uploaded_at ?? $batch->created_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i')
                : '—';

            $sheet->setCellValueExplicit("A{$r}", $totalExported, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("B{$r}", (string) ($batch->batch_id ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($batch->nama_file ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", $metodologi, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$r}", (string) ($batch->jenis_data ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$r}", $bulanCode, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$r}", $tahunStr, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("H{$r}", $periodeLbl, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("I{$r}", (string) ($batch->wilayah_label ?? 'Provinsi Riau (14)'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("J{$r}", $statusUpper, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("K{$r}", (int) ($batch->total_transaksi ?? 0), DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("L{$r}", (float) ($batch->ukuran_file ?? 0), DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("M{$r}", (string) ($batch->uploader_name ?? 'Administrator'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("N{$r}", $uploadedAt, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("O{$r}", $validationStatus, DataType::TYPE_STRING);

            $sheet->getStyle("A{$r}:B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$r}:G{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("J{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("K{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("K{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("L{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("L{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $r++;
        }

        if ($totalExported === 0) {
            $sheet->setCellValue("A{$r}", 'Tidak ada dokumen batch yang sesuai dengan filter aktif.');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $lastDataRow = $r;
        } else {
            $lastDataRow = $r - 1;
        }

        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        for ($rowIdx = $headerRow + 1; $rowIdx <= $lastDataRow; $rowIdx++) {
            if ($rowIdx % 2 === 0) {
                $sheet->getStyle("A{$rowIdx}:{$lastCol}{$rowIdx}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('F8FAFC');
            }
        }

        $autoFilterLastRow = $totalExported === 0 ? $headerRow : $lastDataRow;
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$autoFilterLastRow}");
        $sheet->freezePane('A' . ($headerRow + 1));

        for ($c = 1; $c <= $colCount; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
        $sheet->calculateColumnWidths();
        foreach (range(1, $colCount) as $c) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $dim = $sheet->getColumnDimension($colLetter);
            $w = $dim->getWidth();
            if ($w > 42) {
                $dim->setAutoSize(false);
                $dim->setWidth(42);
            } elseif ($c === 1 && $w < 6) {
                $dim->setAutoSize(false);
                $dim->setWidth(6);
            }
        }

        (new Xlsx($wb))->save($destinationPath);

        return $totalExported;
    }
}
