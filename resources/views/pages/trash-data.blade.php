@extends('layouts.app')

@section('title', 'Sampah Data | SIDATEX BPS Provinsi Riau')
@section('page_breadcrumb', 'Administrasi Sistem')
@section('page_title', 'Sampah Data Dokumen')
@section('page_context', 'Pemulihan & Hapus Permanen')

@push('styles')
<style>
    .trash-container {
        min-height: calc(100vh - 120px);
        font-family: inherit;
    }

    .trash-header-card {
        background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        border: 1px solid #e2e8f0;
        border-top: 3px solid #ef4444;
        border-radius: 16px;
        padding: 1.35rem 1.75rem;
        margin-bottom: 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        box-shadow: 0 2px 10px rgba(15, 30, 61, 0.04);
    }

    .trash-header-title-box {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .trash-icon-badge {
        width: 46px;
        height: 46px;
        background: #fee2e2;
        color: #dc2626;
        border: 1px solid #fecaca;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
        flex-shrink: 0;
    }

    .trash-header-title-box h1 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.38rem;
        font-weight: 800;
        color: #0f1e3d;
        margin: 0;
    }

    .trash-header-title-box p {
        margin: 0.2rem 0 0;
        color: #64748b;
        font-size: 0.85rem;
    }

    .btn-bps-outline {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: #ffffff;
        border: 1.5px solid #cbd5e1;
        color: #334155;
        padding: 0.6rem 1.2rem;
        border-radius: 8px;
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s;
    }

    .btn-bps-outline:hover {
        background: #f8fafc;
        border-color: #94a3b8;
        color: #0f172a;
    }

    .trash-table-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        overflow: hidden;
    }

    .trash-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .trash-table th {
        position: sticky;
        top: 0;
        z-index: 3;
        background: #0f1e3d;
        color: #f8fafc;
        font-weight: 700;
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.85rem 1rem;
        border-bottom: 2px solid #0284c7;
        white-space: nowrap;
    }

    .trash-table td {
        padding: 0.85rem 1rem;
        border-bottom: 1px solid #f1f5f9;
        color: #1e293b;
        font-size: 0.87rem;
        vertical-align: middle;
    }

    .trash-table tr:hover td {
        background: #eff6ff;
    }

    .trash-col-actions,
    .trash-cell-actions {
        width: 96px;
        min-width: 96px;
        text-align: center;
        white-space: nowrap;
        position: sticky;
        right: 0;
        z-index: 2;
        box-shadow: -4px 0 8px -4px rgba(15, 23, 42, 0.08);
    }

    th.trash-col-actions {
        background: #0f1e3d;
        z-index: 4;
    }

    td.trash-cell-actions {
        background: #ffffff;
    }

    .trash-table tr:hover td.trash-cell-actions {
        background: #eff6ff;
    }

    .trash-table tbody tr.row-selected td.trash-cell-actions {
        background: #eff6ff;
    }

    .trash-row-actions {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
    }

    .trash-doc-title {
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 0.2rem;
    }

    .trash-doc-sub {
        font-size: 0.8rem;
        color: #64748b;
    }

    .badge-status-pill {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.65rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
    }

    .badge-status-public {
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .badge-status-private {
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #cbd5e1;
    }

    .btn-action-restore {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        background: #f0fdf4;
        color: #16a34a;
        border: 1px solid #bbf7d0;
        border-radius: 8px;
        cursor: pointer;
        transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
    }

    .btn-action-restore:hover {
        background: #16a34a;
        color: #ffffff;
        border-color: #16a34a;
        transform: translateY(-1px);
        box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);
    }

    .btn-action-delete {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        background: #fef2f2;
        color: #dc2626;
        border: 1px solid #fecaca;
        border-radius: 8px;
        cursor: pointer;
        transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
    }

    .btn-action-delete:hover {
        background: #ef4444;
        color: #ffffff;
        border-color: #ef4444;
        transform: translateY(-1px);
        box-shadow: 0 2px 6px rgba(239, 68, 68, 0.25);
    }

    .btn-action-restore:focus-visible,
    .btn-action-delete:focus-visible {
        outline: 2px solid #0284c7;
        outline-offset: 2px;
    }

    /* Modal Konfirmasi */
    .modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(4px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 9999;
    }

    .modal-content-card {
        background: #ffffff;
        border-radius: 12px;
        width: 90%;
        max-width: 480px;
        padding: 1.75rem;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    }

    .checkbox-box {
        width: 17px;
        height: 17px;
        cursor: pointer;
        accent-color: #0284c7;
        vertical-align: middle;
    }

    .trash-table tbody tr.row-selected td {
        background: #eff6ff;
    }

    .trash-table-scroll {
        overflow-x: auto;
    }

    .trash-bulk-toolbar {
        background: #eff6ff;
        border-bottom: 1px solid #bfdbfe;
        padding: 0.85rem 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .trash-bulk-toolbar[hidden],
    .bulk-notice-banner[hidden] {
        display: none !important;
    }

    .trash-bulk-info {
        display: inline-flex;
        align-items: center;
        gap: 0.65rem;
        flex-wrap: wrap;
    }

    .bulk-count-pill {
        display: inline-flex;
        align-items: center;
        background: #1d4ed8;
        color: #ffffff;
        padding: 0.28rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.8rem;
        font-weight: 700;
    }

    .trash-bulk-actions {
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        flex-wrap: wrap;
    }

    .btn-bulk-cancel {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.48rem 0.95rem;
        border-radius: 7px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-bulk-cancel:hover:not(:disabled) {
        background: #f1f5f9;
        color: #0f172a;
    }

    .btn-bulk-restore {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.48rem 1rem;
        border-radius: 7px;
        border: 1px solid #0284c7;
        background: #0284c7;
        color: #ffffff;
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-bulk-restore:hover:not(:disabled) {
        background: #0369a1;
    }

    .btn-bulk-force-delete {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.48rem 1rem;
        border-radius: 7px;
        border: 1px solid #dc2626;
        background: #ef4444;
        color: #ffffff;
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-bulk-force-delete:hover:not(:disabled) {
        background: #dc2626;
    }

    .btn-bulk-cancel:disabled,
    .btn-bulk-restore:disabled,
    .btn-bulk-force-delete:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .bulk-notice-banner {
        padding: 0.95rem 1.25rem;
        border-radius: 8px;
        margin-bottom: 1.25rem;
        font-weight: 600;
        font-size: 0.9rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        border-left: 4px solid;
    }

    .bulk-notice-success {
        background: #ecfdf5;
        border-color: #10b981;
        color: #065f46;
    }

    .bulk-notice-warning {
        background: #fffbeb;
        border-color: #f59e0b;
        color: #92400e;
    }

    .bulk-notice-error {
        background: #fef2f2;
        border-color: #ef4444;
        color: #991b1b;
    }

    .bulk-notice-close {
        background: transparent;
        border: none;
        color: inherit;
        font-size: 1.2rem;
        line-height: 1;
        cursor: pointer;
        padding: 2px 6px;
        border-radius: 4px;
    }

    dialog.bps-confirm-dialog {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0;
        width: calc(100% - 2rem);
        max-width: 480px;
        box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.25);
        background: #ffffff;
        color: #1e293b;
        margin: auto;
    }

    dialog.bps-confirm-dialog:modal {
        overscroll-behavior: contain;
    }

    dialog.bps-confirm-dialog::backdrop {
        background: rgba(15, 23, 42, 0.48);
        backdrop-filter: blur(3px);
        overflow: hidden;
        overscroll-behavior: contain;
    }

    .bps-dialog-body {
        padding: 1.5rem;
    }

    .bps-dialog-title {
        margin: 0 0 0.5rem;
        font-size: 1.1rem;
        font-weight: 700;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 0.55rem;
    }

    .bps-dialog-desc {
        margin: 0;
        font-size: 0.9rem;
        color: #475569;
        line-height: 1.5;
    }

    .bps-dialog-preview {
        margin: 0.9rem 0 0;
        padding: 0.65rem 0.85rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: 0.8rem;
        color: #334155;
        list-style: disc inside;
        max-height: 130px;
        overflow-y: auto;
    }

    .bps-dialog-actions {
        display: flex;
        justify-content: flex-end;
        gap: 0.65rem;
        padding: 1rem 1.5rem;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        flex-wrap: wrap;
    }

    @media (max-width: 640px) {
        .trash-header-card {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.9rem;
            padding: 1rem 1.25rem;
        }
        .trash-bulk-toolbar {
            padding: 0.85rem 1rem;
        }
        .trash-bulk-actions {
            width: 100%;
        }
        .trash-table th,
        .trash-table td {
            padding: 0.75rem 0.65rem;
        }
        .trash-col-actions,
        .trash-cell-actions {
            width: 88px;
            min-width: 88px;
        }
    }
</style>
@endpush

@section('content')
<div class="trash-container">

    @if(session('success'))
        <div style="background: #ecfdf5; border-left: 4px solid #10b981; color: #065f46; padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.25rem; font-weight: 600; font-size: 0.9rem; display: flex; align-items: center; gap: 0.5rem;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div style="background: #fef2f2; border-left: 4px solid #ef4444; color: #991b1b; padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.25rem; font-weight: 600; font-size: 0.9rem; display: flex; align-items: center; gap: 0.5rem;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            {{ session('error') }}
        </div>
    @endif

    <div id="trashBulkNotice" class="bulk-notice-banner bulk-notice-success" role="status" aria-live="polite" hidden>
        <span id="trashBulkNoticeText"></span>
        <button type="button" id="btnTrashNoticeClose" class="bulk-notice-close" aria-label="Tutup notifikasi">&times;</button>
    </div>

    <div class="trash-header-card">
        <div class="trash-header-title-box">
            <div class="trash-icon-badge">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
            </div>
            <div>
                <h1>Sampah Data Dokumen</h1>
                <p>Dokumen batch yang dihapus sementara dapat dipulihkan kembali ke Manajemen Data atau dihapus permanen.</p>
            </div>
        </div>
        <div>
            <a href="{{ route('manajemen-data') }}" class="btn-bps-outline">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                Kembali ke Manajemen Data
            </a>
        </div>
    </div>

    <!-- Filter & Kontrol Halaman Trash -->
    <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem 1.5rem; margin-bottom: 1.25rem; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <form method="GET" action="{{ route('trash-data') }}" data-sdx-loading data-sdx-loading-title="Memuat Data Trash..." data-sdx-loading-desc="Menyaring daftar arsip batch di Trash." style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
            <div style="flex: 1 1 220px; min-width: 200px;">
                <label for="q" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 0.35rem;">Pencarian Trash</label>
                <input type="text" id="q" name="q" value="{{ request('q') }}" placeholder="Ketik nama berkas, nomor batch..." style="width: 100%; height: 38px; padding: 0 0.85rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; box-sizing: border-box;">
            </div>
            <div style="flex: 0 1 185px; min-width: 175px;">
                <label for="tahun" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 0.35rem;">Tahun</label>
                <select id="tahun" name="tahun" style="width: 100%; height: 38px; padding: 0 0.85rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; background: #fff; box-sizing: border-box;">
                    <option value="ALL">-- Semua Tahun --</option>
                    @foreach(($availableYears ?? []) as $yearOpt)
                        <option value="{{ $yearOpt }}" {{ (string) request('tahun') === (string) $yearOpt ? 'selected' : '' }}>{{ $yearOpt }}</option>
                    @endforeach
                </select>
            </div>
            <div style="flex: 0 1 155px; min-width: 145px;">
                <label for="per_page" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 0.35rem;">Data per Halaman</label>
                <select id="per_page" name="per_page" style="width: 100%; height: 38px; padding: 0 0.85rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; background: #fff; box-sizing: border-box;">
                    <option value="10" {{ request('per_page', 10) == 10 ? 'selected' : '' }}>10 data</option>
                    <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25 data</option>
                    <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50 data</option>
                    <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>100 data</option>
                </select>
            </div>
            <div style="display: flex; gap: 0.5rem; align-items: flex-end; flex-wrap: wrap;">
                <a href="{{ route('trash-data') }}" style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0 1rem; height: 38px; min-height: 38px; background: #ffffff; color: #475569; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.85rem; font-weight: 600; text-decoration: none; white-space: nowrap;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                    Reset Filter
                </a>
                <button type="submit" style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0 1.25rem; height: 38px; min-height: 38px; background: #0066cc; color: #ffffff; border: 1px solid #0052a3; border-radius: 8px; font-size: 0.85rem; font-weight: 700; cursor: pointer; box-shadow: 0 1px 2px rgba(0, 102, 204, 0.2); white-space: nowrap;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    <div id="trashDynamicArea">
    <div class="trash-table-card">
        @if($totalTrash === 0)
            <div style="text-align: center; padding: 4rem 1.5rem; color: #64748b;">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" style="margin-bottom: 1rem;">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <h3 style="margin: 0; font-size: 1.15rem; color: #1e293b; font-weight: 700;">Trash Kosong</h3>
                <p style="margin: 0.4rem 0 0; font-size: 0.875rem;">Tidak ada dokumen batch data yang sedang berada di tempat sampah.</p>
            </div>
        @else
            <!-- Toolbar Aksi Massal Trash (muncul & aktif saat minimal 1 data dipilih) -->
            <div id="trashBulkToolbar" class="trash-bulk-toolbar" hidden>
                <div class="trash-bulk-info">
                    <span id="trashBulkCountText" class="bulk-count-pill">0 data dipilih</span>
                    <button type="button" id="btnTrashBulkCancel" class="btn-bulk-cancel" disabled>
                        Batalkan Pilihan
                    </button>
                </div>
                <div class="trash-bulk-actions">
                    <button type="button" id="btnTrashBulkRestore" class="btn-bulk-restore" disabled>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
                        Pulihkan yang Dipilih
                    </button>
                    <button type="button" id="btnTrashBulkForceDelete" class="btn-bulk-force-delete" disabled>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        Hapus Permanen yang Dipilih
                    </button>
                </div>
            </div>

            <div class="trash-table-scroll" tabindex="0" role="region" aria-label="Tabel sampah data dokumen">
            <table class="trash-table">
                <thead>
                    @php
                        $activeSortBy = $sortBy ?? request('sort_by', 'deleted_at');
                        $activeSortDir = $sortDir ?? request('sort_dir', 'desc');
                        $nextDir = fn (string $col, string $default = 'asc') => ($activeSortBy === $col)
                            ? ($activeSortDir === 'asc' ? 'desc' : 'asc')
                            : $default;
                    @endphp
                    <tr>
                        <th style="width: 50px; text-align: center;">No</th>
                        <th style="width: 42px; text-align: center;">
                            <input type="checkbox" id="trashSelectAllCheckbox" class="checkbox-box" aria-label="Pilih semua data sampah pada halaman ini">
                        </th>
                        <th data-sdx-server-sort="nama_file" data-sdx-sort-active="{{ $activeSortBy === 'nama_file' ? $activeSortDir : 'none' }}">
                            <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'nama_file', 'sort_dir' => $nextDir('nama_file', 'asc'), 'page' => 1]) }}">Nama Dokumen / Batch</a>
                        </th>
                        <th data-sdx-server-sort="deleter_name" data-sdx-sort-active="{{ $activeSortBy === 'deleter_name' ? $activeSortDir : 'none' }}">
                            <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'deleter_name', 'sort_dir' => $nextDir('deleter_name', 'asc'), 'page' => 1]) }}">Dihapus Oleh</a>
                        </th>
                        <th data-sdx-server-sort="deleted_at" data-sdx-sort-active="{{ $activeSortBy === 'deleted_at' ? $activeSortDir : 'none' }}">
                            <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'deleted_at', 'sort_dir' => $nextDir('deleted_at', 'desc'), 'page' => 1]) }}">Waktu Penghapusan</a>
                        </th>
                        <th data-sdx-server-sort="ukuran_file" data-sdx-sort-active="{{ $activeSortBy === 'ukuran_file' ? $activeSortDir : 'none' }}">
                            <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'ukuran_file', 'sort_dir' => $nextDir('ukuran_file', 'desc'), 'page' => 1]) }}">Ukuran</a>
                        </th>
                        <th data-sdx-server-sort="batch_status" data-sdx-sort-active="{{ $activeSortBy === 'batch_status' ? $activeSortDir : 'none' }}">
                            <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'batch_status', 'sort_dir' => $nextDir('batch_status', 'asc'), 'page' => 1]) }}">Status Asal</a>
                        </th>
                        <th class="trash-col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($trashedItems as $idx => $item)
                    <tr data-batch-id="{{ $item->batch_id }}">
                        <td style="text-align: center; font-weight: 600; color: #64748b;">{{ $trashedItems->firstItem() + $idx }}</td>
                        <td style="text-align: center;">
                            <input type="checkbox" name="batch_ids[]" value="{{ $item->batch_id }}" data-name="{{ $item->nama_file }}" aria-label="Pilih {{ $item->nama_file }}" class="checkbox-box trash-checkbox">
                        </td>
                        <td>
                            <div class="trash-doc-title">{{ $item->nama_file }}</div>
                            <div class="trash-doc-sub">{{ $item->jenis_data ?? 'Batch' }} &bull; Batch #{{ $item->batch_id }}</div>
                        </td>
                        <td style="font-weight: 600; color: #334155;">
                            {{ $item->deleter_name ?? 'Super Admin' }}
                        </td>
                        <td>
                            <div style="font-weight: 600; color: #334155;">{{ \Carbon\Carbon::parse($item->deleted_at)->format('d F Y') }}</div>
                            <div style="font-size: 0.8rem; color: #64748b;">{{ \Carbon\Carbon::parse($item->deleted_at)->format('H:i') }} WIB</div>
                        </td>
                        <td style="font-weight: 600; color: #475569;">
                            {{ $item->ukuran_file ?? 0 }} MB
                        </td>
                        <td>
                            @if($item->batch_status === 'RILIS')
                                <span class="badge-status-pill badge-status-public">Public</span>
                            @else
                                <span class="badge-status-pill badge-status-private">Private</span>
                            @endif
                        </td>
                        <td class="trash-cell-actions">
                            <div class="trash-row-actions">
                                <form action="{{ route('manajemen-data.restore', $item->batch_id) }}" method="POST" data-name="{{ $item->nama_file }}" class="js-trash-single-restore" style="margin: 0;">
                                    @csrf
                                    <button type="submit" class="btn-action-restore" title="Pulihkan" aria-label="Pulihkan {{ $item->nama_file }}">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                                            <path d="M3 3v5h5"/>
                                        </svg>
                                    </button>
                                </form>
                                <form action="{{ route('manajemen-data.force-delete', $item->batch_id) }}" method="POST" data-name="{{ $item->nama_file }}" class="js-trash-single-force-delete" style="margin: 0;">
                                    @csrf
                                    <button type="submit" class="btn-action-delete" title="Hapus Permanen" aria-label="Hapus Permanen {{ $item->nama_file }}">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M3 6h18"/>
                                            <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
                                            <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
                                            <line x1="10" x2="10" y1="11" y2="17"/>
                                            <line x1="14" x2="14" y1="11" y2="17"/>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <!-- Pagination Bernomor SiPantau Style -->
            <div style="padding: 1rem 1.5rem; border-top: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div style="font-size: 0.85rem; color: #64748b;">
                    Menampilkan data <strong>{{ $trashedItems->firstItem() ?? 0 }}</strong> &ndash; <strong>{{ $trashedItems->lastItem() ?? 0 }}</strong> dari total <strong>{{ $trashedItems->total() }}</strong> sampah dokumen
                </div>
                <div>
                    {{ $trashedItems->links('partials.pagination') }}
                </div>
            </div>
        @endif
    </div>
    </div>
</div>

<!-- Native Dialog Konfirmasi Pulihkan Massal -->
<dialog id="trashBulkRestoreDialog" class="bps-confirm-dialog" aria-labelledby="trashRestoreDialogTitle">
    <div class="bps-dialog-body">
        <h1 id="trashRestoreDialogTitle" class="bps-dialog-title">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2.2"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
            Konfirmasi Pulihkan Data Massal
        </h1>
        <p class="bps-dialog-desc">
            Apakah Anda yakin ingin memulihkan <strong id="trashRestoreCountText">0</strong> data terpilih kembali ke Manajemen Data?
        </p>
        <ul id="trashRestorePreviewList" class="bps-dialog-preview"></ul>
    </div>
    <div class="bps-dialog-actions">
        <button type="button" id="btnCancelTrashRestoreDialog" class="btn-bulk-cancel" autofocus>Batal</button>
        <button type="button" id="btnConfirmTrashRestore" class="btn-bulk-restore">Ya, Pulihkan</button>
    </div>
</dialog>

<!-- Native Dialog Konfirmasi Hapus Permanen Massal -->
<dialog id="trashBulkForceDeleteDialog" class="bps-confirm-dialog" aria-labelledby="trashForceDeleteDialogTitle">
    <div class="bps-dialog-body">
        <h1 id="trashForceDeleteDialogTitle" class="bps-dialog-title">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2.2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
            Peringatan Hapus Permanen Massal
        </h1>
        <p class="bps-dialog-desc">
            <strong>PERINGATAN PERMANEN:</strong> Apakah Anda yakin ingin menghapus permanen <strong id="trashForceDeleteCountText">0</strong> data terpilih? Seluruh transaksi terkait di database dan arsip terkait akan dihapus selamanya dan tidak dapat dipulihkan.
        </p>
        <ul id="trashForceDeletePreviewList" class="bps-dialog-preview"></ul>
        <div style="margin-top: 0.9rem;">
            <label for="trashForceDeleteReason" style="display: block; font-size: 0.8rem; font-weight: 700; color: #1e293b; margin-bottom: 0.3rem;">
                Alasan Penghapusan Permanen (minimal 10 karakter) <span style="color: #dc2626;">*</span>
            </label>
            <textarea id="trashForceDeleteReason" rows="2" maxlength="500" placeholder="Contoh: Data duplikat hasil unggah ulang yang telah diverifikasi." style="width: 100%; padding: 0.55rem 0.7rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.84rem; box-sizing: border-box;"></textarea>
        </div>
        <div style="margin-top: 0.65rem;">
            <label for="trashForceDeleteConfirmText" style="display: block; font-size: 0.8rem; font-weight: 700; color: #1e293b; margin-bottom: 0.3rem;">
                Ketik persis <code style="background: #fee2e2; color: #b91c1c; padding: 0.1rem 0.35rem; border-radius: 4px;">HAPUS PERMANEN</code> untuk melanjutkan <span style="color: #dc2626;">*</span>
            </label>
            <input type="text" id="trashForceDeleteConfirmText" autocomplete="off" placeholder="HAPUS PERMANEN" style="width: 100%; padding: 0.5rem 0.7rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.84rem; box-sizing: border-box;">
        </div>
        <div id="trashForceDeleteValidationError" style="display: none; margin-top: 0.55rem; padding: 0.45rem 0.65rem; border-radius: 6px; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 0.78rem; font-weight: 600;"></div>
    </div>
    <div class="bps-dialog-actions">
        <button type="button" id="btnCancelTrashForceDeleteDialog" class="btn-bulk-cancel" autofocus>Batal</button>
        <button type="button" id="btnConfirmTrashForceDelete" class="btn-bulk-force-delete">Ya, Hapus Permanen</button>
    </div>
</dialog>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
    function toggleTrashSelectAll(masterCheckbox) {
        document.querySelectorAll('.trash-checkbox').forEach(cb => {
            cb.checked = masterCheckbox.checked;
        });
        updateTrashSelectedCount();
    }

    function updateTrashSelectedCount() {
        const allCheckboxes = document.querySelectorAll('.trash-checkbox');
        const checked = document.querySelectorAll('.trash-checkbox:checked');
        const count = checked.length;

        allCheckboxes.forEach(cb => {
            const row = cb.closest('tr');
            if (row) {
                row.classList.toggle('row-selected', cb.checked);
            }
        });

        const countText = document.getElementById('trashBulkCountText');
        if (countText) {
            countText.textContent = `${count} data dipilih`;
        }

        const toolbar = document.getElementById('trashBulkToolbar');
        if (toolbar) {
            toolbar.hidden = (count === 0);
        }

        const btnCancel = document.getElementById('btnTrashBulkCancel');
        const btnRestore = document.getElementById('btnTrashBulkRestore');
        const btnForceDelete = document.getElementById('btnTrashBulkForceDelete');
        if (btnCancel) btnCancel.disabled = (count === 0);
        if (btnRestore) btnRestore.disabled = (count === 0);
        if (btnForceDelete) btnForceDelete.disabled = (count === 0);

        const master = document.getElementById('trashSelectAllCheckbox');
        if (master) {
            master.checked = (allCheckboxes.length > 0 && count === allCheckboxes.length);
            master.indeterminate = (count > 0 && count < allCheckboxes.length);
        }
    }

    function clearTrashSelection() {
        document.querySelectorAll('.trash-checkbox').forEach(cb => {
            cb.checked = false;
        });
        const master = document.getElementById('trashSelectAllCheckbox');
        if (master) {
            master.checked = false;
            master.indeterminate = false;
        }
        updateTrashSelectedCount();
    }

    function getSelectedTrashIds() {
        return Array.from(document.querySelectorAll('.trash-checkbox:checked')).map(cb => Number(cb.value));
    }

    function showTrashBulkNotice(message, type) {
        const banner = document.getElementById('trashBulkNotice');
        const textEl = document.getElementById('trashBulkNoticeText');
        if (!banner || !textEl) return;

        banner.classList.remove('bulk-notice-success', 'bulk-notice-warning', 'bulk-notice-error');
        if (type === 'error') {
            banner.classList.add('bulk-notice-error');
        } else if (type === 'warning') {
            banner.classList.add('bulk-notice-warning');
        } else {
            banner.classList.add('bulk-notice-success');
        }

        textEl.textContent = message;
        banner.hidden = false;
    }

    function hideTrashBulkNotice() {
        const banner = document.getElementById('trashBulkNotice');
        if (banner) {
            banner.hidden = true;
        }
    }

    function updateSidebarTrashBadge(totalTrash) {
        const trashLink = document.querySelector('#mainSidebar a[href$="/trash-data"]');
        if (!trashLink) return;

        let badge = trashLink.querySelector('.sidebar-badge-count');
        const count = Number(totalTrash) || 0;
        if (count > 0) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'sidebar-badge-count';
                trashLink.appendChild(badge);
            }
            badge.textContent = String(count);
        } else if (badge) {
            badge.remove();
        }
    }

    async function refreshTrashArea() {
        const dynamicArea = document.getElementById('trashDynamicArea');
        if (!dynamicArea) return;

        try {
            let targetUrl = new URL(window.location.href);
            let res = await fetch(targetUrl.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) return;

            let html = await res.text();
            let doc = new DOMParser().parseFromString(html, 'text/html');
            let newArea = doc.getElementById('trashDynamicArea');
            if (!newArea) return;

            const currentPage = Number(targetUrl.searchParams.get('page') || 1);
            if (currentPage > 1 && newArea.querySelectorAll('.trash-checkbox').length === 0) {
                targetUrl.searchParams.set('page', String(currentPage - 1));
                res = await fetch(targetUrl.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (res.ok) {
                    html = await res.text();
                    doc = new DOMParser().parseFromString(html, 'text/html');
                    newArea = doc.getElementById('trashDynamicArea') || newArea;
                    window.history.replaceState({}, '', targetUrl.toString());
                }
            }

            dynamicArea.innerHTML = newArea.innerHTML;
            const newSidebarBadge = doc.querySelector('#mainSidebar a[href$="/trash-data"] .sidebar-badge-count');
            updateSidebarTrashBadge(newSidebarBadge ? newSidebarBadge.textContent : 0);
            updateTrashSelectedCount();
        } catch (err) {
            console.error('Gagal memperbarui daftar Trash:', err);
        }
    }

    let pendingSingleTrashAction = null;

    function openTrashDialogWithItems(actionType, items) {
        const isForceDelete = (actionType === 'forceDelete');
        const dialog = document.getElementById(isForceDelete ? 'trashBulkForceDeleteDialog' : 'trashBulkRestoreDialog');
        const countEl = document.getElementById(isForceDelete ? 'trashForceDeleteCountText' : 'trashRestoreCountText');
        const listEl = document.getElementById(isForceDelete ? 'trashForceDeletePreviewList' : 'trashRestorePreviewList');
        if (!dialog || !countEl || !listEl) return;

        if (isForceDelete) {
            const reasonEl = document.getElementById('trashForceDeleteReason');
            const confirmEl = document.getElementById('trashForceDeleteConfirmText');
            const errEl = document.getElementById('trashForceDeleteValidationError');
            if (reasonEl) reasonEl.value = '';
            if (confirmEl) confirmEl.value = '';
            if (errEl) {
                errEl.textContent = '';
                errEl.style.display = 'none';
            }
        }

        countEl.textContent = String(items.length);
        listEl.innerHTML = '';

        const maxPreview = 5;
        items.slice(0, maxPreview).forEach(name => {
            const li = document.createElement('li');
            li.textContent = name;
            listEl.appendChild(li);
        });
        if (items.length > maxPreview) {
            const liMore = document.createElement('li');
            liMore.textContent = `...dan ${items.length - maxPreview} data lainnya`;
            listEl.appendChild(liMore);
        }

        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    }

    function submitTrashForceDelete() {
        const reasonEl = document.getElementById('trashForceDeleteReason');
        const confirmEl = document.getElementById('trashForceDeleteConfirmText');
        const errEl = document.getElementById('trashForceDeleteValidationError');
        const reason = (reasonEl ? reasonEl.value : '').trim();
        const confirmText = confirmEl ? confirmEl.value : '';

        if (reason.length < 10) {
            if (errEl) {
                errEl.textContent = 'Alasan penghapusan permanen wajib diisi minimal 10 karakter.';
                errEl.style.display = 'block';
            }
            reasonEl?.focus();
            return;
        }

        if (confirmText !== 'HAPUS PERMANEN') {
            if (errEl) {
                errEl.textContent = 'Konfirmasi harus diketik persis: HAPUS PERMANEN.';
                errEl.style.display = 'block';
            }
            confirmEl?.focus();
            return;
        }

        if (errEl) {
            errEl.textContent = '';
            errEl.style.display = 'none';
        }
        executeTrashBulkAction('forceDelete');
    }

    function openTrashConfirmDialog(actionType) {
        const checked = Array.from(document.querySelectorAll('.trash-checkbox:checked'));
        if (checked.length === 0) return;

        pendingSingleTrashAction = null;
        openTrashDialogWithItems(
            actionType,
            checked.map(cb => cb.dataset.name || ('Batch #' + cb.value))
        );
    }

    async function handleSingleRestoreSubmit(event, form) {
        event.preventDefault();
        const fileName = form.dataset.name || 'Dokumen';
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        window.SidatexUI?.showLoading('Memulihkan Batch...', `Mengembalikan dokumen '${fileName}' dari Trash.`);
        try {
            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.success) {
                showTrashBulkNotice(data.message || `Gagal memulihkan '${fileName}'.`, 'error');
                return false;
            }

            showTrashBulkNotice(data.message || `Dokumen '${fileName}' berhasil dipulihkan dari Trash.`, 'success');
            await refreshTrashArea();
        } catch (err) {
            console.error(err);
            showTrashBulkNotice(`Terjadi kesalahan jaringan saat memulihkan '${fileName}'.`, 'error');
        } finally {
            window.SidatexUI?.hideLoading(true);
            if (btn) btn.disabled = false;
        }
        return false;
    }

    function handleSingleForceDeleteSubmit(event, form) {
        event.preventDefault();
        const fileName = form.dataset.name || 'Dokumen';
        pendingSingleTrashAction = {
            actionType: 'forceDelete',
            url: form.action,
            name: fileName
        };
        openTrashDialogWithItems('forceDelete', [fileName]);
        return false;
    }

    function closeTrashConfirmDialog(dialogId) {
        pendingSingleTrashAction = null;
        const dialog = document.getElementById(dialogId);
        if (!dialog) return;
        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
        dialog.returnValue = '';
    }

    async function executeTrashBulkAction(actionType) {
        const isForceDelete = (actionType === 'forceDelete');
        const dialogId = isForceDelete ? 'trashBulkForceDeleteDialog' : 'trashBulkRestoreDialog';
        const isSingle = Boolean(pendingSingleTrashAction && pendingSingleTrashAction.actionType === actionType);
        const ids = isSingle ? [] : getSelectedTrashIds();

        if (!isSingle && ids.length === 0) {
            closeTrashConfirmDialog(dialogId);
            return;
        }

        const endpoint = isSingle
            ? pendingSingleTrashAction.url
            : (isForceDelete ? '{{ route('trash-data.bulk-force-delete') }}' : '{{ route('trash-data.bulk-restore') }}');
        const btnConfirm = document.getElementById(isForceDelete ? 'btnConfirmTrashForceDelete' : 'btnConfirmTrashRestore');
        const btnCancel = document.getElementById(isForceDelete ? 'btnCancelTrashForceDeleteDialog' : 'btnCancelTrashRestoreDialog');
        const defaultConfirmText = isForceDelete ? 'Ya, Hapus Permanen' : 'Ya, Pulihkan';

        if (btnConfirm) {
            btnConfirm.disabled = true;
            btnConfirm.textContent = 'Memproses...';
        }
        if (btnCancel) btnCancel.disabled = true;

        closeTrashConfirmDialog(dialogId);
        window.SidatexUI?.showLoading(
            isForceDelete ? 'Menghapus Permanen...' : 'Memulihkan Batch...',
            isForceDelete ? 'Menghapus data batch dan transaksi terkait secara permanen.' : 'Mengembalikan data batch terpilih ke Manajemen Data.'
        );

        try {
            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const fetchOptions = {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            };
            const payload = {};
            if (!isSingle) {
                payload.batch_ids = ids;
            }
            if (isForceDelete) {
                payload.alasan_hapus = (document.getElementById('trashForceDeleteReason')?.value || '').trim();
                payload.konfirmasi_hapus = document.getElementById('trashForceDeleteConfirmText')?.value || '';
            }
            if (Object.keys(payload).length > 0) {
                fetchOptions.body = JSON.stringify(payload);
            }

            const response = await fetch(endpoint, fetchOptions);
            const data = await response.json().catch(() => ({}));
            pendingSingleTrashAction = null;

            if (!response.ok || !data.success) {
                showTrashBulkNotice(data.message || 'Gagal memproses data di Trash.', 'error');
                return;
            }

            const noticeType = data.partial ? 'warning' : 'success';
            showTrashBulkNotice(data.message || 'Aksi pada Trash berhasil dijalankan.', noticeType);
            if (typeof data.total_trash !== 'undefined') {
                updateSidebarTrashBadge(data.total_trash);
            }
            await refreshTrashArea();
        } catch (err) {
            console.error(err);
            pendingSingleTrashAction = null;
            closeTrashConfirmDialog(dialogId);
            showTrashBulkNotice('Terjadi kesalahan jaringan saat memproses data.', 'error');
        } finally {
            window.SidatexUI?.hideLoading(true);
            if (btnConfirm) {
                btnConfirm.disabled = false;
                btnConfirm.textContent = defaultConfirmText;
            }
            if (btnCancel) btnCancel.disabled = false;
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('btnTrashNoticeClose')?.addEventListener('click', hideTrashBulkNotice);

        const dynamicArea = document.getElementById('trashDynamicArea');
        if (dynamicArea) {
            dynamicArea.addEventListener('click', function(e) {
                if (e.target.closest('#btnTrashBulkCancel')) {
                    clearTrashSelection();
                } else if (e.target.closest('#btnTrashBulkRestore')) {
                    openTrashConfirmDialog('restore');
                } else if (e.target.closest('#btnTrashBulkForceDelete')) {
                    openTrashConfirmDialog('forceDelete');
                }
            });

            dynamicArea.addEventListener('change', function(e) {
                if (e.target.matches('#trashSelectAllCheckbox')) {
                    toggleTrashSelectAll(e.target);
                } else if (e.target.matches('.trash-checkbox')) {
                    updateTrashSelectedCount();
                }
            });

            dynamicArea.addEventListener('submit', function(e) {
                const restoreForm = e.target.closest('form.js-trash-single-restore');
                if (restoreForm) {
                    handleSingleRestoreSubmit(e, restoreForm);
                    return;
                }
                const deleteForm = e.target.closest('form.js-trash-single-force-delete');
                if (deleteForm) {
                    handleSingleForceDeleteSubmit(e, deleteForm);
                }
            });
        }

        document.getElementById('btnCancelTrashRestoreDialog')?.addEventListener('click', function() {
            closeTrashConfirmDialog('trashBulkRestoreDialog');
        });
        document.getElementById('btnConfirmTrashRestore')?.addEventListener('click', function() {
            executeTrashBulkAction('restore');
        });
        document.getElementById('btnCancelTrashForceDeleteDialog')?.addEventListener('click', function() {
            closeTrashConfirmDialog('trashBulkForceDeleteDialog');
        });
        document.getElementById('btnConfirmTrashForceDelete')?.addEventListener('click', submitTrashForceDelete);

        ['trashBulkRestoreDialog', 'trashBulkForceDeleteDialog'].forEach(id => {
            const dialog = document.getElementById(id);
            if (dialog) {
                dialog.addEventListener('close', function() {
                    pendingSingleTrashAction = null;
                    dialog.returnValue = '';
                });
            }
        });
        updateTrashSelectedCount();
    });
</script>
@endpush
