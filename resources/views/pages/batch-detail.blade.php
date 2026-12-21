@extends('layouts.app')

@section('title', 'Detail Batch #' . $batch->batch_id . ' | SIDATEX')
@section('page_breadcrumb', 'Manajemen Data')
@section('page_title', 'Detail Batch & Data Transaksi')
@section('page_context', ($tipeSumber === 'neraca' ? 'Neraca' : 'Distribusi') . ' • Batch #' . $batch->batch_id)

@push('styles')
<style>
    .bd-stack { display: flex; flex-direction: column; gap: 1.15rem; }
    .bd-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 1.25rem 1.4rem;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
    }
    .bd-meta-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
        gap: 0.85rem;
        margin-top: 1rem;
    }
    .bd-meta-item {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 0.65rem 0.85rem;
    }
    .bd-meta-item label {
        display: block;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 0.2rem;
    }
    .bd-meta-item .bd-val {
        font-size: 0.9rem;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
    }
    .bd-filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
        gap: 0.85rem;
        align-items: end;
    }
    .bd-field label {
        display: block;
        font-size: 0.76rem;
        font-weight: 700;
        color: #475569;
        margin-bottom: 0.3rem;
    }
    .bd-field input,
    .bd-field select {
        width: 100%;
        padding: 0.5rem 0.75rem;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.84rem;
        background: #ffffff;
        color: #0f172a;
    }
    .bd-table-wrap {
        overflow-x: auto;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
    }
    .bd-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.82rem;
    }
    .bd-table thead th {
        background: #0f1e3d;
        color: #ffffff;
        font-weight: 700;
        padding: 0.7rem 0.75rem;
        text-align: left;
        white-space: nowrap;
        font-size: 0.76rem;
    }
    .bd-table tbody td {
        padding: 0.65rem 0.75rem;
        border-bottom: 1px solid #f1f5f9;
        color: #1e293b;
        vertical-align: top;
    }
    .bd-table tbody tr:hover { background: #f8fafc; }
    .bd-num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .bd-center { text-align: center !important; white-space: nowrap; }
</style>
@endpush

@section('content')
@php
    $tahunInt = (int) ($batch->periode_tahun ?? 0);
    $bulanInt = (int) ($batch->periode_bulan ?? 0);
    $periodeDisplay = ($bulanInt >= 1 && $bulanInt <= 12 && $tahunInt >= 2000)
        ? sprintf('%04d-%02d', $tahunInt, $bulanInt)
        : '—';
    $isImpor = strtolower(trim((string) ($batch->jenis_data ?? ''))) === 'impor';
    $nilaiLabel = $isImpor ? 'CIF (US$)' : 'FOB (US$)';
    $statusUpper = \App\Enums\BatchStatus::normalize($batch->status ?? null);
    $exportParams = array_filter([
        'q' => request('q'),
        'kabkota_id' => request('kabkota_id'),
        'negara_id' => request('negara_id'),
        'pelabuhan_id' => request('pelabuhan_id'),
    ], fn ($v) => $v !== null && $v !== '' && $v !== 'ALL');
    $exportUrl = route('manajemen-data.export', ['batchId' => $batch->batch_id])
        . (!empty($exportParams) ? ('?' . http_build_query($exportParams)) : '');
@endphp

<div class="bd-stack">
    <div class="bd-card" style="border-top: 3px solid {{ $tipeSumber === 'neraca' ? '#f79039' : '#017a87' }};">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.85rem;">
            <div>
                <a href="{{ route('manajemen-data') }}" class="sdx-btn sdx-btn-outline sdx-btn-sm" style="margin-bottom: 0.65rem;" data-sdx-nav-loading>
                    &larr; Kembali ke Manajemen Data
                </a>
                <h1 style="margin: 0; font-family: var(--sdx-font-display, 'Roboto', sans-serif); font-size: 1.28rem; font-weight: 800; color: #0f1e3d;">{{ $batch->nama_file }}</h1>
                <p style="margin: 0.25rem 0 0 0; font-size: 0.83rem; color: #64748b;">
                    Batch #{{ $batch->batch_id }} &bull; Metodologi {{ $tipeSumber === 'neraca' ? 'Neraca (PROVORIG/KPPBC)' : 'Distribusi (POD/KDPROV)' }}
                </p>
            </div>
            <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                @if($canExport)
                    <button
                        type="button"
                        id="btnExportBatchDetailExcel"
                        class="sdx-btn-export-excel"
                        data-export-url="{{ $exportUrl }}"
                    >
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Excel Transaksi Batch</span>
                    </button>
                @else
                    <span class="sdx-badge is-warning">Status {{ $statusUpper }} — Akses Ekspor Dibatasi</span>
                @endif
            </div>
        </div>

        <div class="bd-meta-grid">
            <div class="bd-meta-item">
                <label>Jenis Data &amp; Metodologi</label>
                <div class="bd-val">{{ $batch->jenis_data }} ({{ ucfirst($tipeSumber) }})</div>
            </div>
            <div class="bd-meta-item">
                <label>Periode Data</label>
                <div class="bd-val">{{ $periodeDisplay }}</div>
            </div>
            <div class="bd-meta-item">
                <label>Status Data</label>
                <div class="bd-val">{{ $statusUpper }}</div>
            </div>
            <div class="bd-meta-item">
                <label>Pengunggah &amp; Waktu Upload</label>
                <div class="bd-val">{{ $batch->uploader_name ?? 'Administrator' }} &bull; {{ \Carbon\Carbon::parse($batch->created_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
            </div>
            <div class="bd-meta-item">
                <label>Transaksi Terfilter</label>
                <div class="bd-val" style="color: #0284c7;">{{ number_format((int) ($summary->total_rows ?? 0), 0, ',', '.') }} baris</div>
            </div>
            <div class="bd-meta-item">
                <label>Total {{ $nilaiLabel }} / Netto</label>
                <div class="bd-val" style="color: #065f46;">US$ {{ number_format((float) ($summary->total_nilai ?? 0), 2, ',', '.') }} &bull; {{ number_format((float) ($summary->total_berat ?? 0), 2, ',', '.') }} kg</div>
            </div>
        </div>
    </div>

    <div class="bd-card">
        <form method="GET" action="{{ route('manajemen-data.show', $batch->batch_id) }}" class="bd-filter-grid" data-sdx-loading data-sdx-loading-title="Menyaring Transaksi Batch..." data-sdx-loading-desc="Mengambil rincian baris transaksi yang sesuai filter.">
            <div class="bd-field">
                <label for="bd_q">Cari Transaksi (HS / Uraian / Negara / Pelabuhan)</label>
                <input type="text" id="bd_q" name="q" value="{{ request('q') }}" placeholder="Ketik kode HS, komoditas, negara, KPPBC...">
            </div>
            <div class="bd-field">
                <label for="bd_kabkota">Kabupaten / Kota</label>
                <select id="bd_kabkota" name="kabkota_id">
                    <option value="ALL">-- Semua Kab/Kota --</option>
                    @foreach($kabkotas as $kb)
                        <option value="{{ $kb->kabkota_id }}" {{ (string) request('kabkota_id') === (string) $kb->kabkota_id ? 'selected' : '' }}>{{ $kb->nama_kabkota }}</option>
                    @endforeach
                </select>
            </div>
            <div class="bd-field">
                <label for="bd_negara">Negara Mitra</label>
                <select id="bd_negara" name="negara_id">
                    <option value="ALL">-- Semua Negara --</option>
                    @foreach($negaras as $neg)
                        <option value="{{ $neg->negara_id }}" {{ (string) request('negara_id') === (string) $neg->negara_id ? 'selected' : '' }}>{{ $neg->kode_negara }} - {{ $neg->nama_negara }}</option>
                    @endforeach
                </select>
            </div>
            <div class="bd-field">
                <label for="bd_pelabuhan">Pelabuhan</label>
                <select id="bd_pelabuhan" name="pelabuhan_id">
                    <option value="ALL">-- Semua Pelabuhan --</option>
                    @foreach($pelabuhans as $pel)
                        <option value="{{ $pel->pelabuhan_id }}" {{ (string) request('pelabuhan_id') === (string) $pel->pelabuhan_id ? 'selected' : '' }}>{{ $pel->nama_pelabuhan }}</option>
                    @endforeach
                </select>
            </div>
            <div class="bd-field">
                <label for="bd_per_page">Baris per Halaman</label>
                <select id="bd_per_page" name="per_page">
                    @foreach([15, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" {{ (int) request('per_page', 15) === $pp ? 'selected' : '' }}>{{ $pp }} baris</option>
                    @endforeach
                </select>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <a href="{{ route('manajemen-data.show', $batch->batch_id) }}" class="sdx-btn sdx-btn-secondary sdx-btn-sm">Reset</a>
                <button type="submit" class="sdx-btn sdx-btn-primary sdx-btn-sm">Terapkan</button>
            </div>
        </form>
    </div>

    <div class="bd-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem; flex-wrap: wrap; gap: 0.5rem;">
            <div style="font-size: 0.85rem; color: #475569;">
                Menampilkan transaksi sesuai filter aktif. Tombol <strong>Export Excel Transaksi Batch</strong> akan mengekspor seluruh {{ number_format((int) ($summary->total_rows ?? 0), 0, ',', '.') }} baris terfilter.
            </div>
        </div>

        <div class="bd-table-wrap" tabindex="0">
            <table class="bd-table" id="batchDetailTransactionsTable">
                <thead>
                    <tr>
                        <th class="bd-center">No</th>
                        <th class="bd-center">Periode</th>
                        <th class="bd-center">Jenis</th>
                        <th>Kode HS</th>
                        <th>Uraian Komoditas</th>
                        @if($tipeSumber === 'neraca')
                            <th class="bd-center">Mapping</th>
                        @else
                            <th class="bd-center">Provorig</th>
                        @endif
                        <th>Negara Mitra</th>
                        <th>Kab/Kota &amp; Provinsi</th>
                        @if($tipeSumber === 'neraca')
                            <th>KPPBC</th>
                        @endif
                        <th>Pelabuhan</th>
                        <th class="bd-num">Netto (kg)</th>
                        <th class="bd-num">{{ $nilaiLabel }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $idx => $tx)
                        @php $rowNo = ($transactions->firstItem() ?? 1) + $idx; @endphp
                        <tr>
                            <td class="bd-center">{{ $rowNo }}</td>
                            <td class="bd-center">{{ sprintf('%02d', (int) $tx->bulan) }}/{{ sprintf('%04d', (int) $tx->tahun) }}</td>
                            <td class="bd-center">{{ $tx->jenis_transaksi }}</td>
                            <td style="font-family: var(--sdx-font-mono, 'Roboto Mono', monospace); font-weight: 700;">{{ $tx->hs_code ?? '—' }}</td>
                            <td style="min-width: 210px;">{{ $tx->hs_desc ?? '—' }}</td>
                            @if($tipeSumber === 'neraca')
                                <td class="bd-center">{{ strtoupper((string) ($tx->mapping_status ?? 'mapped')) }}</td>
                            @else
                                <td class="bd-center">{{ $tx->provorig ?? '—' }}</td>
                            @endif
                            <td>{{ $tx->kode_negara ? ($tx->kode_negara . ' - ' . $tx->nama_negara) : ($tx->nama_negara ?? '—') }}</td>
                            <td>{{ trim(($tx->nama_kabkota ? $tx->nama_kabkota . ', ' : '') . ($tx->nama_provinsi ?? ''), ', ') ?: '—' }}</td>
                            @if($tipeSumber === 'neraca')
                                <td>{{ trim(($tx->kode_kppbc ? $tx->kode_kppbc . ' - ' : '') . ($tx->nama_kppbc ?? ''), ' -') ?: '—' }}</td>
                            @endif
                            <td>{{ $tx->nama_pelabuhan ?? '—' }}</td>
                            <td class="bd-num">{{ number_format((float) $tx->berat, 3, ',', '.') }}</td>
                            <td class="bd-num" style="font-weight: 700; color: #0284c7;">{{ number_format((float) $tx->nilai, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $tipeSumber === 'neraca' ? 12 : 11 }}" style="text-align: center; padding: 2rem; color: #64748b;">
                                Tidak ada data transaksi yang sesuai dengan pencarian atau filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1rem; flex-wrap: wrap; gap: 0.75rem;">
            <div style="font-size: 0.82rem; color: #64748b;">
                @if($transactions->total() > 0)
                    Menampilkan <strong>{{ $transactions->firstItem() }}</strong> &ndash; <strong>{{ $transactions->lastItem() }}</strong> dari total <strong>{{ number_format($transactions->total(), 0, ',', '.') }}</strong> transaksi
                @else
                    Menampilkan 0 transaksi
                @endif
            </div>
            <div>
                {{ $transactions->links('partials.pagination') }}
            </div>
        </div>
    </div>
</div>

@if($canExport)
@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnExportBatchDetailExcel');
    if (btn) {
        btn.addEventListener('click', function () {
            const url = btn.getAttribute('data-export-url');
            if (url) {
                window.SidatexUI?.downloadFile(url, btn, {
                    loadingText: 'Menyiapkan Excel...',
                    successMessage: 'Seluruh transaksi batch sesuai filter berhasil diunduh.'
                });
            }
        });
    }
});
</script>
@endpush
@endif
@endsection
