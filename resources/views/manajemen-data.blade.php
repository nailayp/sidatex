@extends('layouts.app')

@section('title', 'Manajemen Data Terunggah | SIDATEX BPS Provinsi Riau')
@section('page_breadcrumb', 'Operasional Data')
@section('page_title', 'Manajemen Data Terunggah')
@section('page_context', 'Pengelolaan Batch & Rilis')

@push('styles')
<style>
    .management-wrapper {
        min-height: calc(100vh - 120px);
        font-family: inherit;
    }

    .header-title-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        padding: 1.35rem 1.75rem;
        border-radius: 16px;
        margin-bottom: 1.5rem;
        box-shadow: 0 2px 10px rgba(15, 30, 61, 0.04);
        border: 1px solid #e2e8f0;
        border-top: 3px solid #1d4ed8;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .header-title-container h1 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.38rem;
        font-weight: 800;
        color: #0f1e3d;
        margin: 0;
        border-left: 4px solid #1d4ed8;
        padding-left: 1rem;
    }

    .header-title-container p {
        margin: 0.25rem 0 0 1rem;
        color: #64748b;
        font-size: 0.85rem;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 1.15rem;
        margin-bottom: 1.5rem;
    }

    .stats-grid.stats-grid-3 {
        grid-template-columns: repeat(3, 1fr);
    }

    @media (max-width: 1024px) {
        .stats-grid,
        .stats-grid.stats-grid-3 { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 640px) {
        .stats-grid,
        .stats-grid.stats-grid-3 { grid-template-columns: 1fr; }
    }

    .stat-card {
        background: #ffffff;
        border-radius: 14px;
        padding: 1.25rem 1.4rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        border: 1px solid #e2e8f0;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(15, 30, 61, 0.07);
    }

    .stat-info { display: flex; flex-direction: column; }
    .stat-label { font-size: 0.8rem; color: #64748b; font-weight: 700; margin-bottom: 0.25rem; }
    .stat-value { font-size: 1.65rem; font-weight: 800; color: #0f1e3d; line-height: 1.1; font-variant-numeric: tabular-nums; }
    .stat-icon { width: 44px; height: 44px; border-radius: 11px; display: flex; align-items: center; justify-content: center; }

    /* Filter Card SiPantau Style */
    .filter-card-bar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 1.25rem 1.5rem;
        margin-bottom: 1.5rem;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
    }

    .filter-form-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
        align-items: flex-end;
    }

    @media (max-width: 1100px) {
        .filter-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 640px) {
        .filter-form-grid { grid-template-columns: 1fr; }
    }

    .badge-periode-data {
        display: inline-block;
        font-weight: 700;
        font-size: 0.85rem;
        font-variant-numeric: tabular-nums;
        color: #0f1e3d;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        padding: 0.25rem 0.65rem;
        border-radius: 6px;
        white-space: nowrap;
    }

    .form-group-custom {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }

    .form-group-custom label {
        font-size: 0.78rem;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .form-input-custom,
    .form-select-custom {
        width: 100%;
        height: 38px;
        min-height: 38px;
        padding: 0 0.85rem;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.88rem;
        color: #1e293b;
        background-color: #ffffff;
        outline: none;
        box-sizing: border-box;
        transition: border-color 0.15s;
    }

    .form-input-custom:focus,
    .form-select-custom:focus {
        border-color: #0284c7;
        box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.15);
    }

    .btn-submit-filter {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0 1.25rem;
        height: 38px;
        min-height: 38px;
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        color: #ffffff;
        border: none;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        transition: all 0.15s ease;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.22);
    }

    .btn-submit-filter:hover { background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%); transform: translateY(-1px); }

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

    .btn-reset-filter {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0 1.1rem;
        height: 38px;
        min-height: 38px;
        background: #ffffff;
        color: #475569;
        border: 1px solid #cbd5e1;
        white-space: nowrap;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-reset-filter:hover { background: #f1f5f9; border-color: #94a3b8; color: #0f172a; }

    /* Action bar di atas tabel */
    .table-action-bar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-bottom: none;
        border-radius: 12px 12px 0 0;
        padding: 1rem 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .action-group-left {
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .action-group-right {
        display: flex;
        align-items: center;
        gap: 0.6rem;
    }

    .btn-bps-export {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.5rem 0.9rem;
        border-radius: 7px;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        border: 1px solid transparent;
        transition: all 0.15s ease;
    }

    .btn-export-excel { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
    .btn-export-excel:hover { background: #10b981; color: #ffffff; }

    .btn-export-ppt { background: #fff7ed; color: #c2410c; border-color: #fed7aa; }
    .btn-export-ppt:hover { background: #f97316; color: #ffffff; }

    .btn-export-print { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
    .btn-export-print:hover { background: #334155; color: #ffffff; }

    /* Container Tabel */
    .table-container {
        background: #ffffff;
        border-radius: 0 0 12px 12px;
        padding: 0 1.5rem 1.5rem;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        border: 1px solid #e2e8f0;
        border-top: none;
        overflow-x: auto;
    }

    .custom-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .custom-table th {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #0f1e3d;
        color: #f8fafc;
        font-weight: 700;
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.85rem 0.9rem;
        border-bottom: 2px solid #0284c7;
        white-space: nowrap;
    }

    .custom-table td {
        padding: 0.95rem 0.9rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        color: #1e293b;
        font-size: 0.87rem;
    }

    .custom-table tbody tr:hover td {
        background: #eff6ff;
    }

    .custom-table tbody tr.row-selected td {
        background: #eff6ff;
    }

    .checkbox-box {
        width: 17px;
        height: 17px;
        cursor: pointer;
        accent-color: #0284c7;
        vertical-align: middle;
    }

    /* Bulk Action Toolbar & Notifikasi */
    .bulk-action-toolbar {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-bottom: 1px solid #dbeafe;
        padding: 0.85rem 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .bulk-action-toolbar[hidden],
    .bulk-notice-banner[hidden] {
        display: none !important;
    }

    .bulk-toolbar-info {
        display: inline-flex;
        align-items: center;
        gap: 0.65rem;
        flex-wrap: wrap;
    }

    .bulk-count-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: #1d4ed8;
        color: #ffffff;
        padding: 0.28rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.8rem;
        font-weight: 700;
    }

    .bulk-toolbar-actions {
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

    .btn-bulk-danger {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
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

    .btn-bulk-danger:hover:not(:disabled) {
        background: #dc2626;
    }

    .btn-bulk-cancel:disabled,
    .btn-bulk-danger:disabled {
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

    /* Native Modal Confirmation Dialog */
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
        .header-title-container {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.9rem;
            padding: 1rem 1.25rem;
        }
        .table-action-bar,
        .bulk-action-toolbar {
            padding: 0.85rem 1rem;
        }
        .action-group-right,
        .bulk-toolbar-actions {
            width: 100%;
            flex-wrap: wrap;
        }
        .table-container {
            padding: 0 0.75rem 1rem;
        }
    }

    .doc-info { display: flex; align-items: center; gap: 0.85rem; }
    .doc-icon-dbf {
        width: 36px;
        height: 36px;
        border-radius: 8px;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 0.7rem;
        color: #475569;
        flex-shrink: 0;
    }
    .doc-icon-excel {
        width: 36px;
        height: 36px;
        border-radius: 8px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 0.7rem;
        color: #059669;
        flex-shrink: 0;
    }

    .doc-text h4 { margin: 0; font-size: 0.92rem; font-weight: 700; color: #0f172a; }
    .doc-text p { margin: 0.2rem 0 0; font-size: 0.8rem; color: #64748b; }

    .badge-status {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.65rem;
        border-radius: 9999px;
        font-size: 0.74rem;
        font-weight: 700;
        letter-spacing: 0.02em;
    }
    .badge-status-public { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
    .badge-status-private { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }

    /* Action Cell */
    .action-cell { position: relative; text-align: center; }
    .action-buttons-inline {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    .btn-action-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        cursor: pointer;
        transition: all 0.15s;
    }
    .btn-action-icon:hover {
        background: #f1f5f9;
        color: #0284c7;
        border-color: #cbd5e1;
    }

    .btn-action-comment {
        color: #0284c7;
        border-color: #bae6fd;
        background: #f0f9ff;
    }
    .btn-action-comment:hover {
        background: #0284c7;
        color: #ffffff;
    }

    .btn-action-dots {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 1.1rem;
        font-weight: bold;
        cursor: pointer;
        color: #475569;
        padding: 0.25rem 0.6rem;
        line-height: 1;
        transition: all 0.15s;
    }
    .btn-action-dots:hover {
        background: #0284c7;
        color: #ffffff;
        border-color: #0284c7;
    }

    .dropdown-menu {
        display: none;
        position: absolute;
        right: 40px;
        top: 50%;
        transform: translateY(-50%);
        background: #ffffff;
        border-radius: 8px;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        border: 1px solid #e2e8f0;
        width: 190px;
        z-index: 100;
        overflow: hidden;
    }
    .dropdown-menu.show { display: block; }
    .dropdown-menu button, .dropdown-menu a {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        width: 100%;
        text-align: left;
        padding: 0.65rem 1rem;
        border: none;
        background: none;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        color: #334155;
        font-weight: 600;
        font-size: 0.82rem;
        text-decoration: none;
        box-sizing: border-box;
        transition: background 0.15s;
    }
    .dropdown-menu button:hover, .dropdown-menu a:hover { background: #f8fafc; color: #0284c7; }
    .dropdown-menu button:last-child { border-bottom: none; }

    /* Modal Overlay Umum */
    .modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(4px);
        z-index: 9999;
        align-items: center;
        justify-content: center;
    }

    .modal-card {
        background: #ffffff;
        border-radius: 14px;
        width: 92%;
        max-width: 560px;
        padding: 1.5rem 1.75rem;
        box-shadow: 0 20px 25px -5px rgba(0,0,0,0.14);
        max-height: 90vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .batch-detail-body {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        margin-top: 0.25rem;
        margin-bottom: 1.25rem;
        overflow-y: auto;
        min-height: 0;
        padding-right: 2px;
    }

    .batch-detail-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.75rem;
    }

    @media (max-width: 520px) {
        .modal-card {
            padding: 1.25rem;
        }
        .batch-detail-grid-2 {
            grid-template-columns: 1fr;
        }
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 1.25rem;
        border-bottom: 1px solid #e2e8f0;
        padding-bottom: 0.85rem;
    }

    .modal-header h3 {
        margin: 0;
        font-size: 1.15rem;
        color: #0f172a;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .modal-close-btn {
        background: none;
        border: none;
        font-size: 1.4rem;
        cursor: pointer;
        color: #94a3b8;
        line-height: 1;
        padding: 2px 6px;
    }
    .modal-close-btn:hover { color: #0f172a; }

    /* Timeline Komentar */
    .comments-timeline {
        flex: 1;
        overflow-y: auto;
        padding: 0.5rem 0;
        margin-bottom: 1rem;
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        max-height: 320px;
    }

    .comment-item {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 0.85rem 1rem;
    }

    .comment-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.4rem;
        font-size: 0.78rem;
    }

    .comment-author {
        font-weight: 700;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }

    .comment-badge-role {
        font-size: 0.68rem;
        padding: 1px 6px;
        border-radius: 4px;
        font-weight: 600;
        background: #e2e8f0;
        color: #475569;
    }
    .comment-badge-superadmin { background: #fee2e2; color: #991b1b; }
    .comment-badge-viewer { background: #dbeafe; color: #1e40af; }

    .comment-time {
        color: #64748b;
    }

    .comment-text {
        font-size: 0.85rem;
        color: #334155;
        line-height: 1.45;
        white-space: pre-wrap;
    }

    .comment-empty-state {
        text-align: center;
        padding: 2rem 1rem;
        color: #64748b;
        font-size: 0.85rem;
    }
</style>
@endpush

@section('content')
@php
    $currentUserView = Auth::user();
    $isSuperAdminView = $currentUserView instanceof \App\Models\User && $currentUserView->isSuperAdmin();
    $isViewerEksekutifView = $currentUserView instanceof \App\Models\User && $currentUserView->isViewerEksekutif();
    $canUseCommentsView = $currentUserView instanceof \App\Models\User && $currentUserView->canManageComments();
    $canViewPrivateView = $currentUserView instanceof \App\Models\User && $currentUserView->canViewPrivateData();
@endphp
<div class="management-wrapper">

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

    <div id="bulkActionNotice" class="bulk-notice-banner bulk-notice-success" role="status" aria-live="polite" hidden>
        <span id="bulkActionNoticeText"></span>
        <button type="button" id="btnBulkNoticeClose" class="bulk-notice-close" aria-label="Tutup notifikasi">&times;</button>
    </div>

    <div id="managementDynamicArea">
    <!-- Header Judul -->
    <div class="header-title-container">
        <div>
            <h1>Manajemen Data Terunggah</h1>
            <p>Pengelolaan berkas dan batch data ekspor serta impor terdaftar dalam sistem SIDATEX BPS Provinsi Riau.</p>
        </div>
        <div>
            @if($isSuperAdminView)
            <a href="{{ route('trash-data') }}" id="headerTrashLink" style="text-decoration: none; background: #ffffff; border: 1.5px solid #ef4444; color: #ef4444; padding: 0.55rem 1.1rem; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; transition: all 0.2s;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                Sampah Data (<span id="headerTrashCount">{{ $totalTrash ?? 0 }}</span>)
            </a>
            @endif
        </div>
    </div>

    <!-- Kartu Statistik Atas -->
    <div class="stats-grid {{ $canViewPrivateView ? '' : 'stats-grid-3' }}">
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Total File</span>
                <span class="stat-value">{{ number_format($totalFile, 0, ',', '.') }}</span>
            </div>
            <div class="stat-icon" style="background: #f0f9ff; color: #0284c7;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Terverifikasi (Public / Rilis)</span>
                <span class="stat-value">{{ number_format($terverifikasi, 0, ',', '.') }}</span>
            </div>
            <div class="stat-icon" style="background: #ecfdf5; color: #10b981;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            </div>
        </div>

        @if($canViewPrivateView)
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Data Private</span>
                <span class="stat-value">{{ number_format($pending, 0, ',', '.') }}</span>
            </div>
            <div class="stat-icon" style="background: #f1f5f9; color: #64748b;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            </div>
        </div>
        @endif

        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Total Ukuran Penyimpanan</span>
                <span class="stat-value">{{ $totalUkuranGB }}</span>
            </div>
            <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            </div>
        </div>
    </div>

    <!-- Filter Card Standard SiPantau -->
    <div class="filter-card-bar">
        <form method="GET" action="{{ route('manajemen-data') }}" class="filter-form-grid" data-sdx-loading data-sdx-loading-title="Menyaring Daftar Batch..." data-sdx-loading-desc="Memuat daftar batch data sesuai kriteria pencarian.">
            <div class="form-group-custom">
                <label for="q">Pencarian Dokumen</label>
                <input type="text" id="q" name="q" value="{{ request('q') }}" class="form-input-custom" placeholder="Nama berkas, batch, atau periode (2025-11)...">
            </div>

            <div class="form-group-custom">
                <label for="tahun">Tahun</label>
                <select id="tahun" name="tahun" class="form-select-custom">
                    <option value="ALL">-- Semua Tahun --</option>
                    @foreach(($availableYears ?? []) as $yearOpt)
                        <option value="{{ $yearOpt }}" {{ (string) request('tahun') === (string) $yearOpt ? 'selected' : '' }}>{{ $yearOpt }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group-custom">
                <label for="periode">Periode Data</label>
                <select id="periode" name="periode" class="form-select-custom">
                    <option value="ALL">-- Semua Periode --</option>
                    @foreach(($availablePeriods ?? []) as $periodeOpt)
                        <option value="{{ $periodeOpt }}" {{ request('periode') === $periodeOpt ? 'selected' : '' }}>{{ $periodeOpt }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group-custom">
                <label for="status">Status Verifikasi</label>
                <select id="status" name="status" class="form-select-custom">
                    <option value="ALL">-- Semua Status --</option>
                    <option value="RILIS" {{ request('status') === 'RILIS' ? 'selected' : '' }}>Rilis</option>
                    @if($canViewPrivateView)
                    <option value="PRIVATE" {{ request('status') === 'PRIVATE' ? 'selected' : '' }}>Private</option>
                    @endif
                </select>
            </div>

            <div class="form-group-custom">
                <label for="tipe_sumber">Metodologi</label>
                <select id="tipe_sumber" name="tipe_sumber" class="form-select-custom">
                    <option value="ALL">-- Semua Metodologi --</option>
                    <option value="distribusi" {{ request('tipe_sumber') === 'distribusi' ? 'selected' : '' }}>Distribusi</option>
                    <option value="neraca" {{ request('tipe_sumber') === 'neraca' ? 'selected' : '' }}>Neraca</option>
                </select>
            </div>

            <div class="form-group-custom">
                <label for="jenis_data">Jenis Data</label>
                <select id="jenis_data" name="jenis_data" class="form-select-custom">
                    <option value="ALL">-- Semua Jenis --</option>
                    <option value="Ekspor" {{ request('jenis_data') === 'Ekspor' ? 'selected' : '' }}>Ekspor</option>
                    <option value="Impor" {{ request('jenis_data') === 'Impor' ? 'selected' : '' }}>Impor</option>
                </select>
            </div>

            <div class="form-group-custom">
                <label for="per_page">Data per Halaman</label>
                <select id="per_page" name="per_page" class="form-select-custom">
                    <option value="10" {{ request('per_page', 10) == 10 ? 'selected' : '' }}>10 data</option>
                    <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25 data</option>
                    <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50 data</option>
                    <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>100 data</option>
                </select>
            </div>

            <div style="display: flex; gap: 0.5rem; align-items: flex-end;">
                <a href="{{ route('manajemen-data') }}" class="btn-reset-filter" title="Reset filter">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                    Reset Filter
                </a>
                <button type="submit" class="btn-submit-filter">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Bar Aksi Export Daftar Batch & Ekspor Transaksi Batch Terpilih -->
    <div class="table-action-bar">
        <div class="action-group-left">
            <span id="selectedCountBadge" style="font-size: 0.82rem; font-weight: 600; color: #475569; background: #f1f5f9; padding: 0.3rem 0.75rem; border-radius: 9999px;">0 data dipilih</span>
        </div>
        <div class="action-group-right">
            <button type="button" id="btnExportBatchList" class="sdx-btn-export-excel" title="Unduh seluruh daftar batch sesuai filter aktif ke Excel (.xlsx)">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                <span>Export Daftar Batch (Excel)</span>
            </button>
            <button type="button" class="btn-bps-export btn-export-excel" data-action="export-selected-excel" title="Ekspor transaksi batch terpilih ke Excel (.xlsx)">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><path d="M3 9h18"/><path d="M9 21V9"/></svg>
                <span>Export Transaksi Terpilih (.xlsx)</span>
            </button>
        </div>
    </div>

    <!-- Toolbar Aksi Massal (muncul & aktif saat minimal 1 data dipilih) -->
    <div id="bulkActionToolbar" class="bulk-action-toolbar" hidden>
        <div class="bulk-toolbar-info">
            <span id="bulkSelectedCountText" class="bulk-count-pill">0 data dipilih</span>
            <button type="button" id="btnBulkCancel" class="btn-bulk-cancel" disabled>
                Batalkan Pilihan
            </button>
        </div>
        <div class="bulk-toolbar-actions">
            @if($isSuperAdminView)
            <button type="button" id="btnBulkDelete" class="btn-bulk-danger" disabled>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                Hapus yang Dipilih
            </button>
            @endif
        </div>
    </div>

    <!-- Tabel Daftar Data -->
    <div class="table-container" tabindex="0" role="region" aria-label="Tabel daftar batch manajemen data">
        <table class="custom-table">
            <thead>
                @php
                    $activeSortBy = $sortBy ?? request('sort_by', 'periode');
                    $activeSortDir = $sortDir ?? request('sort_dir', 'desc');
                    $nextDir = fn (string $col, string $default = 'asc') => ($activeSortBy === $col)
                        ? ($activeSortDir === 'asc' ? 'desc' : 'asc')
                        : $default;
                @endphp
                <tr>
                    <th style="width: 40px; text-align: center;">No</th>
                    <th style="width: 42px; text-align: center;">
                        <input type="checkbox" id="selectAllCheckbox" class="checkbox-box" aria-label="Pilih semua data pada halaman ini">
                    </th>
                    <th data-sdx-server-sort="nama_file" data-sdx-sort-active="{{ $activeSortBy === 'nama_file' ? $activeSortDir : 'none' }}">
                        <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'nama_file', 'sort_dir' => $nextDir('nama_file', 'asc'), 'page' => 1]) }}">Nama Dokumen &amp; Batch</a>
                    </th>
                    <th data-sdx-server-sort="periode" data-sdx-sort-active="{{ $activeSortBy === 'periode' ? $activeSortDir : 'none' }}">
                        <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'periode', 'sort_dir' => $nextDir('periode', 'desc'), 'page' => 1]) }}">Periode Data</a>
                    </th>
                    <th data-sdx-server-sort="ukuran_file" data-sdx-sort-active="{{ $activeSortBy === 'ukuran_file' ? $activeSortDir : 'none' }}">
                        <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'ukuran_file', 'sort_dir' => $nextDir('ukuran_file', 'desc'), 'page' => 1]) }}">Ukuran Berkas</a>
                    </th>
                    <th data-sdx-server-sort="status" data-sdx-sort-active="{{ $activeSortBy === 'status' ? $activeSortDir : 'none' }}">
                        <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'status', 'sort_dir' => $nextDir('status', 'asc'), 'page' => 1]) }}">Status Rilis</a>
                    </th>
                    <th style="text-align: center; width: 140px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($dokumens as $index => $doc)
                @php
                    $docId = $doc->batch_id ?? $doc->id ?? $index;
                    $isDbf = str_ends_with(strtolower($doc->nama_file), '.dbf');
                    $tahunInt = (int) ($doc->periode_tahun ?? 0);
                    $bulanInt = (int) ($doc->periode_bulan ?? 0);
                    $periodeDisplay = ($tahunInt >= 2000 && $bulanInt >= 1 && $bulanInt <= 12)
                        ? sprintf('%04d-%02d', $tahunInt, $bulanInt)
                        : '—';
                @endphp
                <tr data-batch-id="{{ $docId }}">
                    <td style="text-align: center; font-weight: 600; color: #64748b;">
                        {{ $dokumens->firstItem() + $index }}
                    </td>
                    <td style="text-align: center;">
                        <input type="checkbox" name="batch_ids[]" value="{{ $docId }}" data-name="{{ $doc->nama_file }}" aria-label="Pilih {{ $doc->nama_file }}" class="checkbox-box batch-checkbox">
                    </td>
                    <td>
                        <div class="doc-info">
                            @if($isDbf)
                                <div class="doc-icon-dbf">DBF</div>
                            @else
                                <div class="doc-icon-excel">XLS</div>
                            @endif
                            <div class="doc-text">
                                <h4>
                                    <a href="{{ route('manajemen-data.show', $docId) }}" style="color: inherit; text-decoration: none;" title="Buka halaman detail &amp; transaksi {{ $doc->nama_file }}">
                                        @if(strlen($doc->nama_file) > 38)
                                            <span>{{ \Illuminate\Support\Str::limit($doc->nama_file, 35) }}</span>
                                        @else
                                            <span>{{ $doc->nama_file }}</span>
                                        @endif
                                    </a>
                                </h4>
                                <p>{{ $doc->jenis_data ?? 'Data Distribusi' }} &bull; Batch #{{ $doc->batch_id }} &bull; <strong style="color: #0284c7;">{{ number_format($doc->total_transaksi ?? 0, 0, ',', '.') }} Transaksi</strong></p>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge-periode-data">{{ $periodeDisplay }}</span>
                    </td>
                    <td style="color: #475569; font-weight: 600;">{{ $doc->ukuran_file ?? 0 }} MB</td>
                    <td>
                        @if($doc->status == 'RILIS' || $doc->status == 'Public')
                            <span class="badge-status badge-status-public">Rilis</span>
                        @else
                            <span class="badge-status badge-status-private">Private</span>
                        @endif
                    </td>
                    <td class="action-cell">
                        <div class="action-buttons-inline">
                            <!-- Tombol Cepat Lihat Detail Batch (Read-Only untuk Semua Role Berwenang) -->
                            <button type="button"
                                class="btn-table-action btn-action-view"
                                data-action="open-batch-detail"
                                data-nama-file="{{ $doc->nama_file }}"
                                data-batch-id="{{ $doc->batch_id }}"
                                data-jenis-data="{{ $doc->jenis_data ?? 'Data Distribusi' }}"
                                data-tipe-sumber="{{ $doc->tipe_sumber ?? 'distribusi' }}"
                                data-periode="{{ $periodeDisplay }}"
                                data-total-transaksi="{{ number_format($doc->total_transaksi ?? 0, 0, ',', '.') }}"
                                data-ukuran="{{ $doc->ukuran_file ?? 0 }} MB"
                                data-status="{{ $doc->status }}"
                                data-uploaded-at="{{ \Carbon\Carbon::parse($doc->created_at)->format('d F Y, H:i') }} WIB"
                                data-released-at="{{ $doc->released_at ? \Carbon\Carbon::parse($doc->released_at)->format('d F Y, H:i') . ' WIB' : 'Belum dirilis' }}"
                                title="Lihat Detail Metadata Batch">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <span>Detail</span>
                            </button>

                            @if($canUseCommentsView)
                            <!-- Tombol Cepat Catatan Verifikasi (Khusus Super Admin & Viewer Eksekutif) -->
                            <button type="button"
                                class="btn-action-icon btn-action-comment"
                                data-action="open-comment-modal"
                                data-batch-id="{{ $docId }}"
                                data-nama-file="{{ $doc->nama_file }}"
                                data-status="{{ $doc->status }}"
                                title="Catatan Verifikasi & Telaah Batch">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                                </svg>
                            </button>
                            @endif

                            @if($isSuperAdminView || $canUseCommentsView)
                            <!-- Dropdown Titik Tiga -->
                            <button type="button" class="btn-action-dots" data-menu-target="menu-{{ $docId }}" title="Pilihan aksi lanjutan">⋮</button>
                            <div class="dropdown-menu" id="menu-{{ $docId }}">
                                @if($canUseCommentsView)
                                <button type="button" data-action="open-comment-modal" data-batch-id="{{ $docId }}" data-nama-file="{{ $doc->nama_file }}" data-status="{{ $doc->status }}">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                    Catatan Telaah
                                </button>
                                @endif
                                <a href="{{ route('manajemen-data.show', $docId) }}" data-sdx-nav-loading data-sdx-loading-title="Membuka Detail Batch..." data-sdx-loading-desc="Memuat rincian metadata dan tabel transaksi batch." style="display: flex; align-items: center; gap: 0.55rem; width: 100%; padding: 0.55rem 0.85rem; color: #1e293b; text-decoration: none; font-size: 0.82rem; font-weight: 600;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
                                    Lihat Transaksi Batch
                                </a>
                                <button type="button" data-action="download-single-excel" data-batch-id="{{ $docId }}">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                    Ekspor Excel (.xlsx)
                                </button>
                                @if($isSuperAdminView)
                                @php
                                    $isDocReleased = ($doc->status === 'RILIS' || $doc->status === 'Public');
                                @endphp
                                @if(!$isDocReleased)
                                <button type="button" data-action="open-edit-modal" data-batch-id="{{ $docId }}" data-nama-file="{{ $doc->nama_file }}" data-jenis-data="{{ $doc->jenis_data ?? 'Ekspor' }}" data-status="{{ $doc->status }}">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
                                    Edit Dokumen
                                </button>
                                @else
                                <button type="button" disabled title="Batch berstatus RILIS terkunci dan tidak dapat diedit secara langsung." style="opacity: 0.55; cursor: not-allowed;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    Terkunci (RILIS)
                                </button>
                                @endif
                                <form action="{{ route('manajemen-data.toggle-release', $docId) }}" method="POST" class="js-toggle-release-form" data-is-released="{{ $isDocReleased ? '1' : '0' }}" data-nama-file="{{ $doc->nama_file }}" data-sdx-loading data-sdx-loading-title="Memperbarui Status Rilis..." data-sdx-loading-desc="Menyelaraskan status batch pada data mart statistik." style="margin: 0; padding: 0;">
                                    @csrf
                                    <button type="submit" style="{{ ($doc->status == 'RILIS' || $doc->status == 'Public') ? 'color: #b45309;' : 'color: #065f46;' }}">
                                        @if($doc->status == 'RILIS' || $doc->status == 'Public')
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                            Tarik ke Private
                                        @else
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                                            Publish ke Public
                                        @endif
                                    </button>
                                </form>
                                <form action="{{ route('manajemen-data.destroy', $docId) }}" method="POST" class="js-move-trash-form" data-nama-file="{{ $doc->nama_file }}" data-sdx-loading data-sdx-loading-title="Memindahkan ke Trash..." data-sdx-loading-desc="Mengarsipkan batch terpilih ke folder Trash." style="margin: 0; padding: 0;">
                                    @csrf
                                    <button type="submit" style="color: #ef4444;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        Hapus ke Trash
                                    </button>
                                </form>
                                @endif
                            </div>
                            @else
                            <!-- Pegawai BPS: Hanya Unduh Excel untuk data RILIS -->
                            <button type="button" class="btn-table-action" data-action="download-single-excel" data-batch-id="{{ $docId }}" title="Unduh data batch RILIS ke Excel (.xlsx)" style="background: #ecfdf5; border-color: #a7f3d0; color: #065f46;">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                <span>Unduh Excel</span>
                            </button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 3rem 1rem; color: #64748b;">
                        Tidak ada dokumen batch data yang sesuai dengan pencarian atau filter.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        <!-- Navigasi Pagination Berangka Rapi & Indikator Record -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem; flex-wrap: wrap; gap: 1rem;">
            <div style="font-size: 0.82rem; color: #64748b;">
                @if($dokumens->total() > 0)
                    Menampilkan data <strong>{{ $dokumens->firstItem() }}</strong> &ndash; <strong>{{ $dokumens->lastItem() }}</strong> dari total <strong>{{ number_format($dokumens->total(), 0, ',', '.') }}</strong> batch
                @else
                    Menampilkan 0 data
                @endif
            </div>
            <div>
                {{ $dokumens->links('partials.pagination') }}
            </div>
        </div>
    </div>
    </div>
</div>

@if($isSuperAdminView)
<!-- Native Dialog Konfirmasi Hapus Massal ke Trash -->
<dialog id="bulkDeleteDialog" class="bps-confirm-dialog" aria-labelledby="bulkDeleteDialogTitle">
    <div class="bps-dialog-body">
        <h1 id="bulkDeleteDialogTitle" class="bps-dialog-title">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2.2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
            Konfirmasi Hapus Massal ke Trash
        </h1>
        <p class="bps-dialog-desc">
            Apakah Anda yakin ingin memindahkan <strong id="bulkDeleteCountText">0</strong> data terpilih ke Trash? Data masih dapat dipulihkan kembali dari halaman Trash Data.
        </p>
        <ul id="bulkDeletePreviewList" class="bps-dialog-preview"></ul>
    </div>
    <div class="bps-dialog-actions">
        <button type="button" id="btnCancelBulkDeleteDialog" class="btn-bulk-cancel" autofocus>Batal</button>
        <button type="button" id="btnConfirmBulkDelete" class="btn-bulk-danger">Ya, Hapus ke Trash</button>
    </div>
</dialog>
@endif

@if($canUseCommentsView)
<!-- Modal Catatan Verifikasi & Telaah Batch (Viewer Eksekutif & Super Admin) -->
<div id="modal-komentar" class="modal-overlay">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <h3>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                    Catatan Verifikasi &amp; Telaah
                </h3>
                <p id="comment_modal_subtitle" style="margin: 0.2rem 0 0; font-size: 0.8rem; color: #64748b;">Batch #... &bull; File ...</p>
            </div>
            <button type="button" class="modal-close-btn" data-action="close-comment-modal" aria-label="Tutup modal komentar">&times;</button>
        </div>

        <!-- Daftar Komentar / Timeline -->
        <div class="comments-timeline" id="commentsTimeline">
            <div class="comment-empty-state">Memuat catatan verifikasi...</div>
        </div>

        <!-- Input Komentar Baru (Super Admin & Viewer Eksekutif) -->
        <div style="border-top: 1px solid #e2e8f0; padding-top: 1rem;">
            <form id="form-add-comment">
                <input type="hidden" id="comment_batch_id" name="batch_id" value="">
                <div style="margin-bottom: 0.75rem;">
                    <label for="input_komentar" style="display: block; font-size: 0.8rem; font-weight: 700; color: #475569; margin-bottom: 0.35rem;">
                        Tambah Catatan Telaah / Arahan
                    </label>
                    <textarea id="input_komentar" name="komentar" rows="3" required placeholder="Tuliskan catatan hasil telaah, temuan anomali, atau arahan verifikasi..." style="width: 100%; box-sizing: border-box; padding: 0.6rem 0.85rem; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; outline: none; font-family: inherit; resize: vertical;"></textarea>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 0.6rem;">
                    <button type="button" data-action="close-comment-modal" style="padding: 0.5rem 1rem; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; border-radius: 6px; font-weight: 600; font-size: 0.82rem; cursor: pointer;">Tutup</button>
                    <button type="submit" id="btnSubmitComment" style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.5rem 1.2rem; border: none; background: #0284c7; color: white; border-radius: 6px; font-weight: 600; font-size: 0.82rem; cursor: pointer;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                        Kirim Catatan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($isSuperAdminView)
<!-- Modal Edit Dokumen -->
<div id="modal-edit" class="modal-overlay">
    <div class="modal-card" style="max-width: 480px;">
        <div class="modal-header">
            <h3>Edit Dokumen Data</h3>
            <button type="button" class="modal-close-btn" data-action="close-edit-modal" aria-label="Tutup modal edit">&times;</button>
        </div>
        <form id="form-edit-batch" method="POST" action="" data-sdx-loading data-sdx-loading-title="Menyimpan Perubahan..." data-sdx-loading-desc="Memperbarui metadata dokumen batch.">
            @csrf
            <div style="margin-bottom: 1.2rem;">
                <label style="display: block; font-weight: 600; color: #475569; margin-bottom: 0.4rem; font-size: 0.85rem;">Nama Dokumen / File</label>
                <input type="text" name="nama_file" id="edit_nama_file" required style="width: 100%; padding: 0.65rem 0.85rem; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.9rem; box-sizing: border-box; outline: none;">
            </div>
            <div style="margin-bottom: 1.2rem;">
                <label style="display: block; font-weight: 600; color: #475569; margin-bottom: 0.4rem; font-size: 0.85rem;">Jenis Perdagangan</label>
                <select name="jenis_data" id="edit_jenis_data" required style="width: 100%; padding: 0.65rem 0.85rem; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.9rem; box-sizing: border-box; background: white; outline: none;">
                    <option value="Ekspor">Ekspor</option>
                    <option value="Impor">Impor</option>
                </select>
            </div>
            <div style="margin-bottom: 1.5rem; padding: 0.75rem 1rem; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 0.85rem; color: #64748b;">Status Saat Ini:</span>
                    <span id="edit_status_info" style="font-weight: 700; font-size: 0.9rem;"></span>
                </div>
                <p style="margin: 0.3rem 0 0 0; font-size: 0.75rem; color: #94a3b8;">*Status Private tidak otomatis berubah menjadi Public saat melakukan pengeditan nama.</p>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                <button type="button" data-action="close-edit-modal" style="padding: 0.6rem 1.2rem; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; border-radius: 6px; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Batal</button>
                <button type="submit" style="padding: 0.6rem 1.4rem; border: none; background: #0284c7; color: white; border-radius: 6px; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Modal Pop-up Detail Dokumen Batch (SiPantau Style) -->
<div id="modalBatchDetail" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modalBatchDetailTitle">
    <div class="modal-card" style="max-width: 520px;">
        <div class="modal-header">
            <h3 id="modalBatchDetailTitle">Detail Dokumen &amp; Batch</h3>
            <button type="button" class="modal-close-btn" data-action="close-batch-detail" aria-label="Tutup detail batch">&times;</button>
        </div>
        <div class="batch-detail-body">
            <div>
                <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Nama Berkas Lengkap:</label>
                <div id="detailBatchFileName" style="font-size: 0.9rem; font-weight: 600; color: #0f172a; word-break: break-all; background: #f8fafc; padding: 0.6rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 0.25rem;"></div>
            </div>
            <div class="batch-detail-grid-2">
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Nomor Batch:</label>
                    <div id="detailBatchId" style="font-size: 0.88rem; font-weight: 600; color: #1e293b; background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 0.25rem;"></div>
                </div>
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Tipe Metodologi:</label>
                    <div id="detailBatchSource" style="font-size: 0.88rem; font-weight: 600; color: #1e293b; background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 0.25rem; text-transform: capitalize;"></div>
                </div>
            </div>
            <div class="batch-detail-grid-2">
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Periode Data:</label>
                    <div id="detailBatchPeriod" style="font-size: 0.88rem; font-weight: 600; color: #1e293b; background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 0.25rem;"></div>
                </div>
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Jumlah Transaksi:</label>
                    <div id="detailBatchRows" style="font-size: 0.88rem; font-weight: 700; color: #0284c7; background: #f0f9ff; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #bae6fd; margin-top: 0.25rem;"></div>
                </div>
            </div>
            <div class="batch-detail-grid-2">
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Status Rilis:</label>
                    <div id="detailBatchStatus" style="font-size: 0.88rem; font-weight: 700; margin-top: 0.25rem;"></div>
                </div>
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Ukuran Berkas:</label>
                    <div id="detailBatchSize" style="font-size: 0.88rem; font-weight: 600; color: #1e293b; background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 0.25rem;"></div>
                </div>
            </div>
            <div class="batch-detail-grid-2">
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Waktu Unggah:</label>
                    <div id="detailBatchUploaded" style="font-size: 0.82rem; color: #475569; margin-top: 0.25rem;"></div>
                </div>
                <div>
                    <label style="display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Waktu Rilis:</label>
                    <div id="detailBatchReleased" style="font-size: 0.82rem; color: #475569; margin-top: 0.25rem;"></div>
                </div>
            </div>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.6rem; border-top: 1px solid #f1f5f9; padding-top: 0.9rem; flex-shrink: 0;">
            <a id="detailBatchPageLink" href="#" class="sdx-btn sdx-btn-primary sdx-btn-sm">
                Buka Halaman Detail &amp; Transaksi
            </a>
            <button type="button" id="btnCloseBatchDetail" data-action="close-batch-detail" class="sdx-btn sdx-btn-secondary">Tutup</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
    function toggleMenu(menuId) {
        document.querySelectorAll('.dropdown-menu').forEach(menu => {
            if(menu.id !== menuId) menu.classList.remove('show');
        });
        const selectedMenu = document.getElementById(menuId);
        if (selectedMenu) selectedMenu.classList.toggle('show');
    }

    document.addEventListener('click', function(event) {
        if (!event.target.closest('.btn-action-dots')) {
            document.querySelectorAll('.dropdown-menu').forEach(menu => {
                menu.classList.remove('show');
            });
        }
    });

    function toggleSelectAll(masterCheckbox) {
        const checkboxes = document.querySelectorAll('.batch-checkbox');
        checkboxes.forEach(cb => {
            cb.checked = masterCheckbox.checked;
        });
        updateSelectedCount();
    }

    function updateSelectedCount() {
        const allCheckboxes = document.querySelectorAll('.batch-checkbox');
        const checked = document.querySelectorAll('.batch-checkbox:checked');
        const count = checked.length;
        const labelText = `${count} data dipilih`;

        allCheckboxes.forEach(cb => {
            const row = cb.closest('tr');
            if (row) {
                row.classList.toggle('row-selected', cb.checked);
            }
        });

        const badge = document.getElementById('selectedCountBadge');
        if (badge) {
            badge.textContent = labelText;
        }

        const bulkBadge = document.getElementById('bulkSelectedCountText');
        if (bulkBadge) {
            bulkBadge.textContent = labelText;
        }

        const toolbar = document.getElementById('bulkActionToolbar');
        if (toolbar) {
            toolbar.hidden = (count === 0);
        }

        const btnCancel = document.getElementById('btnBulkCancel');
        if (btnCancel) {
            btnCancel.disabled = (count === 0);
        }

        const btnDelete = document.getElementById('btnBulkDelete');
        if (btnDelete) {
            btnDelete.disabled = (count === 0);
        }

        const master = document.getElementById('selectAllCheckbox');
        if (master) {
            master.checked = (allCheckboxes.length > 0 && count === allCheckboxes.length);
            master.indeterminate = (count > 0 && count < allCheckboxes.length);
        }
    }

    function clearBatchSelection() {
        document.querySelectorAll('.batch-checkbox').forEach(cb => {
            cb.checked = false;
        });
        const master = document.getElementById('selectAllCheckbox');
        if (master) {
            master.checked = false;
            master.indeterminate = false;
        }
        updateSelectedCount();
    }

    function getSelectedBatchIds() {
        const checked = document.querySelectorAll('.batch-checkbox:checked');
        return Array.from(checked).map(cb => cb.value);
    }

    function showBulkNotice(message, type) {
        const banner = document.getElementById('bulkActionNotice');
        const textEl = document.getElementById('bulkActionNoticeText');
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

    function hideBulkNotice() {
        const banner = document.getElementById('bulkActionNotice');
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

    async function refreshManagementArea() {
        const dynamicArea = document.getElementById('managementDynamicArea');
        if (!dynamicArea) return;

        try {
            let targetUrl = new URL(window.location.href);
            let res = await fetch(targetUrl.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) return;

            let html = await res.text();
            let doc = new DOMParser().parseFromString(html, 'text/html');
            let newArea = doc.getElementById('managementDynamicArea');
            if (!newArea) return;

            const currentPage = Number(targetUrl.searchParams.get('page') || 1);
            if (currentPage > 1 && newArea.querySelectorAll('.batch-checkbox').length === 0) {
                targetUrl.searchParams.set('page', String(currentPage - 1));
                res = await fetch(targetUrl.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (res.ok) {
                    html = await res.text();
                    doc = new DOMParser().parseFromString(html, 'text/html');
                    newArea = doc.getElementById('managementDynamicArea') || newArea;
                    window.history.replaceState({}, '', targetUrl.toString());
                }
            }

            dynamicArea.innerHTML = newArea.innerHTML;
            updateSelectedCount();
        } catch (err) {
            console.error('Gagal memperbarui daftar manajemen data:', err);
        }
    }

    @if($isSuperAdminView)
    function openBulkDeleteDialog() {
        const checked = Array.from(document.querySelectorAll('.batch-checkbox:checked'));
        if (checked.length === 0) return;

        const dialog = document.getElementById('bulkDeleteDialog');
        const countEl = document.getElementById('bulkDeleteCountText');
        const listEl = document.getElementById('bulkDeletePreviewList');
        if (!dialog || !countEl || !listEl) return;

        countEl.textContent = String(checked.length);
        listEl.innerHTML = '';

        const maxPreview = 5;
        checked.slice(0, maxPreview).forEach(cb => {
            const li = document.createElement('li');
            li.textContent = cb.dataset.name || ('Batch #' + cb.value);
            listEl.appendChild(li);
        });
        if (checked.length > maxPreview) {
            const liMore = document.createElement('li');
            liMore.textContent = `...dan ${checked.length - maxPreview} data lainnya`;
            listEl.appendChild(liMore);
        }

        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    }

    function closeBulkDeleteDialog() {
        const dialog = document.getElementById('bulkDeleteDialog');
        if (!dialog) return;
        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
        dialog.returnValue = '';
    }

    async function executeBulkDelete() {
        const ids = getSelectedBatchIds().map(id => Number(id));
        if (ids.length === 0) {
            closeBulkDeleteDialog();
            return;
        }

        const btnConfirm = document.getElementById('btnConfirmBulkDelete');
        const btnCancel = document.getElementById('btnCancelBulkDeleteDialog');
        if (btnConfirm) {
            btnConfirm.disabled = true;
            btnConfirm.textContent = 'Memproses...';
        }
        if (btnCancel) btnCancel.disabled = true;

        closeBulkDeleteDialog();
        window.SidatexUI?.showLoading('Menghapus Batch Terpilih...', 'Memindahkan dokumen batch yang dipilih ke Trash.');

        try {
            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const response = await fetch('{{ route('manajemen-data.bulk-delete') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ batch_ids: ids })
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.success) {
                showBulkNotice(data.message || 'Gagal memindahkan data terpilih ke Trash.', 'error');
                return;
            }

            const noticeType = data.partial ? 'warning' : 'success';
            showBulkNotice(data.message || `${ids.length} data berhasil dipindahkan ke Trash.`, noticeType);
            if (typeof data.total_trash !== 'undefined') {
                updateSidebarTrashBadge(data.total_trash);
            }
            await refreshManagementArea();
        } catch (err) {
            console.error(err);
            closeBulkDeleteDialog();
            showBulkNotice('Terjadi kesalahan jaringan saat menghapus data terpilih.', 'error');
        } finally {
            window.SidatexUI?.hideLoading(true);
            if (btnConfirm) {
                btnConfirm.disabled = false;
                btnConfirm.textContent = 'Ya, Hapus ke Trash';
            }
            if (btnCancel) btnCancel.disabled = false;
        }
    }
    @endif

    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('btnBulkNoticeClose')?.addEventListener('click', hideBulkNotice);

        const dynamicArea = document.getElementById('managementDynamicArea');
        if (dynamicArea) {
            dynamicArea.addEventListener('click', function(e) {
                const dotsBtn = e.target.closest('.btn-action-dots[data-menu-target]');
                if (dotsBtn) {
                    toggleMenu(dotsBtn.dataset.menuTarget);
                    return;
                }

                const btn = e.target.closest('button');
                if (!btn) return;

                if (btn.id === 'btnExportBatchList') {
                    exportFilteredBatchList(btn);
                    return;
                }
                if (btn.id === 'btnBulkCancel') {
                    clearBatchSelection();
                    return;
                }
                @if($isSuperAdminView)
                if (btn.id === 'btnBulkDelete' && typeof openBulkDeleteDialog === 'function') {
                    openBulkDeleteDialog();
                    return;
                }
                @endif

                const action = btn.dataset.action;
                if (action === 'export-selected-excel') {
                    exportSelected('excel', btn);
                } else if (action === 'open-batch-detail') {
                    openBatchDetailModal(
                        btn.dataset.namaFile,
                        btn.dataset.batchId,
                        btn.dataset.jenisData,
                        btn.dataset.tipeSumber,
                        btn.dataset.periode,
                        btn.dataset.totalTransaksi,
                        btn.dataset.ukuran,
                        btn.dataset.status,
                        btn.dataset.uploadedAt,
                        btn.dataset.releasedAt
                    );
                @if($canUseCommentsView)
                } else if (action === 'open-comment-modal') {
                    openCommentModal(Number(btn.dataset.batchId), btn.dataset.namaFile, btn.dataset.status);
                @endif
                } else if (action === 'download-single-excel') {
                    downloadSingleExport(Number(btn.dataset.batchId), 'excel', btn);
                @if($isSuperAdminView)
                } else if (action === 'open-edit-modal') {
                    openEditModal(Number(btn.dataset.batchId), btn.dataset.namaFile, btn.dataset.jenisData, btn.dataset.status);
                @endif
                }
            });

            dynamicArea.addEventListener('change', function(e) {
                if (e.target.matches('#selectAllCheckbox')) {
                    toggleSelectAll(e.target);
                } else if (e.target.matches('.batch-checkbox')) {
                    updateSelectedCount();
                }
            });

            dynamicArea.addEventListener('submit', function(e) {
                const toggleForm = e.target.closest('form.js-toggle-release-form');
                if (toggleForm && typeof handleToggleReleaseSubmit === 'function') {
                    const proceed = handleToggleReleaseSubmit(
                        e,
                        toggleForm,
                        toggleForm.dataset.isReleased === '1',
                        toggleForm.dataset.namaFile || ''
                    );
                    if (proceed === false) {
                        e.preventDefault();
                    }
                    return;
                }

                const trashForm = e.target.closest('form.js-move-trash-form');
                if (trashForm) {
                    const fileName = trashForm.dataset.namaFile || 'Dokumen';
                    if (!confirm(`Apakah Anda yakin ingin memindahkan dokumen '${fileName}' ke Trash? Data dapat dipulihkan kembali sewaktu-waktu.`)) {
                        e.preventDefault();
                    }
                }
            });
        }

        @if($isSuperAdminView)
        document.getElementById('btnCancelBulkDeleteDialog')?.addEventListener('click', closeBulkDeleteDialog);
        document.getElementById('btnConfirmBulkDelete')?.addEventListener('click', executeBulkDelete);

        document.querySelectorAll('[data-action="close-edit-modal"]').forEach(btn => {
            btn.addEventListener('click', closeEditModal);
        });

        document.getElementById('btnCloseTarikRilisModal')?.addEventListener('click', closeTarikRilisModal);
        document.getElementById('btnSubmitTarikRilisForm')?.addEventListener('click', submitTarikRilisForm);

        const bulkDeleteDialog = document.getElementById('bulkDeleteDialog');
        if (bulkDeleteDialog) {
            bulkDeleteDialog.addEventListener('close', function() {
                bulkDeleteDialog.returnValue = '';
            });
        }
        @endif

        @if($canUseCommentsView)
        document.querySelectorAll('[data-action="close-comment-modal"]').forEach(btn => {
            btn.addEventListener('click', closeCommentModal);
        });
        document.getElementById('form-add-comment')?.addEventListener('submit', submitComment);
        @endif

        const modalBatchDetail = document.getElementById('modalBatchDetail');
        if (modalBatchDetail) {
            modalBatchDetail.addEventListener('click', function(e) {
                if (e.target === modalBatchDetail) {
                    closeBatchDetailModal();
                }
            });
        }
        document.querySelectorAll('[data-action="close-batch-detail"]').forEach(btn => {
            btn.addEventListener('click', closeBatchDetailModal);
        });

        const manajemenTahunEl = document.getElementById('tahun');
        const manajemenPeriodeEl = document.getElementById('periode');
        if (manajemenTahunEl && manajemenPeriodeEl) {
            const allPeriodeOptions = Array.from(manajemenPeriodeEl.options)
                .filter(opt => opt.value !== 'ALL')
                .map(opt => opt.value);

            const syncPeriodeByTahun = () => {
                const selectedYear = manajemenTahunEl.value || 'ALL';
                const curPeriode = manajemenPeriodeEl.value || 'ALL';
                const allowed = (selectedYear === 'ALL')
                    ? allPeriodeOptions
                    : allPeriodeOptions.filter(p => p.startsWith(selectedYear + '-'));

                manajemenPeriodeEl.innerHTML = '';
                const allOpt = document.createElement('option');
                allOpt.value = 'ALL';
                allOpt.textContent = '-- Semua Periode --';
                manajemenPeriodeEl.appendChild(allOpt);

                allowed.forEach(p => {
                    const opt = document.createElement('option');
                    opt.value = p;
                    opt.textContent = p;
                    manajemenPeriodeEl.appendChild(opt);
                });

                manajemenPeriodeEl.value = (curPeriode !== 'ALL' && allowed.includes(curPeriode)) ? curPeriode : 'ALL';
            };

            syncPeriodeByTahun();
            manajemenTahunEl.addEventListener('change', syncPeriodeByTahun);
        }

        updateSelectedCount();
    });

    function exportFilteredBatchList(btnElement) {
        // Ekspor mengikuti query filter yang benar-benar sudah diterapkan pada tabel Manajemen Data
        const curParams = new URLSearchParams(window.location.search);
        const params = new URLSearchParams();
        ['q', 'tahun', 'periode', 'status', 'tipe_sumber', 'jenis_data', 'sort_by', 'sort_dir'].forEach((key) => {
            const val = curParams.get(key);
            if (val && val.trim() !== '' && val !== 'ALL') {
                params.set(key, val.trim());
            }
        });

        const qs = params.toString();
        const url = `{{ route('manajemen-data.export-list') }}` + (qs ? `?${qs}` : '');
        window.SidatexUI?.downloadFile(url, btnElement, {
            loadingText: 'Menyiapkan Excel...',
            fallbackFilename: 'Daftar_Batch_Data.xlsx',
            successMessage: 'Daftar batch terfilter berhasil diunduh ke Excel.',
        });
    }

    function exportSelected(format, btnElement = null) {
        const ids = getSelectedBatchIds();
        if (ids.length === 0) {
            window.SidatexUI?.toast('Silakan pilih minimal 1 batch data untuk diekspor.', 'warning');
            return;
        }

        if (format === 'excel') {
            if (ids.length === 1) {
                window.SidatexUI?.downloadFile(`/manajemen-data/${ids[0]}/export`, btnElement, {
                    loadingText: 'Menyiapkan Excel...',
                    successMessage: 'Data transaksi batch berhasil diunduh.',
                });
                return;
            }
            window.SidatexUI?.toast(`Memulai pengunduhan ${ids.length} berkas batch terpilih...`, 'info');
            ids.forEach((id, index) => {
                setTimeout(() => {
                    window.SidatexUI?.downloadFile(`/manajemen-data/${id}/export`);
                }, index * 600);
            });
        }
    }

    function downloadSingleExport(batchId, format, btnElement) {
        if (format === 'excel') {
            window.SidatexUI?.downloadFile(`/manajemen-data/${batchId}/export`, btnElement, {
                loadingText: 'Menyiapkan Excel...',
                successMessage: `Berkas Excel Batch #${batchId} berhasil diunduh.`,
            });
        }
    }

    @if($isSuperAdminView)
    function openEditModal(batchId, namaFile, jenisData, status) {
        document.getElementById('form-edit-batch').action = `/manajemen-data/${batchId}/update`;
        document.getElementById('edit_nama_file').value = namaFile;
        document.getElementById('edit_jenis_data').value = jenisData;
        const isPublic = (status === 'RILIS' || status === 'Public');
        const statusLabel = isPublic ? 'Public' : 'Private';
        const statusColor = isPublic ? '#065f46' : '#475569';
        document.getElementById('edit_status_info').innerHTML = `<span style="color: ${statusColor};">${statusLabel}</span>`;
        document.getElementById('modal-edit').style.display = 'flex';
    }

    function closeEditModal() {
        document.getElementById('modal-edit').style.display = 'none';
    }
    @endif

    @if($canUseCommentsView)
    // ==========================================
    // LOGIKA MODAL CATATAN VERIFIKASI (KOMENTAR)
    // ==========================================
    let activeCommentBatchId = null;

    function openCommentModal(batchId, fileName, status) {
        activeCommentBatchId = batchId;
        const sub = document.getElementById('comment_modal_subtitle');
        if (sub) {
            sub.textContent = `Batch #${batchId} • ${fileName} (${status})`;
        }
        const inputBatchId = document.getElementById('comment_batch_id');
        if (inputBatchId) {
            inputBatchId.value = batchId;
        }
        document.getElementById('modal-komentar').style.display = 'flex';
        fetchComments(batchId);
    }

    function closeCommentModal() {
        document.getElementById('modal-komentar').style.display = 'none';
        activeCommentBatchId = null;
    }

    function fetchComments(batchId) {
        const timeline = document.getElementById('commentsTimeline');
        timeline.innerHTML = '<div class="comment-empty-state">Memuat catatan verifikasi...</div>';

        fetch(`/comments/batch/${batchId}`)
            .then(res => res.json())
            .then(res => {
                if (!res.success) {
                    timeline.innerHTML = `<div class="comment-empty-state" style="color: #dc2626;">${escapeHtml(res.message || 'Gagal memuat catatan.')}</div>`;
                    return;
                }

                if (!res.data || res.data.length === 0) {
                    timeline.innerHTML = `
                        <div class="comment-empty-state">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" style="margin-bottom: 0.5rem;"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <div>Belum ada catatan verifikasi pada batch ini.</div>
                        </div>
                    `;
                    return;
                }

                timeline.innerHTML = '';
                res.data.forEach(item => {
                    const el = document.createElement('div');
                    el.className = 'comment-item';

                    const roleBadgeClass = (item.nama_role === 'Super Admin')
                        ? 'comment-badge-superadmin'
                        : (item.nama_role === 'Viewer Eksekutif' ? 'comment-badge-viewer' : '');

                    const dateStr = item.created_at ? new Date(item.created_at).toLocaleString('id-ID', {
                        day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
                    }) + ' WIB' : '';

                    el.innerHTML = `
                        <div class="comment-meta">
                            <div class="comment-author">
                                <span>${escapeHtml(item.user_name || 'Pengguna')}</span>
                                <span class="comment-badge-role ${escapeHtml(roleBadgeClass)}">${escapeHtml(item.nama_role || 'Staff')}</span>
                            </div>
                            <div class="comment-time">${escapeHtml(dateStr)}</div>
                        </div>
                        <div class="comment-text">${escapeHtml(item.komentar)}</div>
                    `;
                    timeline.appendChild(el);
                });
            })
            .catch(err => {
                console.error(err);
                timeline.innerHTML = '<div class="comment-empty-state" style="color: #dc2626;">Terjadi kesalahan saat memuat catatan verifikasi.</div>';
            });
    }

    function submitComment(event) {
        event.preventDefault();
        const batchId = document.getElementById('comment_batch_id').value;
        const komentar = document.getElementById('input_komentar').value.trim();
        const btn = document.getElementById('btnSubmitComment');

        if (!komentar) {
            alert('Isi komentar tidak boleh kosong.');
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Mengirim...';

        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        window.SidatexUI?.showLoading('Menyimpan Catatan...', 'Mengirim catatan verifikasi batch.');

        fetch('/comments', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                batch_id: batchId,
                komentar: komentar
            })
        })
        .then(res => res.json())
        .then(res => {
            btn.disabled = false;
            btn.innerHTML = `
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                Kirim Catatan
            `;

            if (!res.success) {
                window.SidatexUI?.toast(res.message || 'Gagal menambahkan catatan.', 'error');
                return;
            }

            document.getElementById('input_komentar').value = '';
            fetchComments(batchId);
        })
        .catch(err => {
            console.error(err);
            btn.disabled = false;
            btn.textContent = 'Kirim Catatan';
            window.SidatexUI?.toast('Terjadi kesalahan jaringan saat mengirim catatan.', 'error');
        })
        .finally(() => {
            window.SidatexUI?.hideLoading(true);
        });
    }
    @endif

    window.openBatchDetailModal = function(fileName, batchId, jenisData, tipeSumber, periode, totalRows, ukuran, status, uploadedAt, releasedAt) {
        document.getElementById('detailBatchFileName').textContent = fileName || '—';
        document.getElementById('detailBatchId').textContent = 'Batch #' + batchId;
        document.getElementById('detailBatchSource').textContent = (tipeSumber || 'distribusi') + ' (' + (jenisData || 'Ekspor/Impor') + ')';
        document.getElementById('detailBatchPeriod').textContent = periode || '—';
        document.getElementById('detailBatchRows').textContent = totalRows + ' Baris Transaksi';
        document.getElementById('detailBatchSize').textContent = ukuran || '—';

        const statusEl = document.getElementById('detailBatchStatus');
        statusEl.textContent = (status === 'RILIS' || status === 'Public') ? 'RILIS' : 'PRIVATE';
        if (status === 'RILIS' || status === 'Public') {
            statusEl.style.color = '#15803d';
        } else {
            statusEl.style.color = '#475569';
        }

        document.getElementById('detailBatchUploaded').textContent = uploadedAt || '—';
        document.getElementById('detailBatchReleased').textContent = releasedAt || 'Belum dirilis';
        const pageLink = document.getElementById('detailBatchPageLink');
        if (pageLink) {
            pageLink.setAttribute('href', `/manajemen-data/${batchId}`);
        }
        const modal = document.getElementById('modalBatchDetail');
        if (modal) {
            modal.style.display = 'flex';
            const closeBtn = document.getElementById('btnCloseBatchDetail');
            if (closeBtn) closeBtn.focus();
        }
    };

    window.closeBatchDetailModal = function() {
        const modal = document.getElementById('modalBatchDetail');
        if (modal) modal.style.display = 'none';
    };

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            const modal = document.getElementById('modalBatchDetail');
            if (modal && modal.style.display === 'flex') {
                closeBatchDetailModal();
            }
        }
    });

    function escapeHtml(text) {
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    let pendingRetractForm = null;

    function handleToggleReleaseSubmit(event, form, isReleased, fileName) {
        if (!isReleased) {
            return confirm(`Apakah Anda yakin ingin mempublikasikan batch '${fileName}' ke status RILIS?`);
        }

        if (form.dataset.retractConfirmed === '1') {
            return true;
        }

        event.preventDefault();
        pendingRetractForm = form;
        const modal = document.getElementById('modal-tarik-rilis');
        const nameEl = document.getElementById('tarikRilisDocName');
        const reasonInput = document.getElementById('tarikRilisReason');
        const errEl = document.getElementById('tarikRilisError');
        if (nameEl) nameEl.textContent = fileName;
        if (reasonInput) reasonInput.value = '';
        if (errEl) {
            errEl.textContent = '';
            errEl.style.display = 'none';
        }
        if (modal) {
            modal.style.display = 'flex';
            reasonInput?.focus();
        }
        return false;
    }

    function closeTarikRilisModal() {
        const modal = document.getElementById('modal-tarik-rilis');
        if (modal) modal.style.display = 'none';
        pendingRetractForm = null;
    }

    function submitTarikRilisForm() {
        if (!pendingRetractForm) return;
        const reasonInput = document.getElementById('tarikRilisReason');
        const errEl = document.getElementById('tarikRilisError');
        const reason = (reasonInput ? reasonInput.value : '').trim();

        if (reason.length < 10) {
            if (errEl) {
                errEl.textContent = 'Alasan penarikan status RILIS ke PRIVATE wajib diisi minimal 10 karakter.';
                errEl.style.display = 'block';
            }
            reasonInput?.focus();
            return;
        }

        let hiddenInput = pendingRetractForm.querySelector('input[name="alasan_penarikan"]');
        if (!hiddenInput) {
            hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'alasan_penarikan';
            pendingRetractForm.appendChild(hiddenInput);
        }
        hiddenInput.value = reason;
        pendingRetractForm.dataset.retractConfirmed = '1';

        const targetForm = pendingRetractForm;
        closeTarikRilisModal();
        window.SidatexUI?.showLoading('Memperbarui Status Rilis...', 'Menyelaraskan status batch pada data mart statistik.');
        targetForm.submit();
    }
</script>

<div id="modal-tarik-rilis" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1200; align-items: center; justify-content: center; padding: 1rem;" role="dialog" aria-modal="true" aria-labelledby="tarikRilisModalTitle">
    <div style="background: #ffffff; border-radius: 14px; max-width: 480px; width: 100%; padding: 1.5rem; box-shadow: 0 24px 48px rgba(15, 23, 42, 0.25);">
        <h3 id="tarikRilisModalTitle" style="margin: 0 0 0.5rem 0; font-size: 1.1rem; font-weight: 800; color: #0f172a;">Tarik Publikasi RILIS ke PRIVATE</h3>
        <p style="margin: 0 0 0.75rem 0; font-size: 0.85rem; color: #475569; line-height: 1.5;">
            Anda akan menarik status publikasi batch <strong id="tarikRilisDocName"></strong> dari <strong>RILIS</strong> menjadi <strong>PRIVATE</strong>. Tindakan ini memerlukan alasan resmi dan akan dicatat dalam Activity Log.
        </p>
        <div style="margin-bottom: 1rem;">
            <label for="tarikRilisReason" style="display: block; font-size: 0.8rem; font-weight: 700; color: #1e293b; margin-bottom: 0.35rem;">Alasan Penarikan (minimal 10 karakter) <span style="color: #dc2626;">*</span></label>
            <textarea id="tarikRilisReason" rows="3" maxlength="500" placeholder="Contoh: Koreksi periode/komoditas berdasarkan verifikasi resmi BPS." style="width: 100%; padding: 0.65rem 0.75rem; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.85rem; box-sizing: border-box;"></textarea>
            <div id="tarikRilisError" style="display: none; margin-top: 0.35rem; font-size: 0.78rem; color: #dc2626; font-weight: 600;"></div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 0.65rem;">
            <button type="button" id="btnCloseTarikRilisModal" style="padding: 0.55rem 1rem; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-weight: 600; cursor: pointer;">Batal</button>
            <button type="button" id="btnSubmitTarikRilisForm" style="padding: 0.55rem 1rem; border-radius: 8px; border: none; background: #b45309; color: #ffffff; font-weight: 700; cursor: pointer;">Tarik ke PRIVATE</button>
        </div>
    </div>
</div>
@endpush
