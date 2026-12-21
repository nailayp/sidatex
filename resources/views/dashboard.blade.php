@extends('layouts.app')

@section('title', 'Dashboard Statistik Perdagangan Luar Negeri | SIDATEX BPS Provinsi Riau')

@push('styles')
<!-- Chart.js & Leaflet Maps (Pinned Version + SRI) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js" integrity="sha384-15+MaZPOQzB6LgzespevqKOM2SRE6r5627BhWsFOtm0OQQS0adbw35Gsmt3mxPVE" crossorigin="anonymous" referrerpolicy="no-referrer" nonce="{{ $cspNonce ?? '' }}"></script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous" referrerpolicy="no-referrer" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous" referrerpolicy="no-referrer" nonce="{{ $cspNonce ?? '' }}"></script>

<style>
    /* ===== CSS VARIABLES BPS RIAU (ENTERPRISE BI LIGHT THEME) ===== */
    :root {
        --bps-navy:       #0f1e3d;
        --bps-royal:      #1d4ed8;
        --bps-sky:        #0284c7;
        --bps-teal-dark:  #0d425a;
        --bps-teal:       #017a87;
        --bps-orange:     #f79039;
        --bps-orange-dk:  #c45824;
        --bps-green:      #059669;
        --bps-yellow:     #ffc000;
        --bps-bg-canvas:  #f4f7fa;
        --bps-bg-subtle:  #f8fafc;
        --bps-border:     #e2e8f0;
    }

    /* Kontainer Utama Dashboard SIDATEX */
    .main-content-inner {
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .dashboard-wrapper {
        display: flex;
        flex-direction: column;
        gap: 1.15rem;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: clip;
        padding: 0 0 1.5rem;
        font-family: inherit;
        color: #0f172a;
    }

    /* ===== HEADER IDENTITAS BPS RIAU (LIGHT THEME) ===== */
    .dashboard-header-card {
        background: #ffffff;
        border: 1px solid var(--bps-border);
        border-radius: 14px;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        box-shadow: 0 4px 16px -4px rgba(15, 30, 61, 0.06);
        display: flex;
        flex-direction: column;
    }

    .bps-tricolor-bar {
        height: 4px;
        width: 100%;
        display: grid;
        grid-template-columns: repeat(3, 1fr);
    }
    .bps-tricolor-bar .seg-teal { background: var(--bps-teal); }
    .bps-tricolor-bar .seg-green { background: var(--bps-royal); }
    .bps-tricolor-bar .seg-orange { background: var(--bps-orange); }

    .dashboard-header-badges {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .badge-period-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.38rem;
        padding: 0.34rem 0.78rem;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 700;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        white-space: nowrap;
    }

    .kpi-icon-chip {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .chart-empty-overlay {
        position: absolute;
        inset: 0;
        display: none;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 1rem;
        color: #94a3b8;
        font-size: 0.82rem;
        background: rgba(255, 255, 255, 0.88);
    }

    .dashboard-header-inner {
        padding: 1.2rem 1.5rem 0;
        display: flex;
        flex-direction: column;
        gap: 0.9rem;
    }

    .dashboard-title-row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 0.85rem;
    }

    .dashboard-title-group {
        display: flex;
        align-items: flex-start;
        gap: 0.8rem;
    }

    .dashboard-title-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        color: var(--bps-teal);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-top: 2px;
    }

    .dashboard-title-group h1 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.38rem;
        font-weight: 800;
        color: var(--bps-navy);
        margin: 0;
        letter-spacing: -0.02em;
        line-height: 1.25;
    }

    .dashboard-title-group p {
        font-size: 0.84rem;
        color: #64748b;
        margin: 0.2rem 0 0 0;
    }

    /* ===== SEGMENTED SWITCHERS (Light Subtle Container) ===== */
    .segmented-switchers-row {
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
        padding: 0.8rem 1rem;
        background: var(--bps-bg-subtle);
        border: 1px solid var(--bps-border);
        border-radius: 10px;
    }

    .switcher-row {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        flex-wrap: wrap;
    }

    .switcher-label-wrapper {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        min-width: 112px;
    }

    .switcher-label {
        font-size: 0.76rem;
        font-weight: 800;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .segmented-pills {
        display: inline-flex;
        background: #e2e8f0;
        padding: 3px;
        border-radius: 8px;
        gap: 3px;
        flex-wrap: wrap;
    }

    .segmented-pill-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid transparent;
        background: transparent;
        padding: 0.38rem 0.85rem;
        min-height: 34px;
        font-size: 0.8rem;
        font-weight: 700;
        color: #475569;
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.15s ease;
        white-space: nowrap;
    }

    .segmented-pill-btn:hover {
        color: var(--bps-navy);
        background: rgba(255, 255, 255, 0.7);
    }

    .segmented-pill-btn.active {
        background: var(--bps-teal-dark);
        color: #ffffff;
        border-color: var(--bps-teal-dark);
        box-shadow: 0 1px 3px rgba(13, 66, 90, 0.25);
    }

    .segmented-pill-btn.active-neraca {
        background: var(--bps-orange-dk);
        color: #ffffff;
        border-color: var(--bps-orange-dk);
        box-shadow: 0 1px 3px rgba(196, 88, 36, 0.25);
    }

    #btnJenisEkspor.active {
        background: var(--bps-teal);
        border-color: var(--bps-teal);
    }
    #btnJenisImpor.active {
        background: var(--bps-orange-dk);
        border-color: var(--bps-orange-dk);
    }
    #btnJenisNeraca.active {
        background: var(--bps-navy);
        border-color: var(--bps-navy);
    }

    /* Methodology Info Tooltip / Popover (F-05) */
    .methodology-tooltip-container {
        position: relative;
        display: inline-flex;
        align-items: center;
    }

    .methodology-info-btn {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #64748b;
        border-radius: 50%;
        width: 1.35rem;
        height: 1.35rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        padding: 0;
        transition: all 0.15s ease;
    }

    .methodology-info-btn:hover,
    .methodology-info-btn:focus {
        background: #e0f2fe;
        color: var(--bps-teal-dark);
        border-color: var(--bps-teal);
        outline: none;
    }

    .methodology-tooltip-popover {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        z-index: 1000;
        width: 320px;
        max-width: calc(100vw - 2.5rem);
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 0.85rem 1rem;
        box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.15), 0 8px 10px -6px rgba(15, 23, 42, 0.1);
        font-size: 0.77rem;
        color: #334155;
        text-align: left;
    }

    /* Dynamic Methodology Notice Box */
    .methodology-notice-box {
        font-size: 0.79rem;
        color: var(--bps-teal-dark);
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        border-left: 4px solid var(--bps-teal);
        border-radius: 8px;
        padding: 0.5rem 0.85rem;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.4rem;
        line-height: 1.4;
    }

    .methodology-notice-box.neraca-mode {
        background: #fff7ed;
        border-color: #fed7aa;
        border-left-color: var(--bps-orange-dk);
        color: #9a3412;
    }

    /* ===== 4 TAB NAVIGASI HORIZONTAL ===== */
    .dashboard-nav-tabs {
        display: flex;
        flex-wrap: nowrap;
        gap: 0.25rem;
        border-top: 1px solid #f1f5f9;
        border-bottom: 2px solid var(--bps-border);
        padding-top: 0.25rem;
        margin: 0;
        padding-left: 0;
        padding-right: 0;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        box-sizing: border-box;
        overflow-x: auto;
        scroll-snap-type: inline proximity;
        scrollbar-width: none;
        -ms-overflow-style: none;
        -webkit-overflow-scrolling: touch;
    }

    .dashboard-nav-tabs::-webkit-scrollbar {
        display: none;
    }

    .nav-tab-button {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 0.34rem;
        padding: 0.62rem 0.72rem;
        font-size: 0.8rem;
        font-weight: 700;
        color: #64748b;
        background: transparent;
        border: none;
        margin-bottom: -2px;
        cursor: pointer;
        transition: color 0.18s ease, background-color 0.18s ease;
        white-space: nowrap;
        flex: 0 0 auto;
        scroll-snap-align: start;
        border-radius: 6px 6px 0 0;
    }

    .nav-tab-button .tab-label-extra {
        display: none;
    }

    @media (min-width: 1580px) {
        .nav-tab-button .tab-label-extra {
            display: inline;
        }
    }

    @media (min-width: 1280px) {
        .sdx-dash-workspace.is-filter-hidden .nav-tab-button .tab-label-extra {
            display: inline;
        }
    }

    @media (min-width: 1200px) and (max-width: 1560px) {
        .dashboard-nav-tabs {
            gap: 0.15rem;
        }
        .nav-tab-button {
            padding: 0.58rem 0.52rem;
            font-size: 0.76rem;
            gap: 0.26rem;
        }
        .nav-tab-button .tab-icon svg {
            width: 14px;
            height: 14px;
        }
    }

    .nav-tab-button:hover {
        color: var(--bps-navy);
        background: var(--bps-bg-subtle);
    }

    .nav-tab-button[aria-selected="true"],
    .nav-tab-button.active {
        color: var(--bps-royal);
        background: #eff6ff;
    }

    .nav-tab-button[aria-selected="true"]::after,
    .nav-tab-button.active::after {
        content: "";
        position: absolute;
        inset: auto 0 0 0;
        border-bottom: 3px solid var(--bps-royal);
    }

    .nav-tab-button .tab-icon {
        display: inline-flex;
        align-items: center;
        flex-shrink: 0;
    }

    /* ===== LAYOUT DUA KOLOM: VISUALISASI LUAS + SIDEBAR KHUSUS FILTER DASHBOARD ===== */
    .sdx-dash-workspace {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 308px;
        gap: 1.2rem;
        align-items: start;
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .sdx-dash-workspace.is-filter-hidden {
        grid-template-columns: minmax(0, 1fr);
    }

    .sdx-dash-workspace.is-filter-hidden .dash-filter-sidebar {
        display: none;
    }

    .dash-filter-backdrop {
        display: none;
    }

    .dash-filter-sidebar {
        position: sticky;
        top: 76px;
        max-height: calc(100vh - 94px);
        overflow-y: auto;
        background: #ffffff;
        border: 1px solid var(--bps-border);
        border-top: 3px solid var(--bps-royal);
        border-radius: 14px;
        padding: 1rem 1.05rem;
        box-shadow: 0 6px 20px -6px rgba(15, 30, 61, 0.08);
        display: flex;
        flex-direction: column;
        gap: 0.9rem;
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }

    .dash-filter-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.5rem;
        padding-bottom: 0.7rem;
        border-bottom: 1px solid #f1f5f9;
    }

    .dash-filter-title {
        font-size: 0.84rem;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--bps-navy);
        letter-spacing: 0.04em;
        display: inline-flex;
        align-items: center;
        gap: 0.42rem;
        margin: 0;
    }

    .dash-filter-close-btn {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #475569;
        width: 28px;
        height: 28px;
        border-radius: 7px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: all 0.15s;
    }
    .dash-filter-close-btn:hover {
        background: #e2e8f0;
        color: var(--bps-navy);
    }

    .dash-filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.62rem;
        padding: 0.72rem 0.78rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
    }

    .dash-filter-group-label {
        font-size: 0.69rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #1d4ed8;
        margin: 0;
    }

    .dash-filter-actions {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        padding-top: 0.25rem;
    }

    .btn-view-filtered-data {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        width: 100%;
        min-height: 38px;
        padding: 0.48rem 0.9rem;
        font-size: 0.8rem;
        font-weight: 700;
        color: #0d425a;
        background: #ecfeff;
        border: 1.5px solid #67e8f9;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.15s ease;
        text-decoration: none;
    }
    .btn-view-filtered-data:hover {
        background: #cffafe;
        border-color: var(--bps-teal);
        color: #083344;
    }

    .btn-toggle-dash-filter {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.36rem 0.82rem;
        font-size: 0.76rem;
        font-weight: 700;
        color: #1d4ed8;
        background: #eff6ff;
        border: 1.5px solid #bfdbfe;
        border-radius: 999px;
        cursor: pointer;
        transition: all 0.15s;
    }
    .btn-toggle-dash-filter:hover {
        background: #dbeafe;
        border-color: #93c5fd;
    }
    .dash-filter-count-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        background: #1d4ed8;
        color: #ffffff;
        font-size: 0.68rem;
        font-weight: 800;
    }

    /* ===== KARTU INDIKATOR PERTUMBUHAN (2 KELOMPOK x 5 KARTU: NILAI & VOLUME) ===== */
    .growth-highlights-section {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .growth-group-box {
        container: growthgroup / inline-size;
        background: #ffffff;
        border: 1px solid var(--bps-border);
        border-radius: 14px;
        padding: 0.85rem 0.92rem 0.95rem;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        min-width: 0;
    }

    .growth-group-box.is-nilai {
        border-left: 4px solid #1d4ed8;
        background: linear-gradient(180deg, #f8fbff 0%, #ffffff 42%);
    }

    .growth-group-box.is-volume {
        border-left: 4px solid #059669;
        background: linear-gradient(180deg, #f5fdf9 0%, #ffffff 42%);
    }

    .growth-group-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 0.75rem;
    }

    .growth-group-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.24rem 0.72rem;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .growth-group-box.is-nilai .growth-group-pill {
        background: #dbeafe;
        color: #1e40af;
        border: 1px solid #bfdbfe;
    }

    .growth-group-box.is-volume .growth-group-pill {
        background: #d1fae5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .growth-grid-5 {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.56rem;
        align-items: stretch;
        min-width: 0;
    }

    @container growthgroup (max-width: 700px) {
        .growth-grid-5 { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.68rem; }
    }

    @container growthgroup (max-width: 500px) {
        .growth-grid-5 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @container growthgroup (max-width: 340px) {
        .growth-grid-5 { grid-template-columns: minmax(0, 1fr); }
    }

    .growth-highlight-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-top: 3px solid #cbd5e1;
        border-radius: 12px;
        padding: 0.72rem 0.68rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.42rem;
        min-width: 0;
        height: 100%;
        transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
    }

    .growth-highlight-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 5px 14px rgba(15, 30, 61, 0.06);
    }

    .growth-highlight-card.kpi-growth-pos {
        border-top-color: #16a34a;
        background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 36%);
    }

    .growth-highlight-card.kpi-growth-neg {
        border-top-color: #dc2626;
        background: linear-gradient(180deg, #fef2f2 0%, #ffffff 36%);
    }

    .growth-highlight-card.kpi-growth-zero {
        border-top-color: #64748b;
    }

    .growth-highlight-card.kpi-growth-na {
        border-top-color: #cbd5e1;
    }

    .growth-hl-top {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        justify-content: flex-start;
        gap: 0.24rem;
        min-height: 2.95rem;
    }

    .growth-hl-title {
        font-size: 0.72rem;
        font-weight: 800;
        color: var(--bps-navy);
        text-transform: uppercase;
        letter-spacing: 0.025em;
        line-height: 1.25;
    }

    .growth-hl-unit {
        font-size: 0.66rem;
        font-weight: 700;
        color: #475569;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        padding: 0.1rem 0.44rem;
        border-radius: 6px;
        white-space: nowrap;
    }

    .growth-hl-main {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.35rem;
        margin-top: 0.05rem;
    }

    .growth-hl-val .kpi-growth-pill {
        font-size: 0.84rem;
        padding: 0.18rem 0.5rem;
    }

    .growth-hl-dir {
        display: inline-flex;
        align-items: center;
        gap: 0.2rem;
        padding: 0.13rem 0.44rem;
        border-radius: 999px;
        font-size: 0.67rem;
        font-weight: 800;
    }
    .growth-hl-dir.is-up { background: #dcfce7; color: #047857; border: 1px solid #86efac; }
    .growth-hl-dir.is-down { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
    .growth-hl-dir.is-flat { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
    .growth-hl-dir.is-na { background: #f8fafc; color: #64748b; border: 1px dashed #cbd5e1; }

    .growth-hl-period {
        font-size: 0.71rem;
        font-weight: 600;
        color: #475569;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    .growth-hl-detail {
        font-size: 0.67rem;
        color: #64748b;
        font-variant-numeric: tabular-nums;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    .map-region-notice {
        margin-top: 0.55rem;
        padding: 0.48rem 0.72rem;
        border-radius: 8px;
        background: #fffbeb;
        border: 1px solid #fde68a;
        color: #92400e;
        font-size: 0.74rem;
        font-weight: 600;
        line-height: 1.4;
        display: none;
    }

    /* ===== KETERANGAN FILTER AKTIF PADA SETIAP VISUALISASI ===== */
    .viz-filter-tags {
        display: none;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        margin-top: 0.38rem;
    }

    .viz-filter-tags.has-tags {
        display: flex;
    }

    .viz-filter-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.32rem;
        padding: 0.14rem 0.55rem;
        border-radius: 999px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        font-size: 0.71rem;
        font-weight: 700;
        color: #334155;
        line-height: 1.35;
    }

    .viz-filter-dot {
        width: 7px;
        height: 7px;
        border-radius: 999px;
        flex-shrink: 0;
    }

    .filter-context-badge {
        font-size: 0.72rem;
        font-weight: 700;
        color: var(--bps-teal-dark);
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        padding: 0.2rem 0.65rem;
        border-radius: 999px;
    }

    .period-comparison-banner {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        background: #f8fafc;
        border: 1px solid var(--bps-border);
        border-left: 4px solid var(--bps-teal);
        border-radius: 10px;
        padding: 0.65rem 0.95rem;
        font-size: 0.8rem;
        color: #334155;
    }
    .period-comparison-banner.is-partial {
        background: #fffbeb;
        border-color: #fde68a;
        border-left-color: #d97706;
        color: #92400e;
    }

    .filter-item {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        min-width: 0;
    }

    .filter-item label {
        font-size: 0.72rem;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .filter-item select {
        width: 100%;
        height: 38px;
        padding: 0 0.65rem;
        font-size: 0.82rem;
        font-weight: 600;
        color: #1e293b;
        background: var(--bps-bg-subtle);
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: border-color 0.15s, box-shadow 0.15s;
    }

    .filter-item select:focus {
        border-color: var(--bps-teal);
        box-shadow: 0 0 0 3px rgba(1, 122, 135, 0.14);
        background: #ffffff;
    }

    .btn-reset-filter {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        padding: 0.4rem 0.9rem;
        font-size: 0.78rem;
        font-weight: 700;
        color: var(--bps-orange-dk);
        background: #fff7ed;
        border: 1.5px solid #fdba74;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.15s;
        height: 34px;
    }

    .btn-reset-filter:hover {
        background: #ffedd5;
        border-color: var(--bps-orange-dk);
    }

    .btn-apply-filter {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        padding: 0.4rem 1.05rem;
        font-size: 0.8rem;
        font-weight: 700;
        color: #ffffff;
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        border: 1.5px solid #1d4ed8;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.15s;
        height: 34px;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.22);
    }

    .btn-apply-filter:hover {
        background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%);
        transform: translateY(-1px);
    }

    .btn-apply-filter.is-dirty {
        background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);
        border-color: #d97706;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.24);
    }

    .filter-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.22rem 0.65rem;
        border-radius: 9999px;
        font-size: 0.72rem;
        font-weight: 700;
        border: 1px solid transparent;
    }

    .filter-status-pill.is-applied {
        background: #ecfdf5;
        color: #065f46;
        border-color: #a7f3d0;
    }

    .filter-status-pill.is-dirty {
        background: #fffbeb;
        color: #b45309;
        border-color: #fde68a;
    }

    /* KONTEN TABEL & GRAFIK (Tab Sections) */
    .dashboard-page-section {
        display: none;
        flex-direction: column;
        gap: 1.15rem;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: clip;
        animation: fadeIn 0.2s ease-in-out;
    }

    .dashboard-page-section.active {
        display: flex;
    }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(4px); }
        to { opacity: 1; transform: translateY(0); }
    }

    /* ===== KARTU KPI — Konsisten, Hierarki Jelas, Anti-Overflow ===== */
    .kpi-grid-4 {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.9rem;
    }

    .kpi-grid-5 {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.9rem;
    }

    .kpi-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.15rem;
    }

    .kpi-card {
        background: #ffffff;
        border: 1px solid var(--bps-border);
        border-top: 3px solid #cbd5e1;
        border-radius: 12px;
        padding: 1rem 1.1rem;
        box-shadow: 0 1px 4px rgba(18, 32, 71, 0.04);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-width: 0;
        transition: transform 0.15s, box-shadow 0.15s;
    }

    .kpi-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 5px 14px rgba(18, 32, 71, 0.07);
    }

    /* Aksen konsisten untuk 5 KPI Utama */
    .kpi-grid-5 .kpi-card:nth-child(1) { border-top-color: var(--bps-teal); }
    .kpi-grid-5 .kpi-card:nth-child(2) { border-top-color: var(--bps-green); }
    .kpi-grid-5 .kpi-card:nth-child(3) { border-top-color: var(--bps-teal-dark); }
    .kpi-grid-5 .kpi-card:nth-child(4) { border-top-color: var(--bps-navy); }
    .kpi-grid-5 .kpi-card:nth-child(5) { border-top-color: var(--bps-orange); }

    /* Status card pertumbuhan (Positif / Negatif / Netral) */
    .kpi-card.kpi-growth-pos { border-top-color: var(--bps-green); background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 32%); }
    .kpi-card.kpi-growth-neg { border-top-color: #dc2626; background: linear-gradient(180deg, #fef2f2 0%, #ffffff 32%); }
    .kpi-card.kpi-growth-zero { border-top-color: #94a3b8; }
    .kpi-card.kpi-growth-na { border-top-color: #cbd5e1; }

    .kpi-card-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.4rem;
    }

    .kpi-dot {
        width: 8px;
        height: 8px;
        border-radius: 999px;
        flex-shrink: 0;
        margin-top: 3px;
    }

    .kpi-label {
        font-size: 0.7rem;
        font-weight: 800;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        line-height: 1.3;
    }

    .kpi-value {
        font-size: clamp(0.95rem, 1.28vw, 1.25rem);
        font-weight: 800;
        color: var(--bps-navy);
        margin-top: 0.4rem;
        line-height: 1.25;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    .kpi-growth-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.22rem 0.6rem;
        border-radius: 999px;
        font-size: 0.92rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        width: fit-content;
    }
    .kpi-growth-pill.is-pos { background: #dcfce7; color: var(--bps-green); border: 1px solid #86efac; }
    .kpi-growth-pill.is-neg { background: #fee2e2; color: #dc2626; border: 1px solid #fca5a5; }
    .kpi-growth-pill.is-zero { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
    .kpi-growth-pill.is-na { background: #f8fafc; color: #64748b; border: 1px dashed #cbd5e1; }

    .kpi-subtext {
        font-size: 0.73rem;
        color: #64748b;
        margin-top: 0.35rem;
    }

    /* ===== SECTION TITLE ROW ===== */
    .section-title-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-top: 0.35rem;
        padding-bottom: 0.55rem;
        border-bottom: 2px solid #e2e8f0;
        position: relative;
    }

    .section-title-row::after {
        content: '';
        position: absolute;
        left: 0;
        bottom: -2px;
        width: 72px;
        height: 2px;
        background: linear-gradient(90deg, var(--bps-blue), var(--bps-teal));
        border-radius: 999px;
    }

    .section-title-row h2 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 0.96rem;
        font-weight: 800;
        color: var(--bps-navy);
        text-transform: uppercase;
        letter-spacing: 0.03em;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .charts-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.15rem;
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .detail-tables-grid-3 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr));
        gap: 1.15rem;
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .content-card {
        background: #ffffff;
        border: 1px solid var(--bps-border);
        border-radius: 14px;
        padding: 1.2rem 1.3rem;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        display: flex;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: clip;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .content-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 6px 18px rgba(15, 30, 61, 0.06);
    }

    .content-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem 0.75rem;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        margin-bottom: 0.9rem;
        padding-bottom: 0.6rem;
        border-bottom: 1px solid #f1f5f9;
    }

    .content-card-header > div,
    .content-card-header h3 {
        min-width: 0;
        max-width: 100%;
        overflow-wrap: anywhere;
    }

    .content-card-header h3 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 0.92rem;
        font-weight: 800;
        color: var(--bps-navy);
        margin: 0;
        flex: 1 1 200px;
    }

    .chart-container-box {
        position: relative;
        height: 280px;
        width: 100%;
        min-width: 0;
    }

    .chart-container-box canvas {
        max-width: 100% !important;
    }

    .table-responsive-box {
        display: block;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: auto;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        border: 1px solid var(--bps-border);
        border-radius: 10px;
        max-height: 480px;
        background: #ffffff;
        box-sizing: border-box;
    }

    #tableTradeBalanceMonthly {
        min-width: 640px;
    }

    .table-responsive-box:focus-visible {
        outline: 2px solid var(--bps-blue);
        outline-offset: 2px;
    }

    .modern-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.8125rem;
        font-variant-numeric: tabular-nums;
    }

    .modern-table th {
        position: sticky;
        top: 0;
        background: #0f1e3d;
        color: #f8fafc;
        font-weight: 700;
        font-size: 0.74rem;
        letter-spacing: 0.025em;
        text-align: left;
        padding: 0.72rem 0.9rem;
        white-space: nowrap;
        z-index: 10;
        border-bottom: 2px solid #0284c7;
    }

    .modern-table th.text-right,
    .modern-table td.text-right {
        text-align: right;
    }

    .modern-table td {
        padding: 0.65rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
        white-space: nowrap;
        background: #ffffff;
        color: #1e293b;
        transition: background-color 0.12s;
    }

    .modern-table tbody tr:nth-child(even) td {
        background: #f8fafc;
    }

    .modern-table tbody tr:hover td {
        background: #eff6ff;
    }

    .btn-export-excel {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.45rem 0.9rem;
        font-size: 0.78rem;
        font-weight: 700;
        color: #15803d;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.15s;
    }

    .btn-export-excel:hover {
        background: #d1fae5;
        border-color: #6ee7b7;
        transform: translateY(-1px);
    }

    .growth-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.2rem;
        font-size: 0.72rem;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 999px;
    }
    .growth-pos { background: #dcfce7; color: var(--bps-green); border: 1px solid #bbf7d0; }
    .growth-neg { background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; }
    .growth-zero { background: #f1f5f9; color: #475569; }
    .growth-na { background: #f8fafc; color: #64748b; border: 1px dashed #cbd5e1; }
    .badge-unavailable { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }

    /* Badge Status */
    .badge-status-rilis {
        font-size: 0.76rem;
        font-weight: 700;
        color: var(--bps-teal-dark);
        background: #e0f2fe;
        border: 1px solid #bae6fd;
        padding: 0.35rem 0.8rem;
        border-radius: 20px;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    .badge-status-private {
        font-size: 0.76rem;
        font-weight: 700;
        color: #92400e;
        background: #fef3c7;
        border: 1px solid #fde68a;
        padding: 0.35rem 0.8rem;
        border-radius: 20px;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    /* Responsif Layar */
    @media (max-width: 1280px) {
        .kpi-grid-5 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 1199px) {
        .sdx-dash-workspace {
            grid-template-columns: minmax(0, 1fr);
        }
        .dash-filter-sidebar {
            display: none;
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 120;
            width: min(340px, 88vw);
            max-height: 100vh;
            border-radius: 16px 0 0 16px;
            box-shadow: -12px 0 36px rgba(15, 23, 42, 0.2);
        }
        #dashWorkspace.is-drawer-open #dashboardFilterSidebar {
            display: flex;
            transform: none;
            visibility: visible;
            opacity: 1;
        }
        .dash-filter-backdrop {
            position: fixed;
            inset: 0;
            z-index: 110;
            border: 0;
            background: rgba(15, 23, 42, 0.45);
            backdrop-filter: blur(2px);
            display: none;
        }
        #dashWorkspace.is-drawer-open .dash-filter-backdrop {
            display: block;
        }
    }
    @media (max-width: 1024px) {
        .kpi-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .kpi-grid-5 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .charts-grid-2, .kpi-grid-2 { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 768px) {
        .dashboard-header-inner { padding: 1rem 1rem 0; }
        .dashboard-nav-tabs { margin: 0; padding-left: 0; padding-right: 0; }
        .nav-tab-button { padding: 0.6rem 0.85rem; font-size: 0.82rem; }
        .detail-tables-grid-3 { grid-template-columns: minmax(0, 1fr); }
        .kpi-grid-5 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .kpi-grid-5 .kpi-card:nth-child(1),
        .kpi-grid-5 .kpi-card:nth-child(2),
        .kpi-grid-5 .kpi-card:nth-child(3) {
            grid-column: span 2;
        }
        .kpi-value { font-size: 1.08rem; }
    }
    @media (max-width: 640px) {
        .dashboard-wrapper { padding: 0.15rem 0.15rem 1.25rem; }
        .dashboard-title-group h1 { font-size: 1.12rem; }
        .kpi-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.65rem; }
        .kpi-grid-5, .growth-grid-5 { gap: 0.65rem; }
        .kpi-card { padding: 0.85rem 0.95rem; }
        .content-card { padding: 0.95rem 0.9rem; }
        .content-card-header { align-items: flex-start; }
        .modern-table th, .modern-table td { padding: 0.58rem 0.72rem; }
    }
</style>
@endpush

@section('content')
<div class="sdx-dash-workspace" id="dashWorkspace">
<div class="dashboard-wrapper">

    <!-- 1. KARTU HEADER & KONTROL TERPADU (Light Theme BPS Riau) -->
    <div class="dashboard-header-card">
        <div class="bps-tricolor-bar" aria-hidden="true">
            <div class="seg-teal"></div>
            <div class="seg-green"></div>
            <div class="seg-orange"></div>
        </div>
        <div class="dashboard-header-inner">
        <div class="dashboard-title-row">
            <div class="dashboard-title-group">
                <span class="dashboard-title-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
                </span>
                <div>
                    <h1>Dashboard Statistik Perdagangan Luar Negeri</h1>
                    <p>Sistem Informasi Data Ekspor-Impor (SIDATEX) — Badan Pusat Statistik Provinsi Riau</p>
                </div>
            </div>
            <div class="dashboard-header-badges">
                <span class="filter-context-badge" id="filterContextBadge">Distribusi · Ekspor · Overview Global</span>
                <span class="badge-period-pill" id="headerLatestPeriodPill">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <span id="headerLatestPeriodText">Tahun {{ $selectedTahun ?? '2026' }}</span>
                </span>
                @if(isset($canViewPrivate) && $canViewPrivate)
                    <span class="badge-status-private">
                        <span style="font-size: 0.6rem; color: #d97706;">●</span> Mode Eksekutif: Data RILIS + INTERNAL (PRIVATE)
                    </span>
                @else
                    <span class="badge-status-rilis">
                        <span style="font-size: 0.6rem; color: #017A87;">●</span> Data Resmi Publik (Status: RILIS)
                    </span>
                @endif
                <button type="button" id="btnToggleDashFilterSidebar" class="btn-toggle-dash-filter" aria-expanded="true" aria-controls="dashboardFilterSidebar">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon></svg>
                    <span>Panel Filter</span>
                    <span class="dash-filter-count-pill" id="dashFilterCountPill" style="display: none;">0</span>
                </button>
                <button type="button" id="btnExportAllChartsPdf" class="btn-export-pdf" data-export-pdf="all" title="Gabungkan seluruh visualisasi dashboard aktif menjadi satu dokumen PDF">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M12 18v-6"></path><path d="m9 15 3 3 3-3"></path></svg>
                    <span>Export Semua Visualisasi (PDF)</span>
                </button>
            </div>
        </div>

        <!-- Segmented Control Bar: Pilihan Metodologi & Jenis Transaksi (2 Baris Rapi) -->
        <div class="segmented-switchers-row">
            <!-- Row 1: Switcher Sumber Data Metodologis -->
            <div class="switcher-row">
                <div class="switcher-label-wrapper">
                    <span class="switcher-label">Sumber Data:</span>
                    <div class="methodology-tooltip-container">
                        <button type="button"
                                id="btnMethodologyInfo"
                                class="methodology-info-btn"
                                aria-label="Informasi perbedaan metodologi Distribusi dan Neraca"
                                aria-expanded="false"
                                aria-controls="methodologyTooltipPopover"
                                title="Penjelasan Cakupan Metodologi BPS">
                            <svg style="width: 0.85rem; height: 0.85rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </button>
                        <div id="methodologyTooltipPopover"
                             class="methodology-tooltip-popover"
                             role="tooltip"
                             style="display: none;">
                            <div style="font-weight: 800; font-size: 0.8rem; margin-bottom: 0.35rem; color: #122047; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.25rem;">
                                Perbedaan Cakupan Metodologi BPS
                            </div>
                            <div style="margin-bottom: 0.4rem; line-height: 1.4;">
                                <strong style="color: #017A87;">Distribusi (Arus Pintu Pelabuhan):</strong><br>
                                Mencatat arus fisik barang keluar/masuk pintu pelabuhan di Provinsi Riau (POD untuk Ekspor &amp; KDPROV untuk Impor). Ditujukan untuk analisis logistik kepelabuhanan daerah.
                            </div>
                            <div style="margin-bottom: 0.4rem; line-height: 1.4;">
                                <strong style="color: #C45824;">Neraca (Asal Barang &amp; Pabean):</strong><br>
                                Mencatat barang yang diproduksi di Provinsi Riau (PROVORIG) untuk ekspor dan pabean pengawasan kantor Riau (KPPBC) untuk impor. Ditujukan untuk publikasi resmi BRS dan PDRB.
                            </div>
                            <div style="margin-top: 0.4rem; padding-top: 0.3rem; border-top: 1px solid #f1f5f9; font-size: 0.72rem; color: #64748b; font-style: italic;">
                                * Angka Distribusi dan Neraca memiliki cakupan berbeda sehingga tidak boleh digabung/dijumlahkan.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="segmented-pills">
                    <button type="button" class="segmented-pill-btn {{ ($initialSumber ?? 'distribusi') === 'distribusi' ? 'active' : '' }}" id="btnSumberDistribusi" data-sumber="distribusi" title="Distribusi: Mengukur arus barang keluar/masuk pelabuhan Riau (POD/KDPROV) untuk analisis kepelabuhanan.">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                        Distribusi (POD/KDPROV)
                    </button>
                    <button type="button" class="segmented-pill-btn {{ ($initialSumber ?? 'distribusi') === 'neraca' ? 'active active-neraca' : '' }}" id="btnSumberNeraca" data-sumber="neraca" title="Neraca: Mengukur barang asal produksi Riau (PROVORIG) dan kantor pabean (KPPBC) untuk rilis BRS &amp; PDRB.">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="M7 21h10"></path><path d="M12 3v18"></path><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"></path></svg>
                        Neraca (PROVORIG/KPPBC)
                    </button>
                </div>
            </div>

            <!-- Row 2: Switcher Jenis Transaksi -->
            <div class="switcher-row">
                <div class="switcher-label-wrapper">
                    <span class="switcher-label">Jenis Data:</span>
                </div>
                <div class="segmented-pills">
                    <button type="button" class="segmented-pill-btn {{ ($initialJenis ?? 'Ekspor') === 'Ekspor' ? 'active' : '' }}" id="btnJenisEkspor" data-jenis="Ekspor">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="M2 21c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1 .6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"></path><path d="M19.38 20A11.6 11.6 0 0 0 21 14l-9-4-9 4c0 2.9.94 5.34 2.81 7.76"></path><path d="M19 13V7a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v6"></path><path d="M12 10v4"></path><path d="M12 2v3"></path></svg>
                        Ekspor (FOB)
                    </button>
                    <button type="button" class="segmented-pill-btn {{ ($initialJenis ?? 'Ekspor') === 'Impor' ? 'active' : '' }}" id="btnJenisImpor" data-jenis="Impor">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path></svg>
                        Impor (CIF)
                    </button>
                    <button type="button" class="segmented-pill-btn {{ ($initialJenis ?? 'Ekspor') === 'Neraca' ? 'active' : '' }}" id="btnJenisNeraca" data-jenis="Neraca">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="M7 21h10"></path><path d="M12 3v18"></path><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"></path></svg>
                        Neraca Perdagangan
                    </button>
                </div>
            </div>
        </div>

        <!-- Catatan Metodologi Dinamis -->
        <div class="methodology-notice-box {{ ($initialSumber ?? 'distribusi') === 'neraca' ? 'neraca-mode' : '' }}" id="methodologyNotice">
            <span style="font-weight: 800;">Konsep Metodologi Aktif:</span>
            <span id="methodologyNoticeText">
                @if(($initialSumber ?? 'distribusi') === 'neraca')
                    Berdasarkan provinsi asal barang Riau (PROVORIG) &amp; kantor pabean KPPBC — Rilis resmi Berita Resmi Statistik (BRS) &amp; PDRB.
                @else
                    Berdasarkan pintu muat/bongkar kepabeanan pelabuhan di Provinsi Riau (POD untuk Ekspor &amp; KDPROV untuk Impor) — Mengukur arus fisik barang kepelabuhanan.
                @endif
            </span>
        </div>

        <!-- 4 Tab Navigasi Horizontal -->
        <nav class="dashboard-nav-tabs" id="dashboardTabList" role="tablist" aria-label="Navigasi Analisis Dashboard">
            <button type="button" role="tab" aria-selected="true" class="nav-tab-button active" id="btnTabOverview" data-tab="tabOverview">
                <span class="tab-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                </span>
                <span>Overview Global &amp; Tren</span>
            </button>
            <button type="button" role="tab" aria-selected="false" class="nav-tab-button" id="btnTabTimeSeries" data-tab="tabTimeSeries">
                <span class="tab-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                </span>
                <span>Time Series Komoditas</span>
            </button>
            <button type="button" role="tab" aria-selected="false" class="nav-tab-button" id="btnTabDetailMapping" data-tab="tabDetailMapping">
                <span class="tab-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line></svg>
                </span>
                <span>Detail &amp; Pemetaan Daerah</span>
            </button>
            <button type="button" role="tab" aria-selected="false" class="nav-tab-button" id="btnTabTradeBalance" data-tab="tabTradeBalance" aria-label="Neraca Perdagangan (Trade Balance)" title="Neraca Perdagangan (Trade Balance)">
                <span class="tab-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="M7 21h10"></path><path d="M12 3v18"></path><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"></path></svg>
                </span>
                <span>Neraca Perdagangan<span class="tab-label-extra"> (Trade Balance)</span></span>
            </button>
        </nav>
        </div>
    </div>

    @if(session('error'))
        <div id="dashboardSessionErrorAlert" role="alert" style="background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 10px; padding: 0.78rem 1rem; font-size: 0.85rem; font-weight: 600; display: flex; align-items: center; gap: 0.55rem;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Banner Galat Inline (Non-Blocking) -->
    <div id="dashboardErrorAlert" role="alert" style="display: none; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 10px; padding: 0.75rem 1rem; font-size: 0.84rem; font-weight: 600;"></div>

    <!-- ========================================================================= -->
    <!-- TAB 1 — OVERVIEW GLOBAL & TREN PERDAGANGAN                                 -->
    <!-- ========================================================================= -->
    <section id="tabOverview" class="dashboard-page-section active" role="tabpanel" aria-labelledby="btnTabOverview" tabindex="0">

        <!-- KARTU IKHTISAR DUA METODOLOGI BERDAMPINGAN -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 1rem;">
            <!-- Kartu Ikhtisar Distribusi -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #017A87; border-radius: 12px; padding: 1.15rem; box-shadow: 0 1px 4px rgba(18, 32, 71, 0.04);">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 0.5rem; margin-bottom: 0.6rem;">
                    <div>
                        <span style="font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #017A87;">Metodologi Distribusi</span>
                        <h4 style="margin: 0.2rem 0 0 0; font-size: 1rem; font-weight: 800; color: #122047;">Pelabuhan Muat/Bongkar Riau (POD/KDPROV)</h4>
                    </div>
                    <span style="font-size: 0.7rem; font-weight: 700; background: #e0f2fe; color: #0D425A; padding: 0.2rem 0.6rem; border-radius: 20px; white-space: nowrap;">
                        {{ $batchStats['distribusi_rilis'] }} Rilis / {{ $batchStats['distribusi_total'] }} Batch
                    </span>
                </div>
                <div style="display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 0.75rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.7rem;">
                    <div style="min-width: 0;">
                        <span style="font-size: 0.68rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Ekspor Riau</span>
                        @if(isset($distribusiSummary['Ekspor']))
                            <div style="font-size: 0.9rem; font-weight: 800; color: #122047; overflow-wrap: anywhere; font-variant-numeric: tabular-nums;">US$ {{ number_format($distribusiSummary['Ekspor']->total_nilai, 2, ',', '.') }}</div>
                            <span style="font-size: 0.68rem; color: #64748b;">{{ number_format($distribusiSummary['Ekspor']->total_berat, 0, ',', '.') }} kg</span>
                        @else
                            <div style="font-size: 0.8rem; font-weight: 600; color: #94a3b8; font-style: italic;">Data belum tersedia</div>
                        @endif
                    </div>
                    <div style="min-width: 0;">
                        <span style="font-size: 0.68rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Impor Riau</span>
                        @if(isset($distribusiSummary['Impor']))
                            <div style="font-size: 0.9rem; font-weight: 800; color: #122047; overflow-wrap: anywhere; font-variant-numeric: tabular-nums;">US$ {{ number_format($distribusiSummary['Impor']->total_nilai, 2, ',', '.') }}</div>
                            <span style="font-size: 0.68rem; color: #64748b;">{{ number_format($distribusiSummary['Impor']->total_berat, 0, ',', '.') }} kg</span>
                        @else
                            <div style="font-size: 0.8rem; font-weight: 600; color: #94a3b8; font-style: italic;">Data belum tersedia</div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Kartu Ikhtisar Neraca -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #F79039; border-radius: 12px; padding: 1.15rem; box-shadow: 0 1px 4px rgba(18, 32, 71, 0.04);">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 0.5rem; margin-bottom: 0.6rem;">
                    <div>
                        <span style="font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #C45824;">Metodologi Neraca</span>
                        <h4 style="margin: 0.2rem 0 0 0; font-size: 1rem; font-weight: 800; color: #122047;">Provinsi Asal &amp; Kantor Pabean BRS (PROVORIG/KPPBC)</h4>
                    </div>
                    <span style="font-size: 0.7rem; font-weight: 700; background: #ffedd5; color: #C45824; padding: 0.2rem 0.6rem; border-radius: 20px; white-space: nowrap;">
                        {{ $batchStats['neraca_rilis'] }} Rilis / {{ $batchStats['neraca_total'] }} Batch
                    </span>
                </div>
                <div style="display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 0.75rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.7rem;">
                    <div style="min-width: 0;">
                        <span style="font-size: 0.68rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Ekspor Asal Riau</span>
                        @if(isset($neracaSummary['Ekspor']))
                            <div style="font-size: 0.9rem; font-weight: 800; color: #122047; overflow-wrap: anywhere; font-variant-numeric: tabular-nums;">US$ {{ number_format($neracaSummary['Ekspor']->total_nilai, 2, ',', '.') }}</div>
                            <span style="font-size: 0.68rem; color: #64748b;">{{ number_format($neracaSummary['Ekspor']->total_berat, 0, ',', '.') }} kg</span>
                        @else
                            <div style="font-size: 0.8rem; font-weight: 600; color: #94a3b8; font-style: italic;">Data belum tersedia</div>
                        @endif
                    </div>
                    <div style="min-width: 0;">
                        <span style="font-size: 0.68rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Impor Pabean Riau</span>
                        @if(isset($neracaSummary['Impor']))
                            <div style="font-size: 0.9rem; font-weight: 800; color: #122047; overflow-wrap: anywhere; font-variant-numeric: tabular-nums;">US$ {{ number_format($neracaSummary['Impor']->total_nilai, 2, ',', '.') }}</div>
                            <span style="font-size: 0.68rem; color: #64748b;">{{ number_format($neracaSummary['Impor']->total_berat, 0, ',', '.') }} kg</span>
                        @else
                            <div style="font-size: 0.8rem; font-weight: 600; color: #94a3b8; font-style: italic;">Data belum tersedia</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- INDIKATOR PERTUMBUHAN PERDAGANGAN: 2 KELOMPOK x 5 KARTU (TANPA DUPLIKASI) -->
        <div class="growth-highlights-section" id="sectionGrowthHighlights" aria-label="Indikator Pertumbuhan Nilai dan Volume">
            <div class="section-title-row" style="margin-top: 0.1rem;">
                <h2>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1d4ed8" stroke-width="2.2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="m3 17 6-6 4 4 8-8"/><path d="M17 7h4v4"/></svg>
                    Indikator Pertumbuhan Nilai &amp; Volume Perdagangan
                </h2>
                <div class="viz-filter-tags" id="tagsGrowthHighlights"></div>
            </div>

            <!-- Kelompok A: Pertumbuhan Nilai (US$ FOB / CIF) — 5 Kartu -->
            <div class="growth-group-box is-nilai" id="groupGrowthNilai" role="region" aria-label="Kelompok Pertumbuhan Nilai">
                <div class="growth-group-header">
                    <span class="growth-group-pill">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        &bull; Pertumbuhan Nilai (US$ FOB / CIF)
                    </span>
                    <span style="font-size: 0.74rem; color: #475569; font-weight: 600;" id="subtitleGroupGrowthNilai">Perbandingan nilai devisa perdagangan</span>
                </div>
                <div class="growth-grid-5">
                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthNilaiMtom">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Nilai M-to-M</span>
                            <span class="growth-hl-unit" id="unitGrowthNilaiMtom">US$ (FOB)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiMtom"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthNilaiMtom">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthNilaiMtom">Bulan berjalan vs bulan sebelumnya</div>
                        <div class="growth-hl-detail" id="detailGrowthNilaiMtom">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthNilaiQtoq">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Nilai Q-to-Q</span>
                            <span class="growth-hl-unit" id="unitGrowthNilaiQtoq">US$ (FOB)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiQtoq"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthNilaiQtoq">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthNilaiQtoq">Triwulan berjalan vs triwulan sebelumnya</div>
                        <div class="growth-hl-detail" id="detailGrowthNilaiQtoq">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthNilaiYoy">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title" id="titleGrowthNilaiYoy">Nilai YoY (Bulanan)</span>
                            <span class="growth-hl-unit" id="unitGrowthNilaiYoy">US$ (FOB)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiYony"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthNilaiYoy">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthNilaiYoy">Bulan berjalan vs bulan sama tahun lalu</div>
                        <div class="growth-hl-detail" id="detailGrowthNilaiYoy">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthNilaiYoyQtr">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Nilai YoY (Triwulanan)</span>
                            <span class="growth-hl-unit" id="unitGrowthNilaiYoyQtr">US$ (FOB)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiYonyTriwulanNilai"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthNilaiYoyQtr">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthNilaiYoyQtr">Triwulan berjalan vs triwulan sama tahun lalu</div>
                        <div class="growth-hl-detail" id="detailGrowthNilaiYoyQtr">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthNilaiCtoc">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Nilai C-to-C</span>
                            <span class="growth-hl-unit" id="unitGrowthNilaiCtoc">US$ (FOB)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiCtoc"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthNilaiCtoc">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthNilaiCtoc">Kumulatif tahun berjalan vs tahun lalu</div>
                        <div class="growth-hl-detail" id="detailGrowthNilaiCtoc">Pembanding: —</div>
                    </article>
                </div>
            </div>

            <!-- Kelompok B: Pertumbuhan Volume (Netto KG) — 5 Kartu -->
            <div class="growth-group-box is-volume" id="groupGrowthVolume" role="region" aria-label="Kelompok Pertumbuhan Volume">
                <div class="growth-group-header">
                    <span class="growth-group-pill">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                        &bull; Pertumbuhan Volume (Netto KG)
                    </span>
                    <span style="font-size: 0.74rem; color: #475569; font-weight: 600;">Perbandingan volume fisik komoditas (kg Netto)</span>
                </div>
                <div class="growth-grid-5">
                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthVolMtom">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Volume M-to-M</span>
                            <span class="growth-hl-unit" id="unitGrowthVolMtom">kg (Netto)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiMtomVolume"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthVolMtom">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthVolMtom">Bulan berjalan vs bulan sebelumnya</div>
                        <div class="growth-hl-detail" id="detailGrowthVolMtom">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthVolQtoq">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Volume Q-to-Q</span>
                            <span class="growth-hl-unit" id="unitGrowthVolQtoq">kg (Netto)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiQtoqVolume"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthVolQtoq">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthVolQtoq">Triwulan berjalan vs triwulan sebelumnya</div>
                        <div class="growth-hl-detail" id="detailGrowthVolQtoq">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthVolYoy">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title" id="titleGrowthVolYoy">Volume YoY (Bulanan)</span>
                            <span class="growth-hl-unit" id="unitGrowthVolYoy">kg (Netto)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiYonyVolume"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthVolYoy">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthVolYoy">Bulan berjalan vs bulan sama tahun lalu</div>
                        <div class="growth-hl-detail" id="detailGrowthVolYoy">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthVolYoyQtr">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Volume YoY (Triwulanan)</span>
                            <span class="growth-hl-unit" id="unitGrowthVolYoyQtr">kg (Netto)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiYonyTriwulanVolume"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthVolYoyQtr">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthVolYoyQtr">Triwulan berjalan vs triwulan sama tahun lalu</div>
                        <div class="growth-hl-detail" id="detailGrowthVolYoyQtr">Pembanding: —</div>
                    </article>

                    <article class="growth-highlight-card kpi-growth-na" id="cardGrowthVolCtoc">
                        <div class="growth-hl-top">
                            <span class="growth-hl-title">Volume C-to-C</span>
                            <span class="growth-hl-unit" id="unitGrowthVolCtoc">kg (Netto)</span>
                        </div>
                        <div class="growth-hl-main">
                            <div class="growth-hl-val" id="kpiCtocVolume"><span class="kpi-growth-pill is-na">—</span></div>
                            <span class="growth-hl-dir is-na" id="dirGrowthVolCtoc">Belum tersedia</span>
                        </div>
                        <div class="growth-hl-period" id="periodGrowthVolCtoc">Kumulatif tahun berjalan vs tahun lalu</div>
                        <div class="growth-hl-detail" id="detailGrowthVolCtoc">Pembanding: —</div>
                    </article>
                </div>
            </div>
        </div>

        <!-- Keterangan Cakupan Perbandingan Periode & Penanganan Triwulan Parsial -->
        <div class="period-comparison-banner" id="periodComparisonNotice" style="display: none;">
            <span id="periodComparisonText"></span>
            <span id="periodComparisonBadge" style="font-size: 0.72rem; font-weight: 700; padding: 0.18rem 0.55rem; border-radius: 999px; background: #e0f2fe; color: #0D425A;"></span>
        </div>

        <!-- 5 Kartu KPI Utama (Konsisten & Anti-Overflow) -->
        <div class="kpi-grid-5">
            <div class="kpi-card">
                <div class="kpi-card-header">
                    <span class="kpi-label" id="labelKpiTotalNilai">Total Nilai (US$)</span>
                    <span class="kpi-icon-chip" style="background: #ecfeff; color: #017A87;" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="p1KpiFob">—</div>
                <span class="kpi-subtext" id="subtextKpiTotalNilai">Nilai devisa transaksi</span>
            </div>
            <div class="kpi-card">
                <div class="kpi-card-header">
                    <span class="kpi-label">Total Volume NETTO (kg)</span>
                    <span class="kpi-icon-chip" style="background: #ecfdf5; color: #059669;" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="p1KpiNetto" style="color: #0D425A;">—</div>
                <span class="kpi-subtext" id="subtextKpiTotalNetto">Volume bersih barang</span>
            </div>
            <div class="kpi-card">
                <div class="kpi-card-header">
                    <span class="kpi-label">Rata-Rata / Transaksi</span>
                    <span class="kpi-icon-chip" style="background: #eff6ff; color: #1d4ed8;" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="p1KpiAvg">—</div>
                <span class="kpi-subtext" id="subtextKpiAvg">Rerata nilai per transaksi</span>
            </div>
            <div class="kpi-card">
                <div class="kpi-card-header">
                    <span class="kpi-label" id="labelKpiNegara">Jumlah Negara Mitra</span>
                    <span class="kpi-icon-chip" style="background: #e0f2fe; color: #0284c7;" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="p1KpiNegara">—</div>
                <span class="kpi-subtext" id="subtextKpiNegara">Mitra dagang aktif</span>
            </div>
            <div class="kpi-card">
                <div class="kpi-card-header">
                    <span class="kpi-label">Kelompok Komoditas</span>
                    <span class="kpi-icon-chip" style="background: #fff7ed; color: #ea580c;" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="p1KpiKomoditi">—</div>
                <span class="kpi-subtext" id="subtextKpiKomoditi">Golongan barang HS aktif</span>
            </div>
        </div>

        <!-- Grafik Tren Bulanan (FOB/CIF & Netto) -->
        <div class="section-title-row">
            <h2>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#017A87" stroke-width="2.2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                Grafik Tren Perdagangan Bulanan Kronologis
            </h2>
            <span style="font-size: 0.78rem; color: #64748b;">Perkembangan Nilai &amp; Volume Netto Sepanjang Periode</span>
        </div>

        <div class="charts-grid-2">
            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3 id="titleChartTrenNilaiBulan">Tren Nilai Bulanan (US$)</h3>
                        <div class="viz-filter-tags" id="tagsChartTrenNilai"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="tren_nilai" title="Export grafik tren nilai ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box"><canvas id="chartTrenFobBulan"></canvas></div>
            </div>

            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3 id="titleChartTrenVolBulan">Tren Volume Bersih Netto per Bulan (kg)</h3>
                        <div class="viz-filter-tags" id="tagsChartTrenVol"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="tren_netto" title="Export grafik tren volume netto ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box"><canvas id="chartTrenVolBulan"></canvas></div>
            </div>
        </div>

        <!-- Perbandingan Migas vs Non-Migas -->
        <div class="section-title-row">
            <h2>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#017A87" stroke-width="2.2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"></path><path d="M7 21h10"></path><path d="M12 3v18"></path><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"></path></svg>
                Perbandingan Sektor Migas dan Non-Migas
            </h2>
            <span style="font-size: 0.78rem; color: #64748b;">Proporsi Nilai dan Volume Bersih Komparatif</span>
        </div>

        <div class="charts-grid-2">
            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3 id="titleChartMigasNilai">Perbandingan Nilai: Migas vs Non-Migas (US$)</h3>
                        <div class="viz-filter-tags" id="tagsChartMigasNilai"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="migas_nilai" title="Export grafik perbandingan nilai Migas vs Non-Migas ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box"><canvas id="chartTrenMigasFob"></canvas></div>
            </div>

            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3>Perbandingan Berat Netto: Migas vs Non-Migas (kg)</h3>
                        <div class="viz-filter-tags" id="tagsChartMigasNetto"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="migas_netto" title="Export grafik perbandingan berat netto Migas vs Non-Migas ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box"><canvas id="chartTrenMigasNetto"></canvas></div>
            </div>
        </div>

        <!-- Peringkat Negara Mitra, Komoditas Unggulan & Pertumbuhan MoM -->
        <div class="section-title-row">
            <h2>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1d4ed8" stroke-width="2.2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                Distribusi Negara Mitra, Komoditas Utama &amp; Pertumbuhan Bulanan
            </h2>
            <span style="font-size: 0.78rem; color: #64748b;">Top 8 Kontributor Nilai Perdagangan &amp; Dinamika MoM (%)</span>
        </div>

        <div class="charts-grid-2">
            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3 id="titleChartTopNegaraOverview">Top 8 Negara Mitra Berdasarkan Nilai (US$)</h3>
                        <span style="font-size: 0.74rem; color: #64748b;">Nilai transaksi &amp; berat netto</span>
                        <div class="viz-filter-tags" id="tagsChartTopNegara"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="top_negara" title="Export grafik negara mitra ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box" style="position: relative;">
                    <canvas id="chartTopNegaraOverview"></canvas>
                    <div class="chart-empty-overlay" id="emptyTopNegaraOverview">Data negara mitra belum tersedia pada filter ini.</div>
                </div>
            </div>

            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3 id="titleChartTopKomoditiOverview">Top 8 Kelompok Komoditas Berdasarkan Nilai (US$)</h3>
                        <span style="font-size: 0.74rem; color: #64748b;">Golongan HS teratas</span>
                        <div class="viz-filter-tags" id="tagsChartTopKomoditi"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="top_komoditi" title="Export grafik kelompok komoditas ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box" style="position: relative;">
                    <canvas id="chartTopKomoditiOverview"></canvas>
                    <div class="chart-empty-overlay" id="emptyTopKomoditiOverview">Data komoditas belum tersedia pada filter ini.</div>
                </div>
            </div>
        </div>

        <div class="content-card">
            <div class="content-card-header">
                <div>
                    <h3>Dinamika Pertumbuhan Perdagangan M-to-M (%)</h3>
                    <span style="font-size: 0.74rem; color: #64748b;">Perbandingan persentase perubahan nilai tiap bulan terhadap bulan tepat sebelumnya</span>
                    <div class="viz-filter-tags" id="tagsChartMom"></div>
                </div>
                <button type="button" class="btn-export-pdf" data-export-pdf="pertumbuhan_mom" title="Export grafik pertumbuhan M-to-M ke PDF">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Export PDF</span>
                </button>
            </div>
            <div class="chart-container-box" style="height: 220px; position: relative;">
                <canvas id="chartPertumbuhanMomOverview"></canvas>
                <div class="chart-empty-overlay" id="emptyPertumbuhanMomOverview">Data pertumbuhan M-to-M memerlukan minimal 2 bulan berurutan yang tersedia.</div>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- TAB 2 — TIME SERIES KOMODITAS                                              -->
    <!-- ========================================================================= -->
    <section id="tabTimeSeries" class="dashboard-page-section" role="tabpanel" aria-labelledby="btnTabTimeSeries">
        <div class="section-title-row">
            <h2>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#017A87" stroke-width="2.2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
                Analisis Tabulasi Time Series Komoditas
            </h2>
            <div style="display: flex; gap: 0.5rem; align-items: center;">
                <span style="font-size: 0.78rem; color: #64748b;">Seluruh data sesuai filter aktif</span>
            </div>
        </div>

        <!-- Tabel 1: Perkembangan Nilai per Bulan Berdasarkan Komoditas -->
        <div class="content-card">
            <div class="content-card-header">
                <div>
                    <h3 id="titleTableTsBulanNilai">1. Tabulasi Perkembangan Nilai per Bulan Berdasarkan Komoditas (US$)</h3>
                    <span style="font-size: 0.75rem; color: #64748b;">Klik judul kolom untuk mengurutkan nilai</span>
                </div>
                <button type="button" class="btn-export-excel" data-export-excel="ts_bulan_fob">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Export Excel</span>
                </button>
            </div>
            <div class="table-responsive-box" tabindex="0">
                <table class="modern-table" id="tableTsBulanFob">
                    <thead>
                        <tr>
                            <th data-sdx-sort="text">Kelompok Komoditas</th>
                            <th data-sdx-sort="number" class="text-right">Jan</th>
                            <th data-sdx-sort="number" class="text-right">Feb</th>
                            <th data-sdx-sort="number" class="text-right">Mar</th>
                            <th data-sdx-sort="number" class="text-right">Apr</th>
                            <th data-sdx-sort="number" class="text-right">Mei</th>
                            <th data-sdx-sort="number" class="text-right">Jun</th>
                            <th data-sdx-sort="number" class="text-right">Jul</th>
                            <th data-sdx-sort="number" class="text-right">Agu</th>
                            <th data-sdx-sort="number" class="text-right">Sep</th>
                            <th data-sdx-sort="number" class="text-right">Okt</th>
                            <th data-sdx-sort="number" class="text-right">Nov</th>
                            <th data-sdx-sort="number" class="text-right">Des</th>
                            <th data-sdx-sort="number" class="text-right" style="background: #172D5A;">Total (US$)</th>
                            <th data-sdx-sort="number" class="text-right">Pertumbuhan MoM</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <!-- Tabel 2: Perkembangan Berat Netto per Bulan Berdasarkan Komoditas -->
        <div class="content-card">
            <div class="content-card-header">
                <h3>2. Tabulasi Perkembangan Volume Bersih Netto per Bulan Berdasarkan Komoditas (kg)</h3>
                <button type="button" class="btn-export-excel" data-export-excel="ts_bulan_netto">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Export Excel</span>
                </button>
            </div>
            <div class="table-responsive-box" tabindex="0">
                <table class="modern-table" id="tableTsBulanNetto">
                    <thead>
                        <tr>
                            <th data-sdx-sort="text">Kelompok Komoditas</th>
                            <th data-sdx-sort="number" class="text-right">Jan</th>
                            <th data-sdx-sort="number" class="text-right">Feb</th>
                            <th data-sdx-sort="number" class="text-right">Mar</th>
                            <th data-sdx-sort="number" class="text-right">Apr</th>
                            <th data-sdx-sort="number" class="text-right">Mei</th>
                            <th data-sdx-sort="number" class="text-right">Jun</th>
                            <th data-sdx-sort="number" class="text-right">Jul</th>
                            <th data-sdx-sort="number" class="text-right">Agu</th>
                            <th data-sdx-sort="number" class="text-right">Sep</th>
                            <th data-sdx-sort="number" class="text-right">Okt</th>
                            <th data-sdx-sort="number" class="text-right">Nov</th>
                            <th data-sdx-sort="number" class="text-right">Des</th>
                            <th data-sdx-sort="number" class="text-right" style="background: #172D5A;">Total Netto (kg)</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <!-- Tabel 3: Perkembangan Triwulanan Nilai -->
        <div class="content-card">
            <div class="content-card-header">
                <h3 id="titleTableTsTriwulanNilai">3. Tabulasi Perkembangan Nilai per Triwulan (US$)</h3>
                <button type="button" class="btn-export-excel" data-export-excel="ts_triwulan_fob">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Export Excel</span>
                </button>
            </div>
            <div class="table-responsive-box" tabindex="0">
                <table class="modern-table" id="tableTsTriwulanFob">
                    <thead>
                        <tr>
                            <th data-sdx-sort="text">Kelompok Komoditas</th>
                            <th data-sdx-sort="number" class="text-right">Triwulan I</th>
                            <th data-sdx-sort="number" class="text-right">Triwulan II</th>
                            <th data-sdx-sort="number" class="text-right">Triwulan III</th>
                            <th data-sdx-sort="number" class="text-right">Triwulan IV</th>
                            <th data-sdx-sort="number" class="text-right" style="background: #172D5A;">Total Kumulatif (US$)</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- TAB 3 — DETAIL ANALISIS & PEMETAAN WILAYAH (Peta Riau & Top 10)           -->
    <!-- ========================================================================= -->
    <section id="tabDetailMapping" class="dashboard-page-section" role="tabpanel" aria-labelledby="btnTabDetailMapping">

        <!-- 2 KPI Besar Terpisah Migas & Non-Migas -->
        <div class="kpi-grid-2">
            <div class="kpi-card" style="border-top: 3px solid #017A87; padding: 1.25rem 1.4rem;">
                <span class="kpi-label" id="labelDetailNilaiSektoral">Nilai Sektoral (US$) Terfilter</span>
                <div class="kpi-value" id="detailFobVal" style="font-size: clamp(1.2rem, 2vw, 1.65rem); color: #122047;">US$ 0,00</div>
                <div style="margin-top: 0.75rem; font-size: 0.84rem; color: #475569; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.5rem; border-top: 1px solid #f1f5f9; padding-top: 0.55rem;">
                    <span>Non-Migas: <strong id="detailNonMigasFob" style="color: #017A87;">US$ 0,00</strong></span>
                    <span>Migas: <strong id="detailMigasFob" style="color: #C45824;">US$ 0,00</strong></span>
                </div>
            </div>

            <div class="kpi-card" style="border-top: 3px solid #008D36; padding: 1.25rem 1.4rem;">
                <span class="kpi-label">Volume Bersih NETTO (kg) Sektoral</span>
                <div class="kpi-value" id="detailNettoVal" style="font-size: clamp(1.2rem, 2vw, 1.65rem); color: #008D36;">0 kg</div>
                <div style="margin-top: 0.75rem; font-size: 0.84rem; color: #475569; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.5rem; border-top: 1px solid #f1f5f9; padding-top: 0.55rem;">
                    <span>Non-Migas: <strong id="detailNonMigasNetto" style="color: #008D36;">0 kg</strong></span>
                    <span>Migas: <strong id="detailMigasNetto" style="color: #C45824;">0 kg</strong></span>
                </div>
            </div>
        </div>

        <!-- Peta Interaktif Kontribusi Daerah & Top 10 Kab/Kota -->
        <div class="charts-grid-2">
            <div class="content-card" style="min-height: 420px;">
                <div class="content-card-header">
                    <div>
                        <h3>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#017A87" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line></svg>
                            Peta Persebaran Kontribusi Daerah Provinsi Riau
                        </h3>
                        <span style="font-size: 0.75rem; color: #64748b;">Koordinat Sentra Kabupaten &amp; Kota di Riau</span>
                        <div class="viz-filter-tags" id="tagsMapRiau"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="peta_kabkota" title="Export peta persebaran daerah ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div style="flex: 1; width: 100%; max-width: 100%; min-width: 0; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; min-height: 340px;">
                    <div id="mapInteractive" style="width: 100%; height: 100%; min-height: 340px;"></div>
                </div>
                <div id="mapRegionNotice" class="map-region-notice" role="status" aria-live="polite"></div>
            </div>

            <div class="content-card" style="min-height: 420px;">
                <div class="content-card-header">
                    <div>
                        <h3 id="titleChartKabkotaBar">Top 10 Kabupaten / Kota Penghasil (US$)</h3>
                        <div class="viz-filter-tags" id="tagsChartKabkota"></div>
                    </div>
                    <button type="button" class="btn-export-pdf" data-export-pdf="kabkota_bar" title="Export grafik kontribusi Kab/Kota ke PDF">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export PDF</span>
                    </button>
                </div>
                <div class="chart-container-box" style="height: 340px;"><canvas id="chartKabkotaBar"></canvas></div>
            </div>
        </div>

        <!-- 3 Tabel Tabulasi Detail: Negara, Komoditas, dan Pelabuhan -->
        <div class="section-title-row">
            <h2>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#017A87" stroke-width="2" style="display: inline-block; vertical-align: -2px; margin-right: 4px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                Tabulasi Rincian Berdasarkan Kategori
            </h2>
            <span style="font-size: 0.78rem; color: #64748b;">Unduh Excel per tabel sesuai filter aktif</span>
        </div>

        <div class="detail-tables-grid-3">
            <!-- Tabulasi Negara -->
            <div class="content-card">
                <div class="content-card-header">
                    <h3 id="titleTableNegaraDetail">Rincian Negara Mitra</h3>
                    <button type="button" class="btn-export-excel" data-export-excel="negara_detail">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Excel</span>
                    </button>
                </div>
                <div class="table-responsive-box" tabindex="0" style="max-height: 340px;">
                    <table class="modern-table" id="tableNegaraDetail">
                        <thead>
                            <tr>
                                <th data-sdx-sort="text">Negara Mitra</th>
                                <th data-sdx-sort="number" class="text-right"><span id="thNegaraNilai">Nilai (US$)</span></th>
                                <th data-sdx-sort="number" class="text-right">Netto (kg)</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- Tabulasi Komoditas -->
            <div class="content-card">
                <div class="content-card-header">
                    <h3>Rincian Komoditas Unggulan</h3>
                    <button type="button" class="btn-export-excel" data-export-excel="komoditi_detail">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Excel</span>
                    </button>
                </div>
                <div class="table-responsive-box" tabindex="0" style="max-height: 340px;">
                    <table class="modern-table" id="tableKomoditiDetail">
                        <thead>
                            <tr>
                                <th data-sdx-sort="text">Kelompok Komoditas</th>
                                <th data-sdx-sort="number" class="text-right"><span id="thKomoditiNilai">Nilai (US$)</span></th>
                                <th data-sdx-sort="number" class="text-right">Netto (kg)</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- Tabulasi Pelabuhan -->
            <div class="content-card">
                <div class="content-card-header">
                    <h3 id="titleTablePelabuhanDetail">Rincian Pelabuhan</h3>
                    <button type="button" class="btn-export-excel" data-export-excel="pelabuhan_detail">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Excel</span>
                    </button>
                </div>
                <div class="table-responsive-box" tabindex="0" style="max-height: 340px;">
                    <table class="modern-table" id="tablePelabuhanDetail">
                        <thead>
                            <tr>
                                <th data-sdx-sort="text">Pelabuhan</th>
                                <th data-sdx-sort="number" class="text-right"><span id="thPelabuhanNilai">Nilai (US$)</span></th>
                                <th data-sdx-sort="number" class="text-right">Netto (kg)</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tabel Pertumbuhan MoM & QoQ -->
        <div class="charts-grid-2">
            <div class="content-card">
                <div class="content-card-header">
                    <h3>Pertumbuhan Bulanan (MoM) &amp; Nilai Kumulatif</h3>
                    <button type="button" class="btn-export-excel" data-export-excel="growth_mom">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Excel</span>
                    </button>
                </div>
                <div class="table-responsive-box" tabindex="0" style="max-height: 280px;">
                    <table class="modern-table" id="tableGrowthMom">
                        <thead>
                            <tr>
                                <th data-sdx-sort="number">Periode Bulan</th>
                                <th data-sdx-sort="number" class="text-right">Nilai (US$)</th>
                                <th data-sdx-sort="number" class="text-right">MoM (%)</th>
                                <th data-sdx-sort="number" class="text-right">Kumulatif Berjalan (US$)</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div class="content-card">
                <div class="content-card-header">
                    <h3>Pertumbuhan Triwulanan (QoQ) &amp; Nilai Kumulatif</h3>
                    <button type="button" class="btn-export-excel" data-export-excel="growth_qoq">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Excel</span>
                    </button>
                </div>
                <div class="table-responsive-box" tabindex="0" style="max-height: 280px;">
                    <table class="modern-table" id="tableGrowthQoq">
                        <thead>
                            <tr>
                                <th data-sdx-sort="number">Triwulan</th>
                                <th data-sdx-sort="number" class="text-right">Nilai (US$)</th>
                                <th data-sdx-sort="number" class="text-right">QoQ (%)</th>
                                <th data-sdx-sort="number" class="text-right">Kumulatif Berjalan (US$)</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- TAB 4 — NERACA PERDAGANGAN (TRADE BALANCE)                                  -->
    <!-- ========================================================================= -->
    <section id="tabTradeBalance" class="dashboard-page-section" role="tabpanel" aria-labelledby="btnTabTradeBalance">

        <!-- Hero Status Card Neraca Perdagangan -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #122047; border-radius: 12px; padding: 1.4rem; box-shadow: 0 2px 8px rgba(18, 32, 71, 0.04); width: 100%; max-width: 100%; min-width: 0; overflow-x: clip;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.15rem;">
                <div style="min-width: 0;">
                    <span style="font-size: 0.74rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;">Analisis Makro Neraca Perdagangan</span>
                    <h2 style="font-size: clamp(1.15rem, 2.2vw, 1.5rem); font-weight: 800; color: #122047; margin: 0.25rem 0 0 0;" id="heroTradeStatusTitle">
                        Status Neraca Perdagangan
                    </h2>
                </div>
                <span id="badgeTradeStatus" style="font-size: 0.92rem; font-weight: 800; padding: 0.45rem 1.15rem; border-radius: 20px; background: #f1f5f9; color: #475569; border: 1.5px solid #cbd5e1;">
                    —
                </span>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 1rem;">
                <div style="background: #f0f9ff; border: 1px solid #bae6fd; border-top: 3px solid #017A87; border-radius: 10px; padding: 1rem; min-width: 0;">
                    <span style="font-size: 0.72rem; font-weight: 700; color: #0D425A; text-transform: uppercase;">Total Ekspor (FOB)</span>
                    <div style="font-size: clamp(1.05rem, 1.6vw, 1.32rem); font-weight: 800; color: #017A87; margin-top: 0.35rem; font-variant-numeric: tabular-nums; overflow-wrap: anywhere;" id="tbTotalEkspor">—</div>
                    <span style="font-size: 0.72rem; color: #64748b;">Nilai devisa keluar negeri</span>
                </div>
                <div style="background: #fff7ed; border: 1px solid #fed7aa; border-top: 3px solid #F79039; border-radius: 10px; padding: 1rem; min-width: 0;">
                    <span style="font-size: 0.72rem; font-weight: 700; color: #C45824; text-transform: uppercase;">Total Impor (CIF)</span>
                    <div style="font-size: clamp(1.05rem, 1.6vw, 1.32rem); font-weight: 800; color: #C45824; margin-top: 0.35rem; font-variant-numeric: tabular-nums; overflow-wrap: anywhere;" id="tbTotalImpor">—</div>
                    <span style="font-size: 0.72rem; color: #64748b;">Nilai devisa masuk negeri</span>
                </div>
                <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-top: 3px solid #122047; border-radius: 10px; padding: 1rem; min-width: 0;" id="boxNetTrade">
                    <span style="font-size: 0.72rem; font-weight: 700; color: #334155; text-transform: uppercase;">Surplus / Defisit Bersih</span>
                    <div style="font-size: clamp(1.05rem, 1.6vw, 1.32rem); font-weight: 800; color: #64748b; margin-top: 0.35rem; font-variant-numeric: tabular-nums; overflow-wrap: anywhere;" id="tbNetTrade">—</div>
                    <span style="font-size: 0.72rem; color: #64748b;" id="tbNetSubtext">Selisih Ekspor vs Impor</span>
                </div>
            </div>

            <!-- Catatan Asimetri Periode Kumulatif Ekspor vs Impor (F-03) -->
            <div id="alertTradeAsymmetry" style="display: none; margin-top: 1rem; background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 0.75rem 1rem; color: #92400e; font-size: 0.82rem; line-height: 1.45;">
                <div style="display: flex; align-items: flex-start; gap: 0.6rem;">
                    <svg style="width: 1.15rem; height: 1.15rem; color: #d97706; flex-shrink: 0; margin-top: 0.1rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <div>
                        <strong style="font-weight: 700; color: #b45309;">Catatan Periode Data:</strong>
                        <span id="alertTradeAsymmetryText"></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Grafik Komparasi Ekspor vs Impor per Bulan -->
        <div class="content-card">
            <div class="content-card-header">
                <div>
                    <h3>Grafik Komparasi Nilai Ekspor (FOB) vs Impor (CIF) per Bulan</h3>
                    <span style="font-size: 0.75rem; color: #64748b;">Perbandingan devisa pada periode tahun terpilih</span>
                    <div class="viz-filter-tags" id="tagsChartTradeCompare"></div>
                </div>
                <button type="button" class="btn-export-pdf" data-export-pdf="neraca_compare" title="Export grafik komparasi neraca ke PDF">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Export PDF</span>
                </button>
            </div>
            <div class="chart-container-box" style="height: 320px;">
                <canvas id="chartTradeBalanceCompare"></canvas>
            </div>
        </div>

        <!-- Tabel Rincian Neraca Perdagangan Bulanan -->
        <div class="content-card">
            <div class="content-card-header">
                <h3>Tabulasi Neraca Perdagangan dan Kumulatif Bulanan</h3>
                <button type="button" class="btn-export-excel" data-export-excel="trade_balance_monthly">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Export Excel</span>
                </button>
            </div>
            <div class="table-responsive-box" role="region" aria-label="Tabulasi Neraca Perdagangan dan Kumulatif Bulanan" tabindex="0">
                <table class="modern-table" id="tableTradeBalanceMonthly">
                    <thead>
                        <tr>
                            <th data-sdx-sort="number">Bulan</th>
                            <th data-sdx-sort="number" class="text-right">Ekspor (FOB US$)</th>
                            <th data-sdx-sort="number" class="text-right">Impor (CIF US$)</th>
                            <th data-sdx-sort="number" class="text-right" style="background: #172D5A;">Neraca (US$)</th>
                            <th data-sdx-sort="text" class="text-center" style="text-align: center;">Status</th>
                            <th data-sdx-sort="number" class="text-right">Kumulatif Devisa (US$)</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

</div> <!-- /.dashboard-wrapper -->

<button type="button" class="dash-filter-backdrop" id="dashFilterBackdrop" data-action="close-dash-filter-sidebar" aria-label="Tutup panel filter dashboard"></button>

<!-- SIDEBAR KHUSUS FILTER DASHBOARD (Terpisah dari Sidebar Navigasi Utama) -->
<aside id="dashboardFilterSidebar" class="dash-filter-sidebar" aria-label="Sidebar Khusus Filter Dashboard">
    <div class="dash-filter-head">
        <div>
            <h2 class="dash-filter-title">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#1d4ed8" stroke-width="2.2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon></svg>
                <span>Filter Dashboard</span>
            </h2>
            <span class="filter-status-pill is-applied" id="filterStatusPill" aria-live="polite" style="margin-top: 0.4rem;">Filter diterapkan</span>
        </div>
        <button type="button" id="btnCloseDashFilterSidebar" class="dash-filter-close-btn" data-action="close-dash-filter-sidebar" aria-label="Sembunyikan panel filter" title="Sembunyikan panel filter">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>

    <!-- Kelompok 1: Periode Waktu -->
    <div class="dash-filter-group">
        <span class="dash-filter-group-label">1. Periode Waktu</span>
        <div class="filter-item" id="filterItemPeriodeMode">
            <label for="filterPeriodeMode">Periode Analisis</label>
            <select id="filterPeriodeMode">
                <option value="bulanan" selected>Bulanan</option>
                <option value="triwulanan">Triwulanan (YoY)</option>
                <option value="tahunan">Tahunan (YoY)</option>
            </select>
        </div>
        <div class="filter-item" id="filterItemTahun">
            <label for="filterTahun">Tahun</label>
            <select id="filterTahun" class="dash-filter-select">
                <option value="ALL" {{ (string) $selectedTahun === 'ALL' ? 'selected' : '' }}>Semua Tahun</option>
                @foreach($availableYears as $y)
                    <option value="{{ $y }}" {{ (string) $selectedTahun === (string) $y ? 'selected' : '' }}>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-item" id="filterItemBulan">
            <label for="filterBulan">Bulan</label>
            <select id="filterBulan" class="dash-filter-select">
                <option value="ALL">Semua Bulan</option>
                <option value="1">Januari</option>
                <option value="2">Februari</option>
                <option value="3">Maret</option>
                <option value="4">April</option>
                <option value="5">Mei</option>
                <option value="6">Juni</option>
                <option value="7">Juli</option>
                <option value="8">Agustus</option>
                <option value="9">September</option>
                <option value="10">Oktober</option>
                <option value="11">November</option>
                <option value="12">Desember</option>
            </select>
        </div>
        <div class="filter-item" id="filterItemTriwulan">
            <label for="filterTriwulan">Triwulan</label>
            <select id="filterTriwulan" class="dash-filter-select">
                <option value="ALL">Semua Triwulan</option>
                <option value="1">Triwulan I (Jan-Mar)</option>
                <option value="2">Triwulan II (Apr-Jun)</option>
                <option value="3">Triwulan III (Jul-Sep)</option>
                <option value="4">Triwulan IV (Okt-Des)</option>
            </select>
        </div>
    </div>

    <!-- Kelompok 2: Komoditas & Kategori -->
    <div class="dash-filter-group">
        <span class="dash-filter-group-label">2. Kategori &amp; Komoditas</span>
        <div class="filter-item" id="filterItemMigas">
            <label for="filterMigas">Kategori Migas / Non-Migas</label>
            <select id="filterMigas" class="dash-filter-select">
                <option value="ALL">Semua Kategori</option>
                @foreach($migasOptions ?? ['Non-Migas', 'Migas'] as $mOpt)
                    <option value="{{ $mOpt }}">{{ $mOpt }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-item" id="filterItemKomoditi">
            <label for="filterKomoditi">Komoditas (Golongan HS)</label>
            <select id="filterKomoditi" class="dash-filter-select">
                <option value="ALL">Semua Komoditas</option>
                @foreach($komoditis as $k)
                    <option value="{{ $k->hs2 }}">HS {{ $k->hs2 }} — {{ \Illuminate\Support\Str::limit($k->hs2_desc, 22) }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Kelompok 3: Wilayah, Mitra & Pelabuhan -->
    <div class="dash-filter-group">
        <span class="dash-filter-group-label">3. Wilayah &amp; Kepabeanan</span>
        <div class="filter-item" id="filterItemKabkota" @if($kabkotas->isEmpty()) style="display: none;" @endif>
            <label for="filterKabkota" id="labelFilterKabkota">Kab/Kota Riau</label>
            <select id="filterKabkota" class="dash-filter-select">
                <option value="ALL">Semua Wilayah</option>
                @foreach($kabkotas as $kb)
                    <option value="{{ $kb->kabkota_id }}">{{ $kb->nama_kabkota }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-item" id="filterItemNegara">
            <label for="filterNegara" id="labelFilterNegara">Negara Mitra</label>
            <select id="filterNegara" class="dash-filter-select">
                <option value="ALL">Semua Negara</option>
                @foreach($negaras as $neg)
                    <option value="{{ $neg->negara_id }}">{{ $neg->kode_negara }} - {{ $neg->nama_negara }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-item" id="filterItemPelabuhan">
            <label for="filterPelabuhan" id="labelFilterPelabuhan">Pelabuhan</label>
            <select id="filterPelabuhan" class="dash-filter-select">
                <option value="ALL">Semua Pelabuhan</option>
                @foreach($pelabahans ?? [] as $pel)
                    <option value="{{ $pel->pelabuhan_id }}">{{ $pel->nama_pelabuhan }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Aksi Filter & Tautan Data Terfilter -->
    <div class="dash-filter-actions">
        <button type="button" id="btnApplyDashboardFilter" class="btn-apply-filter" style="width: 100%; height: 38px;" title="Terapkan seluruh pilihan filter ke grafik, KPI, peta, tabel, dan ekspor">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
            <span>Terapkan Filter</span>
        </button>
        <button type="button" id="btnResetDashboardFilter" class="btn-reset-filter" style="width: 100%; height: 36px;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
            <span>Reset Filter</span>
        </button>
        <button type="button" id="btnViewFilteredData" class="btn-view-filtered-data" title="Buka halaman Filtering Data pada tab baru dengan parameter filter Dashboard yang sedang aktif">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            <span>Lihat Data yang Sudah Difilter</span>
        </button>
    </div>
</aside>
</div> <!-- /.sdx-dash-workspace -->
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
/**
 * Global State Single Dashboard SIDATEX
 */
let currentSumber = '{{ $initialSumber ?? "distribusi" }}';
let currentJenis = '{{ $initialJenis ?? "Ekspor" }}';
let activeTab = 'tabOverview';
let dashboardCharts = {};
let riauMap = null;
let riauMapLayer = null;
let appliedFilterState = null;

const defaultDashboardTahun = @json((string) ($selectedTahun ?? 'ALL'));
const filterOptionsBySource = @json($filterOptionsBySource ?? []);
const filteringDataRoute = @json(route('filtering-data'));

/**
 * Sinkronisasi seluruh opsi dropdown filter Dashboard berdasarkan data aktual sumber aktif
 * sehingga tidak muncul opsi kosong/tidak didukung (mis. Kab/Kota pada Neraca).
 */
function populateFilterSelect(selectEl, defaultLabel, items, getValue, getLabel, preserveSelection = true) {
    if (!selectEl || typeof document === 'undefined' || typeof document.createElement !== 'function') return;
    const prevValue = preserveSelection ? (selectEl.value || 'ALL') : 'ALL';
    while (selectEl.options && selectEl.options.length > 0) {
        selectEl.remove(0);
    }
    const defaultOpt = document.createElement('option');
    defaultOpt.value = 'ALL';
    defaultOpt.textContent = defaultLabel;
    selectEl.appendChild(defaultOpt);

    let hasPrev = false;
    (items || []).forEach((item) => {
        const val = String(getValue(item));
        const opt = document.createElement('option');
        opt.value = val;
        opt.textContent = String(getLabel(item));
        selectEl.appendChild(opt);
        if (val === String(prevValue)) {
            hasPrev = true;
        }
    });

    selectEl.value = (preserveSelection && hasPrev) ? prevValue : 'ALL';
}

function syncDashboardSourceOptions(sumber, preserveSelection = true) {
    const srcOpts = (filterOptionsBySource && filterOptionsBySource[sumber]) ? filterOptionsBySource[sumber] : null;
    if (!srcOpts) return;

    const tahunEl = document.getElementById('filterTahun');
    const yearList = (srcOpts.years_by_jenis && (currentJenis === 'Ekspor' || currentJenis === 'Impor') && Array.isArray(srcOpts.years_by_jenis[currentJenis]) && srcOpts.years_by_jenis[currentJenis].length > 0)
        ? srcOpts.years_by_jenis[currentJenis]
        : (Array.isArray(srcOpts.years) ? srcOpts.years : []);
    if (tahunEl) {
        const prevTahun = preserveSelection ? (tahunEl.value || defaultDashboardTahun) : defaultDashboardTahun;
        populateFilterSelect(tahunEl, 'Semua Tahun', yearList, y => y, y => y, false);
        const yearStrings = yearList.map(y => String(y));
        if (prevTahun === 'ALL' || yearStrings.includes(String(prevTahun))) {
            tahunEl.value = String(prevTahun);
        } else if (yearStrings.includes(String(defaultDashboardTahun))) {
            tahunEl.value = String(defaultDashboardTahun);
        } else if (yearStrings.length > 0) {
            tahunEl.value = yearStrings[0];
        } else {
            tahunEl.value = 'ALL';
        }
    }

    const migasEl = document.getElementById('filterMigas');
    if (migasEl && Array.isArray(srcOpts.migas_options)) {
        populateFilterSelect(migasEl, 'Semua Kategori', srcOpts.migas_options, m => m, m => m, preserveSelection);
    }

    const komEl = document.getElementById('filterKomoditi');
    if (komEl && Array.isArray(srcOpts.komoditis)) {
        populateFilterSelect(
            komEl,
            'Semua Komoditas',
            srcOpts.komoditis,
            k => k.hs2,
            k => {
                const desc = String(k.hs2_desc || '');
                return `HS ${k.hs2} — ${desc.length > 22 ? desc.slice(0, 22) + '...' : desc}`;
            },
            preserveSelection
        );
    }

    const kabItemEl = document.getElementById('filterItemKabkota');
    const kabEl = document.getElementById('filterKabkota');
    const kabByJenis = (srcOpts.kabkotas_by_jenis && (currentJenis === 'Ekspor' || currentJenis === 'Impor'))
        ? srcOpts.kabkotas_by_jenis[currentJenis]
        : srcOpts.kabkotas;
    const kabList = Array.isArray(kabByJenis) ? kabByJenis : [];
    if (kabItemEl && kabItemEl.style) {
        kabItemEl.style.display = kabList.length > 0 ? '' : 'none';
    }
    if (kabEl) {
        populateFilterSelect(kabEl, 'Semua Wilayah', kabList, k => k.kabkota_id, k => k.nama_kabkota, preserveSelection);
        if (kabList.length === 0) {
            kabEl.value = 'ALL';
        }
    }

    const negEl = document.getElementById('filterNegara');
    if (negEl && Array.isArray(srcOpts.negaras)) {
        populateFilterSelect(
            negEl,
            'Semua Negara',
            srcOpts.negaras,
            n => n.negara_id,
            n => n.kode_negara ? `${n.kode_negara} - ${n.nama_negara}` : n.nama_negara,
            preserveSelection
        );
    }

    const pelEl = document.getElementById('filterPelabuhan');
    if (pelEl && Array.isArray(srcOpts.pelabuhans)) {
        populateFilterSelect(pelEl, 'Semua Pelabuhan', srcOpts.pelabuhans, p => p.pelabuhan_id, p => p.nama_pelabuhan, preserveSelection);
    }
}

// Peta Koordinat 12 Kabupaten / Kota di Provinsi Riau
const riauCoords = {
    "Pekanbaru": [0.5071, 101.4478],
    "Dumai": [1.6671, 101.4431],
    "Bengkalis": [1.4822, 102.0789],
    "Siak": [0.7937, 102.0494],
    "Kampar": [0.3394, 101.0253],
    "Rokan Hilir": [2.1585, 100.8239],
    "Rokan Hulu": [0.8631, 100.5283],
    "Indragiri Hilir": [-0.3236, 103.1558],
    "Indragiri Hulu": [-0.5517, 102.3168],
    "Pelalawan": [0.2238, 102.0833],
    "Kuantan Singingi": [-0.5303, 101.4485],
    "Kepulauan Meranti": [1.0113, 102.7118]
};

/**
 * Normalisasi nama Kabupaten/Kota dengan menghapus awalan Kab./Kabupaten/Kota,
 * merapikan spasi berlebih, dan menyeragamkan huruf kecil untuk pencocokan koordinat.
 */
function normalizeKabkotaName(rawName) {
    return String(rawName ?? '')
        .trim()
        .replace(/\s+/g, ' ')
        .replace(/^(?:kab\.?|kabupaten|kota)\s+/i, '')
        .trim()
        .toLowerCase();
}

const riauCoordsNormalized = Object.fromEntries(
    Object.entries(riauCoords).map(([name, coords]) => [normalizeKabkotaName(name), coords])
);

/**
 * Mengembalikan koordinat [lat, lng] untuk Kabupaten/Kota Riau yang valid.
 * Wilayah non-kabupaten/kota (seperti "Daerah Lain") atau nama tak dikenal mengembalikan null
 * agar tidak menumpuk di koordinat Pekanbaru secara keliru.
 */
function resolveKabkotaCoords(rawName) {
    const normalized = normalizeKabkotaName(rawName);
    if (!normalized || normalized === 'daerah lain') {
        return null;
    }
    return Object.hasOwn(riauCoordsNormalized, normalized) ? riauCoordsNormalized[normalized] : null;
}

/**
 * Validasi Nilai Numerik Ketat (membedakan 0 riil vs null/undefined/NaN)
 */
function isValidNumber(val) {
    return val !== null && val !== undefined && val !== '' && Number.isFinite(Number(val));
}

/**
 * Escaping HTML untuk teks dinamis yang masuk ke markup tabel/popup
 */
function escapeHtml(val) {
    return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Format Numerik Standar Indonesia (non-nullable fallback untuk angka terjamin)
 */
function formatNumber(num, decimals = 2) {
    if (!isValidNumber(num)) return '0,00';
    return Number(num).toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

/**
 * Format Numerik Nullable: null/undefined/NaN -> '—', sedangkan 0 riil tetap '0,00'
 */
function formatNullableNumber(val, decimals = 2) {
    if (!isValidNumber(val)) return '—';
    return Number(val).toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

/**
 * Format Mata Uang Nullable: null/undefined/NaN -> '—', 0 riil -> '$ 0,00', negatif -> '-$ X,XX'
 */
function formatNullableCurrency(val, prefix = '$ ', signed = false) {
    if (!isValidNumber(val)) return '—';
    const n = Number(val);
    const formatted = formatNullableNumber(Math.abs(n), 2);
    if (n < 0) return `-${prefix}${formatted}`;
    if (signed && n > 0) return `+${prefix}${formatted}`;
    return `${prefix}${formatted}`;
}

/**
 * Format Persentase Pertumbuhan BPS: null/undefined/NaN -> '—', 0 riil -> '0,00%'
 */
function formatGrowthText(val) {
    if (!isValidNumber(val)) return '—';
    const n = Number(val);
    const sign = n > 0 ? '+' : '';
    return `${sign}${formatNullableNumber(n, 2)}%`;
}

/**
 * Bangun Badge HTML Pertumbuhan (membedakan positif ▲, negatif ▼, 0,00%, dan unavailable '—')
 */
function buildGrowthBadgeHtml(val) {
    if (!isValidNumber(val)) {
        return '<span class="growth-badge growth-na" title="Periode pembanding belum tersedia">—</span>';
    }
    const n = Number(val);
    if (n > 0) {
        return `<span class="growth-badge growth-pos">▲ ${formatGrowthText(n)}</span>`;
    }
    if (n < 0) {
        return `<span class="growth-badge growth-neg">▼ ${formatGrowthText(n)}</span>`;
    }
    return `<span class="growth-badge growth-zero">${formatGrowthText(n)}</span>`;
}

/**
 * Sinkronisasi UI Switcher Sumber Metodologi (tanpa memicu AJAX)
 */
function syncSumberUI(sumber) {
    currentSumber = (sumber === 'neraca') ? 'neraca' : 'distribusi';
    document.getElementById('btnSumberDistribusi').classList.toggle('active', currentSumber === 'distribusi');
    document.getElementById('btnSumberNeraca').classList.toggle('active-neraca', currentSumber === 'neraca');
    document.getElementById('btnSumberNeraca').classList.toggle('active', currentSumber === 'neraca');

    const noticeBox = document.getElementById('methodologyNotice');
    const noticeText = document.getElementById('methodologyNoticeText');

    if (currentSumber === 'distribusi') {
        noticeBox.classList.remove('neraca-mode');
        noticeText.textContent = "Berdasarkan pintu muat/bongkar kepabeanan pelabuhan di Provinsi Riau (POD untuk Ekspor & KDPROV untuk Impor) — Mengukur arus fisik barang kepelabuhanan.";
    } else {
        noticeBox.classList.add('neraca-mode');
        noticeText.textContent = "Berdasarkan provinsi asal barang Riau (PROVORIG) & kantor pabean KPPBC — Rilis resmi Berita Resmi Statistik (BRS) & PDRB.";
    }

    syncDashboardSourceOptions(currentSumber, true);
    updateDynamicLabels();
    updateFilterContextUI();
}

function readPendingFilterState() {
    const modeEl = document.getElementById('filterPeriodeMode');
    return {
        periode_mode: modeEl ? (modeEl.value || 'bulanan') : 'bulanan',
        tahun: document.getElementById('filterTahun')?.value || defaultDashboardTahun,
        bulan: document.getElementById('filterBulan')?.value || 'ALL',
        triwulan: document.getElementById('filterTriwulan')?.value || 'ALL',
        migas: document.getElementById('filterMigas')?.value || 'ALL',
        kabkota_id: document.getElementById('filterKabkota')?.value || 'ALL',
        komoditi: document.getElementById('filterKomoditi')?.value || 'ALL',
        negara_id: document.getElementById('filterNegara')?.value || 'ALL',
        pelabuhan_id: document.getElementById('filterPelabuhan')?.value || 'ALL',
    };
}

function commitAppliedFilterState() {
    appliedFilterState = {
        tipe_sumber: currentSumber,
        jenis: currentJenis,
        ...readPendingFilterState(),
    };
}

function hasPendingFilterChanges() {
    if (!appliedFilterState) return false;
    const pendingState = readPendingFilterState();
    return Object.keys(pendingState).some((k) => String(pendingState[k]) !== String(appliedFilterState[k]));
}

/**
 * Mengatur Sumber Metodologi (Distribusi vs Neraca)
 */
function setDashboardSumber(sumber) {
    syncSumberUI(sumber);
    const pendingNow = readPendingFilterState();
    if (appliedFilterState) {
        appliedFilterState.tipe_sumber = currentSumber;
        appliedFilterState.tahun = pendingNow.tahun;
        appliedFilterState.migas = pendingNow.migas;
        appliedFilterState.kabkota_id = pendingNow.kabkota_id;
        appliedFilterState.komoditi = pendingNow.komoditi;
        appliedFilterState.negara_id = pendingNow.negara_id;
        appliedFilterState.pelabuhan_id = pendingNow.pelabuhan_id;
    } else {
        commitAppliedFilterState();
    }
    updateFilterContextUI();
    fetchDashboardData();
}

/**
 * Sinkronisasi UI Switcher Jenis Transaksi (tanpa memicu AJAX)
 */
function syncJenisUI(jenis) {
    currentJenis = jenis;
    document.getElementById('btnJenisEkspor').classList.toggle('active', jenis === 'Ekspor');
    document.getElementById('btnJenisImpor').classList.toggle('active', jenis === 'Impor');
    document.getElementById('btnJenisNeraca').classList.toggle('active', jenis === 'Neraca');

    // Jika memilih Neraca Perdagangan, otomatis pindah ke Tab 4
    if (jenis === 'Neraca') {
        switchDashboardTab('tabTradeBalance', document.getElementById('btnTabTradeBalance'));
    }

    syncDashboardSourceOptions(currentSumber, true);
    updateDynamicLabels();
    updateFilterContextUI();
}

/**
 * Mengatur Jenis Transaksi (Ekspor, Impor, Neraca Perdagangan)
 */
function setDashboardJenis(jenis) {
    syncJenisUI(jenis);
    const pendingNow = readPendingFilterState();
    if (appliedFilterState) {
        appliedFilterState.jenis = currentJenis;
        appliedFilterState.tahun = pendingNow.tahun;
        appliedFilterState.kabkota_id = pendingNow.kabkota_id;
    } else {
        commitAppliedFilterState();
    }
    updateFilterContextUI();
    fetchDashboardData();
}

/**
 * Memperbarui Label Antarmuka & Filter Sesuai Tab, Sumber Data, dan Jenis Transaksi
 */
function updateDynamicLabels() {
    const isImpor = (currentJenis === 'Impor');
    const isNeracaSumber = (currentSumber === 'neraca');
    const isTradeTab = (currentJenis === 'Neraca' || activeTab === 'tabTradeBalance');
    const valLabel = isImpor ? 'CIF' : 'FOB';

    document.getElementById('labelKpiTotalNilai').textContent = `Total Nilai ${valLabel} (US$)`;
    document.getElementById('subtextKpiTotalNilai').textContent = isImpor ? 'Nilai devisa impor (CIF)' : 'Nilai devisa ekspor (FOB)';
    document.getElementById('labelKpiNegara').textContent = isImpor ? 'Jumlah Negara Asal' : 'Jumlah Negara Tujuan';

    // Label Filter Kontekstual (Tab, Sumber Data, Jenis Transaksi)
    const labelKabkota = document.getElementById('labelFilterKabkota');
    if (labelKabkota) {
        labelKabkota.textContent = (isNeracaSumber && !isImpor) ? 'Kab/Kota Asal' : 'Kab/Kota Riau';
    }
    if (isTradeTab) {
        document.getElementById('labelFilterNegara').textContent = 'Negara Mitra';
        document.getElementById('labelFilterPelabuhan').textContent = isNeracaSumber ? 'Pelabuhan / Pabean' : 'Pelabuhan Muat/Bongkar';
    } else if (isImpor) {
        document.getElementById('labelFilterNegara').textContent = 'Negara Asal';
        document.getElementById('labelFilterPelabuhan').textContent = isNeracaSumber ? 'Kantor / Pelabuhan Bongkar' : 'Pelabuhan Bongkar';
    } else {
        document.getElementById('labelFilterNegara').textContent = 'Negara Tujuan';
        document.getElementById('labelFilterPelabuhan').textContent = isNeracaSumber ? 'Pelabuhan / Pabean Muat' : 'Pelabuhan Muat';
    }

    document.getElementById('titleChartTrenNilaiBulan').textContent = `Tren Nilai ${valLabel} per Bulan (US$)`;
    document.getElementById('titleChartMigasNilai').textContent = `Perbandingan Nilai ${valLabel}: Migas vs Non-Migas (US$)`;
    document.getElementById('titleTableTsBulanNilai').textContent = `1. Tabulasi Perkembangan Nilai ${valLabel} per Bulan Berdasarkan Komoditas (US$)`;
    document.getElementById('titleTableTsTriwulanNilai').textContent = `3. Tabulasi Perkembangan Nilai ${valLabel} per Triwulan (US$)`;

    document.getElementById('labelDetailNilaiSektoral').textContent = `Nilai ${valLabel} (US$) Sektoral Terfilter`;
    document.getElementById('titleChartKabkotaBar').textContent = `Top 10 Kabupaten / Kota Penghasil (${valLabel} US$)`;
    document.getElementById('titleTableNegaraDetail').textContent = isImpor ? 'Rincian Negara Asal' : 'Rincian Negara Tujuan';
    document.getElementById('titleTablePelabuhanDetail').textContent = isImpor ? 'Rincian Pelabuhan Bongkar' : 'Rincian Pelabuhan Muat';
    document.getElementById('thNegaraNilai').textContent = `${valLabel} (US$)`;
    document.getElementById('thKomoditiNilai').textContent = `${valLabel} (US$)`;
    document.getElementById('thPelabuhanNilai').textContent = `${valLabel} (US$)`;
}

/**
 * Memperbarui Badge Konteks Filter Aktif (Sumber · Jenis · Tab · Jumlah Filter)
 */
function updateFilterContextUI() {
    const badge = document.getElementById('filterContextBadge');
    const state = appliedFilterState || readPendingFilterState();

    const optionalKeys = ['bulan', 'triwulan', 'migas', 'kabkota_id', 'komoditi', 'negara_id', 'pelabuhan_id'];
    let activeCount = 0;
    optionalKeys.forEach((key) => {
        const val = state[key];
        if (!val || val === 'ALL') return;
        if (key === 'bulan' && state.periode_mode !== 'bulanan') return;
        if (key === 'triwulan' && state.periode_mode === 'tahunan') return;
        activeCount++;
    });

    if (badge) {
        const sumberLabel = (currentSumber === 'neraca') ? 'Neraca' : 'Distribusi';
        const jenisLabel = (currentJenis === 'Neraca') ? 'Neraca Perdagangan' : currentJenis;
        const tabLabels = {
            tabOverview: 'Overview Global',
            tabTimeSeries: 'Time Series',
            tabDetailMapping: 'Detail & Pemetaan',
            tabTradeBalance: 'Trade Balance'
        };
        const tabLabel = tabLabels[activeTab] || 'Overview';

        const modeLabels = { bulanan: 'Bulanan', triwulanan: 'Triwulanan', tahunan: 'Tahunan' };
        const modeLabel = modeLabels[state.periode_mode] || 'Bulanan';

        const filterSuffix = activeCount > 0 ? ` · ${activeCount} filter aktif` : '';
        badge.textContent = `${sumberLabel} · ${jenisLabel} · ${modeLabel} · ${tabLabel}${filterSuffix}`;
    }

    const filterCountPill = document.getElementById('dashFilterCountPill');
    if (filterCountPill) {
        filterCountPill.textContent = String(activeCount);
        if (filterCountPill.style) {
            filterCountPill.style.display = activeCount > 0 ? 'inline-flex' : 'none';
        }
    }

    const dirty = hasPendingFilterChanges();
    const statusPill = document.getElementById('filterStatusPill');
    const applyBtn = document.getElementById('btnApplyDashboardFilter');
    if (statusPill) {
        statusPill.classList.toggle('is-dirty', dirty);
        statusPill.classList.toggle('is-applied', !dirty);
        statusPill.textContent = dirty ? 'Ada perubahan filter belum diterapkan' : 'Filter diterapkan';
    }
    if (applyBtn) {
        applyBtn.classList.toggle('is-dirty', dirty);
    }
}

/**
 * Handler Perubahan Mode Periode (Bulanan / Triwulanan / Tahunan)
 */
function syncPeriodeModeControls() {
    const modeEl = document.getElementById('filterPeriodeMode');
    const bulanEl = document.getElementById('filterBulan');
    const twEl = document.getElementById('filterTriwulan');
    if (!modeEl) return;

    const mode = modeEl.value || 'bulanan';
    if (mode === 'triwulanan') {
        if (bulanEl) {
            bulanEl.value = 'ALL';
            bulanEl.disabled = true;
        }
        if (twEl) {
            twEl.disabled = false;
        }
    } else if (mode === 'tahunan') {
        if (bulanEl) {
            bulanEl.value = 'ALL';
            bulanEl.disabled = true;
        }
        if (twEl) {
            twEl.value = 'ALL';
            twEl.disabled = true;
        }
    } else {
        if (bulanEl) bulanEl.disabled = false;
        if (twEl) twEl.disabled = false;
    }
}

function onPeriodeModeChanged() {
    syncPeriodeModeControls();
    updateFilterContextUI();
}

/**
 * Handler Perubahan Pilihan Filter (menandai perubahan belum diterapkan tanpa memicu reload prematur)
 */
function onFilterChanged() {
    updateFilterContextUI();
}

/**
 * Terapkan Seluruh Pilihan Filter ke Dashboard (KPI, Grafik, Peta, Tabel, & Ekspor)
 */
function applyDashboardFilters() {
    syncPeriodeModeControls();
    commitAppliedFilterState();
    updateFilterContextUI();
    fetchDashboardData();
}

/**
 * Berpindah Tab Analisis (Tab 1, Tab 2, Tab 3, Tab 4)
 */
function switchDashboardTab(tabId, btnElement) {
    activeTab = tabId;
    document.querySelectorAll('.dashboard-page-section').forEach(sec => {
        sec.classList.remove('active');
        sec.removeAttribute('tabindex');
    });
    document.querySelectorAll('.nav-tab-button').forEach(btn => {
        btn.classList.remove('active');
        btn.setAttribute('aria-selected', 'false');
    });

    const targetSection = document.getElementById(tabId);
    if (targetSection) {
        targetSection.classList.add('active');
        targetSection.setAttribute('tabindex', '0');
    }
    if (btnElement) {
        btnElement.classList.add('active');
        btnElement.setAttribute('aria-selected', 'true');
        if (typeof btnElement.scrollIntoView === 'function') {
            btnElement.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        }
    }

    updateDynamicLabels();
    updateFilterContextUI();

    // Jika tab peta dibuka, invalidate size Leaflet & resize grafik di tab terkait
    if (tabId === 'tabDetailMapping') {
        setTimeout(() => {
            if (riauMap) riauMap.invalidateSize();
            if (dashboardCharts['chartKabkotaBar']) dashboardCharts['chartKabkotaBar'].resize();
        }, 150);
    } else if (tabId === 'tabTradeBalance') {
        setTimeout(() => {
            if (dashboardCharts['chartTradeBalanceCompare']) dashboardCharts['chartTradeBalanceCompare'].resize();
        }, 150);
    } else if (tabId === 'tabOverview') {
        setTimeout(() => {
            ['chartTrenFobBulan', 'chartTrenVolBulan', 'chartTrenMigasFob', 'chartTrenMigasNetto', 'chartTopNegaraOverview', 'chartTopKomoditiOverview', 'chartPertumbuhanMomOverview'].forEach(id => {
                if (dashboardCharts[id]) dashboardCharts[id].resize();
            });
        }, 120);
    }
}

/**
 * Tampilkan / Bersihkan Banner Galat Inline Dashboard
 */
function setDashboardError(message) {
    const alertEl = document.getElementById('dashboardErrorAlert');
    if (!alertEl) return;
    if (message) {
        alertEl.textContent = message;
        alertEl.style.display = 'block';
    } else {
        alertEl.textContent = '';
        alertEl.style.display = 'none';
    }
}

/**
 * Reset Seluruh Filter ke Default
 */
function resetAllFilters() {
    const modeEl = document.getElementById('filterPeriodeMode');
    if (modeEl) modeEl.value = 'bulanan';
    syncDashboardSourceOptions(currentSumber, false);
    const tahunEl = document.getElementById('filterTahun');
    if (tahunEl) tahunEl.value = defaultDashboardTahun;
    if (document.getElementById('filterBulan')) document.getElementById('filterBulan').value = 'ALL';
    if (document.getElementById('filterTriwulan')) document.getElementById('filterTriwulan').value = 'ALL';
    if (document.getElementById('filterMigas')) document.getElementById('filterMigas').value = 'ALL';
    if (document.getElementById('filterKabkota')) document.getElementById('filterKabkota').value = 'ALL';
    if (document.getElementById('filterKomoditi')) document.getElementById('filterKomoditi').value = 'ALL';
    if (document.getElementById('filterNegara')) document.getElementById('filterNegara').value = 'ALL';
    if (document.getElementById('filterPelabuhan')) document.getElementById('filterPelabuhan').value = 'ALL';
    syncPeriodeModeControls();
    commitAppliedFilterState();
    updateFilterContextUI();
    fetchDashboardData();
}

/**
 * Ambil Data Terintegrasi dari Backend via AJAX (Menggunakan Pop-up Loading Tunggal SidatexUI)
 */
function fetchDashboardData() {
    const params = buildDashboardFilterParams();

    setDashboardError('');
    if (typeof window !== 'undefined' && window.SidatexUI && typeof window.SidatexUI.showLoading === 'function') {
        window.SidatexUI.showLoading('Memuat data statistik dan visualisasi...');
    }

    return fetch(`{{ route('dashboard.data') }}?${params.toString()}`)
        .then(async response => {
            const payload = await response.json().catch(() => null);
            if (!response.ok || !payload || !payload.success) {
                throw new Error((payload && payload.message) ? payload.message : 'Gagal mengambil data dashboard.');
            }
            return payload;
        })
        .then(res => {
            updateTab1Overview(res);
            updateTab2TimeSeries(res);
            updateTab3DetailMapping(res);
            updateTab4TradeBalance(res);
            renderAllVizFilterTags(res);
        })
        .catch(err => {
            console.error('Error fetching dashboard data:', err);
            setDashboardError(err && err.message ? err.message : 'Terjadi kesalahan saat memuat data dashboard.');
        })
        .finally(() => {
            if (typeof window !== 'undefined' && window.SidatexUI && typeof window.SidatexUI.hideLoading === 'function') {
                window.SidatexUI.hideLoading(true);
            }
        });
}

/**
 * Render Nilai KPI Pertumbuhan (Tab 1) — Bedakan Jelas Positif (▲ Hijau) vs Negatif (▼ Merah)
 */
function setGrowthKpiValue(elementId, val) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const card = (typeof el.closest === 'function')
        ? (el.closest('.growth-highlight-card') || el.closest('.kpi-card'))
        : null;
    if (card) {
        card.classList.remove('kpi-growth-pos', 'kpi-growth-neg', 'kpi-growth-zero', 'kpi-growth-na');
    }

    if (!isValidNumber(val)) {
        el.innerHTML = '<span class="kpi-growth-pill is-na">—</span>';
        el.title = 'Periode pembanding belum tersedia';
        if (card) card.classList.add('kpi-growth-na');
        return;
    }

    const n = Number(val);
    el.title = '';
    if (n > 0) {
        el.innerHTML = `<span class="kpi-growth-pill is-pos">▲ ${formatGrowthText(n)}</span>`;
        if (card) card.classList.add('kpi-growth-pos');
    } else if (n < 0) {
        el.innerHTML = `<span class="kpi-growth-pill is-neg">▼ ${formatGrowthText(n)}</span>`;
        if (card) card.classList.add('kpi-growth-neg');
    } else {
        el.innerHTML = `<span class="kpi-growth-pill is-zero">${formatGrowthText(n)}</span>`;
        if (card) card.classList.add('kpi-growth-zero');
    }
}

/**
 * Format Nilai Sumbu Y Grafik (Mata Uang US$ vs Volume Berat kg)
 */
function formatAxisValue(v, unitMode = 'currency') {
    const n = Number(v || 0);
    if (unitMode === 'weight') {
        if (Math.abs(n) >= 1000000000) return `${(n / 1000000000).toFixed(1)} M kg`;
        if (Math.abs(n) >= 1000000) return `${(n / 1000000).toFixed(1)} jt kg`;
        if (Math.abs(n) >= 1000) return `${(n / 1000).toFixed(0)} rb kg`;
        return `${n} kg`;
    }
    if (Math.abs(n) >= 1000000000) return `$${(n / 1000000000).toFixed(2)}B`;
    if (Math.abs(n) >= 1000000) return `$${(n / 1000000).toFixed(1)}M`;
    if (Math.abs(n) >= 1000) return `$${(n / 1000).toFixed(0)}K`;
    return `$${n}`;
}

/**
 * Helper Pemilihan Triwulan Target untuk Kartu YoY Triwulanan
 */
function resolveTargetQuarterlyRow(rows, mode = 'bulanan') {
    const list = Array.isArray(rows) ? rows : [];
    const hasCurr = (item) => Boolean(
        item && (
            item.has_curr_data !== undefined
                ? item.has_curr_data
                : (Array.isArray(item.curr_months) ? item.curr_months.length > 0 : isValidNumber(item.curr_fob))
        )
    );
    const twFilterEl = document.getElementById('filterTriwulan');
    const selectedTw = twFilterEl ? Number(twFilterEl.value) : NaN;
    const bulanFilterEl = document.getElementById('filterBulan');
    const selectedBulan = bulanFilterEl ? Number(bulanFilterEl.value) : NaN;
    let targetQuarter = null;

    if (Number.isInteger(selectedTw) && selectedTw >= 1 && selectedTw <= 4) {
        targetQuarter = list.find(item => Number(item.triwulan) === selectedTw) || null;
    }
    if (!targetQuarter && mode === 'bulanan' && Number.isInteger(selectedBulan) && selectedBulan >= 1 && selectedBulan <= 12) {
        const qFromBulan = Math.ceil(selectedBulan / 3);
        targetQuarter = list.find(item => Number(item.triwulan) === qFromBulan) || null;
    }
    if (!targetQuarter) {
        targetQuarter = list.findLast(item => hasCurr(item)) || null;
    }

    return { targetQuarter, selectedTw, hasCurr: hasCurr(targetQuarter) };
}

function updateTab1Overview(res) {
    const sum = res.summary || {};
    const monthly = res.monthly || {};
    const quarterly = res.quarterly || {};
    const periodAnalysis = res.period_analysis || {};
    const growthTables = res.growth_tables || {};
    const mode = res.periode_mode || periodAnalysis.mode || 'bulanan';
    const isImpor = (currentJenis === 'Impor');
    const currencyPrefix = '$ ';
    const valLabel = isImpor ? 'CIF' : 'FOB';

    const hasScopeData = (
        Number(sum.total_fob || 0) !== 0 ||
        Number(sum.total_netto || 0) !== 0 ||
        Number(sum.total_negara || 0) > 0 ||
        Number(sum.total_komoditi || 0) > 0
    );

    const periodPillEl = document.getElementById('headerLatestPeriodText');
    if (periodPillEl) {
        const tahunSel = (appliedFilterState && appliedFilterState.tahun) ? appliedFilterState.tahun : document.getElementById('filterTahun')?.value;
        periodPillEl.textContent = periodAnalysis.comparison_label
            ? `Acuan: ${periodAnalysis.comparison_label}`
            : (tahunSel && tahunSel !== 'ALL' ? `Tahun ${tahunSel}` : 'Semua Periode');
    }

    document.getElementById('p1KpiFob').textContent = (hasScopeData && isValidNumber(sum.total_fob)) ? formatNullableCurrency(sum.total_fob, currencyPrefix) : '—';
    document.getElementById('p1KpiNetto').textContent = (hasScopeData && isValidNumber(sum.total_netto)) ? `${formatNullableNumber(sum.total_netto)} kg` : '—';
    document.getElementById('p1KpiAvg').textContent = (hasScopeData && isValidNumber(sum.avg_per_transaksi)) ? formatNullableCurrency(sum.avg_per_transaksi, currencyPrefix) : '—';
    document.getElementById('p1KpiNegara').textContent = (hasScopeData && isValidNumber(sum.total_negara)) ? Number(sum.total_negara).toLocaleString('id-ID') : '—';
    document.getElementById('p1KpiKomoditi').textContent = (hasScopeData && isValidNumber(sum.total_komoditi)) ? Number(sum.total_komoditi).toLocaleString('id-ID') : '—';

    const subNetto = document.getElementById('subtextKpiTotalNetto');
    const subAvg = document.getElementById('subtextKpiAvg');
    const subNegara = document.getElementById('subtextKpiNegara');
    const subKomoditi = document.getElementById('subtextKpiKomoditi');
    const emptySub = 'Data belum tersedia';
    if (!hasScopeData) {
        if (document.getElementById('subtextKpiTotalNilai')) document.getElementById('subtextKpiTotalNilai').textContent = emptySub;
        if (subNetto) subNetto.textContent = emptySub;
        if (subAvg) subAvg.textContent = emptySub;
        if (subNegara) subNegara.textContent = emptySub;
        if (subKomoditi) subKomoditi.textContent = emptySub;
    } else {
        if (document.getElementById('subtextKpiTotalNilai')) document.getElementById('subtextKpiTotalNilai').textContent = `Nilai devisa ${isImpor ? 'impor (CIF)' : 'ekspor (FOB)'}`;
        if (subNetto) subNetto.textContent = 'Volume bersih barang';
        if (subAvg) subAvg.textContent = 'Rerata nilai per transaksi';
        if (subNegara) subNegara.textContent = isImpor ? 'Negara asal aktif' : 'Mitra dagang aktif';
        if (subKomoditi) subKomoditi.textContent = 'Golongan barang HS aktif';
    }

    // 2 Kelompok Indikator Pertumbuhan (5 Kartu Nilai + 5 Kartu Volume tanpa duplikasi)
    renderGrowthHighlights(res);

    const compBanner = document.getElementById('periodComparisonNotice');
    const compText = document.getElementById('periodComparisonText');
    const compBadge = document.getElementById('periodComparisonBadge');
    if (compBanner && compText && compBadge) {
        const pcCurr = res.period_completeness?.current || periodAnalysis.period_completeness?.current || null;
        const missingList = Array.isArray(pcCurr?.missing_months) ? pcCurr.missing_months : [];
        const shortMonths = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const missingSuffix = (missingList.length > 0 && missingList.length < 12)
            ? ` · Bulan belum tersedia (${pcCurr.tahun || ''}): ${missingList.map(m => shortMonths[m] || m).join(', ')}.`
            : '';
        if (periodAnalysis.comparison_note || missingSuffix !== '') {
            compBanner.style.display = 'flex';
            const isPartialState = Boolean(periodAnalysis.is_partial) || (missingList.length > 0 && missingList.length < 12);
            compBanner.classList.toggle('is-partial', isPartialState);
            compText.textContent = `${periodAnalysis.comparison_note || ''}${missingSuffix}`.trim();
            compBadge.textContent = isPartialState
                ? 'Cakupan Parsial (Setara)'
                : (periodAnalysis.is_comparable ? 'Komparasi Setara' : 'Pembanding Kosong');
        } else {
            compBanner.style.display = 'none';
        }
    }

    // Pilih serial grafik sesuai mode periode (Bulanan vs Triwulanan) agar konsisten dengan filter
    const isTriwulanMode = (mode === 'triwulanan');
    const trendSource = isTriwulanMode ? quarterly : monthly;
    const titleNilaiEl = document.getElementById('titleChartTrenNilaiBulan');
    const titleVolEl = document.getElementById('titleChartTrenVolBulan');
    if (titleNilaiEl) {
        titleNilaiEl.textContent = isTriwulanMode
            ? `Tren Nilai ${valLabel} Triwulanan (US$)`
            : `Tren Nilai ${valLabel} per Bulan (US$)`;
    }
    if (titleVolEl) {
        titleVolEl.textContent = isTriwulanMode
            ? 'Tren Volume Bersih Netto Triwulanan (kg)'
            : 'Tren Volume Bersih Netto per Bulan (kg)';
    }

    renderLineChart('chartTrenFobBulan', trendSource.labels || [], trendSource.fobValues || [], isImpor ? 'CIF (US$)' : 'FOB (US$)', isImpor ? '#C45824' : '#017A87', 'currency');
    renderLineChart('chartTrenVolBulan', trendSource.labels || [], trendSource.nettoValues || [], 'Netto (kg)', '#008D36', 'weight');

    // Render Perbandingan Migas vs Non-Migas
    renderDualLineChart('chartTrenMigasFob', trendSource.labels || [], trendSource.migasFob || [], trendSource.nonMigasFob || [], 'Migas', 'Non-Migas', 'currency');
    renderDualLineChart('chartTrenMigasNetto', trendSource.labels || [], trendSource.migasNetto || [], trendSource.nonMigasNetto || [], 'Migas', 'Non-Migas', 'weight');

    // Render Top Negara, Top Komoditas & Dinamika Pertumbuhan MoM (%)
    renderHorizontalRankChart('chartTopNegaraOverview', 'emptyTopNegaraOverview', res.top_negara || [], '#1d4ed8', '#0284c7');
    renderHorizontalRankChart('chartTopKomoditiOverview', 'emptyTopKomoditiOverview', res.top_komoditi || [], '#017A87', '#0D9488');
    renderGrowthBarChart('chartPertumbuhanMomOverview', 'emptyPertumbuhanMomOverview', growthTables.mom || []);
}

/**
 * Update Elemen Tab 2: Time Series Komoditas
 */
function updateTab2TimeSeries(res) {
    renderTimeSeriesTable('tableTsBulanFob', res.pivot_bulan_fob, true);
    renderTimeSeriesTable('tableTsBulanNetto', res.pivot_bulan_netto, false);
    renderTriwulanTable('tableTsTriwulanFob', res.pivot_triwulan_fob);
}

/**
 * Update Elemen Tab 3: Detail Analisis & Pemetaan Wilayah
 */
function updateTab3DetailMapping(res) {
    const sum = res.summary || {};
    const growthTables = res.growth_tables || {};
    document.getElementById('detailFobVal').textContent = formatNullableCurrency(sum.total_fob, 'US$ ');
    document.getElementById('detailNonMigasFob').textContent = formatNullableCurrency(sum.non_migas_fob, 'US$ ');
    document.getElementById('detailMigasFob').textContent = formatNullableCurrency(sum.migas_fob, 'US$ ');

    document.getElementById('detailNettoVal').textContent = isValidNumber(sum.total_netto) ? `${formatNullableNumber(sum.total_netto)} kg` : '—';
    document.getElementById('detailNonMigasNetto').textContent = isValidNumber(sum.non_migas_netto) ? `${formatNullableNumber(sum.non_migas_netto)} kg` : '—';
    document.getElementById('detailMigasNetto').textContent = isValidNumber(sum.migas_netto) ? `${formatNullableNumber(sum.migas_netto)} kg` : '—';

    renderLeafletMap(res.kabkota_distribusi);
    renderBarChart('chartKabkotaBar', res.kabkota_distribusi);

    renderSimpleTable('tableNegaraDetail', res.top_negara);
    renderSimpleTable('tableKomoditiDetail', res.top_komoditi);
    renderSimpleTable('tablePelabuhanDetail', res.top_pelabuhan);

    renderGrowthTable('tableGrowthMom', growthTables.mom, 'Bulan');
    renderGrowthTable('tableGrowthQoq', growthTables.qoq, 'Triwulan');
}

/**
 * Render Judul Hero Trade Balance Secara Aman (DOM API, tanpa raw innerHTML)
 */
function setHeroTradeTitle(heroEl, prefixText, amountText, amountColor) {
    heroEl.textContent = '';
    heroEl.appendChild(document.createTextNode(prefixText));
    if (amountText) {
        const span = document.createElement('span');
        span.style.color = amountColor;
        span.textContent = amountText;
        heroEl.appendChild(span);
    }
}

/**
 * Update Elemen Tab 4: Neraca Perdagangan (Trade Balance)
 */
function updateTab4TradeBalance(res) {
    const tb = res.trade_balance;
    if (!tb) return;

    document.getElementById('tbTotalEkspor').textContent = formatNullableCurrency(tb.total_ekspor, 'US$ ');
    document.getElementById('tbTotalImpor').textContent = formatNullableCurrency(tb.total_impor, 'US$ ');

    const isComplete = Boolean(tb.has_complete) && isValidNumber(tb.net_trade);
    const badge = document.getElementById('badgeTradeStatus');
    const heroTitle = document.getElementById('heroTradeStatusTitle');
    const netTradeEl = document.getElementById('tbNetTrade');
    const netSubtext = document.getElementById('tbNetSubtext');

    if (isComplete) {
        const netVal = Number(tb.net_trade);
        const statusText = tb.status || (netVal > 0 ? 'Surplus' : (netVal < 0 ? 'Defisit' : 'Seimbang'));
        badge.textContent = String(statusText).toUpperCase();

        if (netVal > 0) {
            badge.style.background = '#dcfce7';
            badge.style.color = '#008D36';
            badge.style.borderColor = '#86efac';
            setHeroTradeTitle(heroTitle, 'Surplus Perdagangan Luar Negeri: ', formatNullableCurrency(netVal, 'US$ ', true), '#008D36');
            netTradeEl.textContent = formatNullableCurrency(netVal, 'US$ ', true);
            netTradeEl.style.color = '#008D36';
            netTradeEl.title = '';
            netSubtext.textContent = 'Surplus Devisa Bersih';
        } else if (netVal < 0) {
            badge.style.background = '#fee2e2';
            badge.style.color = '#dc2626';
            badge.style.borderColor = '#fca5a5';
            setHeroTradeTitle(heroTitle, 'Defisit Perdagangan Luar Negeri: ', formatNullableCurrency(netVal, 'US$ ', true), '#dc2626');
            netTradeEl.textContent = formatNullableCurrency(netVal, 'US$ ', true);
            netTradeEl.style.color = '#dc2626';
            netTradeEl.title = '';
            netSubtext.textContent = 'Defisit Devisa Bersih';
        } else {
            badge.style.background = '#f1f5f9';
            badge.style.color = '#475569';
            badge.style.borderColor = '#cbd5e1';
            setHeroTradeTitle(heroTitle, 'Neraca Perdagangan Seimbang: ', 'US$ 0,00', '#475569');
            netTradeEl.textContent = 'US$ 0,00';
            netTradeEl.style.color = '#475569';
            netTradeEl.title = '';
            netSubtext.textContent = 'Neraca Seimbang (Ekspor = Impor)';
        }
    } else {
        const unavailableStatus = tb.status || 'Data Belum Tersedia';
        badge.textContent = unavailableStatus;
        badge.style.background = '#fef3c7';
        badge.style.color = '#b45309';
        badge.style.borderColor = '#fde68a';
        heroTitle.textContent = 'Status: ' + unavailableStatus;
        netTradeEl.textContent = '—';
        netTradeEl.style.color = '#64748b';
        netTradeEl.title = unavailableStatus;
        netSubtext.textContent = 'Membutuhkan kedua sisi Ekspor & Impor';
    }

    renderTradeCompareChart('chartTradeBalanceCompare', tb.monthly);
    renderTradeBalanceTable('tableTradeBalanceMonthly', tb.monthly);

    // Penanganan Catatan Asimetri Periode Kumulatif Ekspor vs Impor (F-03)
    const asymmetryEl = document.getElementById('alertTradeAsymmetry');
    const asymmetryTextEl = document.getElementById('alertTradeAsymmetryText');
    if (asymmetryEl && asymmetryTextEl) {
        if (Boolean(tb.is_asymmetric_cumulative) && tb.max_ekspor_nama_bulan && tb.max_impor_nama_bulan) {
            asymmetryTextEl.textContent = ' Periode kumulatif ekspor tersedia hingga ' +
                tb.max_ekspor_nama_bulan + ', sedangkan impor hingga ' +
                tb.max_impor_nama_bulan + '. Perbedaan ini mengikuti ketersediaan data yang telah dirilis.';
            asymmetryEl.style.display = 'block';
        } else {
            asymmetryEl.style.display = 'none';
            asymmetryTextEl.textContent = '';
        }
    }
}

if (typeof Chart !== 'undefined' && Chart.defaults) {
    if (Chart.defaults.font) {
        Chart.defaults.font.family = "'Open Sans', sans-serif";
    }
    Chart.defaults.color = '#475569';
    if (Chart.defaults.plugins?.tooltip) {
        Chart.defaults.plugins.tooltip.backgroundColor = '#0f1e3d';
        Chart.defaults.plugins.tooltip.padding = 10;
        Chart.defaults.plugins.tooltip.cornerRadius = 8;
    }
}

/**
 * Horizontal Bar Chart Top 8 Negara / Komoditas (Tab 1 Overview)
 */
function renderHorizontalRankChart(canvasId, emptyId, items, primaryColor, secondaryColor) {
    if (dashboardCharts[canvasId]) dashboardCharts[canvasId].destroy();
    const canvas = document.getElementById(canvasId);
    const emptyEl = document.getElementById(emptyId);
    if (!canvas) return;

    const list = (items || []).slice(0, 8);
    if (emptyEl) emptyEl.style.display = list.length === 0 ? 'flex' : 'none';
    if (list.length === 0) return;

    const labels = list.map(i => {
        const text = String(i.item || '—');
        return text.length > 26 ? `${text.slice(0, 24)}…` : text;
    });
    const values = list.map(i => Number(i.fob || 0));
    const colors = list.map((_, idx) => idx === 0 ? primaryColor : (idx < 3 ? secondaryColor : '#64748b'));

    const ctx = canvas.getContext('2d');
    dashboardCharts[canvasId] = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Nilai (US$)',
                data: values,
                backgroundColor: colors,
                borderRadius: 6,
                maxBarThickness: 22
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: (ctxItems) => {
                            const idx = ctxItems[0]?.dataIndex ?? 0;
                            return list[idx]?.item || '';
                        },
                        label: (ctxItem) => {
                            const raw = list[ctxItem.dataIndex] || {};
                            return [
                                `Nilai: US$ ${formatNullableNumber(raw.fob)}`,
                                `Netto: ${formatNullableNumber(raw.netto)} kg`
                            ];
                        }
                    }
                }
            },
            scales: {
                x: { grid: { color: '#f1f5f9' }, ticks: { callback: v => formatAxisValue(v, 'currency') } },
                y: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } }
            }
        }
    });
}

/**
 * Bar Chart Pertumbuhan Perdagangan M-to-M (%) pada Tab 1 Overview
 */
function renderGrowthBarChart(canvasId, emptyId, momRows) {
    if (dashboardCharts[canvasId]) dashboardCharts[canvasId].destroy();
    const canvas = document.getElementById(canvasId);
    const emptyEl = document.getElementById(emptyId);
    if (!canvas) return;

    const validRows = (momRows || []).filter(r => isValidNumber(r.growth));
    if (emptyEl) emptyEl.style.display = validRows.length === 0 ? 'flex' : 'none';
    if (validRows.length === 0) return;

    const labels = validRows.map(r => r.periode);
    const values = validRows.map(r => Number(r.growth));
    const bgColors = values.map(v => v > 0 ? '#059669' : (v < 0 ? '#dc2626' : '#64748b'));

    const ctx = canvas.getContext('2d');
    dashboardCharts[canvasId] = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Pertumbuhan M-to-M (%)',
                data: values,
                backgroundColor: bgColors,
                borderRadius: 6,
                maxBarThickness: 42
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctxItem) => `M-to-M: ${formatGrowthText(ctxItem.raw)}`
                    }
                }
            },
            scales: {
                x: { grid: { display: false } },
                y: {
                    grid: { color: '#f1f5f9' },
                    ticks: { callback: v => `${Number(v).toLocaleString('id-ID')}%` }
                }
            }
        }
    });
}

/**
 * Line Chart Reusable (Palet BPS Riau + Format Sumbu Sesuai Satuan)
 */
function renderLineChart(canvasId, labels, dataValues, datasetLabel, colorHex, unitMode = 'currency') {
    if (dashboardCharts[canvasId]) dashboardCharts[canvasId].destroy();
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    dashboardCharts[canvasId] = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: datasetLabel,
                data: dataValues,
                spanGaps: false,
                borderColor: colorHex,
                backgroundColor: colorHex + '1A',
                pointBackgroundColor: colorHex,
                pointBorderColor: '#ffffff',
                pointBorderWidth: 1.5,
                fill: true,
                tension: 0.28,
                borderWidth: 2.5,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            spanGaps: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false } },
                y: { grid: { color: '#f1f5f9' }, ticks: { callback: v => formatAxisValue(v, unitMode) } }
            }
        }
    });
}

/**
 * Dual Line Chart Reusable (Migas vs Non-Migas — Palet Teal & Oranye BPS)
 */
function renderDualLineChart(canvasId, labels, dataMigas, dataNonMigas, labelMigas, labelNonMigas, unitMode = 'currency') {
    if (dashboardCharts[canvasId]) dashboardCharts[canvasId].destroy();
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const activeMigasFilter = (appliedFilterState && appliedFilterState.migas)
        ? appliedFilterState.migas
        : (document.getElementById('filterMigas')?.value || 'ALL');
    const datasets = [];
    if (activeMigasFilter !== 'Migas') {
        datasets.push({ label: labelNonMigas, data: dataNonMigas, spanGaps: false, borderColor: '#017A87', backgroundColor: '#017A8715', pointBackgroundColor: '#017A87', fill: true, tension: 0.28, borderWidth: 2.2, pointRadius: 3.5 });
    }
    if (activeMigasFilter !== 'Non-Migas') {
        datasets.push({ label: labelMigas, data: dataMigas, spanGaps: false, borderColor: '#F79039', backgroundColor: '#F7903915', pointBackgroundColor: '#F79039', fill: true, tension: 0.28, borderWidth: 2.2, pointRadius: 3.5 });
    }
    const ctx = canvas.getContext('2d');
    dashboardCharts[canvasId] = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: datasets
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            spanGaps: false,
            plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { weight: 'bold' } } } },
            scales: {
                x: { grid: { display: false } },
                y: { grid: { color: '#f1f5f9' }, ticks: { callback: v => formatAxisValue(v, unitMode) } }
            }
        }
    });
}

/**
 * Horizontal Bar Chart (Top 10 Kab/Kota — Palet BPS Riau)
 */
function renderBarChart(canvasId, list) {
    if (dashboardCharts[canvasId]) dashboardCharts[canvasId].destroy();
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const top = (list || []).slice(0, 10);
    const labels = top.map(i => i.kabkota);
    const values = top.map(i => i.fob);
    const palette = top.map((_, idx) => idx === 0 ? '#017A87' : (idx < 3 ? '#0D425A' : '#3B82A6'));

    const ctx = canvas.getContext('2d');
    dashboardCharts[canvasId] = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Nilai (US$)',
                data: values,
                backgroundColor: palette,
                borderRadius: 5
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { color: '#f1f5f9' }, ticks: { callback: v => formatAxisValue(v, 'currency') } },
                y: { grid: { display: false } }
            }
        }
    });
}

/**
 * Grouped Bar Chart Komparasi Ekspor vs Impor (Tab 4 — Teal vs Oranye BPS)
 */
function renderTradeCompareChart(canvasId, monthlyData) {
    if (dashboardCharts[canvasId]) dashboardCharts[canvasId].destroy();
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const labels = (monthlyData || []).map(d => d.nama_bulan);
    const eksporValues = (monthlyData || []).map(d => d.ekspor);
    const imporValues = (monthlyData || []).map(d => d.impor);

    const ctx = canvas.getContext('2d');
    dashboardCharts[canvasId] = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                { label: 'Ekspor (FOB US$)', data: eksporValues, backgroundColor: '#017A87', borderRadius: 5 },
                { label: 'Impor (CIF US$)', data: imporValues, backgroundColor: '#F79039', borderRadius: 5 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { weight: 'bold' } } } },
            scales: {
                x: { grid: { display: false } },
                y: { grid: { color: '#f1f5f9' }, ticks: { callback: v => formatAxisValue(v, 'currency') } }
            }
        }
    });
}

/**
 * Render Tabel Time Series Komoditas Bulanan
 */
function renderTimeSeriesTable(tableId, dataList, showMom) {
    const tbody = document.querySelector(`#${tableId} tbody`);
    if (!tbody) return;
    tbody.innerHTML = '';
    if (!dataList || dataList.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${showMom ? 15 : 14}" style="text-align:center; padding: 1.5rem; color:#94a3b8;">Tidak ada data komoditas untuk filter ini</td></tr>`;
        return;
    }

    dataList.forEach(item => {
        const tr = document.createElement('tr');
        const values = Array.isArray(item.values) ? item.values : [];
        let html = `<td style="font-weight:700; color:#0f172a;">${escapeHtml(item.komoditi)}</td>`;
        values.forEach(v => {
            html += `<td style="text-align:right;">${isValidNumber(v) ? formatNullableNumber(v) : '—'}</td>`;
        });
        html += `<td style="text-align:right; font-weight:800; color:#0284c7;">${formatNullableNumber(item.total)}</td>`;

        if (showMom) {
            html += `<td style="text-align:right;">${buildGrowthBadgeHtml(item.mom_growth)}</td>`;
        }

        tr.innerHTML = html;
        tbody.appendChild(tr);
    });
    if (typeof window !== 'undefined') window.SidatexUI?.reapplyClientSort(tableId);
}

/**
 * Render Tabel Time Series Triwulanan
 */
function renderTriwulanTable(tableId, dataList) {
    const tbody = document.querySelector(`#${tableId} tbody`);
    if (!tbody) return;
    tbody.innerHTML = '';
    if (!dataList || dataList.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding: 1.5rem; color:#94a3b8;">Tidak ada data triwulanan</td></tr>`;
        return;
    }

    dataList.forEach(item => {
        const tr = document.createElement('tr');
        const values = Array.isArray(item.values) ? item.values : [];
        let html = `<td style="font-weight:700; color:#0f172a;">${escapeHtml(item.komoditi)}</td>`;
        values.forEach(v => {
            html += `<td style="text-align:right;">${isValidNumber(v) ? formatNullableCurrency(v, '$ ') : '—'}</td>`;
        });
        html += `<td style="text-align:right; font-weight:800; color:#0369a1;">${formatNullableCurrency(item.total, '$ ')}</td>`;
        tr.innerHTML = html;
        tbody.appendChild(tr);
    });
    if (typeof window !== 'undefined') window.SidatexUI?.reapplyClientSort(tableId);
}

/**
 * Render Tabel Detail Sederhana (Negara, Komoditas, Pelabuhan)
 */
function renderSimpleTable(tableId, dataList) {
    const tbody = document.querySelector(`#${tableId} tbody`);
    if (!tbody) return;
    tbody.innerHTML = '';
    if (!dataList || dataList.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" style="text-align:center; padding: 1.25rem; color:#94a3b8;">Tidak ada data</td></tr>';
        return;
    }

    dataList.forEach(item => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td style="font-weight:600; color:#0f172a;">${escapeHtml(item.item)}</td>
            <td style="text-align:right; font-weight:700; color:#0284c7;">${formatNullableCurrency(item.fob, '$ ')}</td>
            <td style="text-align:right; color:#16a34a;">${formatNullableNumber(item.netto)}</td>
        `;
        tbody.appendChild(tr);
    });
    if (typeof window !== 'undefined') window.SidatexUI?.reapplyClientSort(tableId);
}

/**
 * Render Tabel Pertumbuhan MoM & QoQ
 */
function renderGrowthTable(tableId, dataList, labelCol) {
    const tbody = document.querySelector(`#${tableId} tbody`);
    if (!tbody) return;
    tbody.innerHTML = '';
    if (!dataList || dataList.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; padding: 1.25rem; color:#94a3b8;">Tidak ada data pertumbuhan</td></tr>';
        return;
    }

    dataList.forEach((item, idx) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td data-sort-value="${idx + 1}" style="font-weight:600; color:#0f172a;">${escapeHtml(item.periode)}</td>
            <td style="text-align:right; font-weight:700; color:#0284c7;">${formatNullableCurrency(item.nilai, '$ ')}</td>
            <td style="text-align:right;">${buildGrowthBadgeHtml(item.growth)}</td>
            <td style="text-align:right; font-weight:700; color:#0f172a;">${formatNullableCurrency(item.kumulatif, '$ ')}</td>
        `;
        tbody.appendChild(tr);
    });
    if (typeof window !== 'undefined') window.SidatexUI?.reapplyClientSort(tableId);
}

/**
 * Render Tabel Neraca Perdagangan Bulanan (Tab 4 — Null-Safe & Real-Zero Safe)
 */
function renderTradeBalanceTable(tableId, monthlyList) {
    const tbody = document.querySelector(`#${tableId} tbody`);
    if (!tbody) return;
    tbody.innerHTML = '';
    if (!monthlyList || monthlyList.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding: 1.25rem; color:#94a3b8;">Tidak ada data neraca perdagangan</td></tr>';
        return;
    }

    monthlyList.forEach((item, idx) => {
        const tr = document.createElement('tr');
        const isComplete = Boolean(item.has_complete) && isValidNumber(item.neraca);
        let neracaText = '—';
        let neracaColor = '#64748b';
        let neracaTitle = '';
        let statusBadge = '';

        if (isComplete) {
            const netVal = Number(item.neraca);
            if (netVal > 0) {
                neracaText = formatNullableCurrency(netVal, '$ ', true);
                neracaColor = '#16a34a';
                statusBadge = '<span class="growth-badge growth-pos">Surplus</span>';
            } else if (netVal < 0) {
                neracaText = formatNullableCurrency(netVal, '$ ', true);
                neracaColor = '#dc2626';
                statusBadge = '<span class="growth-badge growth-neg">Defisit</span>';
            } else {
                neracaText = '$ 0,00';
                neracaColor = '#475569';
                statusBadge = '<span class="growth-badge growth-zero">Seimbang</span>';
            }
        } else {
            const unavailableLabel = item.status || 'Data Belum Tersedia';
            neracaText = '—';
            neracaColor = '#64748b';
            neracaTitle = ` title="${escapeHtml(unavailableLabel)}"`;
            statusBadge = `<span class="growth-badge badge-unavailable">${escapeHtml(unavailableLabel)}</span>`;
        }

        const kumText = formatNullableCurrency(item.kumulatif, '$ ');
        const kumColor = isValidNumber(item.kumulatif) ? '#0f172a' : '#64748b';

        tr.innerHTML = `
            <td data-sort-value="${Number(item.bulan) || (idx + 1)}" style="font-weight:700; color:#122047;">${escapeHtml(item.nama_bulan)}</td>
            <td style="text-align:right; font-weight:600; color:#017A87;">${formatNullableCurrency(item.ekspor, '$ ')}</td>
            <td style="text-align:right; font-weight:600; color:#C45824;">${formatNullableCurrency(item.impor, '$ ')}</td>
            <td style="text-align:right; font-weight:800; color:${neracaColor};"${neracaTitle}>${neracaText}</td>
            <td style="text-align:center;">${statusBadge}</td>
            <td style="text-align:right; font-weight:700; color:${kumColor};">${kumText}</td>
        `;
        tbody.appendChild(tr);
    });
    if (typeof window !== 'undefined') window.SidatexUI?.reapplyClientSort(tableId);
}

/**
 * Peta Interaktif Leaflet Kontribusi Daerah
 */
function renderLeafletMap(kabList) {
    const mapContainer = document.getElementById('mapInteractive');
    if (!mapContainer) return;

    if (!riauMap) {
        riauMap = L.map('mapInteractive').setView([0.55, 101.8], 7);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap & BPS Riau'
        }).addTo(riauMap);
        riauMapLayer = L.layerGroup().addTo(riauMap);
    }
    riauMapLayer.clearLayers();

    const noticeEl = document.getElementById('mapRegionNotice');
    if (noticeEl) {
        noticeEl.style.display = 'none';
        noticeEl.textContent = '';
    }

    if (!kabList || kabList.length === 0) return;

    const daerahLainItems = [];
    const unknownRegions = [];

    kabList.forEach(item => {
        const coords = resolveKabkotaCoords(item.kabkota);
        if (!coords) {
            const norm = normalizeKabkotaName(item.kabkota);
            if (norm === 'daerah lain') {
                daerahLainItems.push(item);
            } else {
                unknownRegions.push(item.kabkota || 'Wilayah Tidak Dikenal');
            }
            return;
        }

        const circle = L.circleMarker(coords, {
            radius: Math.min(Math.max((Number(item.fob || 0) / 50000000) * 12, 8), 24),
            fillColor: '#017A87',
            color: '#ffffff',
            weight: 2,
            fillOpacity: 0.85
        });
        circle.bindPopup(`
            <div style="font-family: 'Open Sans', sans-serif; font-size: 0.85rem; padding: 4px;">
                <strong style="color: #122047; font-size: 0.92rem;">${escapeHtml(item.kabkota)}</strong><br/>
                <span style="color:#017A87; font-weight:bold;">Nilai: ${formatNullableCurrency(item.fob, 'US$ ')}</span><br/>
                <span style="color:#008D36;">Netto: ${isValidNumber(item.netto) ? formatNullableNumber(item.netto) + ' kg' : '—'}</span>
            </div>
        `);
        circle.addTo(riauMapLayer);
    });

    if (noticeEl && (daerahLainItems.length > 0 || unknownRegions.length > 0)) {
        const parts = [];
        if (daerahLainItems.length > 0) {
            const dlVal = daerahLainItems.reduce((acc, r) => acc + Number(r.fob || 0), 0);
            const dlNetto = daerahLainItems.reduce((acc, r) => acc + Number(r.netto || 0), 0);
            parts.push(`"Daerah Lain" (${formatNullableCurrency(dlVal, 'US$ ')}, ${formatNullableNumber(dlNetto)} kg) tidak memiliki titik koordinat kabupaten/kota sehingga tidak diplot sebagai marker wilayah.`);
        }
        if (unknownRegions.length > 0) {
            parts.push(`Wilayah tanpa referensi koordinat tidak diplot: ${unknownRegions.join(', ')}.`);
        }
        noticeEl.textContent = parts.join(' ');
        noticeEl.style.display = 'block';
    }
}

/**
 * Merender 2 Kelompok Indikator Pertumbuhan (5 Kartu Nilai & 5 Kartu Volume tanpa duplikasi)
 */
function renderGrowthHighlights(res) {
    const sum = (res && res.summary) ? res.summary : {};
    const pa = (res && res.period_analysis) ? res.period_analysis : {};
    const hl = (res && res.growth_highlights) ? res.growth_highlights : {};
    const mode = res?.periode_mode || pa.mode || 'bulanan';
    const isImpor = (currentJenis === 'Impor');
    const valUnit = isImpor ? 'US$ (CIF)' : (currentJenis === 'Neraca' ? 'US$ (FOB/CIF)' : 'US$ (FOB)');
    const volUnit = 'kg (Netto)';

    const subNilaiGroup = document.getElementById('subtitleGroupGrowthNilai');
    if (subNilaiGroup) {
        subNilaiGroup.textContent = isImpor
            ? 'Perbandingan nilai impor (CIF) dalam US$'
            : (currentJenis === 'Neraca'
                ? 'Perbandingan nilai ekspor/impor (US$ FOB/CIF)'
                : 'Perbandingan nilai ekspor (FOB) dalam US$');
    }

    const fmtPairDetail = (currV, prevV, isNilai) => {
        if (isValidNumber(currV) && isValidNumber(prevV)) {
            const curTxt = isNilai
                ? formatNullableCurrency(currV, 'US$ ')
                : `${formatNullableNumber(currV, 2)} kg`;
            const prevTxt = isNilai
                ? formatNullableCurrency(prevV, 'US$ ')
                : `${formatNullableNumber(prevV, 2)} kg`;
            return `Pembanding: ${curTxt} vs ${prevTxt}`;
        }
        return 'Pembanding: Data periode pembanding belum tersedia';
    };

    const applyCard = ({
        valId, unitId, dirId, periodId, detailId, titleId = null, titleText = null,
        pct = null, unitText = '', periodText = '', detailText = '', inactiveLabel = null,
    }) => {
        if (titleId && titleText) {
            const titleEl = document.getElementById(titleId);
            if (titleEl) titleEl.textContent = titleText;
        }
        const unitEl = unitId ? document.getElementById(unitId) : null;
        if (unitEl && unitText) unitEl.textContent = unitText;

        setGrowthKpiValue(valId, pct);
        const valEl = valId ? document.getElementById(valId) : null;
        if (valEl) {
            valEl.title = !isValidNumber(pct) ? (detailText || 'Data pembanding belum lengkap') : (periodText || '');
        }

        const dirEl = dirId ? document.getElementById(dirId) : null;
        if (dirEl) {
            if (!isValidNumber(pct)) {
                dirEl.textContent = inactiveLabel || 'Belum tersedia';
                dirEl.className = 'growth-hl-dir is-na';
                dirEl.title = detailText || '';
            } else {
                const n = Number(pct);
                dirEl.textContent = n > 0 ? '▲ Naik' : (n < 0 ? '▼ Turun' : '• Tetap');
                dirEl.className = `growth-hl-dir ${n > 0 ? 'is-up' : (n < 0 ? 'is-down' : 'is-flat')}`;
                dirEl.title = '';
            }
        }
        const periodEl = periodId ? document.getElementById(periodId) : null;
        if (periodEl) periodEl.textContent = periodText || '—';

        const detailEl = detailId ? document.getElementById(detailId) : null;
        if (detailEl) {
            detailEl.textContent = detailText || 'Pembanding: —';
            detailEl.title = detailText || '';
        }
    };

    const activeTahun = pa.tahun || sum.tahun || document.getElementById('filterTahun')?.value || '';
    const parsedYear = Number(activeTahun);
    const hasNumericYear = Number.isFinite(parsedYear) && parsedYear > 1900;
    const currYearText = hasNumericYear ? String(parsedYear) : 'Tahun Berjalan';
    const prevYearText = hasNumericYear ? String(parsedYear - 1) : 'Tahun Sebelumnya';
    const romanMap = ['', 'I', 'II', 'III', 'IV'];

    const hasScopeData = (
        Number(sum.total_fob || 0) !== 0 ||
        Number(sum.total_netto || 0) !== 0 ||
        Number(sum.total_negara || 0) > 0 ||
        Number(sum.total_komoditi || 0) > 0
    );

    const { targetQuarter, selectedTw, hasCurr: qtrHasCurr } = resolveTargetQuarterlyRow(res?.quarterly_yoy || pa.quarterly_yoy || [], mode);
    let qtrPeriod = `Periode Triwulan (${currYearText}) vs (${prevYearText})`;
    let qtrNilaiPct = null;
    let qtrVolPct = null;
    let qtrNilaiDetail = 'Pembanding: Data periode pembanding belum tersedia';
    let qtrVolDetail = 'Pembanding: Data periode pembanding belum tersedia';

    if (hasScopeData && targetQuarter && qtrHasCurr) {
        const qNum = Number(targetQuarter.triwulan) || 1;
        const qRoman = romanMap[qNum] || String(qNum);
        qtrPeriod = `Triwulan ${qRoman} ${currYearText} vs Triwulan ${qRoman} ${prevYearText}`;
        const covInfo = targetQuarter.is_matched_months_adjusted
            ? 'Cakupan bulan setara (parsial)'
            : (targetQuarter.is_partial ? 'Cakupan parsial' : 'Triwulan lengkap');
        qtrNilaiPct = targetQuarter.fob_yoy;
        qtrVolPct = targetQuarter.volume_yoy;
        const currQtrFobTxt = isValidNumber(targetQuarter.curr_fob) ? formatNullableCurrency(targetQuarter.curr_fob, 'US$ ') : '—';
        const currQtrVolTxt = isValidNumber(targetQuarter.curr_netto) ? `${formatNullableNumber(targetQuarter.curr_netto, 2)} kg` : '—';
        qtrNilaiDetail = isValidNumber(qtrNilaiPct) ? `${currQtrFobTxt} · ${covInfo}` : `Total: ${currQtrFobTxt} · Pembanding belum tersedia`;
        qtrVolDetail = isValidNumber(qtrVolPct) ? `${currQtrVolTxt} · ${covInfo}` : `Total: ${currQtrVolTxt} · Pembanding belum tersedia`;
    } else if (Number.isInteger(selectedTw) && selectedTw >= 1 && selectedTw <= 4) {
        const qRomanFb = romanMap[selectedTw];
        qtrPeriod = `Triwulan ${qRomanFb} ${currYearText} vs Triwulan ${qRomanFb} ${prevYearText}`;
    }

    const qtoqDet = pa.qtoq_detail || {};
    const ctocDet = pa.ctoc_detail || {};
    const growthReasons = pa.growth_reasons || {};
    const annual = pa.annual_yoy || {};
    const isBulanan = (mode === 'bulanan');
    const isTriwulanan = (mode === 'triwulanan');
    const isTahunan = (mode === 'tahunan');

    // 1. M-to-M (Nilai & Volume)
    applyCard({
        valId: 'kpiMtom', unitId: 'unitGrowthNilaiMtom', dirId: 'dirGrowthNilaiMtom',
        periodId: 'periodGrowthNilaiMtom', detailId: 'detailGrowthNilaiMtom',
        pct: (hasScopeData && isBulanan) ? sum.mtom : null, unitText: valUnit,
        inactiveLabel: (hasScopeData && !isBulanan) ? 'Non-aktif' : 'Belum tersedia',
        periodText: isBulanan ? (hasScopeData ? (pa.mtom_comparison_label || hl.nilai_mtom?.comparison_period || 'Bulan berjalan vs bulan sebelumnya') : 'Data periode berjalan belum tersedia') : `Khusus mode Bulanan (aktif: ${mode})`,
        detailText: (hasScopeData && isBulanan)
            ? (isValidNumber(sum.mtom) ? fmtPairDetail(hl.nilai_mtom?.current_value, hl.nilai_mtom?.previous_value, true) : (growthReasons.mtom || fmtPairDetail(hl.nilai_mtom?.current_value, hl.nilai_mtom?.previous_value, true)))
            : (isBulanan ? (growthReasons.mtom || 'Pembanding: Data periode berjalan belum tersedia') : 'Gunakan mode Bulanan untuk M-to-M'),
    });
    applyCard({
        valId: 'kpiMtomVolume', unitId: 'unitGrowthVolMtom', dirId: 'dirGrowthVolMtom',
        periodId: 'periodGrowthVolMtom', detailId: 'detailGrowthVolMtom',
        pct: (hasScopeData && isBulanan) ? sum.mtom_volume : null, unitText: volUnit,
        inactiveLabel: (hasScopeData && !isBulanan) ? 'Non-aktif' : 'Belum tersedia',
        periodText: isBulanan ? (hasScopeData ? (pa.mtom_comparison_label || hl.volume_mtom?.comparison_period || 'Bulan berjalan vs bulan sebelumnya') : 'Data periode berjalan belum tersedia') : `Khusus mode Bulanan (aktif: ${mode})`,
        detailText: (hasScopeData && isBulanan)
            ? (isValidNumber(sum.mtom_volume) ? fmtPairDetail(hl.volume_mtom?.current_value, hl.volume_mtom?.previous_value, false) : (hl.volume_mtom?.reason || growthReasons.mtom || fmtPairDetail(hl.volume_mtom?.current_value, hl.volume_mtom?.previous_value, false)))
            : (isBulanan ? (growthReasons.mtom || 'Pembanding: Data periode berjalan belum tersedia') : 'Gunakan mode Bulanan untuk M-to-M'),
    });

    // 2. Q-to-Q (Nilai & Volume — aktif pada mode Bulanan & Triwulanan)
    const allowQtoq = isBulanan || isTriwulanan;
    applyCard({
        valId: 'kpiQtoq', unitId: 'unitGrowthNilaiQtoq', dirId: 'dirGrowthNilaiQtoq',
        periodId: 'periodGrowthNilaiQtoq', detailId: 'detailGrowthNilaiQtoq',
        pct: (hasScopeData && allowQtoq) ? sum.qtoq : null, unitText: valUnit,
        inactiveLabel: (hasScopeData && !allowQtoq) ? 'Non-aktif' : 'Belum tersedia',
        periodText: allowQtoq ? (hasScopeData ? (pa.qtoq_comparison_label || 'Triwulan berjalan vs triwulan sebelumnya') : 'Data periode berjalan belum tersedia') : `Khusus Bulanan / Triwulanan`,
        detailText: (hasScopeData && allowQtoq)
            ? (isValidNumber(sum.qtoq) ? fmtPairDetail(qtoqDet.curr_nilai, qtoqDet.prev_nilai, true) : (growthReasons.qtoq || 'Triwulan berjalan/pembanding belum lengkap 3 bulan penuh'))
            : (allowQtoq ? (growthReasons.qtoq || 'Pembanding: Data periode berjalan belum tersedia') : 'Gunakan mode Bulanan/Triwulanan'),
    });
    applyCard({
        valId: 'kpiQtoqVolume', unitId: 'unitGrowthVolQtoq', dirId: 'dirGrowthVolQtoq',
        periodId: 'periodGrowthVolQtoq', detailId: 'detailGrowthVolQtoq',
        pct: (hasScopeData && allowQtoq) ? sum.qtoq_volume : null, unitText: volUnit,
        inactiveLabel: (hasScopeData && !allowQtoq) ? 'Non-aktif' : 'Belum tersedia',
        periodText: allowQtoq ? (hasScopeData ? (pa.qtoq_comparison_label || 'Triwulan berjalan vs triwulan sebelumnya') : 'Data periode berjalan belum tersedia') : `Khusus Bulanan / Triwulanan`,
        detailText: (hasScopeData && allowQtoq)
            ? (isValidNumber(sum.qtoq_volume) ? fmtPairDetail(qtoqDet.curr_volume, qtoqDet.prev_volume, false) : (growthReasons.qtoq || 'Triwulan berjalan/pembanding belum lengkap 3 bulan penuh'))
            : (allowQtoq ? (growthReasons.qtoq || 'Pembanding: Data periode berjalan belum tersedia') : 'Gunakan mode Bulanan/Triwulanan'),
    });

    // 3. YoY Bulanan (berubah menjadi YoY Tahunan saat mode === 'tahunan'; non-aktif pada Triwulanan agar tidak duplikasi)
    const yoyNilaiPct = !hasScopeData ? null : (isTahunan ? (annual.fob_yoy ?? sum.yony) : (isBulanan ? sum.yony : null));
    const yoyVolPct = !hasScopeData ? null : (isTahunan ? (annual.volume_yoy ?? sum.yony_volume) : (isBulanan ? sum.yony_volume : null));
    applyCard({
        titleId: 'titleGrowthNilaiYoy', titleText: isTahunan ? 'Nilai YoY (Tahunan)' : 'Nilai YoY (Bulanan)',
        valId: 'kpiYony', unitId: 'unitGrowthNilaiYoy', dirId: 'dirGrowthNilaiYoy',
        periodId: 'periodGrowthNilaiYoy', detailId: 'detailGrowthNilaiYoy',
        pct: yoyNilaiPct, unitText: valUnit,
        inactiveLabel: isTriwulanan ? 'Non-aktif' : 'Belum tersedia',
        periodText: !hasScopeData
            ? 'Data periode berjalan belum tersedia'
            : (isTahunan
                ? (pa.comparison_label || `Tahunan ${currYearText} vs ${prevYearText}`)
                : (isBulanan ? (pa.comparison_label || hl.nilai_yoy?.comparison_period || 'Bulan berjalan vs tahun lalu') : 'Khusus Bulanan (lihat YoY Triwulanan)')),
        detailText: !hasScopeData
            ? (growthReasons.yony || 'Pembanding: Data periode berjalan belum tersedia')
            : (isTahunan
                ? (isValidNumber(yoyNilaiPct) ? fmtPairDetail(annual.curr_fob_matched, annual.prev_fob_matched, true) : (growthReasons.yony || 'Pembanding tahun sebelumnya belum tersedia'))
                : (isBulanan ? (isValidNumber(yoyNilaiPct) ? fmtPairDetail(hl.nilai_yoy?.current_value, hl.nilai_yoy?.previous_value, true) : (growthReasons.yony || fmtPairDetail(hl.nilai_yoy?.current_value, hl.nilai_yoy?.previous_value, true))) : 'Periode triwulanan aktif di kartu YoY Triwulanan')),
    });
    applyCard({
        titleId: 'titleGrowthVolYoy', titleText: isTahunan ? 'Volume YoY (Tahunan)' : 'Volume YoY (Bulanan)',
        valId: 'kpiYonyVolume', unitId: 'unitGrowthVolYoy', dirId: 'dirGrowthVolYoy',
        periodId: 'periodGrowthVolYoy', detailId: 'detailGrowthVolYoy',
        pct: yoyVolPct, unitText: volUnit,
        inactiveLabel: isTriwulanan ? 'Non-aktif' : 'Belum tersedia',
        periodText: !hasScopeData
            ? 'Data periode berjalan belum tersedia'
            : (isTahunan
                ? (pa.comparison_label || `Tahunan ${currYearText} vs ${prevYearText}`)
                : (isBulanan ? (pa.comparison_label || hl.volume_yoy?.comparison_period || 'Bulan berjalan vs tahun lalu') : 'Khusus Bulanan (lihat YoY Triwulanan)')),
        detailText: !hasScopeData
            ? (growthReasons.yony || 'Pembanding: Data periode berjalan belum tersedia')
            : (isTahunan
                ? (isValidNumber(yoyVolPct) ? fmtPairDetail(annual.curr_netto_matched, annual.prev_netto_matched, false) : (growthReasons.yony || 'Pembanding tahun sebelumnya belum tersedia'))
                : (isBulanan ? (isValidNumber(yoyVolPct) ? fmtPairDetail(hl.volume_yoy?.current_value, hl.volume_yoy?.previous_value, false) : (hl.volume_yoy?.reason || growthReasons.yony || fmtPairDetail(hl.volume_yoy?.current_value, hl.volume_yoy?.previous_value, false))) : 'Periode triwulanan aktif di kartu YoY Triwulanan')),
    });

    // 4. YoY Triwulanan (Nilai & Volume)
    applyCard({
        valId: 'kpiYonyTriwulanNilai', unitId: 'unitGrowthNilaiYoyQtr', dirId: 'dirGrowthNilaiYoyQtr',
        periodId: 'periodGrowthNilaiYoyQtr', detailId: 'detailGrowthNilaiYoyQtr',
        pct: hasScopeData ? qtrNilaiPct : null, unitText: valUnit,
        periodText: hasScopeData ? qtrPeriod : 'Data periode berjalan belum tersedia',
        detailText: hasScopeData ? (isValidNumber(qtrNilaiPct) ? qtrNilaiDetail : (growthReasons.yony_triwulan || qtrNilaiDetail)) : 'Pembanding: Data periode berjalan belum tersedia',
    });
    applyCard({
        valId: 'kpiYonyTriwulanVolume', unitId: 'unitGrowthVolYoyQtr', dirId: 'dirGrowthVolYoyQtr',
        periodId: 'periodGrowthVolYoyQtr', detailId: 'detailGrowthVolYoyQtr',
        pct: hasScopeData ? qtrVolPct : null, unitText: volUnit,
        periodText: hasScopeData ? qtrPeriod : 'Data periode berjalan belum tersedia',
        detailText: hasScopeData ? (isValidNumber(qtrVolPct) ? qtrVolDetail : (growthReasons.yony_triwulan || qtrVolDetail)) : 'Pembanding: Data periode berjalan belum tersedia',
    });

    // 5. C-to-C (Nilai & Volume)
    applyCard({
        valId: 'kpiCtoc', unitId: 'unitGrowthNilaiCtoc', dirId: 'dirGrowthNilaiCtoc',
        periodId: 'periodGrowthNilaiCtoc', detailId: 'detailGrowthNilaiCtoc',
        pct: (hasScopeData && isBulanan) ? sum.ctoc : null, unitText: valUnit,
        inactiveLabel: (hasScopeData && !isBulanan) ? 'Non-aktif' : 'Belum tersedia',
        periodText: isBulanan ? (hasScopeData ? (pa.ctoc_comparison_label || 'Kumulatif tahun berjalan vs tahun lalu') : 'Data periode berjalan belum tersedia') : `Khusus mode Bulanan (aktif: ${mode})`,
        detailText: (hasScopeData && isBulanan)
            ? (isValidNumber(sum.ctoc) ? fmtPairDetail(ctocDet.curr_nilai, ctocDet.prev_nilai, true) : (growthReasons.ctoc || 'Data kumulatif tahun berjalan/pembanding belum lengkap'))
            : (isBulanan ? (growthReasons.ctoc || 'Pembanding: Data periode berjalan belum tersedia') : 'Gunakan mode Bulanan untuk C-to-C'),
    });
    applyCard({
        valId: 'kpiCtocVolume', unitId: 'unitGrowthVolCtoc', dirId: 'dirGrowthVolCtoc',
        periodId: 'periodGrowthVolCtoc', detailId: 'detailGrowthVolCtoc',
        pct: (hasScopeData && isBulanan) ? sum.ctoc_volume : null, unitText: volUnit,
        inactiveLabel: (hasScopeData && !isBulanan) ? 'Non-aktif' : 'Belum tersedia',
        periodText: isBulanan ? (hasScopeData ? (pa.ctoc_comparison_label || 'Kumulatif tahun berjalan vs tahun lalu') : 'Data periode berjalan belum tersedia') : `Khusus mode Bulanan (aktif: ${mode})`,
        detailText: (hasScopeData && isBulanan)
            ? (isValidNumber(sum.ctoc_volume) ? fmtPairDetail(ctocDet.curr_volume, ctocDet.prev_volume, false) : (growthReasons.ctoc || 'Data kumulatif tahun berjalan/pembanding belum lengkap'))
            : (isBulanan ? (growthReasons.ctoc || 'Pembanding: Data periode berjalan belum tersedia') : 'Gunakan mode Bulanan untuk C-to-C'),
    });
}

/**
 * Merender Tag Keterangan Konteks Filter Aktif (Titik Warna + Label Ringkas) pada Setiap Visualisasi
 */
function renderAllVizFilterTags(res) {
    const slotIds = [
        'tagsGrowthHighlights',
        'tagsChartTrenNilai',
        'tagsChartTrenVol',
        'tagsChartMigasNilai',
        'tagsChartMigasNetto',
        'tagsChartTopNegara',
        'tagsChartTopKomoditi',
        'tagsChartMom',
        'tagsMapRiau',
        'tagsChartKabkota',
        'tagsChartTradeCompare'
    ];
    const tags = (res && res.filter_context && Array.isArray(res.filter_context.active_filters))
        ? res.filter_context.active_filters
        : [];

    const markup = tags.map((t) => {
        const dotColor = escapeHtml(t && t.color ? t.color : '#1d4ed8');
        const labelText = escapeHtml(t && t.label ? t.label : '');
        return `<span class="viz-filter-tag"><span class="viz-filter-dot" style="background:${dotColor};"></span><span>${labelText}</span></span>`;
    }).join('');

    slotIds.forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.innerHTML = tags.length > 0 ? markup : '';
        if (el.classList) {
            el.classList.toggle('has-tags', tags.length > 0);
        }
    });
}

/**
 * Sinkronkan `aria-expanded` tombol Panel Filter dengan kondisi drawer/sidebar aktual
 */
function syncDashboardFilterSidebarAria() {
    const workspace = document.getElementById('dashWorkspace');
    const toggleBtn = document.getElementById('btnToggleDashFilterSidebar');
    if (!workspace || !toggleBtn || typeof toggleBtn.setAttribute !== 'function') return;

    const isMobile = (typeof window !== 'undefined' && typeof window.innerWidth === 'number')
        ? window.innerWidth < 1200
        : false;
    const isExpanded = isMobile
        ? workspace.classList.contains('is-drawer-open')
        : !workspace.classList.contains('is-filter-hidden');

    toggleBtn.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
}

/**
 * Toggle Buka/Tutup Sidebar Khusus Filter Dashboard (Desktop Sticky Column vs Drawer < 1200px)
 */
function toggleDashboardFilterSidebar(explicitOpen) {
    const workspace = document.getElementById('dashWorkspace');
    if (!workspace || !workspace.classList) return;

    const isMobile = (typeof window !== 'undefined' && typeof window.innerWidth === 'number')
        ? window.innerWidth < 1200
        : false;

    if (isMobile) {
        const nextOpen = (typeof explicitOpen === 'boolean')
            ? explicitOpen
            : !workspace.classList.contains('is-drawer-open');
        workspace.classList.remove('is-filter-hidden');
        workspace.classList.toggle('is-drawer-open', nextOpen);
    } else {
        const currentlyVisible = !workspace.classList.contains('is-filter-hidden');
        const nextVisible = (typeof explicitOpen === 'boolean') ? explicitOpen : !currentlyVisible;
        workspace.classList.remove('is-drawer-open');
        workspace.classList.toggle('is-filter-hidden', !nextVisible);
    }
    syncDashboardFilterSidebarAria();

    if (typeof window !== 'undefined' && typeof setTimeout === 'function') {
        setTimeout(() => {
            Object.values(dashboardCharts || {}).forEach((ch) => {
                if (ch && typeof ch.resize === 'function') ch.resize();
            });
            if (riauMap && typeof riauMap.invalidateSize === 'function') {
                riauMap.invalidateSize();
            }
        }, 240);
    }
}

/**
 * Buka Halaman Filtering Data pada Tab Baru dengan Meneruskan Filter Aktif Dashboard melalui Query URL
 */
function openFilteredDataInNewTab() {
    if (typeof window === 'undefined') return;
    const state = appliedFilterState || readPendingFilterState();
    const params = new URLSearchParams({
        tipe_sumber: state.tipe_sumber || currentSumber,
        periode_mode: state.periode_mode || 'bulanan',
        tahun: state.tahun || defaultDashboardTahun,
        from_dashboard: '1',
    });

    if (currentJenis === 'Ekspor' || currentJenis === 'Impor') {
        params.set('jenis_transaksi', currentJenis);
    }
    if (state.periode_mode === 'bulanan' && state.bulan && state.bulan !== 'ALL') {
        params.set('bulan', state.bulan);
    }
    if (state.periode_mode !== 'tahunan' && state.triwulan && state.triwulan !== 'ALL') {
        params.set('triwulan', state.triwulan);
    }
    if (state.migas && state.migas !== 'ALL') {
        params.set('migas', state.migas);
    }
    if (state.kabkota_id && state.kabkota_id !== 'ALL') {
        params.set('kabkota_id', state.kabkota_id);
    }
    if (state.komoditi && state.komoditi !== 'ALL') {
        params.set('hs2', state.komoditi);
    }
    if (state.negara_id && state.negara_id !== 'ALL') {
        params.set('negara_id', state.negara_id);
    }
    if (state.pelabuhan_id && state.pelabuhan_id !== 'ALL') {
        params.set('pelabuhan_id', state.pelabuhan_id);
    }

    const url = `${filteringDataRoute}?${params.toString()}`;
    window.open(url, '_blank', 'noopener,noreferrer');
}

/**
 * Menyusun Query Filter Dashboard yang Telah Diterapkan untuk Konsistensi AJAX, PDF Grafik, & Excel Tabel
 */
function buildDashboardFilterParams(extra = {}) {
    const state = appliedFilterState || readPendingFilterState();
    const params = new URLSearchParams({
        tipe_sumber: state.tipe_sumber || currentSumber,
        jenis: state.jenis || currentJenis,
        periode_mode: state.periode_mode || 'bulanan',
        tahun: state.tahun || defaultDashboardTahun,
        bulan: state.bulan || 'ALL',
        triwulan: state.triwulan || 'ALL',
        migas: state.migas || 'ALL',
        kabkota_id: state.kabkota_id || 'ALL',
        komoditi: state.komoditi || 'ALL',
        negara_id: state.negara_id || 'ALL',
        pelabuhan_id: state.pelabuhan_id || 'ALL',
    });
    Object.entries(extra).forEach(([k, v]) => {
        if (v !== undefined && v !== null && v !== '') {
            params.set(k, String(v));
        }
    });
    return params;
}

/**
 * Ekspor Visualisasi Grafik Dashboard ke PDF (Satu Grafik atau Semua Visualisasi)
 */
function exportDashboardPdf(chartKey, btnEl) {
    if (typeof window === 'undefined') return;
    const params = buildDashboardFilterParams({ chart: chartKey });
    const url = `{{ route('dashboard.export.pdf') }}?${params.toString()}`;
    const label = chartKey === 'all' ? 'Membuat PDF gabungan...' : 'Membuat PDF grafik...';
    window.SidatexUI?.downloadFile(url, btnEl, {
        loadingText: label,
        fallbackFilename: chartKey === 'all' ? 'Dashboard_Ekspor_Impor.pdf' : `Visual_${chartKey}.pdf`,
        successMessage: chartKey === 'all'
            ? 'PDF seluruh visualisasi Dashboard berhasil diunduh.'
            : 'PDF visualisasi grafik berhasil diunduh.',
    });
}

/**
 * Ekspor Tabel Dashboard Terfilter Penuh ke Excel (.xlsx) dari Backend
 */
function exportDashboardExcel(tableKey, btnEl) {
    if (typeof window === 'undefined') return;
    const params = buildDashboardFilterParams({ table: tableKey });
    const url = `{{ route('dashboard.export.excel') }}?${params.toString()}`;
    window.SidatexUI?.downloadFile(url, btnEl, {
        loadingText: 'Menyiapkan Excel...',
        fallbackFilename: `Rekap_${tableKey}.xlsx`,
        successMessage: 'Berkas Excel tabel Dashboard berhasil diunduh.',
    });
}

/**
 * Delegasi Fitur Pengurutan Tabel ke Helper Terpusat SidatexUI
 */
function sortTable(tableId, colIdx) {
    if (typeof window !== 'undefined') window.SidatexUI?.sortClientTable(tableId, colIdx, 'text');
}

function sortTableNumber(tableId, colIdx) {
    if (typeof window !== 'undefined') window.SidatexUI?.sortClientTable(tableId, colIdx, 'number');
}

// Inisialisasi Popover Tooltip Metodologi Distribusi & Neraca (F-05)
function initMethodologyTooltip() {
    const btn = document.getElementById('btnMethodologyInfo');
    const pop = document.getElementById('methodologyTooltipPopover');
    if (!btn || !pop) return;

    function toggle(show) {
        const isShown = (typeof show === 'boolean') ? show : (pop.style.display === 'none');
        pop.style.display = isShown ? 'block' : 'none';
        btn.setAttribute('aria-expanded', isShown ? 'true' : 'false');
    }

    btn.addEventListener('click', function(e) {
        e.stopPropagation();
        toggle();
    });

    document.addEventListener('click', function(e) {
        if (!pop.contains(e.target) && e.target !== btn && !btn.contains(e.target)) {
            toggle(false);
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && pop.style.display === 'block') {
            toggle(false);
            btn.focus();
        }
    });
}

// Inisialisasi Pertama Kali Muat Halaman
if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('DOMContentLoaded', function() {
        const workspace = document.getElementById('dashWorkspace');
        if (workspace) {
            workspace.addEventListener('click', function(e) {
                const sumberBtn = e.target.closest('button[data-sumber]');
                if (sumberBtn) {
                    setDashboardSumber(sumberBtn.dataset.sumber);
                    return;
                }

                const jenisBtn = e.target.closest('button[data-jenis]');
                if (jenisBtn) {
                    setDashboardJenis(jenisBtn.dataset.jenis);
                    return;
                }

                const tabBtn = e.target.closest('button[data-tab]');
                if (tabBtn) {
                    switchDashboardTab(tabBtn.dataset.tab, tabBtn);
                    return;
                }

                const pdfBtn = e.target.closest('button[data-export-pdf]');
                if (pdfBtn) {
                    exportDashboardPdf(pdfBtn.dataset.exportPdf, pdfBtn);
                    return;
                }

                const excelBtn = e.target.closest('button[data-export-excel]');
                if (excelBtn) {
                    exportDashboardExcel(excelBtn.dataset.exportExcel, excelBtn);
                    return;
                }

                if (e.target.closest('#btnToggleDashFilterSidebar')) {
                    toggleDashboardFilterSidebar();
                    return;
                }

                if (e.target.closest('[data-action="close-dash-filter-sidebar"]')) {
                    toggleDashboardFilterSidebar(false);
                    return;
                }

                if (e.target.closest('#btnApplyDashboardFilter')) {
                    applyDashboardFilters();
                    return;
                }

                if (e.target.closest('#btnResetDashboardFilter')) {
                    resetAllFilters();
                    return;
                }

                if (e.target.closest('#btnViewFilteredData')) {
                    openFilteredDataInNewTab();
                }
            });

            workspace.addEventListener('change', function(e) {
                if (e.target.id === 'filterPeriodeMode') {
                    onPeriodeModeChanged();
                } else if (e.target.classList.contains('dash-filter-select')) {
                    onFilterChanged();
                }
            });
        }

        initMethodologyTooltip();
        syncDashboardFilterSidebarAria();
        syncSumberUI(currentSumber);
        syncJenisUI(currentJenis);
        syncPeriodeModeControls();
        commitAppliedFilterState();
        updateFilterContextUI();
        fetchDashboardData();

        const tabList = document.getElementById('dashboardTabList');
        if (tabList) {
            tabList.addEventListener('keydown', function(e) {
                const tabs = Array.from(tabList.querySelectorAll('[role="tab"]'));
                const currentIdx = tabs.indexOf(document.activeElement);
                if (currentIdx === -1) return;
                let nextIdx = null;
                if (e.key === 'ArrowRight') nextIdx = (currentIdx + 1) % tabs.length;
                else if (e.key === 'ArrowLeft') nextIdx = (currentIdx - 1 + tabs.length) % tabs.length;
                else if (e.key === 'Home') nextIdx = 0;
                else if (e.key === 'End') nextIdx = tabs.length - 1;
                if (nextIdx !== null) {
                    e.preventDefault();
                    tabs[nextIdx].focus();
                    tabs[nextIdx].click();
                }
            });
        }

        if (typeof window !== 'undefined') {
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    const ws = document.getElementById('dashWorkspace');
                    if (ws && ws.classList.contains('is-drawer-open')) {
                        toggleDashboardFilterSidebar(false);
                    }
                }
            });
            window.addEventListener('resize', function() {
                const ws = document.getElementById('dashWorkspace');
                if (ws && window.innerWidth >= 1200 && ws.classList.contains('is-drawer-open')) {
                    ws.classList.remove('is-drawer-open');
                }
                syncDashboardFilterSidebarAria();
            });
        }
    });
}
</script>
@endpush
