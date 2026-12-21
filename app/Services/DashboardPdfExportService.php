<?php

namespace App\Services;

use App\Support\ExportTempDirectory;
use Barryvdh\DomPDF\Facade\Pdf;

class DashboardPdfExportService
{
    public const CHART_DEFINITIONS = [
        'tren_nilai' => 'Tren Nilai Perdagangan',
        'tren_netto' => 'Tren Volume Bersih Netto',
        'migas_nilai' => 'Perbandingan Nilai: Migas vs Non-Migas',
        'migas_netto' => 'Perbandingan Berat Netto: Migas vs Non-Migas',
        'top_negara' => 'Peringkat Negara Mitra Berdasarkan Nilai',
        'top_komoditi' => 'Peringkat Kelompok Komoditas Berdasarkan Nilai',
        'pertumbuhan_mom' => 'Dinamika Pertumbuhan Perdagangan M-to-M (%)',
        'peta_kabkota' => 'Peta Persebaran Kontribusi Daerah Provinsi Riau',
        'kabkota_bar' => 'Distribusi per Kabupaten / Kota Riau',
        'neraca_compare' => 'Komparasi Ekspor (FOB) vs Impor (CIF)',
        'proporsi_migas' => 'Proporsi Sektor Migas & Non-Migas',
    ];

    /**
     * Hasilkan PDF untuk satu visualisasi grafik atau gabungan seluruh visualisasi Dashboard.
     *
     * @param array<string, mixed> $payload
     */
    public function renderPdfBinary(array $payload, string $chartKey = 'all'): string
    {
        $chartKey = strtolower(trim($chartKey));
        if ($chartKey !== 'all' && !array_key_exists($chartKey, self::CHART_DEFINITIONS)) {
            throw new \InvalidArgumentException("Jenis grafik '{$chartKey}' tidak dikenali.");
        }

        $sections = [];
        if ($chartKey === 'all') {
            foreach ([
                'tren_nilai',
                'tren_netto',
                'migas_nilai',
                'migas_netto',
                'top_negara',
                'top_komoditi',
                'pertumbuhan_mom',
                'peta_kabkota',
                'kabkota_bar',
                'neraca_compare',
            ] as $key) {
                $sections[] = $this->buildChartSection($payload, $key);
            }
        } else {
            $sections[] = $this->buildChartSection($payload, $chartKey);
        }

        $tempDir = ExportTempDirectory::path();
        $fontDir = ExportTempDirectory::fontsPath();
        $chroot = realpath(base_path()) ?: base_path();

        $pdf = Pdf::loadView('reports.dashboard-chart-pdf', [
            'payload' => $payload,
            'sections' => $sections,
            'chartKey' => $chartKey,
            'isAll' => $chartKey === 'all',
            'logoBpsDataUri' => $this->loadBpsLogoDataUri(),
        ])->setPaper('a4', 'landscape')
          ->setOptions([
              'isHtml5ParserEnabled' => true,
              'isRemoteEnabled' => false,
              'defaultFont' => 'DejaVu Sans',
              'dpi' => 96,
              'tempDir' => $tempDir,
              'fontDir' => $fontDir,
              'fontCache' => $fontDir,
              'chroot' => $chroot,
          ], true);

        $output = $pdf->output();
        unset($pdf);
        return $output;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function buildChartSection(array $payload, string $key): array
    {
        $jenis = (string) ($payload['jenis'] ?? 'Ekspor');
        $isImpor = $jenis === 'Impor';
        $valLabel = $isImpor ? 'CIF (US$)' : 'FOB (US$)';
        $mode = (string) ($payload['periode_mode'] ?? 'bulanan');
        $isTriwulan = $mode === 'triwulanan';
        $trend = $isTriwulan ? ($payload['quarterly'] ?? []) : ($payload['monthly'] ?? []);
        $sum = $payload['summary'] ?? [];
        $tb = $payload['trade_balance'] ?? [];
        $growthMom = $payload['growth_tables']['mom'] ?? [];

        return match ($key) {
            'tren_nilai' => [
                'key' => $key,
                'title' => $isTriwulan ? "Tren Nilai {$valLabel} Triwulanan" : "Tren Nilai {$valLabel} per Bulan",
                'subtitle' => 'Perkembangan nilai transaksi berdasarkan filter aktif',
                'unit' => 'US$',
                'legend' => [
                    ['label' => $valLabel, 'color' => $isImpor ? '#C45824' : '#017A87'],
                ],
                'svg' => $this->svgLineChart(
                    $trend['labels'] ?? [],
                    [['label' => $valLabel, 'values' => $trend['fobValues'] ?? [], 'color' => $isImpor ? '#C45824' : '#017A87']],
                    'currency'
                ),
            ],
            'tren_netto' => [
                'key' => $key,
                'title' => $isTriwulan ? 'Tren Volume Bersih Netto Triwulanan (kg)' : 'Tren Volume Bersih Netto per Bulan (kg)',
                'subtitle' => 'Perkembangan berat bersih (Netto) sepanjang periode aktif',
                'unit' => 'kg',
                'legend' => [
                    ['label' => 'Netto (kg)', 'color' => '#008D36'],
                ],
                'svg' => $this->svgLineChart(
                    $trend['labels'] ?? [],
                    [['label' => 'Netto (kg)', 'values' => $trend['nettoValues'] ?? [], 'color' => '#008D36']],
                    'weight'
                ),
            ],
            'migas_nilai' => [
                'key' => $key,
                'title' => "Perbandingan Nilai: Migas vs Non-Migas ({$valLabel})",
                'subtitle' => 'Tren periodik beserta proporsi total nilai sektor Migas & Non-Migas',
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Non-Migas', 'color' => '#0D425A'],
                    ['label' => 'Migas', 'color' => '#F79039'],
                ],
                'svg' => $this->svgLineChart(
                    $trend['labels'] ?? [],
                    [
                        ['label' => 'Non-Migas', 'values' => $trend['nonMigasFob'] ?? [], 'color' => '#0D425A'],
                        ['label' => 'Migas', 'values' => $trend['migasFob'] ?? [], 'color' => '#F79039'],
                    ],
                    'currency',
                    600,
                    290
                ),
                'side_svg' => $this->svgDonutChart([
                    ['label' => 'Non-Migas', 'value' => (float) ($sum['non_migas_fob'] ?? 0), 'color' => '#0D425A'],
                    ['label' => 'Migas', 'value' => (float) ($sum['migas_fob'] ?? 0), 'color' => '#F79039'],
                ], 'Proporsi Nilai', 'currency'),
            ],
            'migas_netto' => [
                'key' => $key,
                'title' => 'Perbandingan Berat Netto: Migas vs Non-Migas (kg)',
                'subtitle' => 'Tren periodik beserta proporsi total volume sektor Migas & Non-Migas',
                'unit' => 'kg',
                'legend' => [
                    ['label' => 'Non-Migas', 'color' => '#008D36'],
                    ['label' => 'Migas', 'color' => '#C45824'],
                ],
                'svg' => $this->svgLineChart(
                    $trend['labels'] ?? [],
                    [
                        ['label' => 'Non-Migas', 'values' => $trend['nonMigasNetto'] ?? [], 'color' => '#008D36'],
                        ['label' => 'Migas', 'values' => $trend['migasNetto'] ?? [], 'color' => '#C45824'],
                    ],
                    'weight',
                    600,
                    290
                ),
                'side_svg' => $this->svgDonutChart([
                    ['label' => 'Non-Migas', 'value' => (float) ($sum['non_migas_netto'] ?? 0), 'color' => '#008D36'],
                    ['label' => 'Migas', 'value' => (float) ($sum['migas_netto'] ?? 0), 'color' => '#C45824'],
                ], 'Proporsi Netto', 'weight'),
            ],
            'proporsi_migas' => [
                'key' => $key,
                'title' => "Proporsi Sektor Migas & Non-Migas ({$valLabel})",
                'subtitle' => 'Kontribusi nilai perdagangan menurut klasifikasi Migas dan Non-Migas',
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Non-Migas', 'color' => '#0D425A'],
                    ['label' => 'Migas', 'color' => '#F79039'],
                ],
                'svg' => $this->svgDonutChart([
                    ['label' => 'Non-Migas', 'value' => (float) ($sum['non_migas_fob'] ?? 0), 'color' => '#0D425A'],
                    ['label' => 'Migas', 'value' => (float) ($sum['migas_fob'] ?? 0), 'color' => '#F79039'],
                ], 'Proporsi Nilai', 'currency', 760, 290),
            ],
            'top_negara' => [
                'key' => $key,
                'title' => "Negara Mitra Teratas Berdasarkan Nilai ({$valLabel})",
                'subtitle' => 'Kontributor nilai transaksi perdagangan luar negeri per negara mitra',
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Peringkat #1', 'color' => '#1D4ED8'],
                    ['label' => 'Negara Mitra Lainnya', 'color' => '#0284C7'],
                ],
                'svg' => $this->svgHorizontalBarChart(
                    array_map(fn ($r) => [
                        'label' => (string) (is_array($r) ? ($r['item'] ?? '') : ($r->item ?? '')),
                        'value' => (float) (is_array($r) ? ($r['fob'] ?? 0) : ($r->fob ?? 0)),
                    ], array_slice($this->normalizeArray($payload['top_negara'] ?? []), 0, 12)),
                    'currency',
                    '#1D4ED8',
                    '#0284C7'
                ),
            ],
            'top_komoditi' => [
                'key' => $key,
                'title' => "Kelompok Komoditas Unggulan Berdasarkan Nilai ({$valLabel})",
                'subtitle' => 'Kontributor nilai transaksi menurut golongan HS 2-digit',
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Komoditas #1', 'color' => '#017A87'],
                    ['label' => 'Komoditas Lainnya', 'color' => '#0D9488'],
                ],
                'svg' => $this->svgHorizontalBarChart(
                    array_map(fn ($r) => [
                        'label' => (string) (is_array($r) ? ($r['item'] ?? '') : ($r->item ?? '')),
                        'value' => (float) (is_array($r) ? ($r['fob'] ?? 0) : ($r->fob ?? 0)),
                    ], array_slice($this->normalizeArray($payload['top_komoditi'] ?? []), 0, 12)),
                    'currency',
                    '#017A87',
                    '#0D9488'
                ),
            ],
            'pertumbuhan_mom' => [
                'key' => $key,
                'title' => 'Dinamika Pertumbuhan Perdagangan M-to-M (%)',
                'subtitle' => $this->buildGrowthSubtitle($payload),
                'unit' => '%',
                'legend' => [
                    ['label' => 'Pertumbuhan Positif (▲)', 'color' => '#008D36'],
                    ['label' => 'Pertumbuhan Negatif (▼)', 'color' => '#DC2626'],
                ],
                'svg' => $this->svgGrowthBarChart($growthMom),
            ],
            'peta_kabkota' => [
                'key' => $key,
                'title' => 'Peta Persebaran Kontribusi Daerah Provinsi Riau',
                'subtitle' => 'Distribusi geografis nilai transaksi menurut Kabupaten/Kota di Provinsi Riau',
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Sentra Kabupaten/Kota (Ukuran lingkaran proporsional terhadap nilai)', 'color' => '#017A87'],
                ],
                'svg' => $this->svgRiauBubbleMap($this->normalizeArray($payload['kabkota_distribusi'] ?? [])),
            ],
            'kabkota_bar' => [
                'key' => $key,
                'title' => "Top Kabupaten / Kota Riau ({$valLabel})",
                'subtitle' => 'Peringkat kontribusi wilayah kabupaten/kota berdasarkan filter aktif',
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Kontribusi Tertinggi', 'color' => '#017A87'],
                    ['label' => 'Kabupaten/Kota Lainnya', 'color' => '#3B82A6'],
                ],
                'svg' => $this->svgHorizontalBarChart(
                    array_map(fn ($r) => [
                        'label' => (string) (is_array($r) ? ($r['kabkota'] ?? '') : ($r->kabkota ?? '')),
                        'value' => (float) (is_array($r) ? ($r['fob'] ?? 0) : ($r->fob ?? 0)),
                    ], array_slice($this->normalizeArray($payload['kabkota_distribusi'] ?? []), 0, 12)),
                    'currency',
                    '#017A87',
                    '#3B82A6'
                ),
            ],
            'neraca_compare' => [
                'key' => $key,
                'title' => 'Komparasi Nilai Ekspor (FOB) vs Impor (CIF) per Bulan',
                'subtitle' => 'Status Neraca: ' . ($tb['status'] ?? 'Data Belum Tersedia')
                    . (($tb['has_complete'] ?? false) && $tb['net_trade'] !== null
                        ? ' (' . $this->fmtCurrency((float) $tb['net_trade'], 'US$ ', true) . ')'
                        : ''),
                'unit' => 'US$',
                'legend' => [
                    ['label' => 'Ekspor (FOB US$)', 'color' => '#017A87'],
                    ['label' => 'Impor (CIF US$)', 'color' => '#F79039'],
                ],
                'svg' => $this->svgGroupedBarChart($tb['monthly'] ?? []),
            ],
            default => throw new \InvalidArgumentException("Jenis grafik '{$key}' tidak didukung."),
        };
    }

    /**
     * Render Line Chart (Single / Dual Series) sebagai SVG Data URI.
     *
     * @param array<int, string> $labels
     * @param array<int, array{label:string, values:array<int, mixed>, color:string}> $seriesList
     */
    public function svgLineChart(array $labels, array $seriesList, string $unitMode = 'currency', int $w = 880, int $h = 290): string
    {
        $hasData = false;
        $maxVal = 0.0;
        foreach ($seriesList as $ser) {
            foreach ($ser['values'] ?? [] as $v) {
                if ($v !== null && is_numeric($v) && (float) $v > 0) {
                    $hasData = true;
                    $maxVal = max($maxVal, (float) $v);
                }
            }
        }
        if (!$hasData || empty($labels)) {
            return $this->svgEmptyState('Data tren belum tersedia pada kombinasi filter ini.', $w, $h);
        }

        $padL = 82;
        $padR = 26;
        $padT = 26;
        $padB = count($labels) > 8 ? 54 : 38;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;
        $yMax = $maxVal > 0 ? $maxVal * 1.15 : 1.0;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';

        for ($i = 0; $i <= 4; $i++) {
            $frac = $i / 4;
            $gy = round($padT + $plotH * (1 - $frac), 2);
            $val = $yMax * $frac;
            $svg .= '<line x1="' . $padL . '" y1="' . $gy . '" x2="' . ($padL + $plotW) . '" y2="' . $gy . '" stroke="' . ($i === 0 ? '#CBD5E1' : '#E2E8F0') . '" stroke-width="1"/>';
            $svg .= '<text x="' . ($padL - 8) . '" y="' . ($gy + 3.5) . '" text-anchor="end" font-size="9.5" fill="#475569">' . $this->esc($this->fmtAxis($val, $unitMode)) . '</text>';
        }

        $n = count($labels);
        $stepX = $n > 1 ? $plotW / ($n - 1) : 0;
        $rotateX = $n > 8;

        foreach ($labels as $idx => $lbl) {
            $cx = round($n > 1 ? ($padL + $idx * $stepX) : ($padL + $plotW / 2), 2);
            $short = $this->truncateText($lbl, 14);
            $ty = $padT + $plotH + 16;
            if ($rotateX) {
                $svg .= '<text x="' . $cx . '" y="' . $ty . '" text-anchor="end" font-size="9" fill="#334155" transform="rotate(-24 ' . $cx . ' ' . $ty . ')">' . $this->esc($short) . '</text>';
            } else {
                $svg .= '<text x="' . $cx . '" y="' . $ty . '" text-anchor="middle" font-size="9.5" fill="#334155">' . $this->esc($short) . '</text>';
            }
        }

        $singleSeries = count($seriesList) === 1;
        foreach ($seriesList as $ser) {
            $vals = $ser['values'] ?? [];
            $color = $ser['color'] ?? '#017A87';
            $segments = [];
            $currentSeg = [];

            for ($idx = 0; $idx < $n; $idx++) {
                if (!isset($vals[$idx]) || !is_numeric($vals[$idx])) {
                    if (!empty($currentSeg)) {
                        $segments[] = $currentSeg;
                        $currentSeg = [];
                    }
                    continue;
                }
                $v = (float) $vals[$idx];
                $cx = round($n > 1 ? ($padL + $idx * $stepX) : ($padL + $plotW / 2), 2);
                $cy = round($padT + $plotH * (1 - ($v / $yMax)), 2);
                $currentSeg[] = [$cx, $cy, $v];
            }
            if (!empty($currentSeg)) {
                $segments[] = $currentSeg;
            }

            foreach ($segments as $segPoints) {
                if ($singleSeries && count($segPoints) > 1) {
                    $areaPts = $segPoints[0][0] . ',' . ($padT + $plotH) . ' ' . implode(' ', array_map(fn ($p) => "{$p[0]},{$p[1]}", $segPoints)) . ' ' . end($segPoints)[0] . ',' . ($padT + $plotH);
                    $svg .= '<polygon points="' . $areaPts . '" fill="' . $color . '" fill-opacity="0.10"/>';
                }

                if (count($segPoints) > 1) {
                    $poly = implode(' ', array_map(fn ($p) => "{$p[0]},{$p[1]}", $segPoints));
                    $svg .= '<polyline fill="none" stroke="' . $color . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="' . $poly . '"/>';
                }

                foreach ($segPoints as [$cx, $cy, $v]) {
                    $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="3.6" fill="#FFFFFF" stroke="' . $color . '" stroke-width="2.2"/>';
                    if ($singleSeries && $v > 0) {
                        $svg .= '<text x="' . $cx . '" y="' . ($cy - 8) . '" text-anchor="middle" font-size="8.5" font-weight="bold" fill="#0F172A">' . $this->esc($this->fmtCompact($v, $unitMode)) . '</text>';
                    }
                }
            }
        }

        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    /**
     * Render Horizontal Bar Chart (mendukung banyak kategori tanpa terpotong).
     *
     * @param array<int, array{label:string, value:float}> $items
     */
    public function svgHorizontalBarChart(array $items, string $unitMode = 'currency', string $firstColor = '#017A87', string $otherColor = '#0284C7', int $w = 880): string
    {
        $items = array_values(array_filter($items, fn ($i) => ((float) ($i['value'] ?? 0)) > 0));
        if (empty($items)) {
            return $this->svgEmptyState('Data rincian belum tersedia pada kombinasi filter ini.', $w, 280);
        }

        $count = count($items);
        $rowH = max(24, min(34, (int) floor(260 / max(1, $count))));
        $padT = 16;
        $padB = 28;
        $h = max(220, $padT + $padB + ($count * $rowH));
        $padL = 235;
        $padR = 115;
        $plotW = $w - $padL - $padR;
        $maxVal = max(array_map(fn ($i) => (float) $i['value'], $items)) * 1.1;
        $maxVal = $maxVal > 0 ? $maxVal : 1.0;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';

        for ($g = 0; $g <= 4; $g++) {
            $gx = round($padL + ($plotW * ($g / 4)), 2);
            $gVal = $maxVal * ($g / 4);
            $svg .= '<line x1="' . $gx . '" y1="' . $padT . '" x2="' . $gx . '" y2="' . ($h - $padB) . '" stroke="' . ($g === 0 ? '#CBD5E1' : '#F1F5F9') . '" stroke-width="1"/>';
            $svg .= '<text x="' . $gx . '" y="' . ($h - 10) . '" text-anchor="middle" font-size="8.5" fill="#64748B">' . $this->esc($this->fmtAxis($gVal, $unitMode)) . '</text>';
        }

        $barH = max(12, min(20, $rowH - 8));
        foreach ($items as $idx => $item) {
            $val = (float) $item['value'];
            $bw = max(2.0, round(($val / $maxVal) * $plotW, 2));
            $ry = round($padT + ($idx * $rowH) + (($rowH - $barH) / 2), 2);
            $color = $idx === 0 ? $firstColor : $otherColor;

            $labelText = $this->truncateText((string) $item['label'], 36);
            $svg .= '<text x="' . ($padL - 10) . '" y="' . ($ry + $barH * 0.72) . '" text-anchor="end" font-size="9.5" font-weight="bold" fill="#1E293B">' . $this->esc($labelText) . '</text>';
            $svg .= '<rect x="' . $padL . '" y="' . $ry . '" width="' . $bw . '" height="' . $barH . '" rx="3" fill="' . $color . '"/>';
            $svg .= '<text x="' . ($padL + $bw + 7) . '" y="' . ($ry + $barH * 0.72) . '" text-anchor="start" font-size="9" font-weight="bold" fill="#0F172A">' . $this->esc($this->fmtCompact($val, $unitMode)) . '</text>';
        }

        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    /**
     * Render Vertical Bar Chart Pertumbuhan M-to-M (%).
     *
     * @param array<int, array<string, mixed>> $momRows
     */
    public function svgGrowthBarChart(array $momRows, int $w = 880, int $h = 280): string
    {
        $valid = array_values(array_filter($momRows, fn ($r) => isset($r['growth']) && $r['growth'] !== null && is_numeric($r['growth'])));
        if (empty($valid)) {
            return $this->svgEmptyState('Data pertumbuhan M-to-M memerlukan minimal 2 bulan berurutan yang tersedia.', $w, $h);
        }

        $vals = array_map(fn ($r) => (float) $r['growth'], $valid);
        $minV = min(0.0, min($vals));
        $maxV = max(0.0, max($vals));
        $span = max(1.0, ($maxV - $minV) * 1.2);
        $padT = 26;
        $padB = 42;
        $padL = 68;
        $padR = 24;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;
        $topVal = $maxV > 0 ? $maxV * 1.18 : 5.0;
        $botVal = $minV < 0 ? $minV * 1.18 : 0.0;
        $range = max(1.0, $topVal - $botVal);
        $zeroY = round($padT + (($topVal - 0.0) / $range) * $plotH, 2);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';

        for ($i = 0; $i <= 4; $i++) {
            $tickVal = $botVal + ($range * ($i / 4));
            $gy = round($padT + $plotH * (1 - ($i / 4)), 2);
            $svg .= '<line x1="' . $padL . '" y1="' . $gy . '" x2="' . ($padL + $plotW) . '" y2="' . $gy . '" stroke="#E2E8F0" stroke-width="1"/>';
            $svg .= '<text x="' . ($padL - 8) . '" y="' . ($gy + 3.5) . '" text-anchor="end" font-size="9" fill="#475569">' . number_format($tickVal, 1, ',', '.') . '%</text>';
        }
        $svg .= '<line x1="' . $padL . '" y1="' . $zeroY . '" x2="' . ($padL + $plotW) . '" y2="' . $zeroY . '" stroke="#94A3B8" stroke-width="1.4"/>';

        $n = count($valid);
        $slotW = $plotW / $n;
        $barW = max(14, min(44, $slotW * 0.54));

        foreach ($valid as $idx => $row) {
            $g = (float) $row['growth'];
            $cx = $padL + ($idx + 0.5) * $slotW;
            $valY = round($padT + (($topVal - $g) / $range) * $plotH, 2);
            $by = min($zeroY, $valY);
            $bh = max(2.0, abs($valY - $zeroY));
            $color = $g >= 0 ? '#008D36' : '#DC2626';
            $lbl = $this->truncateText((string) ($row['periode'] ?? ''), 12);

            $svg .= '<rect x="' . round($cx - $barW / 2, 2) . '" y="' . $by . '" width="' . round($barW, 2) . '" height="' . round($bh, 2) . '" rx="3" fill="' . $color . '"/>';
            $pctTxt = ($g > 0 ? '+' : '') . number_format($g, 2, ',', '.') . '%';
            $txtY = $g >= 0 ? ($by - 6) : ($by + $bh + 12);
            $svg .= '<text x="' . round($cx, 2) . '" y="' . $txtY . '" text-anchor="middle" font-size="8.8" font-weight="bold" fill="' . $color . '">' . $this->esc($pctTxt) . '</text>';
            $svg .= '<text x="' . round($cx, 2) . '" y="' . ($h - 14) . '" text-anchor="middle" font-size="9.5" fill="#1E293B">' . $this->esc($lbl) . '</text>';
        }

        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    /**
     * Render Grouped Bar Chart Komparasi Ekspor vs Impor (Tab 4).
     *
     * @param array<int, array<string, mixed>> $monthlyRows
     */
    public function svgGroupedBarChart(array $monthlyRows, int $w = 880, int $h = 280): string
    {
        if (empty($monthlyRows)) {
            return $this->svgEmptyState('Data perbandingan Ekspor vs Impor belum tersedia pada filter ini.', $w, $h);
        }

        $maxV = 0.0;
        foreach ($monthlyRows as $r) {
            $maxV = max($maxV, (float) ($r['ekspor'] ?? 0), (float) ($r['impor'] ?? 0));
        }
        if ($maxV <= 0) {
            return $this->svgEmptyState('Data perbandingan Ekspor vs Impor belum tersedia pada filter ini.', $w, $h);
        }

        $yMax = $maxV * 1.15;
        $padL = 82;
        $padR = 24;
        $padT = 24;
        $padB = count($monthlyRows) > 8 ? 50 : 36;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';

        for ($i = 0; $i <= 4; $i++) {
            $frac = $i / 4;
            $gy = round($padT + $plotH * (1 - $frac), 2);
            $svg .= '<line x1="' . $padL . '" y1="' . $gy . '" x2="' . ($padL + $plotW) . '" y2="' . $gy . '" stroke="' . ($i === 0 ? '#CBD5E1' : '#E2E8F0') . '" stroke-width="1"/>';
            $svg .= '<text x="' . ($padL - 8) . '" y="' . ($gy + 3.5) . '" text-anchor="end" font-size="9.5" fill="#475569">' . $this->esc($this->fmtAxis($yMax * $frac, 'currency')) . '</text>';
        }

        $n = count($monthlyRows);
        $slotW = $plotW / $n;
        $barW = max(8, min(26, $slotW * 0.32));
        $rotateX = $n > 8;

        foreach ($monthlyRows as $idx => $r) {
            $cx = $padL + ($idx + 0.5) * $slotW;
            $eVal = (float) ($r['ekspor'] ?? 0);
            $iVal = (float) ($r['impor'] ?? 0);

            $eh = round(($eVal / $yMax) * $plotH, 2);
            $ih = round(($iVal / $yMax) * $plotH, 2);
            $ey = round($padT + $plotH - $eh, 2);
            $iy = round($padT + $plotH - $ih, 2);

            if ($eVal > 0) {
                $svg .= '<rect x="' . round($cx - $barW - 2, 2) . '" y="' . $ey . '" width="' . round($barW, 2) . '" height="' . max(1.5, $eh) . '" rx="2" fill="#017A87"/>';
                $svg .= '<text x="' . round($cx - $barW / 2 - 2, 2) . '" y="' . ($ey - 5) . '" text-anchor="middle" font-size="7.8" font-weight="bold" fill="#017A87">' . $this->esc($this->fmtAxis($eVal, 'currency')) . '</text>';
            }
            if ($iVal > 0) {
                $svg .= '<rect x="' . round($cx + 2, 2) . '" y="' . $iy . '" width="' . round($barW, 2) . '" height="' . max(1.5, $ih) . '" rx="2" fill="#F79039"/>';
                $svg .= '<text x="' . round($cx + $barW / 2 + 2, 2) . '" y="' . ($iy - 5) . '" text-anchor="middle" font-size="7.8" font-weight="bold" fill="#C45824">' . $this->esc($this->fmtAxis($iVal, 'currency')) . '</text>';
            }

            $lbl = $this->truncateText((string) ($r['nama_bulan'] ?? ''), 10);
            $ty = $padT + $plotH + 15;
            if ($rotateX) {
                $svg .= '<text x="' . round($cx, 2) . '" y="' . $ty . '" text-anchor="end" font-size="9" fill="#334155" transform="rotate(-24 ' . round($cx, 2) . ' ' . $ty . ')">' . $this->esc($lbl) . '</text>';
            } else {
                $svg .= '<text x="' . round($cx, 2) . '" y="' . $ty . '" text-anchor="middle" font-size="9.5" fill="#334155">' . $this->esc($lbl) . '</text>';
            }
        }

        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    /**
     * Render Donut / Pie Chart SVG (mendukung Migas vs Non-Migas dan banyak kategori dengan aman).
     *
     * @param array<int, array{label:string, value:float, color:string}> $slices
     */
    public function svgDonutChart(array $slices, string $centerTitle = 'Total', string $unitMode = 'currency', int $w = 260, int $h = 285): string
    {
        $valid = array_values(array_filter($slices, fn ($s) => ((float) ($s['value'] ?? 0)) > 0));
        $total = array_sum(array_map(fn ($s) => (float) $s['value'], $valid));
        if ($total <= 0 || empty($valid)) {
            return $this->svgEmptyState('Data proporsi belum tersedia.', $w, $h);
        }

        $cx = (int) round($w / 2);
        $cy = 104;
        $rOut = 74;
        $rIn = 42;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';

        if (count($valid) === 1) {
            $c = $valid[0]['color'] ?? '#0D425A';
            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $rOut . '" fill="' . $c . '"/>';
            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $rIn . '" fill="#FFFFFF"/>';
        } else {
            $startDeg = -90.0;
            foreach ($valid as $slice) {
                $val = (float) $slice['value'];
                $pct = ($val / $total) * 100.0;
                $sweep = ($val / $total) * 360.0;
                if ($sweep >= 359.99) {
                    $sweep = 359.99;
                }
                $endDeg = $startDeg + $sweep;
                $largeArc = $sweep > 180.0 ? 1 : 0;

                $sr = deg2rad($startDeg);
                $er = deg2rad($endDeg);

                $x1 = round($cx + $rOut * cos($sr), 3);
                $y1 = round($cy + $rOut * sin($sr), 3);
                $x2 = round($cx + $rOut * cos($er), 3);
                $y2 = round($cy + $rOut * sin($er), 3);
                $x3 = round($cx + $rIn * cos($er), 3);
                $y3 = round($cy + $rIn * sin($er), 3);
                $x4 = round($cx + $rIn * cos($sr), 3);
                $y4 = round($cy + $rIn * sin($sr), 3);

                $d = "M {$x1} {$y1} A {$rOut} {$rOut} 0 {$largeArc} 1 {$x2} {$y2} L {$x3} {$y3} A {$rIn} {$rIn} 0 {$largeArc} 0 {$x4} {$y4} Z";
                $svg .= '<path d="' . $d . '" fill="' . ($slice['color'] ?? '#017A87') . '" stroke="#FFFFFF" stroke-width="1.5"/>';

                $startDeg = $endDeg;
            }
        }

        $svg .= '<text x="' . $cx . '" y="' . ($cy - 4) . '" text-anchor="middle" font-size="8.5" font-weight="bold" fill="#64748B">' . $this->esc($centerTitle) . '</text>';
        $svg .= '<text x="' . $cx . '" y="' . ($cy + 11) . '" text-anchor="middle" font-size="10" font-weight="bold" fill="#0F172A">' . $this->esc($this->fmtCompact($total, $unitMode)) . '</text>';

        $ly = 198;
        foreach (array_slice($valid, 0, 5) as $slice) {
            $pct = ($slice['value'] / $total) * 100.0;
            $svg .= '<rect x="18" y="' . ($ly - 9) . '" width="10" height="10" rx="2" fill="' . ($slice['color'] ?? '#017A87') . '"/>';
            $svg .= '<text x="34" y="' . $ly . '" font-size="9.5" font-weight="bold" fill="#1E293B">' . $this->esc($this->truncateText($slice['label'], 16)) . '</text>';
            $svg .= '<text x="' . ($w - 16) . '" y="' . $ly . '" text-anchor="end" font-size="9.5" fill="#475569">' . number_format($pct, 2, ',', '.') . '%</text>';
            $ly += 17;
        }

        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    /**
     * Render Peta Sebaran Kabupaten/Kota Riau (Vector Geo Plot + Legend Daerah).
     *
     * @param array<int, mixed> $kabList
     */
    public function svgRiauBubbleMap(array $kabList, int $w = 880, int $h = 285): string
    {
        if (empty($kabList)) {
            return $this->svgEmptyState('Data persebaran kabupaten/kota Riau belum tersedia pada filter ini.', $w, $h);
        }

        $coords = [
            'Pekanbaru' => [0.5071, 101.4478],
            'Dumai' => [1.6671, 101.4431],
            'Bengkalis' => [1.4822, 102.0789],
            'Siak' => [0.7937, 102.0494],
            'Kampar' => [0.3394, 101.0253],
            'Rokan Hilir' => [2.1585, 100.8239],
            'Rokan Hulu' => [0.8631, 100.5283],
            'Indragiri Hilir' => [-0.3236, 103.1558],
            'Indragiri Hulu' => [-0.5517, 102.3168],
            'Pelalawan' => [0.2238, 102.0833],
            'Kuantan Singingi' => [-0.5303, 101.4485],
            'Kepulauan Meranti' => [1.0113, 102.7118],
        ];

        $maxFob = max(array_map(fn ($r) => (float) (is_array($r) ? ($r['fob'] ?? 0) : ($r->fob ?? 0)), $kabList));
        $maxFob = $maxFob > 0 ? $maxFob : 1.0;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';

        // Panel kiri: Kanvas Koordinat Provinsi Riau
        $mapX = 16;
        $mapY = 12;
        $mapW = 500;
        $mapH = $h - 24;
        $svg .= '<rect x="' . $mapX . '" y="' . $mapY . '" width="' . $mapW . '" height="' . $mapH . '" rx="10" fill="#F0F9FF" stroke="#BAE6FD" stroke-width="1"/>';

        $latMin = -0.95;
        $latMax = 2.55;
        $lonMin = 100.1;
        $lonMax = 103.65;

        for ($g = 1; $g <= 3; $g++) {
            $gy = round($mapY + $mapH * ($g / 4), 1);
            $gx = round($mapX + $mapW * ($g / 4), 1);
            $svg .= '<line x1="' . $mapX . '" y1="' . $gy . '" x2="' . ($mapX + $mapW) . '" y2="' . $gy . '" stroke="#E0F2FE" stroke-dasharray="3,3"/>';
            $svg .= '<line x1="' . $gx . '" y1="' . $mapY . '" x2="' . $gx . '" y2="' . ($mapY + $mapH) . '" stroke="#E0F2FE" stroke-dasharray="3,3"/>';
        }

        // Plot geospasial tiap Kab/Kota dengan normalisasi awalan Kab./Kota agar koordinat tidak menumpuk
        foreach (array_reverse($kabList, true) as $idx => $item) {
            $rawName = (string) (is_array($item) ? ($item['kabkota'] ?? 'Daerah Lain') : ($item->kabkota ?? 'Daerah Lain'));
            $normName = trim((string) preg_replace('/^(kab\.?|kabupaten|kota)\s+/iu', '', $rawName));
            $fob = (float) (is_array($item) ? ($item['fob'] ?? 0) : ($item->fob ?? 0));
            if ($normName === 'Daerah Lain' || !isset($coords[$normName])) {
                // Tempatkan "Daerah Lain" di pojok kiri bawah area peta agar terpisah bersih dari Indragiri Hilir
                [$lat, $lon] = [-0.62, 100.42];
            } else {
                [$lat, $lon] = $coords[$normName];
            }

            $px = round($mapX + 38 + (($lon - $lonMin) / ($lonMax - $lonMin)) * ($mapW - 76), 2);
            $py = round($mapY + 26 + (($latMax - $lat) / ($latMax - $latMin)) * ($mapH - 52), 2);
            $rad = round(6 + sqrt(max(0, $fob / $maxFob)) * 18, 2);
            $fill = $idx === 0 ? '#017A87' : ($idx < 3 ? '#0D425A' : '#3B82A6');

            $svg .= '<circle cx="' . $px . '" cy="' . $py . '" r="' . $rad . '" fill="' . $fill . '" fill-opacity="0.78" stroke="#FFFFFF" stroke-width="1.8"/>';
            $svg .= '<text x="' . $px . '" y="' . ($py + $rad + 9.5) . '" text-anchor="middle" font-size="7.8" font-weight="bold" fill="#0F172A">' . $this->esc($this->truncateText($normName, 16)) . '</text>';
        }

        // Panel kanan: Ringkasan Nilai per Kab/Kota
        $listX = 534;
        $listY = 16;
        $svg .= '<text x="' . $listX . '" y="' . ($listY + 12) . '" font-size="10.5" font-weight="bold" fill="#0F172A">Kontribusi Wilayah Aktif</text>';
        $ry = $listY + 32;
        foreach (array_slice($kabList, 0, 10) as $idx => $item) {
            $name = (string) (is_array($item) ? ($item['kabkota'] ?? '') : ($item->kabkota ?? ''));
            $fob = (float) (is_array($item) ? ($item['fob'] ?? 0) : ($item->fob ?? 0));
            $svg .= '<circle cx="' . ($listX + 5) . '" cy="' . ($ry - 3) . '" r="4" fill="' . ($idx === 0 ? '#017A87' : ($idx < 3 ? '#0D425A' : '#3B82A6')) . '"/>';
            $svg .= '<text x="' . ($listX + 15) . '" y="' . $ry . '" font-size="9.2" fill="#1E293B">' . ($idx + 1) . '. ' . $this->esc($this->truncateText($name, 20)) . '</text>';
            $svg .= '<text x="' . ($w - 18) . '" y="' . $ry . '" text-anchor="end" font-size="9.2" font-weight="bold" fill="#0F172A">' . $this->esc($this->fmtCompact($fob, 'currency')) . '</text>';
            $ry += 22;
        }

        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    private function svgEmptyState(string $message, int $w, int $h): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" font-family="DejaVu Sans, sans-serif">';
        $svg .= '<rect x="8" y="8" width="' . ($w - 16) . '" height="' . ($h - 16) . '" rx="10" fill="#F8FAFC" stroke="#CBD5E1" stroke-dasharray="6,4" stroke-width="1.2"/>';
        $svg .= '<text x="' . ($w / 2) . '" y="' . ($h / 2) . '" text-anchor="middle" font-size="11.5" font-weight="bold" fill="#64748B">' . $this->esc($message) . '</text>';
        $svg .= '</svg>';
        return $this->svgDataUri($svg);
    }

    private function svgDataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function truncateText(string $text, int $maxChars): string
    {
        $text = trim($text);
        if (mb_strlen($text, 'UTF-8') <= $maxChars) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $maxChars - 1, 'UTF-8')) . '…';
    }

    private function fmtAxis(float $v, string $unitMode): string
    {
        if ($v <= 0) {
            return '0';
        }
        if ($unitMode === 'weight') {
            if ($v >= 1_000_000_000) return number_format($v / 1_000_000_000, 1, ',', '.') . ' M kg';
            if ($v >= 1_000_000) return number_format($v / 1_000_000, 1, ',', '.') . ' Jt kg';
            if ($v >= 1_000) return number_format($v / 1_000, 1, ',', '.') . ' Ton';
            return number_format($v, 0, ',', '.') . ' kg';
        }
        if ($v >= 1_000_000_000) return '$ ' . number_format($v / 1_000_000_000, 2, ',', '.') . ' M';
        if ($v >= 1_000_000) return '$ ' . number_format($v / 1_000_000, 1, ',', '.') . ' Jt';
        if ($v >= 1_000) return '$ ' . number_format($v / 1_000, 1, ',', '.') . ' Rb';
        return '$ ' . number_format($v, 0, ',', '.');
    }

    private function fmtCompact(float $v, string $unitMode): string
    {
        if ($unitMode === 'weight') {
            if ($v >= 1_000_000) return number_format($v / 1_000_000, 2, ',', '.') . ' Jt kg';
            if ($v >= 1_000) return number_format($v / 1_000, 2, ',', '.') . ' Ton';
            return number_format($v, 2, ',', '.') . ' kg';
        }
        if ($v >= 1_000_000_000) return 'US$ ' . number_format($v / 1_000_000_000, 2, ',', '.') . ' M';
        if ($v >= 1_000_000) return 'US$ ' . number_format($v / 1_000_000, 2, ',', '.') . ' Jt';
        return 'US$ ' . number_format($v, 2, ',', '.');
    }

    private function fmtCurrency(float $v, string $prefix = 'US$ ', bool $signed = false): string
    {
        $abs = number_format(abs($v), 2, ',', '.');
        if ($v < 0) return '-' . $prefix . $abs;
        if ($signed && $v > 0) return '+' . $prefix . $abs;
        return $prefix . $abs;
    }

    /**
     * @param mixed $rows
     * @return array<int, mixed>
     */
    private function normalizeArray(mixed $rows): array
    {
        if ($rows instanceof \Illuminate\Support\Collection) {
            return $rows->all();
        }
        return is_array($rows) ? array_values($rows) : [];
    }

    private function loadBpsLogoDataUri(): ?string
    {
        $path = public_path('images/bps.png');
        if (!is_file($path)) {
            return null;
        }
        return 'data:image/png;base64,' . base64_encode((string) file_get_contents($path));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function buildGrowthSubtitle(array $payload): string
    {
        $pa = $payload['period_analysis'] ?? [];
        $ctocVal = $payload['summary']['ctoc'] ?? ($pa['ctoc'] ?? null);
        $ctocLbl = (string) ($pa['ctoc_comparison_label'] ?? 'C-to-C');
        if ($ctocVal !== null && is_numeric($ctocVal)) {
            $pct = ($ctocVal > 0 ? '+' : '') . number_format((float) $ctocVal, 2, ',', '.') . '%';
            return "Pertumbuhan bulanan M-to-M | C-to-C ({$ctocLbl}): {$pct}";
        }
        $reason = (string) ($pa['growth_reasons']['ctoc'] ?? 'Tidak dapat dihitung karena data periode pembanding belum lengkap.');
        return "Pertumbuhan bulanan M-to-M | C-to-C ({$ctocLbl}): — ({$reason})";
    }
}
