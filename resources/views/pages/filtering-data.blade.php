@extends('layouts.app')

@section('title', 'Penyaringan Data | SIDATEX BPS Riau')
@section('page_breadcrumb', 'Analisis & Eksplorasi')
@section('page_title', 'Filtering & Penelusuran Data')
@section('page_context', 'Query Transaksi Granular')

@push('styles')
<style>
    .main-content-inner {
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }
    .filtering-wrapper {
        min-height: calc(100vh - 120px);
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: clip;
        font-family: inherit;
    }
    .page-heading {
        background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        padding: 1.35rem 1.75rem;
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(15, 30, 61, 0.04);
        margin-bottom: 1.5rem;
        border: 1px solid #e2e8f0;
        border-top: 3px solid #1d4ed8;
    }
    .page-heading h1 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.38rem;
        font-weight: 800;
        color: #0f1e3d;
        margin: 0.25rem 0 0 0;
        border-left: 4px solid #1d4ed8;
        padding-left: 1rem;
    }
    .eyebrow {
        color: #1d4ed8;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        padding-left: 1rem;
    }
    .page-heading p {
        margin: 0.25rem 0 0 1rem;
        font-size: 0.85rem;
        color: #64748b;
    }
    .filter-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        padding: 1.35rem 1.5rem;
        margin-bottom: 1.5rem;
    }
    .filter-grid-4x2 {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 1rem 1.25rem;
    }
    @media (max-width: 1024px) {
        .filter-grid-4x2 {
            grid-template-columns: repeat(2, 1fr);
        }
    }
    @media (max-width: 640px) {
        .filter-grid-4x2 {
            grid-template-columns: 1fr;
        }
    }
    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        width: 100%;
    }
    .form-group label {
        font-size: 0.76rem;
        font-weight: 700;
        color: #334155;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        white-space: nowrap;
    }
    .form-group select, .form-group input {
        height: 38px;
        min-height: 38px;
        width: 100%;
        padding: 0 0.75rem;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        font-size: 0.85rem;
        color: #1e293b;
        background: #ffffff;
        outline: none;
        transition: border-color 0.15s, box-shadow 0.15s;
    }
    .form-group select:focus, .form-group input:focus {
        border-color: #0066cc;
        box-shadow: 0 0 0 2px rgba(0, 102, 204, 0.15);
    }
    .filter-action-row {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 0.75rem;
        margin-top: 1.25rem;
        padding-top: 1rem;
        border-top: 1px solid #f1f5f9;
    }
    .btn-apply {
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        color: white;
        border: none;
        padding: 0 1.5rem;
        height: 38px;
        min-height: 38px;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        transition: all 0.15s ease;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.22);
    }
    .btn-apply:hover { background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%); transform: translateY(-1px); }
    .btn-reset {
        background: #ffffff;
        color: #475569;
        border: 1px solid #cbd5e1;
        padding: 0 1.25rem;
        height: 38px;
        min-height: 38px;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        transition: all 0.15s ease;
    }
    .btn-reset:hover { background: #f1f5f9; border-color: #94a3b8; color: #0f172a; }

    .methodology-pills {
        display: inline-flex;
        background: #f1f5f9;
        padding: 3px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        gap: 3px;
    }
    .methodology-pill-btn {
        padding: 5px 12px;
        font-size: 0.8rem;
        font-weight: 600;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        background: transparent;
        color: #475569;
        transition: all 0.15s ease;
    }
    .methodology-pill-btn:hover:not(.active) {
        background: #e2e8f0;
        color: #1e293b;
    }
    .methodology-pill-btn.active {
        background: #1d4ed8;
        color: #ffffff;
        box-shadow: 0 1px 3px rgba(29, 78, 216, 0.28);
    }
    .btn-table-action {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0066cc;
    }
    .btn-table-action:hover {
        background: #0066cc;
        color: #ffffff;
        border-color: #0066cc;
    }
    
    .summary-bar {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        border-left: 4px solid #16a34a;
        padding: 1rem 1.35rem;
        border-radius: 10px;
        margin-bottom: 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
    }
    .table-container {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        padding: 1.25rem 1.35rem 1.4rem;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: clip;
    }
    .filtering-table-scroll {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        border-radius: 10px;
    }
    .filtering-table-scroll:focus-visible {
        outline: 2px solid #1d4ed8;
        outline-offset: 2px;
    }
    .filtering-table-state {
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
        text-align: center;
        padding: 2rem 1rem;
        margin-top: 0.75rem;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 10px;
        color: #64748b;
        font-size: 0.88rem;
        line-height: 1.5;
    }
    .filtering-table-state.is-error {
        background: #fef2f2;
        border-color: #fecaca;
        color: #dc2626;
    }
    .data-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        text-align: left;
        font-variant-numeric: tabular-nums;
    }
    .data-table th {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #0f1e3d;
        padding: 0.7rem 0.72rem;
        font-size: 0.72rem;
        font-weight: 700;
        color: #f8fafc;
        text-transform: uppercase;
        letter-spacing: 0.035em;
        border-bottom: 2px solid #0284c7;
        white-space: nowrap;
    }
    .data-table th:first-child { border-top-left-radius: 8px; }
    .data-table th:last-child { border-top-right-radius: 8px; }
    .data-table td {
        background: #ffffff;
        padding: 0.68rem 0.72rem;
        font-size: 0.82rem;
        color: #1e293b;
        vertical-align: middle;
        white-space: nowrap;
        border-bottom: 1px solid #f1f5f9;
        transition: background-color 0.12s;
    }
    @media (max-width: 640px) {
        .table-container {
            padding: 0.95rem 0.9rem 1.15rem;
        }
        .filtering-table-state {
            padding: 1.5rem 0.85rem;
            font-size: 0.84rem;
        }
    }
    .data-table tbody tr:nth-child(even) td {
        background: #f8fafc;
    }
    .data-table tbody tr:hover td {
        background: #eff6ff;
    }
    .badge-status {
        font-size: 0.74rem;
        padding: 0.2rem 0.55rem;
        border-radius: 9999px;
        font-weight: 700;
    }
    .badge-rilis { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    .badge-private { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }

    .btn-detail-link {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 4px;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 0.75rem;
        font-weight: 600;
        border: 1px solid #bfdbfe;
        cursor: pointer;
        margin-left: 6px;
        vertical-align: middle;
        transition: all 0.15s;
    }
    .btn-detail-link:hover {
        background: #2563eb;
        color: #ffffff;
    }

    /* Modal Detail Komoditas */
    .commodity-modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(4px);
        z-index: 9999;
        align-items: center;
        justify-content: center;
    }
    .commodity-modal-card {
        background: #ffffff;
        border-radius: 14px;
        width: 90%;
        max-width: 520px;
        padding: 1.5rem 1.75rem;
        box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
    }

    /* Numbered Pagination Buttons */
    .btn-page-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 32px;
        height: 32px;
        padding: 0 6px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s;
    }
    .btn-page-num:hover:not(:disabled) {
        background: #f1f5f9;
        color: #0284c7;
    }
    .btn-page-num.active {
        background: #2563eb;
        border-color: #2563eb;
        color: #ffffff;
    }
    .btn-page-num:disabled {
        color: #94a3b8;
        background: #f8fafc;
        cursor: not-allowed;
    }
</style>
@endpush

@section('content')
<div class="filtering-wrapper">
    <section class="page-heading">
        <span class="eyebrow">BPS PROVINSI RIAU</span>
        <h1>Filtering &amp; Penelusuran Data</h1>
        <p>Eksplorasi transaksi ekspor dan impor berdasarkan komoditas, negara mitra, pelabuhan, dan periode waktu.</p>
        @if(!empty($initialFilters['from_dashboard']))
            <div id="fromDashboardContextNotice" style="margin: 0.75rem 0 0 1rem; display: inline-flex; align-items: center; gap: 0.45rem; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; border-radius: 999px; padding: 0.28rem 0.85rem; font-size: 0.76rem; font-weight: 700;">
                <span style="width: 7px; height: 7px; border-radius: 999px; background: #1d4ed8;"></span>
                <span>Filter awal diterapkan dari Dashboard — perubahan filter di halaman ini hanya berlaku untuk tab ini.</span>
            </div>
        @endif
    </section>

    <!-- Filter Card -->
    <div class="filter-card">
        <form id="filterForm">
            <input type="hidden" name="tipe_sumber" id="filterTipeSumber" value="{{ $initialFilters['tipe_sumber'] ?? 'distribusi' }}">

            <!-- Header Filter: Switcher Metodologi & Data per Halaman -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; padding-bottom: 1rem; border-bottom: 1px solid #f1f5f9; flex-wrap: wrap; gap: 1rem;">
                <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                    <span style="font-size: 0.76rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.03em;">Metodologi Cakupan:</span>
                    <div class="methodology-pills" id="methodologyPills">
                        <button type="button" class="methodology-pill-btn {{ ($initialFilters['tipe_sumber'] ?? 'distribusi') === 'distribusi' ? 'active' : '' }}" data-tipe="distribusi">
                            Distribusi (Pelabuhan Riau)
                        </button>
                        <button type="button" class="methodology-pill-btn {{ ($initialFilters['tipe_sumber'] ?? 'distribusi') === 'neraca' ? 'active' : '' }}" data-tipe="neraca">
                            Neraca (Asal Barang Riau)
                        </button>
                    </div>
                </div>

                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <label for="filterPerPage" style="font-size: 0.76rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.03em;">Data per Halaman:</label>
                    <select name="per_page" id="filterPerPage" style="height: 36px; padding: 0 0.75rem; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.85rem; color: #1e293b; background: #ffffff;">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" {{ ($initialFilters['per_page'] ?? 10) === $pp ? 'selected' : '' }}>{{ $pp }} data</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Filter Grid Konsisten dengan Dashboard -->
            <div class="filter-grid-4x2">
                <div class="form-group">
                    <label for="filterPeriodeMode">Periode Analisis</label>
                    <select name="periode_mode" id="filterPeriodeMode">
                        <option value="bulanan" {{ ($initialFilters['periode_mode'] ?? 'bulanan') === 'bulanan' ? 'selected' : '' }}>Bulanan</option>
                        <option value="triwulanan" {{ ($initialFilters['periode_mode'] ?? 'bulanan') === 'triwulanan' ? 'selected' : '' }}>Triwulanan</option>
                        <option value="tahunan" {{ ($initialFilters['periode_mode'] ?? 'bulanan') === 'tahunan' ? 'selected' : '' }}>Tahunan</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterTahun">Tahun</label>
                    <select name="tahun" id="filterTahun">
                        <option value="ALL" {{ ($initialFilters['tahun'] ?? '') === 'ALL' ? 'selected' : '' }}>Semua Tahun</option>
                        @foreach($availableYears as $yr)
                            <option value="{{ $yr }}" {{ (string) ($initialFilters['tahun'] ?? '') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterBulan">Bulan</label>
                    <select name="bulan" id="filterBulan">
                        <option value="">Semua Bulan</option>
                        @php
                            $bulanNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
                        @endphp
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ (string) ($initialFilters['bulan'] ?? '') === (string) $m ? 'selected' : '' }}>{{ $bulanNames[$m] }}</option>
                        @endfor
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterTriwulan">Triwulan</label>
                    <select name="triwulan" id="filterTriwulan">
                        <option value="">Semua Triwulan</option>
                        <option value="1" {{ (string) ($initialFilters['triwulan'] ?? '') === '1' ? 'selected' : '' }}>Triwulan I (Jan-Mar)</option>
                        <option value="2" {{ (string) ($initialFilters['triwulan'] ?? '') === '2' ? 'selected' : '' }}>Triwulan II (Apr-Jun)</option>
                        <option value="3" {{ (string) ($initialFilters['triwulan'] ?? '') === '3' ? 'selected' : '' }}>Triwulan III (Jul-Sep)</option>
                        <option value="4" {{ (string) ($initialFilters['triwulan'] ?? '') === '4' ? 'selected' : '' }}>Triwulan IV (Okt-Des)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterJenis">Jenis Data</label>
                    <select name="jenis_transaksi" id="filterJenis">
                        <option value="" {{ ($initialFilters['jenis_transaksi'] ?? '') === '' ? 'selected' : '' }}>Semua (Ekspor &amp; Impor)</option>
                        <option value="Ekspor" {{ ($initialFilters['jenis_transaksi'] ?? '') === 'Ekspor' ? 'selected' : '' }}>Ekspor (FOB)</option>
                        <option value="Impor" {{ ($initialFilters['jenis_transaksi'] ?? '') === 'Impor' ? 'selected' : '' }}>Impor (CIF)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterMigas">Kategori</label>
                    <select name="migas" id="filterMigas">
                        <option value="ALL" {{ ($initialFilters['migas'] ?? 'ALL') === 'ALL' ? 'selected' : '' }}>Semua Kategori</option>
                        @foreach($migasOptions as $mOpt)
                            <option value="{{ $mOpt }}" {{ ($initialFilters['migas'] ?? 'ALL') === $mOpt ? 'selected' : '' }}>{{ $mOpt }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group" id="filterItemKabkota" @if($kabkotas->isEmpty()) style="display: none;" @endif>
                    <label for="filterKabkota">Kabupaten / Kota Riau</label>
                    <select name="kabkota_id" id="filterKabkota">
                        <option value="ALL">Semua Wilayah</option>
                        @foreach($kabkotas as $kab)
                            <option value="{{ $kab->kabkota_id }}" {{ (string) ($initialFilters['kabkota_id'] ?? 'ALL') === (string) $kab->kabkota_id ? 'selected' : '' }}>{{ $kab->nama_kabkota }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterHs2">Komoditas (Golongan HS)</label>
                    <select name="hs2" id="filterHs2">
                        <option value="ALL">Semua Komoditas</option>
                        @foreach($hs_codes as $h)
                            <option value="{{ $h->hs2 }}" {{ (string) ($initialFilters['hs2'] ?? 'ALL') === (string) $h->hs2 ? 'selected' : '' }}>HS {{ $h->hs2 }} &mdash; {{ \Illuminate\Support\Str::limit($h->hs2_desc, 26) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterNegara">Negara Tujuan / Asal</label>
                    <select name="negara_id" id="filterNegara">
                        <option value="ALL">Semua Negara</option>
                        @foreach($negaras as $neg)
                            <option value="{{ $neg->negara_id }}" {{ (string) ($initialFilters['negara_id'] ?? 'ALL') === (string) $neg->negara_id ? 'selected' : '' }}>{{ $neg->kode_negara }} - {{ $neg->nama_negara }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="filterPelabuhan">Pelabuhan</label>
                    <select name="pelabuhan_id" id="filterPelabuhan">
                        <option value="ALL">Semua Pelabuhan</option>
                        @foreach($pelabahans as $pel)
                            <option value="{{ $pel->pelabuhan_id }}" {{ (string) ($initialFilters['pelabuhan_id'] ?? 'ALL') === (string) $pel->pelabuhan_id ? 'selected' : '' }}>{{ $pel->nama_pelabuhan }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="filter-action-row">
                <button type="button" class="btn-reset" id="btnFilterReset">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                    Reset Filter
                </button>
                <button type="submit" class="btn-apply" id="btnFilterSubmit">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Summary Bar -->
    <div class="summary-bar" id="summaryBar">
        <div>
            <span style="color: #166534; font-weight: 700; font-size: 0.95rem;">Ringkasan Hasil Penelusuran</span>
            <div style="color: #4b5563; font-size: 0.85rem;" id="summaryText">Memuat ringkasan data...</div>
        </div>
        <div style="display: flex; gap: 1.25rem; align-items: center; flex-wrap: wrap;">
            <div>
                <small style="color: #4b5563; font-weight: 600;">Total Nilai</small>
                <div style="font-size: 1.15rem; font-weight: 800; color: #15803d;" id="sumFob">US$ 0,00</div>
            </div>
            <div>
                <small style="color: #4b5563; font-weight: 600;">Total Berat Netto</small>
                <div style="font-size: 1.15rem; font-weight: 800; color: #15803d;" id="sumNetto">0,00 Ton</div>
            </div>
        </div>
    </div>

    <!-- Data Table Container -->
    <div class="table-container">
        <div class="filtering-table-scroll" role="region" aria-label="Tabel Hasil Penelusuran Transaksi" tabindex="0">
            <table class="data-table" id="filteringDataTable">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">No</th>
                        <th data-sdx-server-sort="periode" data-sdx-sort-active="desc" data-sdx-default-dir="desc">Periode</th>
                        <th data-sdx-server-sort="jenis">Jenis</th>
                        <th data-sdx-server-sort="hs_code">Kode HS</th>
                        <th data-sdx-server-sort="komoditas" style="max-width: 210px;">Uraian Komoditas</th>
                        <th data-sdx-server-sort="negara">Negara Mitra</th>
                        <th data-sdx-server-sort="pelabuhan">Pelabuhan</th>
                        <th data-sdx-server-sort="berat" data-sdx-default-dir="desc">Berat Netto (Kg)</th>
                        <th data-sdx-server-sort="nilai" data-sdx-default-dir="desc">Nilai (US$)</th>
                        <th data-sdx-server-sort="status">Status Batch</th>
                        <th style="width: 90px; text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tableBody"></tbody>
            </table>
        </div>

        <div class="filtering-table-state" id="filteringTableStateBox" role="status" aria-live="polite">
            Silakan tekan <strong>Terapkan Filter</strong> untuk menampilkan data transaksi.
        </div>

        <!-- Numbered Pagination Controls SiPantau Style -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem; flex-wrap: wrap; gap: 1rem;" id="paginationContainer">
            <span style="font-size: 0.82rem; color: #64748b;" id="pageInfo">Menampilkan 0 data</span>
            <div style="display: flex; gap: 0.35rem; align-items: center;" id="pageButtons"></div>
        </div>
    </div>
</div>

<!-- Modal Detail Metadata Transaksi Lengkap -->
<dialog id="modalCommodityDetail" class="sdx-dialog" closedby="any" aria-labelledby="modalCommodityTitle">
    <div class="sdx-dialog-panel" style="max-width: 620px; width: 94vw; padding: 1.5rem 1.75rem;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.25rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.85rem;">
            <div>
                <h3 id="modalCommodityTitle" style="margin: 0; font-size: 1.15rem; color: #0f1e3d; font-weight: 800; display: flex; align-items: center; gap: 8px;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#1d4ed8" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                    Detail Metadata Transaksi
                </h3>
                <span id="detailHsCodeBadge" style="display: inline-block; font-size: 0.8rem; font-weight: 700; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 2px 9px; border-radius: 6px; margin-top: 6px;"></span>
            </div>
            <button type="button" data-action="close-commodity-detail" aria-label="Tutup modal detail" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.25rem; cursor: pointer; color: #64748b; line-height: 1;">&times;</button>
        </div>

        <!-- Grid Metadata Transaksi -->
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.75rem; margin-bottom: 1rem;">
            <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Periode &amp; Jenis:</label>
                <div style="font-size: 0.88rem; font-weight: 700; color: #0f172a;" id="detailPeriodeJenis">—</div>
            </div>
            <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Status Batch:</label>
                <div style="font-size: 0.88rem; font-weight: 700;" id="detailStatus">—</div>
            </div>
            <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Negara Mitra:</label>
                <div style="font-size: 0.88rem; font-weight: 600; color: #1e293b;" id="detailNegara">—</div>
            </div>
            <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Pelabuhan:</label>
                <div style="font-size: 0.88rem; font-weight: 600; color: #1e293b;" id="detailPelabuhan">—</div>
            </div>
            <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Berat Netto:</label>
                <div style="font-size: 0.88rem; font-weight: 700; color: #0284c7;" id="detailBerat">—</div>
            </div>
            <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Nilai Perdagangan:</label>
                <div style="font-size: 0.88rem; font-weight: 800; color: #15803d;" id="detailNilai">—</div>
            </div>
        </div>

        <div style="background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 1rem;">
            <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Batch Sumber:</label>
            <div style="font-size: 0.84rem; color: #334155;" id="detailBatch">—</div>
        </div>

        <div style="margin-bottom: 0.85rem;">
            <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 0.25rem;">Golongan HS 2-Digit:</label>
            <div id="detailHsChapter" style="font-size: 0.85rem; font-weight: 600; color: #1e293b; background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0;"></div>
        </div>

        <div style="margin-bottom: 1.25rem;">
            <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 0.25rem;">Uraian Lengkap Master BPS:</label>
            <div id="detailHsFullDesc" style="font-size: 0.88rem; color: #334155; background: #f8fafc; padding: 0.75rem; border-radius: 8px; border: 1px solid #e2e8f0; line-height: 1.5; max-height: 160px; overflow-y: auto;"></div>
        </div>

        <div style="display: flex; justify-content: flex-end;">
            <button type="button" data-action="close-commodity-detail" class="sdx-btn sdx-btn-secondary">Tutup</button>
        </div>
    </div>
</dialog>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('filterForm');
    const filteringTable = document.getElementById('filteringDataTable');
    const filterOptionsBySource = @json($filterOptionsBySource ?? []);
    const defaultTahun = @json((string) (!empty($availableYears) ? $availableYears[0] : 'ALL'));
    const initialFilters = @json($initialFilters ?? []);
    let currentPage = 1;
    let currentTransactions = [];
    let currentSortBy = 'periode';
    let currentSortDir = 'desc';

    function populateSelectOptions(selectEl, defaultLabel, defaultValue, items, valueKey, labelBuilder, currentVal) {
        if (!selectEl) return;
        const prev = currentVal !== undefined ? String(currentVal) : String(selectEl.value || defaultValue);
        selectEl.innerHTML = '';
        const optDef = document.createElement('option');
        optDef.value = defaultValue;
        optDef.textContent = defaultLabel;
        selectEl.appendChild(optDef);

        let matched = false;
        (items || []).forEach(row => {
            const val = String(row[valueKey] ?? '');
            if (!val) return;
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = labelBuilder(row);
            if (val === prev) {
                opt.selected = true;
                matched = true;
            }
            selectEl.appendChild(opt);
        });
        selectEl.value = matched ? prev : defaultValue;
    }

    function syncSourceFilterOptions(tipe, preserveSelections = true) {
        const opts = filterOptionsBySource[tipe] || null;
        if (!opts) return;

        const yearEl = document.getElementById('filterTahun');
        const activeJenis = document.getElementById('filterJenis')?.value || '';
        const sourceYears = (opts.years_by_jenis && (activeJenis === 'Ekspor' || activeJenis === 'Impor') && Array.isArray(opts.years_by_jenis[activeJenis]))
            ? opts.years_by_jenis[activeJenis]
            : (Array.isArray(opts.years) ? opts.years : []);
        if (yearEl) {
            const curYear = preserveSelections ? yearEl.value : defaultTahun;
            yearEl.innerHTML = '';
            const allOpt = document.createElement('option');
            allOpt.value = 'ALL';
            allOpt.textContent = 'Semua Tahun';
            yearEl.appendChild(allOpt);
            let foundYear = (curYear === 'ALL');
            sourceYears.forEach(y => {
                const o = document.createElement('option');
                o.value = String(y);
                o.textContent = String(y);
                if (String(y) === String(curYear)) foundYear = true;
                yearEl.appendChild(o);
            });
            yearEl.value = foundYear ? String(curYear) : (sourceYears.length > 0 ? String(sourceYears[0]) : 'ALL');
        }

        const migasEl = document.getElementById('filterMigas');
        if (migasEl && Array.isArray(opts.migas_options)) {
            const curMigas = preserveSelections ? migasEl.value : 'ALL';
            migasEl.innerHTML = '';
            const mAll = document.createElement('option');
            mAll.value = 'ALL';
            mAll.textContent = 'Semua Kategori';
            migasEl.appendChild(mAll);
            let foundM = false;
            opts.migas_options.forEach(m => {
                const o = document.createElement('option');
                o.value = m;
                o.textContent = m;
                if (m === curMigas) foundM = true;
                migasEl.appendChild(o);
            });
            migasEl.value = foundM ? curMigas : 'ALL';
        }

        const kabWrap = document.getElementById('filterItemKabkota');
        const kabEl = document.getElementById('filterKabkota');
        const kabSource = (opts.kabkotas_by_jenis && (activeJenis === 'Ekspor' || activeJenis === 'Impor'))
            ? opts.kabkotas_by_jenis[activeJenis]
            : opts.kabkotas;
        const kabList = Array.isArray(kabSource) ? kabSource : [];
        if (kabWrap && kabEl) {
            if (kabList.length === 0) {
                kabWrap.style.display = 'none';
                kabEl.value = 'ALL';
                kabEl.disabled = true;
            } else {
                kabWrap.style.display = '';
                kabEl.disabled = false;
                populateSelectOptions(
                    kabEl,
                    'Semua Wilayah',
                    'ALL',
                    kabList,
                    'kabkota_id',
                    (r) => r.nama_kabkota,
                    preserveSelections ? undefined : 'ALL'
                );
            }
        }

        populateSelectOptions(
            document.getElementById('filterHs2'),
            'Semua Komoditas',
            'ALL',
            opts.komoditis || [],
            'hs2',
            (r) => {
                const desc = String(r.hs2_desc || '');
                const shortDesc = desc.length > 26 ? desc.slice(0, 24) + '...' : desc;
                return `HS ${r.hs2} — ${shortDesc}`;
            },
            preserveSelections ? undefined : 'ALL'
        );

        populateSelectOptions(
            document.getElementById('filterNegara'),
            'Semua Negara',
            'ALL',
            opts.negaras || [],
            'negara_id',
            (r) => `${r.kode_negara ? r.kode_negara + ' - ' : ''}${r.nama_negara}`,
            preserveSelections ? undefined : 'ALL'
        );

        populateSelectOptions(
            document.getElementById('filterPelabuhan'),
            'Semua Pelabuhan',
            'ALL',
            opts.pelabuhans || [],
            'pelabuhan_id',
            (r) => r.nama_pelabuhan,
            preserveSelections ? undefined : 'ALL'
        );
    }

    function syncPeriodeModeControls() {
        const modeEl = document.getElementById('filterPeriodeMode');
        const bulanEl = document.getElementById('filterBulan');
        const twEl = document.getElementById('filterTriwulan');
        if (!modeEl) return;

        const mode = modeEl.value || 'bulanan';
        if (mode === 'triwulanan') {
            if (bulanEl) {
                bulanEl.value = '';
                bulanEl.disabled = true;
            }
            if (twEl) twEl.disabled = false;
        } else if (mode === 'tahunan') {
            if (bulanEl) {
                bulanEl.value = '';
                bulanEl.disabled = true;
            }
            if (twEl) {
                twEl.value = '';
                twEl.disabled = true;
            }
        } else {
            if (bulanEl) bulanEl.disabled = false;
            if (twEl) twEl.disabled = false;
        }
    }

    function syncFilteringSortHeaders() {
        if (!filteringTable) return;
        filteringTable.querySelectorAll('th[data-sdx-server-sort]').forEach(th => {
            const key = th.getAttribute('data-sdx-server-sort');
            th.setAttribute('data-sdx-sort-active', key === currentSortBy ? currentSortDir : 'none');
        });
        window.SidatexUI?.syncSortHeaderIcons(filteringTable);
    }

    if (filteringTable) {
        filteringTable.querySelectorAll('th[data-sdx-server-sort]').forEach(th => {
            const triggerSort = () => {
                const key = th.getAttribute('data-sdx-server-sort');
                if (!key) return;
                if (currentSortBy === key) {
                    currentSortDir = currentSortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    currentSortBy = key;
                    currentSortDir = th.getAttribute('data-sdx-default-dir') || 'asc';
                }
                syncFilteringSortHeaders();
                loadData(1);
            };
            th.addEventListener('click', triggerSort);
            th.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    triggerSort();
                }
            });
        });
    }

    window.showTransactionDetail = function(index) {
        const item = currentTransactions[index];
        if (!item) return;

        document.getElementById('detailHsCodeBadge').textContent = 'Kode HS: ' + (item.hs_code || '—');
        document.getElementById('detailPeriodeJenis').textContent = `${item.bulan}/${item.tahun} • ${item.jenis_transaksi || '—'}`;

        const badgeClass = (item.batch_status === 'RILIS') ? 'badge-rilis' : 'badge-private';
        document.getElementById('detailStatus').innerHTML = `<span class="badge-status ${badgeClass}">${item.batch_status}</span>`;

        document.getElementById('detailNegara').textContent = item.nama_negara || '—';
        document.getElementById('detailPelabuhan').textContent = item.nama_pelabuhan || '—';
        document.getElementById('detailBerat').textContent = `${Number(item.berat).toLocaleString('id-ID', {minimumFractionDigits: 2})} Kg`;
        document.getElementById('detailNilai').textContent = `US$ ${Number(item.nilai).toLocaleString('id-ID', {minimumFractionDigits: 2})}`;
        document.getElementById('detailBatch').textContent = `Batch #${item.batch_id || '—'} (${item.nama_file || '—'})`;
        document.getElementById('detailHsChapter').textContent = item.hs2_desc || '—';
        document.getElementById('detailHsFullDesc').textContent = item.hs_desc || item.hs2_desc || 'Tidak ada deskripsi rinci master BPS.';

        const dlg = document.getElementById('modalCommodityDetail');
        if (window.SidatexUI?.openDialog) {
            window.SidatexUI.openDialog(dlg);
        } else if (dlg.showModal) {
            dlg.showModal();
        }
    };

    window.closeCommodityDetail = function() {
        const dlg = document.getElementById('modalCommodityDetail');
        if (window.SidatexUI?.closeDialog) {
            window.SidatexUI.closeDialog(dlg);
        } else if (dlg.close) {
            dlg.close();
        }
    };

    function setFilteringTableState(message, mode = 'empty') {
        const stateBox = document.getElementById('filteringTableStateBox');
        if (!stateBox) return;
        if (mode === 'hidden') {
            stateBox.style.display = 'none';
            stateBox.classList.remove('is-error');
            stateBox.textContent = '';
            return;
        }
        stateBox.style.display = 'block';
        stateBox.classList.toggle('is-error', mode === 'error');
        stateBox.textContent = message;
    }

    function loadData(page = 1) {
        currentPage = page;
        const formData = new FormData(form);
        const params = new URLSearchParams(formData);
        params.set('page', page);
        params.set('sort_by', currentSortBy);
        params.set('sort_dir', currentSortDir);

        document.getElementById('tableBody').innerHTML = '';
        setFilteringTableState('Memuat data transaksi dari database...', 'loading');

        window.SidatexUI?.showLoading(
            'Memuat Data Transaksi...',
            'Menjalankan query data transaksi sesuai parameter filter aktif.'
        );

        fetch(`{{ route('filtering-data.query') }}?${params.toString()}`)
            .then(async res => {
                const payload = await res.json().catch(() => null);
                if (!res.ok || !payload || !payload.success) {
                    throw new Error((payload && payload.message) ? payload.message : `Gagal mengambil data (HTTP ${res.status}).`);
                }
                return payload;
            })
            .then(res => {

                // Update Ringkasan
                document.getElementById('summaryText').textContent = `Ditemukan ${res.summary.total_rows.toLocaleString('id-ID')} transaksi (${res.summary.tipe_sumber === 'neraca' ? 'Metodologi Neraca' : 'Metodologi Distribusi'})`;
                document.getElementById('sumFob').textContent = `US$ ${res.summary.total_nilai_fob_juta.toLocaleString('id-ID')} Juta`;
                document.getElementById('sumNetto').textContent = `${res.summary.total_berat_ribu_ton.toLocaleString('id-ID')} Ribu Ton`;

                // Update Table
                const tbody = document.getElementById('tableBody');
                tbody.innerHTML = '';

                if (!res.data.data || res.data.data.length === 0) {
                    setFilteringTableState('Tidak ada data transaksi yang sesuai dengan kriteria filter.', 'empty');
                    document.getElementById('pageInfo').textContent = 'Menampilkan 0 data';
                    document.getElementById('pageButtons').innerHTML = '';
                    currentTransactions = [];
                    return;
                }

                setFilteringTableState('', 'hidden');
                currentTransactions = res.data.data;
                let no = (res.data.current_page - 1) * res.data.per_page + 1;
                res.data.data.forEach((item, idx) => {
                    const tr = document.createElement('tr');
                    const badgeClass = (item.batch_status === 'RILIS') ? 'badge-rilis' : 'badge-private';

                    const desc = item.hs_desc || item.hs2_desc || '—';
                    const negaraLabel = item.nama_negara || '—';
                    const pelabuhanLabel = item.nama_pelabuhan || '—';

                    tr.innerHTML = `
                        <td style="text-align: center; color: #64748b; font-weight: 600;">${no++}</td>
                        <td>${item.bulan}/${item.tahun}</td>
                        <td><strong>${item.jenis_transaksi}</strong></td>
                        <td><code>${item.hs_code || '—'}</code></td>
                        <td style="max-width: 210px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeAttr(desc)}">
                            ${escapeHtml(desc)}
                        </td>
                        <td style="max-width: 170px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeAttr(negaraLabel)}">${escapeHtml(negaraLabel)}</td>
                        <td style="max-width: 175px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeAttr(pelabuhanLabel)}">${escapeHtml(pelabuhanLabel)}</td>
                        <td>${Number(item.berat).toLocaleString('id-ID', {minimumFractionDigits: 2})}</td>
                        <td><strong>US$ ${Number(item.nilai).toLocaleString('id-ID', {minimumFractionDigits: 2})}</strong></td>
                        <td><span class="badge-status ${badgeClass}">${item.batch_status}</span></td>
                        <td style="text-align: center;">
                            <button type="button" class="btn-table-action btn-action-view" data-action="view-tx-detail" data-tx-idx="${idx}" title="Lihat detail metadata lengkap transaksi">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: -1px; margin-right: 2px;"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                Detail
                            </button>
                        </td>
                    `;
                    tbody.appendChild(tr);
                });

                // Update Numbered Pagination SiPantau Style
                const fromItem = (res.data.current_page - 1) * res.data.per_page + 1;
                const toItem = Math.min(res.data.current_page * res.data.per_page, res.data.total);
                document.getElementById('pageInfo').innerHTML = `Menampilkan data <strong>${fromItem}</strong> &ndash; <strong>${toItem}</strong> dari total <strong>${res.data.total.toLocaleString('id-ID')}</strong> data`;

                renderNumberedPagination(res.data.current_page, res.data.last_page);
            })
            .catch(err => {
                console.error(err);
                const msg = err && err.message ? err.message : 'Terjadi kesalahan saat memuat data.';
                document.getElementById('tableBody').innerHTML = '';
                setFilteringTableState(msg, 'error');
                window.SidatexUI?.toast(msg, 'error');
            })
            .finally(() => {
                window.SidatexUI?.hideLoading(true);
            });
    }

    function renderNumberedPagination(current, last) {
        const pageBtns = document.getElementById('pageButtons');
        pageBtns.innerHTML = '';
        if (last <= 1) return;

        // Tombol Prev
        const btnPrev = document.createElement('button');
        btnPrev.className = 'btn-page-num';
        btnPrev.innerHTML = `&laquo; Sebelumnya`;
        btnPrev.disabled = (current <= 1);
        if (current > 1) {
            btnPrev.addEventListener('click', () => loadData(current - 1));
        }
        pageBtns.appendChild(btnPrev);

        // Algoritma nomor halaman (misal: 1 ... 4 5 6 ... 10)
        let delta = 2;
        let range = [];
        for (let i = Math.max(2, current - delta); i <= Math.min(last - 1, current + delta); i++) {
            range.push(i);
        }

        // Halaman 1
        addPageBtn(1, current, pageBtns);

        if (range.length > 0 && range[0] > 2) {
            const dots = document.createElement('span');
            dots.textContent = '...';
            dots.style.padding = '0 4px';
            dots.style.color = '#94a3b8';
            pageBtns.appendChild(dots);
        }

        range.forEach(p => {
            addPageBtn(p, current, pageBtns);
        });

        if (range.length > 0 && range[range.length - 1] < last - 1) {
            const dots = document.createElement('span');
            dots.textContent = '...';
            dots.style.padding = '0 4px';
            dots.style.color = '#94a3b8';
            pageBtns.appendChild(dots);
        }

        // Halaman Terakhir (jika last > 1)
        if (last > 1) {
            addPageBtn(last, current, pageBtns);
        }

        // Tombol Next
        const btnNext = document.createElement('button');
        btnNext.className = 'btn-page-num';
        btnNext.innerHTML = `Selanjutnya &raquo;`;
        btnNext.disabled = (current >= last);
        if (current < last) {
            btnNext.addEventListener('click', () => loadData(current + 1));
        }
        pageBtns.appendChild(btnNext);
    }

    function addPageBtn(p, current, container) {
        const btn = document.createElement('button');
        btn.className = 'btn-page-num' + (p === current ? ' active' : '');
        btn.textContent = p;
        btn.addEventListener('click', () => loadData(p));
        container.appendChild(btn);
    }

    function escapeHtml(text) {
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    function escapeAttr(text) {
        return String(text).replace(/'/g, "\\'").replace(/"/g, '&quot;');
    }

    window.setFilterTipeSumber = function(tipe) {
        document.getElementById('filterTipeSumber').value = tipe;
        document.querySelectorAll('.methodology-pill-btn').forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-tipe') === tipe);
        });
        syncSourceFilterOptions(tipe, true);
        loadData(1);
    };

    window.resetFilterForm = function() {
        form.reset();
        document.getElementById('filterTipeSumber').value = 'distribusi';
        document.querySelectorAll('.methodology-pill-btn').forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-tipe') === 'distribusi');
        });
        document.getElementById('filterJenis').value = 'Ekspor';
        syncSourceFilterOptions('distribusi', false);
        const modeEl = document.getElementById('filterPeriodeMode');
        if (modeEl) modeEl.value = 'bulanan';
        document.getElementById('filterTahun').value = defaultTahun;
        document.getElementById('filterBulan').value = '';
        document.getElementById('filterTriwulan').value = '';
        document.getElementById('filterMigas').value = 'ALL';
        document.getElementById('filterKabkota').value = 'ALL';
        document.getElementById('filterHs2').value = 'ALL';
        document.getElementById('filterNegara').value = 'ALL';
        document.getElementById('filterPelabuhan').value = 'ALL';
        document.getElementById('filterPerPage').value = '10';
        syncPeriodeModeControls();
        currentSortBy = 'periode';
        currentSortDir = 'desc';
        syncFilteringSortHeaders();
        loadData(1);
    };

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        loadData(1);
    });

    document.getElementById('filterPeriodeMode')?.addEventListener('change', function () {
        syncPeriodeModeControls();
    });

    document.getElementById('filterJenis')?.addEventListener('change', function () {
        const currentTipe = document.getElementById('filterTipeSumber')?.value || 'distribusi';
        syncSourceFilterOptions(currentTipe, true);
    });

    document.getElementById('methodologyPills')?.addEventListener('click', function (e) {
        const btn = e.target.closest('.methodology-pill-btn[data-tipe]');
        if (btn) {
            window.setFilterTipeSumber(btn.getAttribute('data-tipe'));
        }
    });

    document.getElementById('btnFilterReset')?.addEventListener('click', function () {
        window.resetFilterForm();
    });

    document.querySelectorAll('[data-action="close-commodity-detail"]').forEach(btn => {
        btn.addEventListener('click', function () {
            if (typeof window.closeCommodityDetail === 'function') {
                window.closeCommodityDetail();
            }
        });
    });

    document.getElementById('tableBody')?.addEventListener('click', function (e) {
        const btn = e.target.closest('button[data-action="view-tx-detail"]');
        if (btn && typeof window.showTransactionDetail === 'function') {
            window.showTransactionDetail(Number(btn.getAttribute('data-tx-idx')));
        }
    });

    document.getElementById('filterPerPage').addEventListener('change', function() {
        loadData(1);
    });

    // Terapkan filter awal tervalidasi (termasuk parameter query string dari Dashboard)
    syncSourceFilterOptions(initialFilters.tipe_sumber || 'distribusi', true);
    syncPeriodeModeControls();
    syncFilteringSortHeaders();
    loadData(1);
});
</script>
@endpush
