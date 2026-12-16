@php
    $ctx = $payload['filter_context'] ?? [];
    $totalPages = count($sections);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Ekspor Visualisasi Dashboard SIDATEX</title>
<style>
    @page { size: a4 landscape; margin: 16pt 22pt 22pt 22pt; }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        padding: 0;
        font-family: 'Open Sans', sans-serif;
        color: #0F172A;
        background: #FFFFFF;
        font-size: 9.5pt;
    }
    .page-sheet {
        page-break-before: always;
        position: relative;
        width: 100%;
    }
    .page-sheet.is-first {
        page-break-before: auto;
    }
    .pdf-header {
        border-bottom: 2pt solid #017A87;
        padding-bottom: 8pt;
        margin-bottom: 10pt;
        width: 100%;
    }
    .hdr-table {
        width: 100%;
        border-collapse: collapse;
    }
    .hdr-table td {
        vertical-align: middle;
    }
    .brand-pill {
        font-size: 8pt;
        font-weight: bold;
        color: #017A87;
        letter-spacing: 0.5pt;
        text-transform: uppercase;
    }
    .chart-title {
        font-family: 'Roboto', sans-serif;
        font-size: 15pt;
        font-weight: bold;
        color: #0F1E3D;
        margin: 2pt 0 2pt 0;
    }
    .chart-subtitle {
        font-size: 9pt;
        color: #475569;
        margin: 0;
    }
    .meta-strip {
        width: 100%;
        border-collapse: collapse;
        background: #F8FAFC;
        border: 0.8pt solid #E2E8F0;
        border-radius: 6pt;
        margin-bottom: 10pt;
    }
    .meta-strip td {
        padding: 6pt 9pt;
        font-size: 8pt;
        border-right: 0.8pt solid #E2E8F0;
        vertical-align: top;
    }
    .meta-strip td:last-child {
        border-right: none;
    }
    .meta-lbl {
        display: block;
        font-size: 7pt;
        font-weight: bold;
        text-transform: uppercase;
        color: #64748B;
        margin-bottom: 2pt;
    }
    .meta-val {
        font-weight: bold;
        color: #0F172A;
    }
    .legend-bar {
        margin-bottom: 8pt;
        font-size: 8.5pt;
        color: #334155;
    }
    .legend-item {
        display: inline-block;
        margin-right: 14pt;
    }
    .legend-dot {
        display: inline-block;
        width: 9pt;
        height: 9pt;
        border-radius: 2pt;
        vertical-align: middle;
        margin-right: 4pt;
    }
    .chart-stage {
        border: 0.8pt solid #E2E8F0;
        border-radius: 6pt;
        background: #FFFFFF;
        padding: 8pt;
        text-align: center;
    }
    .chart-stage-grid {
        width: 100%;
        border-collapse: collapse;
    }
    .chart-stage-grid td {
        vertical-align: middle;
        text-align: center;
    }
    .pdf-footer {
        margin-top: 8pt;
        padding-top: 6pt;
        border-top: 0.8pt solid #E2E8F0;
        font-size: 7.5pt;
        color: #64748B;
        width: 100%;
    }
</style>
</head>
<body>
@foreach($sections as $pageIdx => $sec)
    <div class="page-sheet {{ $pageIdx === 0 ? 'is-first' : '' }}">
        <div class="pdf-header">
            <table class="hdr-table">
                <tr>
                    <td style="width: 72%;">
                        <div class="brand-pill">SIDATEX &bull; Badan Pusat Statistik Provinsi Riau</div>
                        <div class="chart-title">{{ $sec['title'] }}</div>
                        @if(!empty($sec['subtitle']))
                            <div class="chart-subtitle">{{ $sec['subtitle'] }}</div>
                        @endif
                    </td>
                    <td style="width: 28%; text-align: right;">
                        @if(!empty($logoBpsDataUri))
                            <img src="{{ $logoBpsDataUri }}" alt="Logo BPS" style="height: 28pt; vertical-align: middle; margin-right: 6pt;">
                        @endif
                        <span style="display:inline-block; background:#E0F2FE; color:#0D425A; border:0.8pt solid #BAE6FD; padding:3pt 8pt; border-radius:4pt; font-size:8pt; font-weight:bold; vertical-align:middle;">
                            {{ $ctx['tipe_sumber_label'] ?? 'Distribusi' }}
                        </span>
                    </td>
                </tr>
            </table>
        </div>

        <table class="meta-strip">
            <tr>
                <td style="width: 22%;">
                    <span class="meta-lbl">Periode Data</span>
                    <span class="meta-val">{{ $ctx['periode_label'] ?? 'Semua Periode' }}</span>
                </td>
                <td style="width: 18%;">
                    <span class="meta-lbl">Jenis &amp; Satuan</span>
                    <span class="meta-val">{{ $ctx['jenis_label'] ?? 'Ekspor' }} ({{ $sec['unit'] ?? '-' }})</span>
                </td>
                <td style="width: 40%;">
                    <span class="meta-lbl">Filter Aktif</span>
                    <span class="meta-val">{{ $ctx['filter_summary'] ?? 'Semua Data' }}</span>
                </td>
                <td style="width: 20%;">
                    <span class="meta-lbl">Tanggal Ekspor</span>
                    <span class="meta-val">{{ $ctx['exported_at'] ?? '' }}</span>
                </td>
            </tr>
        </table>

        @if(!empty($sec['legend']))
            <div class="legend-bar">
                <strong style="color:#0F172A; margin-right:8pt;">Legenda:</strong>
                @foreach($sec['legend'] as $leg)
                    <span class="legend-item">
                        <span class="legend-dot" style="background: {{ $leg['color'] }};"></span>
                        <span>{{ $leg['label'] }}</span>
                    </span>
                @endforeach
            </div>
        @endif

        <div class="chart-stage">
            @if(!empty($sec['side_svg']))
                <table class="chart-stage-grid">
                    <tr>
                        <td style="width: 68%; padding-right: 6pt; border-right: 0.8pt solid #F1F5F9;">
                            <img src="{{ $sec['svg'] }}" style="width: 100%; max-height: 295pt;" alt="{{ $sec['title'] }}">
                        </td>
                        <td style="width: 32%; padding-left: 6pt;">
                            <img src="{{ $sec['side_svg'] }}" style="width: 100%; max-height: 295pt;" alt="Proporsi {{ $sec['title'] }}">
                        </td>
                    </tr>
                </table>
            @else
                <img src="{{ $sec['svg'] }}" style="width: 100%; max-height: 310pt;" alt="{{ $sec['title'] }}">
            @endif
        </div>

        <table class="pdf-footer">
            <tr>
                <td style="width: 75%;">
                    <strong>Sumber Data:</strong> {{ $ctx['source_label'] ?? 'SIDATEX BPS Provinsi Riau' }}
                </td>
                <td style="width: 25%; text-align: right;">
                    Halaman {{ $pageIdx + 1 }} dari {{ $totalPages }}
                </td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
