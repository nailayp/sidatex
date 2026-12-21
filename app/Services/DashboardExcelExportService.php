<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DashboardExcelExportService
{
    public const TABLE_TITLES = [
        'ts_bulan_fob' => 'Tabulasi Perkembangan Nilai per Bulan Berdasarkan Komoditas (US$)',
        'ts_bulan_netto' => 'Tabulasi Perkembangan Volume Bersih Netto per Bulan Berdasarkan Komoditas (kg)',
        'ts_triwulan_fob' => 'Tabulasi Perkembangan Nilai per Triwulan Berdasarkan Komoditas (US$)',
        'negara_detail' => 'Tabulasi Rincian Negara Mitra Perdagangan',
        'komoditi_detail' => 'Tabulasi Rincian Kelompok Komoditas Unggulan',
        'pelabuhan_detail' => 'Tabulasi Rincian Pelabuhan Muat / Bongkar',
        'growth_mom' => 'Tabulasi Pertumbuhan Bulanan (MoM) & Nilai Kumulatif',
        'growth_qoq' => 'Tabulasi Pertumbuhan Triwulanan (QoQ) & Nilai Kumulatif',
        'trade_balance_monthly' => 'Tabulasi Neraca Perdagangan & Kumulatif Bulanan',
    ];

    /**
     * Bangun berkas Excel (.xlsx) terformat untuk tabel Dashboard sesuai filter aktif.
     *
     * @param array<string, mixed> $payload
     */
    public function exportToPath(array $payload, string $tableKey, string $destinationPath): void
    {
        $tableKey = strtolower(trim($tableKey));
        if (!array_key_exists($tableKey, self::TABLE_TITLES)) {
            throw new \InvalidArgumentException("Tabel '{$tableKey}' tidak dikenali.");
        }

        $wb = new Spreadsheet();
        $sheet = $wb->getActiveSheet();
        $sheet->setTitle(mb_substr($this->shortSheetTitle($tableKey), 0, 31, 'UTF-8'));

        $ctx = $payload['filter_context'] ?? [];
        $jenis = (string) ($payload['jenis'] ?? 'Ekspor');
        $valLabel = $jenis === 'Impor' ? 'Nilai CIF (US$)' : 'Nilai FOB (US$)';
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        [$headers, $colTypes, $rows] = match ($tableKey) {
            'ts_bulan_fob' => $this->buildTsBulanData($payload['pivot_bulan_fob'] ?? [], $months, true),
            'ts_bulan_netto' => $this->buildTsBulanData($payload['pivot_bulan_netto'] ?? [], $months, false),
            'ts_triwulan_fob' => $this->buildTsTriwulanData($payload['pivot_triwulan_fob'] ?? []),
            'negara_detail' => $this->buildSimpleDetailData($payload['top_negara'] ?? [], 'Negara Mitra', $valLabel),
            'komoditi_detail' => $this->buildSimpleDetailData($payload['top_komoditi'] ?? [], 'Kelompok Komoditas', $valLabel),
            'pelabuhan_detail' => $this->buildSimpleDetailData($payload['top_pelabuhan'] ?? [], 'Pelabuhan', $valLabel),
            'growth_mom' => $this->buildGrowthData($payload['growth_tables']['mom'] ?? [], 'Periode Bulan', 'MoM (%)', $valLabel),
            'growth_qoq' => $this->buildGrowthData($payload['growth_tables']['qoq'] ?? [], 'Triwulan', 'QoQ (%)', $valLabel),
            'trade_balance_monthly' => $this->buildTradeBalanceData($payload['trade_balance']['monthly'] ?? []),
        };

        $colCount = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        // Blok Identitas / Judul Tabel di bagian atas
        $sheet->setCellValue('A1', self::TABLE_TITLES[$tableKey]);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F1E3D']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValue('A2', 'Metodologi & Periode: ' . ($ctx['tipe_sumber_label'] ?? '') . ' | ' . ($ctx['jenis_label'] ?? '') . ' | ' . ($ctx['periode_label'] ?? ''));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 9.5, 'color' => ['rgb' => '334155']],
        ]);

        $sheet->setCellValue('A3', 'Filter Aktif: ' . ($ctx['filter_summary'] ?? 'Semua Data'));
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 9.5, 'color' => ['rgb' => '475569']],
        ]);

        $sheet->setCellValue('A4', 'Sumber Data: ' . ($ctx['source_label'] ?? 'SIDATEX BPS Provinsi Riau') . '   |   Tanggal Ekspor: ' . ($ctx['exported_at'] ?? ''));
        $sheet->mergeCells("A4:{$lastCol}4");
        $sheet->getStyle('A4')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '64748B']],
        ]);

        if ($tableKey === 'growth_mom') {
            $pa = $payload['period_analysis'] ?? [];
            $ctocVal = $payload['summary']['ctoc'] ?? ($pa['ctoc'] ?? null);
            $ctocLabel = (string) ($pa['ctoc_comparison_label'] ?? 'Kumulatif C-to-C');
            $ctocNote = ($ctocVal !== null && is_numeric($ctocVal))
                ? (($ctocVal > 0 ? '+' : '') . number_format((float) $ctocVal, 2, ',', '.') . '%')
                : ('— (' . (string) ($pa['growth_reasons']['ctoc'] ?? 'Tidak dapat dihitung karena data periode pembanding belum lengkap.') . ')');
            $sheet->setCellValue('A5', "Ringkasan C-to-C ({$ctocLabel}): {$ctocNote}");
            $sheet->mergeCells("A5:{$lastCol}5");
            $sheet->getStyle('A5')->applyFromArray([
                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '0F1E3D']],
            ]);
        }

        // Header Tabel di Baris 6
        $headerRow = 6;
        foreach ($headers as $idx => $hText) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$colLetter}{$headerRow}", (string) $hText, DataType::TYPE_STRING);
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

        // Baris Data
        $r = $headerRow + 1;
        if (empty($rows)) {
            $sheet->setCellValue("A{$r}", 'Tidak ada data yang sesuai dengan kombinasi filter aktif.');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $lastDataRow = $r;
        } else {
            foreach ($rows as $rowValues) {
                foreach ($rowValues as $cIdx => $val) {
                    $colLetter = Coordinate::stringFromColumnIndex($cIdx + 1);
                    $coord = "{$colLetter}{$r}";
                    $type = $colTypes[$cIdx] ?? 'text';

                    if ($val === null || $val === '—') {
                        $sheet->setCellValueExplicit($coord, '—', DataType::TYPE_STRING);
                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    } elseif ($type === 'int') {
                        $sheet->setCellValueExplicit($coord, (int) $val, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    } elseif ($type === 'currency') {
                        $sheet->setCellValueExplicit($coord, (float) $val, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0.00');
                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    } elseif ($type === 'weight') {
                        $sheet->setCellValueExplicit($coord, (float) $val, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0.000');
                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    } elseif ($type === 'percent') {
                        $sheet->setCellValueExplicit($coord, ((float) $val) / 100.0, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('0.00%');
                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    } else {
                        $sheet->setCellValueExplicit($coord, (string) $val, DataType::TYPE_STRING);
                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(
                            $type === 'center' ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT
                        );
                    }
                }
                $r++;
            }
            $lastDataRow = $r - 1;
        }

        // Border semua sel data
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Zebra striping tipis pada baris data
        for ($rowIdx = $headerRow + 1; $rowIdx <= $lastDataRow; $rowIdx++) {
            if ($rowIdx % 2 === 0) {
                $sheet->getStyle("A{$rowIdx}:{$lastCol}{$rowIdx}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('F8FAFC');
            }
        }

        // AutoFilter pada baris header (tidak menabrak merged row kosong) & Freeze Panes
        $autoFilterLastRow = empty($rows) ? $headerRow : $lastDataRow;
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$autoFilterLastRow}");
        $sheet->freezePane('A' . ($headerRow + 1));

        // Lebar kolom otomatis proporsional
        for ($c = 1; $c <= $colCount; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
        $sheet->calculateColumnWidths();
        foreach (range(1, $colCount) as $c) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $dim = $sheet->getColumnDimension($colLetter);
            $w = $dim->getWidth();
            if ($w > 48) {
                $dim->setAutoSize(false);
                $dim->setWidth(48);
            } elseif ($c === 1 && $w < 7) {
                $dim->setAutoSize(false);
                $dim->setWidth(7);
            } elseif ($w < 12 && $c > 1) {
                $dim->setAutoSize(false);
                $dim->setWidth(13);
            }
        }

        (new Xlsx($wb))->save($destinationPath);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<int, string> $months
     * @return array{0:array<int,string>, 1:array<int,string>, 2:array<int,array<int,mixed>>}
     */
    private function buildTsBulanData(array $items, array $months, bool $isValue): array
    {
        $headers = array_merge(
            ['No', 'Kelompok Komoditas'],
            $months,
            [$isValue ? 'Total (US$)' : 'Total Netto (kg)']
        );
        $colTypes = array_merge(
            ['int', 'text'],
            array_fill(0, 12, $isValue ? 'currency' : 'weight'),
            [$isValue ? 'currency' : 'weight']
        );
        if ($isValue) {
            $headers[] = 'Pertumbuhan MoM (%)';
            $colTypes[] = 'percent';
        }

        $rows = [];
        foreach ($items as $idx => $item) {
            $row = [$idx + 1, (string) ($item['komoditi'] ?? '')];
            $vals = $item['values'] ?? [];
            for ($m = 0; $m < 12; $m++) {
                $v = $vals[$m] ?? null;
                $row[] = ($v !== null && is_numeric($v)) ? (float) $v : null;
            }
            $row[] = (isset($item['total']) && is_numeric($item['total'])) ? (float) $item['total'] : 0.0;
            if ($isValue) {
                $mom = $item['mom_growth'] ?? null;
                $row[] = ($mom !== null && is_numeric($mom)) ? (float) $mom : null;
            }
            $rows[] = $row;
        }

        return [$headers, $colTypes, $rows];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{0:array<int,string>, 1:array<int,string>, 2:array<int,array<int,mixed>>}
     */
    private function buildTsTriwulanData(array $items): array
    {
        $headers = ['No', 'Kelompok Komoditas', 'Triwulan I (US$)', 'Triwulan II (US$)', 'Triwulan III (US$)', 'Triwulan IV (US$)', 'Total Kumulatif (US$)'];
        $colTypes = ['int', 'text', 'currency', 'currency', 'currency', 'currency', 'currency'];
        $rows = [];
        foreach ($items as $idx => $item) {
            $vals = $item['values'] ?? [null, null, null, null];
            $rows[] = [
                $idx + 1,
                (string) ($item['komoditi'] ?? ''),
                (isset($vals[0]) && is_numeric($vals[0])) ? (float) $vals[0] : null,
                (isset($vals[1]) && is_numeric($vals[1])) ? (float) $vals[1] : null,
                (isset($vals[2]) && is_numeric($vals[2])) ? (float) $vals[2] : null,
                (isset($vals[3]) && is_numeric($vals[3])) ? (float) $vals[3] : null,
                (isset($item['total']) && is_numeric($item['total'])) ? (float) $item['total'] : 0.0,
            ];
        }

        return [$headers, $colTypes, $rows];
    }

    /**
     * @param iterable<int, mixed> $items
     * @return array{0:array<int,string>, 1:array<int,string>, 2:array<int,array<int,mixed>>}
     */
    private function buildSimpleDetailData(iterable $items, string $entityHeader, string $valLabel): array
    {
        $headers = ['No', $entityHeader, $valLabel, 'Berat Netto (kg)'];
        $colTypes = ['int', 'text', 'currency', 'weight'];
        $rows = [];
        $no = 1;
        foreach ($items as $item) {
            $name = is_array($item) ? ($item['item'] ?? '') : ($item->item ?? '');
            $fob = is_array($item) ? ($item['fob'] ?? 0) : ($item->fob ?? 0);
            $netto = is_array($item) ? ($item['netto'] ?? 0) : ($item->netto ?? 0);
            $rows[] = [$no++, (string) $name, (float) $fob, (float) $netto];
        }

        return [$headers, $colTypes, $rows];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{0:array<int,string>, 1:array<int,string>, 2:array<int,array<int,mixed>>}
     */
    private function buildGrowthData(array $items, string $periodHeader, string $pctHeader, string $valLabel): array
    {
        $headers = ['No', $periodHeader, $valLabel, $pctHeader, 'Kumulatif Berjalan (US$)'];
        $colTypes = ['int', 'text', 'currency', 'percent', 'currency'];
        $rows = [];
        foreach ($items as $idx => $item) {
            $g = $item['growth'] ?? null;
            $rows[] = [
                $idx + 1,
                (string) ($item['periode'] ?? ''),
                (isset($item['nilai']) && is_numeric($item['nilai'])) ? (float) $item['nilai'] : null,
                ($g !== null && is_numeric($g)) ? (float) $g : null,
                (isset($item['kumulatif']) && is_numeric($item['kumulatif'])) ? (float) $item['kumulatif'] : null,
            ];
        }

        return [$headers, $colTypes, $rows];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{0:array<int,string>, 1:array<int,string>, 2:array<int,array<int,mixed>>}
     */
    private function buildTradeBalanceData(array $items): array
    {
        $headers = ['No', 'Bulan', 'Ekspor (FOB US$)', 'Impor (CIF US$)', 'Neraca Perdagangan (US$)', 'Status', 'Kumulatif Devisa (US$)'];
        $colTypes = ['int', 'text', 'currency', 'currency', 'currency', 'center', 'currency'];
        $rows = [];
        foreach ($items as $idx => $item) {
            $hasComplete = (bool) ($item['has_complete'] ?? false);
            $rows[] = [
                $idx + 1,
                (string) ($item['nama_bulan'] ?? ''),
                (isset($item['ekspor']) && is_numeric($item['ekspor'])) ? (float) $item['ekspor'] : null,
                (isset($item['impor']) && is_numeric($item['impor'])) ? (float) $item['impor'] : null,
                ($hasComplete && $item['neraca'] !== null) ? (float) $item['neraca'] : null,
                (string) ($item['status'] ?? ''),
                ($hasComplete && $item['kumulatif'] !== null) ? (float) $item['kumulatif'] : null,
            ];
        }

        return [$headers, $colTypes, $rows];
    }

    private function shortSheetTitle(string $tableKey): string
    {
        return match ($tableKey) {
            'ts_bulan_fob' => 'Time Series Nilai',
            'ts_bulan_netto' => 'Time Series Netto',
            'ts_triwulan_fob' => 'Time Series Triwulan',
            'negara_detail' => 'Rincian Negara',
            'komoditi_detail' => 'Rincian Komoditas',
            'pelabuhan_detail' => 'Rincian Pelabuhan',
            'growth_mom' => 'Pertumbuhan MoM',
            'growth_qoq' => 'Pertumbuhan QoQ',
            'trade_balance_monthly' => 'Neraca Bulanan',
            default => 'Data Dashboard',
        };
    }
}
