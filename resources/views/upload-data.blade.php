@extends('layouts.app')

@section('title', 'Unggah Data | SIDATEX BPS Provinsi Riau')
@section('page_breadcrumb', 'Operasional Data')
@section('page_title', 'Unggah & Validasi Data')
@section('page_context', 'Distribusi • DBF & Excel')

@section('content')
<div class="upload-page-wrapper">
    <!-- Header Standar BPS -->
    <div class="upload-header-card">
        <div class="header-content-left">
            <div class="header-badge-instansi">
                <span class="badge-dot"></span>
                <span>BPS PROVINSI RIAU &mdash; SISTEM PENGELOLAAN DATA STATISTIK EKSPOR-IMPOR</span>
            </div>
            <h1 class="header-page-title">Unggah Data Ekspor-Impor</h1>
            <p class="header-page-subtitle">
                Unggah dan proses berkas data mentah DBF atau lembar kerja Excel resmi BPS untuk menghasilkan data mart statistik yang terverifikasi dan siap dianalisis.
            </p>
        </div>
        <div class="header-content-right">
            <div class="header-meta-box">
                <span class="meta-label">Format Didukung</span>
                <span class="meta-value">.DBF (dBase III/IV), .XLSX</span>
            </div>
            <div class="header-meta-box">
                <span class="meta-label">Batas Ukuran</span>
                <span class="meta-value">Maksimal 50 MB / Berkas</span>
            </div>
        </div>
    </div>

    <!-- Stepper 6 Langkah Proses -->
    <div class="stepper-container">
        <div class="stepper-step active" id="step-node-1" data-step="1">
            <div class="step-circle">1</div>
            <div class="step-label-group">
                <span class="step-label-title">Pilih Berkas</span>
                <span class="step-label-desc">Unggah DBF / Excel</span>
            </div>
        </div>
        <div class="stepper-line" id="step-line-1"></div>

        <div class="stepper-step" id="step-node-2" data-step="2">
            <div class="step-circle">2</div>
            <div class="step-label-group">
                <span class="step-label-title">Pemeriksaan Berkas</span>
                <span class="step-label-desc">Integritas Struktur</span>
            </div>
        </div>
        <div class="stepper-line" id="step-line-2"></div>

        <div class="stepper-step" id="step-node-3" data-step="3">
            <div class="step-circle">3</div>
            <div class="step-label-group">
                <span class="step-label-title">Validasi & Pemetaan</span>
                <span class="step-label-desc">Master HS & Wilayah</span>
            </div>
        </div>
        <div class="stepper-line" id="step-line-3"></div>

        <div class="stepper-step" id="step-node-4" data-step="4">
            <div class="step-circle">4</div>
            <div class="step-label-group">
                <span class="step-label-title">Pratinjau Data</span>
                <span class="step-label-desc">Evaluasi Kualitas</span>
            </div>
        </div>
        <div class="stepper-line" id="step-line-4"></div>

        <div class="stepper-step" id="step-node-5" data-step="5">
            <div class="step-circle">5</div>
            <div class="step-label-group">
                <span class="step-label-title">Pengolahan & Agregasi</span>
                <span class="step-label-desc">Two-Tier Data Mart</span>
            </div>
        </div>
        <div class="stepper-line" id="step-line-5"></div>

        <div class="stepper-step" id="step-node-6" data-step="6">
            <div class="step-circle">6</div>
            <div class="step-label-group">
                <span class="step-label-title">Penyimpanan Hasil</span>
                <span class="step-label-desc">Tersimpan di Sistem</span>
            </div>
        </div>
    </div>

    <!-- Alert Notifikasi Global -->
    <div id="alertNotification" class="alert-box" style="display: none;">
        <div class="alert-icon" id="alertIcon"></div>
        <div class="alert-body">
            <h4 class="alert-title" id="alertTitle">Notifikasi</h4>
            <p class="alert-message" id="alertMessage">Pesan notifikasi.</p>
        </div>
        <button type="button" id="btnUploadCloseAlert" class="alert-close" aria-label="Tutup notifikasi">&times;</button>
    </div>

    <!-- TAHAP 1: FORM PENGATURAN & AREA UNGGAH -->
    <div id="cardStageUpload" class="content-card">
        <div class="card-header-bar">
            <div class="card-header-left">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0066cc" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                <h2 class="card-title">1. Pengaturan dan Pemilihan Berkas</h2>
            </div>
            <span class="badge-role-required">Khusus Peran Super Admin</span>
        </div>

        <form id="formUploadData" enctype="multipart/form-data">
            @csrf

            <!-- Konfigurasi Parameter Data -->
            <div class="config-grid-3">
                <!-- Sumber Data -->
                <div class="form-group-box">
                    <label class="form-label-custom">Sumber Metodologi Data <span class="text-danger">*</span></label>
                    <div class="toggle-segmented">
                        <label class="segmented-option">
                            <input type="radio" name="sumber_data_final" value="distribusi" checked id="sumber_distribusi">
                            <span class="segmented-btn">
                                <strong>Distribusi</strong>
                                <small>Pelabuhan Muat / Bongkar (POD/KDPROV)</small>
                            </span>
                        </label>
                        <label class="segmented-option">
                            <input type="radio" name="sumber_data_final" value="neraca" id="sumber_neraca">
                            <span class="segmented-btn">
                                <strong>Neraca</strong>
                                <small>Asal Barang / Bea Cukai (PROVORIG/KPPBC)</small>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Jenis Transaksi -->
                <div class="form-group-box">
                    <label class="form-label-custom">Jenis Transaksi Perdagangan <span class="text-danger">*</span></label>
                    <div class="toggle-segmented">
                        <label class="segmented-option">
                            <input type="radio" name="jenis_data_final" value="Ekspor" checked id="jenis_ekspor">
                            <span class="segmented-btn">
                                <strong>Ekspor (FOB)</strong>
                                <small>Pengiriman ke Luar Negeri</small>
                            </span>
                        </label>
                        <label class="segmented-option">
                            <input type="radio" name="jenis_data_final" value="Impor" id="jenis_impor">
                            <span class="segmented-btn">
                                <strong>Impor (CIF)</strong>
                                <small>Pemasukan dari Luar Negeri</small>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Status Target Publikasi -->
                <div class="form-group-box">
                    <label class="form-label-custom">Status Awal Data Disimpan <span class="text-danger">*</span></label>
                    <div class="toggle-segmented">
                        <label class="segmented-option">
                            <input type="radio" name="status_final" value="PRIVATE" checked id="status_private">
                            <span class="segmented-btn">
                                <strong>Internal (Private)</strong>
                                <small>Telaah Internal BPS & Eksekutif</small>
                            </span>
                        </label>
                        <label class="segmented-option">
                            <input type="radio" name="status_final" value="RILIS" id="status_rilis">
                            <span class="segmented-btn">
                                <strong>Rilis Publik</strong>
                                <small>Dapat Diakses Seluruh Pegawai</small>
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Dropzone Area -->
            <div class="dropzone-container" id="dropzoneContainer">
                <input type="file" id="realFileInput" name="excel_file_final" class="file-input-hidden" accept=".dbf,.xlsx">

                <div class="dropzone-content-initial" id="dropzoneInitial">
                    <div class="dropzone-icon-circle">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#0066cc" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                    </div>
                    <h3 class="dropzone-title">Tarik dan letakkan berkas di sini, atau klik tombol untuk memilih berkas</h3>
                    <p class="dropzone-subtitle">Mendukung berkas DBF mentah dari BPS RI (misal: <code>14_Atap_ekspor_2608_POD_based.DBF</code>) dan berkas Excel (.xlsx)</p>
                    <button type="button" class="btn-browse-file" data-action="trigger-file-input">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                        Pilih Berkas Komputer
                    </button>
                </div>

                <!-- Dropzone Selected File View -->
                <div class="dropzone-content-selected" id="dropzoneSelected" style="display: none;">
                    <div class="selected-file-card">
                        <div class="selected-file-icon">
                            <span id="badgeFileExt" class="badge-ext">DBF</span>
                        </div>
                        <div class="selected-file-details">
                            <h4 id="displayFileName" class="selected-file-name">nama_berkas.dbf</h4>
                            <div class="selected-file-meta">
                                <span id="displayFileSize" class="meta-item">0 KB</span>
                                <span class="meta-separator">&bull;</span>
                                <span id="displayFileType" class="meta-item">Format dBase Database</span>
                                <span class="meta-separator">&bull;</span>
                                <span class="meta-item text-success">Berkas Siap Diperiksa</span>
                            </div>
                        </div>
                        <div class="selected-file-actions">
                            <button type="button" class="btn-action-outline" data-action="trigger-file-input">
                                Ganti Berkas
                            </button>
                            <button type="button" id="btnCancelSelectedFile" class="btn-action-danger">
                                Batalkan
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tombol Submit Tahap 1 -->
            <div class="form-actions-row">
                <a href="{{ route('manajemen-data') }}" class="btn-nav-back">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                    Kembali ke Manajemen Data
                </a>
                <button type="button" id="btnPeriksaBerkas" class="btn-primary-action" disabled>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Periksa & Pratinjau Berkas
                </button>
            </div>
        </form>

        <!-- PANDUAN & TEMPLATE UNGGAHAN RESMI (EXCEL & STRUKTUR 4 JENIS DBF) -->
        <div class="upload-guide-section" id="sectionUploadTemplatesGuide">
            <div class="upload-guide-header">
                <div>
                    <h3 class="upload-guide-title">Template Upload &amp; Petunjuk Struktur Kolom</h3>
                    <p class="upload-guide-subtitle">
                        Unduh template Excel (.xlsx) resmi atau periksa spesifikasi kolom berkas mentah DBF sesuai parser aktual BPS Provinsi Riau.
                    </p>
                </div>
                <div class="guide-main-tabs" role="tablist" aria-label="Kategori Panduan Upload">
                    <button type="button" role="tab" aria-selected="true" class="guide-tab-btn active" id="btnGuideTabExcel" data-guide-tab="excel">
                        Template Excel (.xlsx)
                    </button>
                    <button type="button" role="tab" aria-selected="false" class="guide-tab-btn" id="btnGuideTabDbf" data-guide-tab="dbf">
                        Petunjuk Struktur DBF (4 Jenis Data)
                    </button>
                </div>
            </div>

            <!-- Panel Tab 1: Download Template Excel -->
            <div id="guidePanelExcel" class="guide-panel active" role="tabpanel" aria-labelledby="btnGuideTabExcel">
                <div class="guide-rule-callout">
                    <strong>Aturan Penting Excel (.xlsx):</strong>
                    <ul>
                        <li>Halaman <code>/upload-data</code> khusus menerima file Excel <strong>.xlsx</strong> untuk metodologi <strong>Distribusi</strong> (<code>Ekspor</code> atau <code>Impor</code>). Format lama <code>.xls</code> ditolak.</li>
                        <li>Jangan menduplikasi header lintas-alias pada satu sheet (misalnya <code>BULAN</code> bersama <code>MTH</code>, atau <code>TAHUN</code> bersama <code>YEAR</code>).</li>
                        <li>Untuk berkas Excel resmi <strong>Olah Data BRS Neraca</strong> (sheet <code>RawDataEkspor</code> / <code>RawDataImpor</code>), unggah melalui halaman <a href="{{ route('neraca.upload') }}" class="guide-inline-link">/neraca/upload</a>.</li>
                    </ul>
                </div>

                <div class="template-cards-grid">
                    @foreach(($excelTemplateSpecs ?? []) as $spec)
                        <article class="template-spec-card {{ !empty($spec['is_primary_upload_page']) ? 'is-primary' : 'is-neraca' }}">
                            <div class="template-card-top">
                                <span class="template-modul-badge {{ !empty($spec['is_primary_upload_page']) ? 'badge-dist' : 'badge-ner' }}">
                                    {{ $spec['modul'] }} &bull; {{ $spec['jenis'] }}
                                </span>
                                <span class="template-sheet-pill">Sheet: <code>{{ $spec['sheet_name'] }}</code></span>
                            </div>
                            <h4 class="template-card-title">{{ $spec['title'] }}</h4>
                            <p class="template-card-desc">{{ $spec['summary'] }}</p>
                            <div class="template-cols-box">
                                <div class="template-cols-label">Kolom Wajib:</div>
                                <div class="template-cols-chips">
                                    @foreach($spec['required_columns'] as $colName)
                                        <code>{{ $colName }}</code>
                                    @endforeach
                                </div>
                                @if(!empty($spec['optional_or_recommended_columns']))
                                    <div class="template-cols-label" style="margin-top: 0.45rem;">Kolom Pendukung / Referensi:</div>
                                    <div class="template-cols-chips">
                                        @foreach($spec['optional_or_recommended_columns'] as $optCol)
                                            <code class="chip-opt">{{ $optCol }}</code>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="template-card-footer">
                                <span class="template-endpoint-note">{{ $spec['endpoint_label'] }}</span>
                                <a href="{{ route('upload.template', ['type' => $spec['key']]) }}" class="btn-download-template" download>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                    Unduh Template (.xlsx)
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>

            <!-- Panel Tab 2: Petunjuk Struktur Kolom DBF (4 Jenis Resmi BPS) -->
            <div id="guidePanelDbf" class="guide-panel" role="tabpanel" aria-labelledby="btnGuideTabDbf" style="display: none;">
                <div class="dbf-schema-pills" role="tablist" aria-label="Pilih Skema DBF">
                    @foreach(($dbfColumnGuides ?? []) as $schemaKey => $schema)
                        <button type="button"
                                class="dbf-schema-btn {{ $loop->first ? 'active' : '' }}"
                                data-dbf-schema="{{ $schemaKey }}">
                            {{ $schema['title'] }} ({{ $schema['column_count'] }} kolom)
                        </button>
                    @endforeach
                </div>

                @foreach(($dbfColumnGuides ?? []) as $schemaKey => $schema)
                    <div class="dbf-schema-panel {{ $loop->first ? 'active' : '' }}"
                         id="dbfSchemaPanel_{{ $schemaKey }}"
                         style="{{ $loop->first ? '' : 'display: none;' }}">
                        <div class="dbf-schema-meta">
                            <div><strong>Pola Nama Berkas BPS:</strong> <code>{{ $schema['filename_pattern'] }}</code></div>
                            <div><strong>Parser:</strong> <code>{{ $schema['parser'] }}</code></div>
                            <div><strong>Tabel Target:</strong> <code>{{ $schema['target_table'] }}</code></div>
                        </div>

                        <ul class="dbf-schema-notes">
                            @foreach($schema['notes'] as $note)
                                <li>{{ $note }}</li>
                            @endforeach
                        </ul>

                        <div class="table-scroll-container dbf-guide-table-wrap">
                            <table class="table-custom dbf-guide-table">
                                <thead>
                                    <tr>
                                        <th>Kolom DBF</th>
                                        <th>Tipe &amp; Panjang</th>
                                        <th>Status</th>
                                        <th>Contoh Resmi BPS</th>
                                        <th>Aturan Validasi &amp; Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($schema['columns'] as $col)
                                        <tr>
                                            <td><code>{{ $col['name'] }}</code></td>
                                            <td><code>{{ $col['type'] }}</code></td>
                                            <td>
                                                @if(!empty($col['required']))
                                                    <span class="badge-col-req">Wajib</span>
                                                @else
                                                    <span class="badge-col-opt">Referensi / Opsional</span>
                                                @endif
                                            </td>
                                            <td><code>{{ $col['example'] }}</code></td>
                                            <td>{{ $col['desc'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- TAHAP 2 & 3: ANIMASI PEMERIKSAAN & VALIDASI -->
    <div id="cardStageInspecting" class="content-card" style="display: none;">
        <div class="inspection-container">
            <div class="inspection-spinner"></div>
            <h3 class="inspection-title" id="inspectionStatusText">Memeriksa Integritas & Memetakan Berkas...</h3>
            <p class="inspection-subtitle" id="inspectionSubtext">Engine validasi BRS sedang membaca header, memverifikasi struktur kolom, dan memetakan kode HS terhadap master data.</p>

            <div class="progress-track">
                <div class="progress-bar-fill" id="inspectionProgressBar" style="width: 25%;"></div>
            </div>

            <div class="inspection-checklist">
                <div class="check-item active" id="chk-header">
                    <span class="check-icon">&#10003;</span>
                    <span>Pemeriksaan byte header dan format berkas</span>
                </div>
                <div class="check-item" id="chk-columns">
                    <span class="check-icon">&#10003;</span>
                    <span>Validasi ketersediaan kolom kunci BPS (HS, Nilai, Berat, Pelabuhan, Negara)</span>
                </div>
                <div class="check-item" id="chk-master">
                    <span class="check-icon">&#10003;</span>
                    <span>Pencocokan Master Komoditas (Master HS BPS & Sektor)</span>
                </div>
                <div class="check-item" id="chk-aggregation">
                    <span class="check-icon">&#10003;</span>
                    <span>Kalkulasi indikator awal & verifikasi duplikasi batch</span>
                </div>
            </div>
        </div>
    </div>

    <!-- TAHAP 4: PANEL PRATINJAU & EVALUASI KUALITAS DATA -->
    <div id="cardStagePreview" class="content-card" style="display: none;">
        <div class="card-header-bar">
            <div class="card-header-left">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0066cc" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                <h2 class="card-title">4. Pratinjau & Kualitas Data Sebelum Disimpan</h2>
            </div>
            <div class="header-tags-group">
                <span id="badgePreviewSumber" class="badge-tag-blue">DISTRIBUSI</span>
                <span id="badgePreviewJenis" class="badge-tag-indigo">EKSPOR</span>
                <span id="badgePreviewPeriode" class="badge-tag-slate">BULAN 8 / 2026</span>
            </div>
        </div>

        <!-- Banner Peringatan Duplikasi / Unmapped jika ada -->
        <div id="bannerDuplikasi" class="banner-warning" style="display: none;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
            <div>
                <strong>Peringatan Duplikasi Periode:</strong>
                <span id="textDuplikasi">Periode ini sudah pernah tersimpan di sistem. Data yang sudah ada tidak boleh ditimpa tanpa verifikasi.</span>
            </div>
        </div>

        <div id="bannerUnmapped" class="banner-warning" style="display: none;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <div>
                <strong>Catatan Pemetaan Master:</strong>
                <span id="textUnmapped">Ditemukan kode komoditas/wilayah yang belum terdaftar pada master. Kode asli tetap dipertahankan dan diberi tanda status unmapped.</span>
            </div>
        </div>

        <!-- Ringkasan KPI Data Hasil Pengolahan -->
        <div class="kpi-summary-grid">
            <div class="kpi-card">
                <span class="kpi-card-title">Total Baris Transaksi</span>
                <div class="kpi-card-value" id="kpiTotalBaris">0</div>
                <div class="kpi-card-sub" id="kpiBarisValidDesc">
                    <span class="text-success" id="kpiBarisValid">0 Valid</span> &bull; <span class="text-danger" id="kpiBarisInvalid">0 Gagal</span>
                </div>
            </div>

            <div class="kpi-card">
                <span class="kpi-card-title">Estimasi Nilai Total</span>
                <div class="kpi-card-value" id="kpiTotalNilai">US$ 0,00 Juta</div>
                <div class="kpi-card-sub text-muted" id="kpiTotalNilaiExact">US$ 0.000000</div>
            </div>

            <div class="kpi-card">
                <span class="kpi-card-title">Estimasi Berat Bersih</span>
                <div class="kpi-card-value" id="kpiTotalBerat">0,00 Ribu Ton</div>
                <div class="kpi-card-sub text-muted" id="kpiTotalBeratExact">0.000000 Kg</div>
            </div>

            <div class="kpi-card">
                <span class="kpi-card-title">Proporsi Migas / Non-Migas</span>
                <div class="kpi-card-value" id="kpiNonMigas">US$ 0,00 Juta</div>
                <div class="kpi-card-sub" id="kpiMigas">Migas: US$ 0,00 Juta</div>
            </div>
        </div>

        <!-- Tabel Sampel Baris Data Transaksi -->
        <div class="table-section-box">
            <div class="table-section-header">
                <h3 class="table-section-title">Sampel Baris Data Terverifikasi (10 Baris Pertama)</h3>
                <span class="table-section-hint">Data ini merupakan hasil parsing dan validasi langsung dari berkas asli</span>
            </div>

            <div class="table-scroll-container" tabindex="0">
                <table class="table-custom" id="tablePreviewSample">
                    <thead>
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>Kode HS</th>
                            <th>Uraian Komoditas</th>
                            <th>Negara Mitra</th>
                            <th>Pelabuhan / Pintu</th>
                            <th style="text-align: right;">Nilai (USD)</th>
                            <th style="text-align: right;">Berat Netto (Kg)</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyPreviewSample">
                        <tr>
                            <td colspan="8" style="text-align: center; color: #94a3b8; padding: 2rem;">Belum ada data pratinjau yang dimuat.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tombol Aksi Pratinjau -->
        <div class="form-actions-row">
            <button type="button" id="btnBackToUploadStage" class="btn-nav-back">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                Ganti Berkas / Pengaturan
            </button>
            <div class="action-btn-group">
                <button type="button" id="btnSimpanDatabase" class="btn-success-action">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                    Simpan & Proses ke Basis Data
                </button>
            </div>
        </div>
    </div>

    <!-- TAHAP 5: ANIMASI PENGOLAHAN DUA TIER MART -->
    <div id="cardStageProcessing" class="content-card" style="display: none;">
        <div class="inspection-container">
            <div class="inspection-spinner"></div>
            <h3 class="inspection-title">Menyimpan & Menjalankan Agregasi Data Mart...</h3>
            <p class="inspection-subtitle" id="processingStatusSubtext">Sistem sedang menyimpan transaksi secara chunk (500 baris/batch) dan membangun analytical mart BRS.</p>
            <div class="progress-track">
                <div class="progress-bar-fill progress-bar-animated" id="processingProgressBar" style="width: 85%;"></div>
            </div>
        </div>
    </div>

    <!-- TAHAP 6: HASIL PENYIMPANAN BERHASIL -->
    <div id="cardStageSuccess" class="content-card" style="display: none;">
        <div class="success-result-box">
            <div class="success-icon-circle">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            </div>
            <h2 class="success-title">Pengunggahan dan Pemrosesan Berkas Berhasil!</h2>
            <p class="success-subtitle" id="successSummaryText">
                Seluruh transaksi telah berhasil divalidasi, disimpan ke tabel data mart, dan diagregasi secara otomatis.
            </p>

            <div class="success-detail-grid">
                <div class="success-detail-item">
                    <span class="detail-label">Nomor Batch ID</span>
                    <strong class="detail-val" id="resBatchId">Batch #--</strong>
                </div>
                <div class="success-detail-item">
                    <span class="detail-label">Status Visibilitas</span>
                    <strong class="detail-val" id="resStatus">PRIVATE</strong>
                </div>
                <div class="success-detail-item">
                    <span class="detail-label">Jumlah Baris Tersimpan</span>
                    <strong class="detail-val" id="resTotalRows">0 Transaksi</strong>
                </div>
                <div class="success-detail-item">
                    <span class="detail-label">Total Nilai Perdagangan</span>
                    <strong class="detail-val" id="resTotalNilai">US$ 0,00 Juta</strong>
                </div>
            </div>

            <div class="success-actions-row">
                <button type="button" id="btnResetToNewUpload" class="btn-action-outline">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                    Unggah Berkas Lain
                </button>
                <a href="{{ route('manajemen-data') }}" class="btn-primary-action">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                    Buka Manajemen Data
                </a>
                <a href="{{ route('dashboard') }}" class="btn-success-action">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                    Lihat Dasbor Statistik
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Simpan Data -->
<div id="modalConfirmSave" class="modal-backdrop" style="display: none;">
    <div class="modal-dialog-box">
        <div class="modal-dialog-header">
            <h3 class="modal-dialog-title">Konfirmasi Penyimpanan Data</h3>
            <button type="button" class="modal-dialog-close" data-action="close-confirm-save-modal" aria-label="Tutup modal konfirmasi">&times;</button>
        </div>
        <div class="modal-dialog-body">
            <p>Anda akan memproses dan menyimpan berkas ini ke dalam basis data operasional SIDATEX.</p>
            <div class="modal-info-summary">
                <div class="info-row">
                    <span class="info-k">Nama Berkas:</span>
                    <span class="info-v" id="modalConfirmFileName">file.dbf</span>
                </div>
                <div class="info-row">
                    <span class="info-k">Sumber & Jenis:</span>
                    <span class="info-v" id="modalConfirmScope">Distribusi &bull; Ekspor</span>
                </div>
                <div class="info-row">
                    <span class="info-k">Status Target:</span>
                    <span class="info-v" id="modalConfirmStatus">PRIVATE</span>
                </div>
                <div class="info-row">
                    <span class="info-k">Jumlah Baris:</span>
                    <span class="info-v" id="modalConfirmRows">0 Baris</span>
                </div>
            </div>
            <p class="modal-disclaimer">
                Data akan disimpan ke tabel transaksi operasional dan dimasukkan ke dalam agregasi analitik bulanan. Pastikan seluruh parameter telah sesuai.
            </p>
        </div>
        <div class="modal-dialog-footer">
            <button type="button" class="btn-action-outline" id="btnConfirmSaveCancel" data-action="close-confirm-save-modal">Batalkan</button>
            <button type="button" class="btn-primary-action" id="btnConfirmSaveSubmit">
                Konfirmasi & Simpan Sekarang
            </button>
        </div>
    </div>
</div>

@push('styles')
<style>
    .upload-page-wrapper {
        min-height: calc(100vh - 120px);
        font-family: inherit;
        color: #1e293b;
    }

    /* HEADER */
    .upload-header-card {
        background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        border-radius: 16px;
        padding: 1.5rem 1.75rem;
        margin-bottom: 1.5rem;
        border: 1px solid #e2e8f0;
        border-top: 3px solid #1d4ed8;
        box-shadow: 0 2px 10px rgba(15, 30, 61, 0.04);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1.5rem;
        flex-wrap: wrap;
    }

    .header-content-left {
        max-width: 680px;
    }

    .header-badge-instansi {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.72rem;
        font-weight: 700;
        color: #1d4ed8;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        margin-bottom: 0.65rem;
        letter-spacing: 0.04em;
    }

    .badge-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #1d4ed8;
    }

    .header-page-title {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.45rem;
        font-weight: 800;
        color: #0f1e3d;
        margin: 0;
        border-left: 4px solid #1d4ed8;
        padding-left: 0.85rem;
    }

    .header-page-subtitle {
        font-size: 0.88rem;
        color: #64748b;
        margin: 0.35rem 0 0 0;
        padding-left: 0.85rem;
        line-height: 1.5;
    }

    .header-content-right {
        display: flex;
        gap: 1rem;
    }

    .header-meta-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0.6rem 0.9rem;
        text-align: right;
    }

    .header-meta-box .meta-label {
        display: block;
        font-size: 0.72rem;
        color: #64748b;
        text-transform: uppercase;
        font-weight: 600;
    }

    .header-meta-box .meta-value {
        display: block;
        font-size: 0.85rem;
        font-weight: 700;
        color: #1e293b;
        margin-top: 0.15rem;
    }

    /* STEPPER 6 LANGKAH */
    .stepper-container {
        background: #ffffff;
        border-radius: 12px;
        padding: 1.25rem 1.5rem;
        margin-bottom: 1.5rem;
        border: 1px solid #e2e8f0;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        display: flex;
        align-items: center;
        justify-content: space-between;
        overflow-x: auto;
    }

    .stepper-step {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        flex-shrink: 0;
        opacity: 0.55;
        transition: all 0.2s ease;
    }

    .stepper-step.active {
        opacity: 1;
    }

    .stepper-step.completed {
        opacity: 1;
    }

    .step-circle {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #475569;
        font-weight: 700;
        font-size: 0.85rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
    }

    .stepper-step.active .step-circle {
        background: #1d4ed8;
        color: #ffffff;
        box-shadow: 0 0 0 4px rgba(29, 78, 216, 0.16);
    }

    .stepper-step.completed .step-circle {
        background: #16a34a;
        color: #ffffff;
    }

    .step-label-group {
        display: flex;
        flex-direction: column;
    }

    .step-label-title {
        font-size: 0.82rem;
        font-weight: 700;
        color: #1e293b;
        white-space: nowrap;
    }

    .step-label-desc {
        font-size: 0.72rem;
        color: #64748b;
        white-space: nowrap;
    }

    .stepper-line {
        flex: 1;
        min-width: 20px;
        height: 2px;
        background: #e2e8f0;
        margin: 0 0.75rem;
    }

    .stepper-line.completed {
        background: #16a34a;
    }

    /* CARD UMUM */
    .content-card {
        background: #ffffff;
        border-radius: 12px;
        padding: 1.5rem 1.75rem;
        margin-bottom: 1.5rem;
        border: 1px solid #e2e8f0;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }

    .card-header-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #f1f5f9;
        flex-wrap: wrap;
        gap: 0.75rem;
    }

    .card-header-left {
        display: flex;
        align-items: center;
        gap: 0.65rem;
    }

    .card-title {
        font-size: 1.15rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
    }

    .badge-role-required {
        font-size: 0.75rem;
        font-weight: 600;
        color: #b45309;
        background: #fef3c7;
        padding: 0.25rem 0.65rem;
        border-radius: 9999px;
    }

    /* CONFIG GRID */
    .config-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1.25rem;
        margin-bottom: 1.5rem;
    }

    @media (max-width: 900px) {
        .config-grid-3 {
            grid-template-columns: 1fr;
        }
    }

    .form-group-box {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .form-label-custom {
        font-size: 0.8rem;
        font-weight: 700;
        color: #334155;
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }

    .text-danger { color: #ef4444; }
    .text-success { color: #16a34a; }
    .text-muted { color: #64748b; }

    .toggle-segmented {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .segmented-option input[type="radio"] {
        display: none;
    }

    .segmented-btn {
        display: block;
        padding: 0.65rem 0.85rem;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        background: #f8fafc;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .segmented-btn strong {
        display: block;
        font-size: 0.85rem;
        color: #1e293b;
    }

    .segmented-btn small {
        display: block;
        font-size: 0.73rem;
        color: #64748b;
        margin-top: 0.15rem;
    }

    .segmented-option input[type="radio"]:checked + .segmented-btn {
        border-color: #1d4ed8;
        background: #eff6ff;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.1);
    }

    .segmented-option input[type="radio"]:checked + .segmented-btn strong {
        color: #1d4ed8;
    }

    /* DROPZONE */
    .dropzone-container {
        border: 2px dashed #cbd5e1;
        border-radius: 14px;
        background: #f8fafc;
        padding: 2.35rem 1.5rem;
        text-align: center;
        transition: all 0.2s ease;
        margin-bottom: 1.5rem;
        position: relative;
    }

    .dropzone-container.dragover {
        border-color: #1d4ed8;
        background: #eff6ff;
        box-shadow: inset 0 0 0 2px rgba(29, 78, 216, 0.12);
    }

    .file-input-hidden {
        display: none;
    }

    .dropzone-icon-circle {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: #dbeafe;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1rem;
    }

    .dropzone-title {
        font-size: 1.05rem;
        font-weight: 700;
        color: #0f1e3d;
        margin: 0 0 0.35rem 0;
    }

    .dropzone-subtitle {
        font-size: 0.83rem;
        color: #64748b;
        margin: 0 0 1.25rem 0;
    }

    .btn-browse-file {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        color: #ffffff;
        border: none;
        padding: 0.65rem 1.35rem;
        border-radius: 9px;
        font-size: 0.88rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.22);
    }

    .btn-browse-file:hover {
        background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%);
        transform: translateY(-1px);
    }

    /* SELECTED FILE CARD */
    .selected-file-card {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 1rem 1.25rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        text-align: left;
    }

    .selected-file-icon {
        flex-shrink: 0;
    }

    .badge-ext {
        background: #0369a1;
        color: #ffffff;
        font-weight: 800;
        font-size: 0.78rem;
        padding: 0.4rem 0.65rem;
        border-radius: 6px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .selected-file-details {
        flex: 1;
        min-width: 0;
    }

    .selected-file-name {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .selected-file-meta {
        font-size: 0.78rem;
        color: #64748b;
        margin-top: 0.25rem;
        display: flex;
        gap: 0.5rem;
        align-items: center;
        flex-wrap: wrap;
    }

    .selected-file-actions {
        display: flex;
        gap: 0.5rem;
    }

    .btn-action-outline {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #334155;
        padding: 0.5rem 0.9rem;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    .btn-action-outline:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
    }

    .btn-action-danger {
        background: #ffffff;
        border: 1px solid #fecaca;
        color: #ef4444;
        padding: 0.5rem 0.9rem;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-action-danger:hover {
        background: #fee2e2;
    }

    /* ACTIONS ROW */
    .form-actions-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-top: 1px solid #f1f5f9;
        padding-top: 1.25rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .btn-nav-back {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        color: #475569;
        text-decoration: none;
        font-size: 0.88rem;
        font-weight: 600;
        padding: 0.6rem 1rem;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        cursor: pointer;
    }

    .btn-nav-back:hover {
        background: #f8fafc;
        color: #0f172a;
    }

    .btn-primary-action {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        color: #ffffff;
        border: none;
        padding: 0.65rem 1.5rem;
        border-radius: 9px;
        font-size: 0.9rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.22);
    }

    .btn-primary-action:hover:not(:disabled) {
        background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%);
        transform: translateY(-1px);
    }

    .btn-primary-action:disabled {
        background: #cbd5e1;
        cursor: not-allowed;
        box-shadow: none;
    }

    .btn-success-action {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: #16a34a;
        color: #ffffff;
        border: none;
        padding: 0.65rem 1.5rem;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-success-action:hover {
        background: #15803d;
    }

    /* INSPECTION & PROGRESS */
    .inspection-container {
        padding: 3rem 1.5rem;
        text-align: center;
        max-width: 600px;
        margin: 0 auto;
    }

    .inspection-spinner {
        width: 44px;
        height: 44px;
        border: 4px solid #e2e8f0;
        border-top-color: #0066cc;
        border-radius: 50%;
        animation: spin 0.8s linear infinite;
        margin: 0 auto 1.25rem auto;
    }

    @keyframes spin {
        to { transform: rotate(360deg); }
    }

    .inspection-title {
        font-size: 1.2rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 0.35rem 0;
    }

    .inspection-subtitle {
        font-size: 0.85rem;
        color: #64748b;
        margin: 0 0 1.75rem 0;
        line-height: 1.5;
    }

    .progress-track {
        height: 8px;
        background: #e2e8f0;
        border-radius: 9999px;
        overflow: hidden;
        margin-bottom: 2rem;
    }

    .progress-bar-fill {
        height: 100%;
        background: #0066cc;
        border-radius: 9999px;
        transition: width 0.3s ease;
    }

    .progress-bar-animated {
        animation: progressShimmer 1.5s infinite linear;
    }

    .inspection-checklist {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        text-align: left;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 1rem 1.25rem;
    }

    .check-item {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        font-size: 0.82rem;
        color: #94a3b8;
    }

    .check-item.active {
        color: #1e293b;
        font-weight: 600;
    }

    .check-icon {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.7rem;
        font-weight: 800;
    }

    .check-item.active .check-icon {
        background: #16a34a;
    }

    /* BANNERS */
    .banner-warning {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 8px;
        padding: 0.9rem 1.25rem;
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        font-size: 0.85rem;
        color: #92400e;
        margin-bottom: 1.5rem;
    }

    /* KPI PREVIEW */
    .header-tags-group {
        display: flex;
        gap: 0.5rem;
    }

    .badge-tag-blue { background: #e0f2fe; color: #0369a1; padding: 0.3rem 0.7rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; }
    .badge-tag-indigo { background: #ede9fe; color: #6d28d9; padding: 0.3rem 0.7rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; }
    .badge-tag-slate { background: #f1f5f9; color: #475569; padding: 0.3rem 0.7rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; }
    .badge-tag-amber { background: #fef3c7; color: #b45309; padding: 0.3rem 0.7rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; }
    .badge-tag-red { background: #fee2e2; color: #b91c1c; padding: 0.3rem 0.7rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; }

    .kpi-summary-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    @media (max-width: 900px) {
        .kpi-summary-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    .kpi-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 1rem 1.25rem;
    }

    .kpi-card-title {
        display: block;
        font-size: 0.74rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .kpi-card-value {
        font-size: 1.35rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0.35rem 0 0.15rem 0;
    }

    .kpi-card-sub {
        font-size: 0.76rem;
    }

    /* TABLE SECTION */
    .table-section-box {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
        margin-bottom: 1.5rem;
    }

    .table-section-header {
        background: #f8fafc;
        padding: 0.75rem 1.25rem;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .table-section-title {
        margin: 0;
        font-size: 0.88rem;
        font-weight: 700;
        color: #1e293b;
    }

    .table-section-hint {
        font-size: 0.76rem;
        color: #64748b;
    }

    .table-scroll-container {
        max-height: 380px;
        overflow-y: auto;
    }

    .table-custom {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.82rem;
    }

    .table-custom th {
        background: #0f1e3d;
        padding: 0.72rem 0.9rem;
        text-align: left;
        font-weight: 700;
        font-size: 0.75rem;
        letter-spacing: 0.025em;
        color: #f8fafc;
        border-bottom: 2px solid #0284c7;
        position: sticky;
        top: 0;
        z-index: 2;
    }

    .table-custom td {
        padding: 0.65rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
        color: #1e293b;
        font-variant-numeric: tabular-nums;
    }

    .table-custom tr:hover td {
        background: #eff6ff;
    }

    /* SUCCESS RESULT CARD */
    .success-result-box {
        padding: 3rem 1.5rem;
        text-align: center;
        max-width: 650px;
        margin: 0 auto;
    }

    .success-icon-circle {
        width: 72px;
        height: 72px;
        border-radius: 50%;
        background: #dcfce7;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1.25rem;
    }

    .success-title {
        font-size: 1.5rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0 0 0.5rem 0;
    }

    .success-subtitle {
        font-size: 0.92rem;
        color: #64748b;
        margin: 0 0 2rem 0;
        line-height: 1.6;
    }

    .success-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 1.25rem;
        margin-bottom: 2rem;
        text-align: left;
    }

    .success-detail-item .detail-label {
        display: block;
        font-size: 0.72rem;
        font-weight: 600;
        color: #64748b;
        text-transform: uppercase;
    }

    .success-detail-item .detail-val {
        display: block;
        font-size: 1.05rem;
        font-weight: 700;
        color: #0f172a;
        margin-top: 0.2rem;
    }

    .success-actions-row {
        display: flex;
        justify-content: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    /* MODAL */
    .modal-backdrop {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(15, 23, 42, 0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        padding: 1rem;
    }

    .modal-dialog-box {
        background: #ffffff;
        border-radius: 12px;
        width: 100%;
        max-width: 520px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        border: 1px solid #e2e8f0;
        overflow: hidden;
    }

    .modal-dialog-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-dialog-title {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 700;
        color: #0f172a;
    }

    .modal-dialog-close {
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #94a3b8;
        cursor: pointer;
        line-height: 1;
    }

    .modal-dialog-body {
        padding: 1.5rem;
        font-size: 0.88rem;
        color: #334155;
        line-height: 1.5;
    }

    .modal-info-summary {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0.85rem 1rem;
        margin: 1rem 0;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .info-row {
        display: flex;
        justify-content: space-between;
        font-size: 0.82rem;
    }

    .info-k { color: #64748b; }
    .info-v { font-weight: 700; color: #0f172a; }

    .modal-disclaimer {
        font-size: 0.78rem;
        color: #64748b;
        margin: 0;
    }

    .modal-dialog-footer {
        padding: 1rem 1.5rem;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        display: flex;
        justify-content: flex-end;
        gap: 0.75rem;
    }

    /* ALERTS */
    .alert-box {
        border-radius: 10px;
        padding: 1rem 1.25rem;
        margin-bottom: 1.5rem;
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
    }

    .alert-box.alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
    }

    .alert-box.alert-success {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #166534;
    }

    .alert-body {
        flex: 1;
    }

    .alert-title {
        margin: 0 0 0.2rem 0;
        font-size: 0.9rem;
        font-weight: 700;
    }

    .alert-message {
        margin: 0;
        font-size: 0.82rem;
    }

    .alert-close {
        background: none;
        border: none;
        font-size: 1.25rem;
        color: inherit;
        cursor: pointer;
        line-height: 1;
    }

    /* GUIDE & TEMPLATE SECTION */
    .upload-guide-section {
        margin-top: 1.75rem;
        padding: 1.5rem 1.75rem;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
    }

    .upload-guide-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.15rem;
    }

    .upload-guide-title {
        margin: 0;
        font-size: 1.04rem;
        font-weight: 800;
        color: #0f1e3d;
    }

    .upload-guide-subtitle {
        margin: 0.25rem 0 0 0;
        font-size: 0.82rem;
        color: #475569;
    }

    .guide-main-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.45rem;
        background: #e2e8f0;
        padding: 0.3rem;
        border-radius: 10px;
    }

    .guide-tab-btn {
        border: none;
        background: transparent;
        color: #334155;
        font-size: 0.8rem;
        font-weight: 700;
        padding: 0.5rem 0.9rem;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .guide-tab-btn.active {
        background: #0f1e3d;
        color: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 30, 61, 0.25);
    }

    .guide-rule-callout {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-left: 4px solid #1d4ed8;
        border-radius: 10px;
        padding: 0.9rem 1.1rem;
        font-size: 0.82rem;
        color: #1e3a8a;
        margin-bottom: 1.1rem;
    }

    .guide-rule-callout ul {
        margin: 0.4rem 0 0 1.2rem;
        padding: 0;
        line-height: 1.55;
    }

    .guide-inline-link {
        color: #1d4ed8;
        font-weight: 700;
        text-decoration: underline;
    }

    .template-cards-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 290px), 1fr));
        gap: 1rem;
    }

    .template-spec-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-top: 3px solid #017a87;
        border-radius: 12px;
        padding: 1rem 1.1rem;
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }

    .template-spec-card.is-neraca {
        border-top-color: #c45824;
    }

    .template-card-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: wrap;
    }

    .template-modul-badge {
        font-size: 0.72rem;
        font-weight: 800;
        padding: 0.2rem 0.55rem;
        border-radius: 999px;
    }

    .template-modul-badge.badge-dist {
        background: #ecfeff;
        color: #0e7490;
    }

    .template-modul-badge.badge-ner {
        background: #fff7ed;
        color: #c2410c;
    }

    .template-sheet-pill {
        font-size: 0.74rem;
        color: #475569;
    }

    .template-card-title {
        margin: 0;
        font-size: 0.94rem;
        font-weight: 800;
        color: #0f172a;
    }

    .template-card-desc {
        margin: 0;
        font-size: 0.79rem;
        color: #475569;
        line-height: 1.45;
    }

    .template-cols-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0.6rem 0.75rem;
    }

    .template-cols-label {
        font-size: 0.72rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 0.3rem;
    }

    .template-cols-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }

    .template-cols-chips code {
        font-size: 0.71rem;
        background: #e0f2fe;
        color: #0c4a6e;
        padding: 0.14rem 0.42rem;
        border-radius: 5px;
        font-weight: 700;
    }

    .template-cols-chips code.chip-opt {
        background: #f1f5f9;
        color: #475569;
        font-weight: 600;
    }

    .template-card-footer {
        margin-top: auto;
        padding-top: 0.45rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.65rem;
        flex-wrap: wrap;
    }

    .template-endpoint-note {
        font-size: 0.73rem;
        font-weight: 600;
        color: #64748b;
    }

    .btn-download-template {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: #0f1e3d;
        color: #ffffff;
        font-size: 0.78rem;
        font-weight: 700;
        padding: 0.45rem 0.85rem;
        border-radius: 8px;
        text-decoration: none;
        transition: background 0.15s ease;
    }

    .btn-download-template:hover {
        background: #1d4ed8;
    }

    .dbf-schema-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 1rem;
    }

    .dbf-schema-btn {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 0.79rem;
        font-weight: 700;
        padding: 0.48rem 0.85rem;
        border-radius: 8px;
        cursor: pointer;
    }

    .dbf-schema-btn.active {
        background: #017a87;
        border-color: #017a87;
        color: #ffffff;
    }

    .dbf-schema-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem 1.75rem;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0.75rem 1rem;
        font-size: 0.8rem;
        color: #1e293b;
        margin-bottom: 0.75rem;
    }

    .dbf-schema-notes {
        margin: 0 0 0.85rem 1.2rem;
        padding: 0;
        font-size: 0.8rem;
        color: #334155;
        line-height: 1.5;
    }

    .dbf-guide-table-wrap {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow-x: auto;
        max-height: 440px;
    }

    .badge-col-req {
        display: inline-block;
        background: #fee2e2;
        color: #991b1b;
        font-size: 0.72rem;
        font-weight: 700;
        padding: 0.16rem 0.5rem;
        border-radius: 999px;
    }

    .badge-col-opt {
        display: inline-block;
        background: #f1f5f9;
        color: #475569;
        font-size: 0.72rem;
        font-weight: 600;
        padding: 0.16rem 0.5rem;
        border-radius: 999px;
    }
</style>
@endpush

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
    let activeFile = null;
    let previewDataCache = null;
    let activePreviewToken = null;
    let isSaveRunning = false;

    // DOM Elements
    const dropzoneContainer = document.getElementById('dropzoneContainer');
    const realFileInput = document.getElementById('realFileInput');
    const dropzoneInitial = document.getElementById('dropzoneInitial');
    const dropzoneSelected = document.getElementById('dropzoneSelected');
    const displayFileName = document.getElementById('displayFileName');
    const displayFileSize = document.getElementById('displayFileSize');
    const displayFileType = document.getElementById('displayFileType');
    const badgeFileExt = document.getElementById('badgeFileExt');
    const btnPeriksaBerkas = document.getElementById('btnPeriksaBerkas');

    // Drag and Drop Listeners
    ['dragenter', 'dragover'].forEach(eventName => {
        dropzoneContainer.addEventListener(eventName, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzoneContainer.classList.add('dragover');
        }, false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        dropzoneContainer.addEventListener(eventName, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzoneContainer.classList.remove('dragover');
        }, false);
    });

    dropzoneContainer.addEventListener('drop', (e) => {
        const dt = e.dataTransfer;
        const files = dt.files;
        if (files.length > 0) {
            handleFileSelect(files[0]);
        }
    });

    realFileInput.addEventListener('change', function(e) {
        if (this.files.length > 0) {
            handleFileSelect(this.files[0]);
        }
    });

    function handleFileSelect(file) {
        const ext = file.name.split('.').pop().toLowerCase();
        if (ext === 'xls') {
            showAlert('Format .xls Tidak Didukung', 'Format Excel .xls lama tidak didukung. Harap simpan ulang berkas menjadi .xlsx terlebih dahulu.', 'error');
            return;
        }
        if (!['dbf', 'xlsx'].includes(ext)) {
            showAlert('Format Berkas Tidak Didukung', 'Harap pilih berkas dengan format .dbf atau .xlsx.', 'error');
            return;
        }

        if (file.size > 52428800) { // 50MB
            showAlert('Ukuran Berkas Terlalu Besar', 'Batas maksimal ukuran berkas adalah 50 MB.', 'error');
            return;
        }

        activeFile = file;
        activePreviewToken = null;
        displayFileName.textContent = file.name;
        badgeFileExt.textContent = ext.toUpperCase();

        const sizeInMb = (file.size / (1024 * 1024)).toFixed(2);
        displayFileSize.textContent = sizeInMb > 0.05 ? `${sizeInMb} MB` : `${(file.size / 1024).toFixed(0)} KB`;
        displayFileType.textContent = ext === 'dbf' ? 'Format dBase III/IV DBF' : 'Lembar Kerja Excel';

        dropzoneInitial.style.display = 'none';
        dropzoneSelected.style.display = 'block';
        btnPeriksaBerkas.disabled = false;
        closeAlert();
    }

    function cancelSelectedFile() {
        activeFile = null;
        activePreviewToken = null;
        realFileInput.value = '';
        dropzoneInitial.style.display = 'block';
        dropzoneSelected.style.display = 'none';
        btnPeriksaBerkas.disabled = true;
    }

    function showAlert(title, message, type = 'error') {
        const box = document.getElementById('alertNotification');
        box.className = `alert-box alert-${type}`;
        document.getElementById('alertTitle').textContent = title;
        document.getElementById('alertMessage').textContent = message;
        box.style.display = 'flex';
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function closeAlert() {
        document.getElementById('alertNotification').style.display = 'none';
    }

    function updateStepperUI(stepNumber) {
        for (let i = 1; i <= 6; i++) {
            const node = document.getElementById(`step-node-${i}`);
            const line = document.getElementById(`step-line-${i}`);

            if (i < stepNumber) {
                node.className = 'stepper-step completed';
                if (line) line.className = 'stepper-line completed';
            } else if (i === stepNumber) {
                node.className = 'stepper-step active';
                if (line) line.className = 'stepper-line';
            } else {
                node.className = 'stepper-step';
                if (line) line.className = 'stepper-line';
            }
        }
    }

    // Eksekusi Pratinjau (Langkah 2 & 3 -> 4)
    async function executePreview() {
        if (!activeFile) {
            showAlert('Berkas Belum Dipilih', 'Silakan pilih berkas DBF atau Excel terlebih dahulu.', 'error');
            return;
        }

        const sumber = document.querySelector('input[name="sumber_data_final"]:checked')?.value || 'distribusi';
        const jenis = document.querySelector('input[name="jenis_data_final"]:checked')?.value || 'Ekspor';

        if (sumber !== 'distribusi' && /\.(xlsx|xls)$/i.test(activeFile.name || '')) {
            showAlert(
                'Format Excel Khusus Distribusi',
                'Unggahan file Excel umum di /upload-data hanya mendukung metodologi Distribusi. Untuk unggahan Excel resmi BRS (Olah Data BRS .xlsx) Neraca gunakan halaman /neraca/upload, sedangkan untuk DBF Neraca tetap pilih berkas .dbf di halaman ini.',
                'error'
            );
            return;
        }

        const btnPreview = document.getElementById('btnPeriksaBerkas');
        if (btnPreview) btnPreview.disabled = true;
        updateStepperUI(2);
        if (typeof window !== 'undefined' && window.SidatexUI?.showLoading) {
            window.SidatexUI.showLoading(
                'Memeriksa & Memvalidasi Berkas...',
                'Sedang membaca struktur berkas, memetakan Master HS & Wilayah, dan menghitung pratinjau BRS.'
            );
        }

        const formData = new FormData();
        formData.append('excel_file_final', activeFile);
        formData.append('jenis_data_final', jenis);
        formData.append('sumber_data_final', sumber);

        const parseJsonResponse = async (response) => {
            const contentType = (response.headers.get('content-type') || '').toLowerCase();
            if (response.status === 419) {
                throw new Error('Sesi atau token keamanan (CSRF) telah kedaluwarsa. Muat ulang halaman lalu ulangi.');
            }
            if (response.status === 401 || response.status === 403) {
                throw new Error('Sesi login tidak valid atau Anda tidak memiliki otorisasi (HTTP ' + response.status + ').');
            }
            if (response.status === 413) {
                throw new Error('Ukuran berkas melebihi batas unggahan server (HTTP 413).');
            }
            if (contentType.includes('application/json')) {
                const json = await response.json();
                if (!response.ok || !json.success) {
                    throw new Error(json.message || `Permintaan gagal diproses server (HTTP ${response.status}).`);
                }
                return json;
            }
            const rawText = await response.text();
            throw new Error(`Respons server bukan JSON (HTTP ${response.status}). ${rawText.slice(0, 140).replace(/<[^>]*>/g, ' ').trim()}`);
        };

        try {
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 180000);
            let result;
            try {
                const response = await fetch("{{ route('upload.preview', [], false) }}", {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData,
                    signal: controller.signal
                });
                result = await parseJsonResponse(response);
            } finally {
                clearTimeout(timeoutId);
            }

            // Simpan cache hasil pratinjau & token staging server
            previewDataCache = result;
            activePreviewToken = result.preview_token || null;

            document.getElementById('cardStageUpload').style.display = 'none';
            if (typeof window !== 'undefined' && window.SidatexUI?.hideLoading) {
                window.SidatexUI.hideLoading(true);
            }
            renderPreviewPanel(result);

        } catch (err) {
            if (typeof window !== 'undefined' && window.SidatexUI?.hideLoading) {
                window.SidatexUI.hideLoading(true);
            }
            document.getElementById('cardStageInspecting').style.display = 'none';
            document.getElementById('cardStageUpload').style.display = 'block';
            updateStepperUI(1);
            const isNetworkErr = err.name === 'TypeError' && /failed to fetch/i.test(err.message);
            const msg = err.name === 'AbortError'
                ? 'Proses pratinjau melebihi batas waktu (180 detik). Periksa ukuran berkas dan koneksi server.'
                : (isNetworkErr
                    ? 'Koneksi gagal atau berkas sedang dikunci oleh aplikasi lain (misalnya DBF Viewer / Excel). Tutup aplikasi tersebut, pastikan server berjalan, lalu coba lagi.'
                    : err.message);
            showAlert('Validasi Berkas Gagal', msg, 'error');
        } finally {
            if (typeof window !== 'undefined' && window.SidatexUI?.hideLoading) {
                window.SidatexUI.hideLoading(true);
            }
            if (btnPreview) btnPreview.disabled = false;
        }
    }

    function renderPreviewPanel(result) {
        document.getElementById('cardStageInspecting').style.display = 'none';
        document.getElementById('cardStagePreview').style.display = 'block';
        updateStepperUI(4);

        const d = result.data || result;
        const meta = result.data || {};
        const kpi = result.kpi || result.data || {};

        // Tags
        document.getElementById('badgePreviewSumber').textContent = (result.sumber_data || meta.sumber_data || 'Distribusi').toUpperCase();
        document.getElementById('badgePreviewJenis').textContent = (result.jenis_data || meta.jenis_transaksi || 'Ekspor').toUpperCase();
        document.getElementById('badgePreviewPeriode').textContent = `BULAN ${result.bulan || meta.bulan || '--'} / ${result.tahun || meta.tahun || '--'}`;

        // KPI
        const totalBaris = meta.total_baris ?? result.jumlah_baris ?? 0;
        const barisValid = meta.baris_valid ?? totalBaris;
        const barisInvalid = meta.baris_invalid ?? 0;

        document.getElementById('kpiTotalBaris').textContent = totalBaris.toLocaleString('id-ID');
        document.getElementById('kpiBarisValid').textContent = `${barisValid.toLocaleString('id-ID')} Valid`;
        document.getElementById('kpiBarisInvalid').textContent = `${barisInvalid.toLocaleString('id-ID')} Gagal`;

        const btnSimpanPreview = document.getElementById('btnSimpanDatabase');
        const hasPreviewErrors = (Number(barisInvalid) > 0 || Number(barisValid) <= 0 || result.status_validasi === 'ERROR');
        const hasDuplicateBatch = Boolean(meta.duplikasi_batch && meta.duplikasi_batch.exists);
        if (btnSimpanPreview) {
            btnSimpanPreview.disabled = hasPreviewErrors || hasDuplicateBatch;
            btnSimpanPreview.title = hasPreviewErrors
                ? 'Perbaiki seluruh baris berstatus ERROR sebelum menyimpan ke database.'
                : (hasDuplicateBatch ? `Periode ini sudah terdaftar pada Batch #${meta.duplikasi_batch.batch_id}.` : '');
        }
        if (hasPreviewErrors) {
            const firstErr = (Array.isArray(meta.errors) && meta.errors.length > 0 && meta.errors[0].alasan)
                ? ` Contoh: ${meta.errors[0].alasan}`
                : '';
            showAlert(
                'Ditemukan Baris Tidak Valid',
                `Terdapat ${Number(barisInvalid).toLocaleString('id-ID')} baris berstatus ERROR. Penyimpanan diblokir sampai seluruh data valid.${firstErr}`,
                'error'
            );
        } else if (hasDuplicateBatch) {
            showAlert(
                'Periode Data Sudah Terdaftar',
                `Periode data ini sudah memiliki batch aktif (#${meta.duplikasi_batch.batch_id}). Penyimpanan ganda diblokir untuk menjaga integritas periode.`,
                'error'
            );
        } else {
            closeAlert();
        }

        const formatDecimalId = (rawVal, minFrac = 2, maxFrac = 6) => {
            if (rawVal === null || rawVal === undefined || String(rawVal).trim() === '') {
                return null;
            }
            const str = String(rawVal).trim();
            const match = str.match(/^(-)?(\d+)(?:\.(\d+))?$/);
            if (!match) {
                const num = Number(str);
                if (!Number.isFinite(num)) return NaN;
                return num.toLocaleString('id-ID', { minimumFractionDigits: minFrac, maximumFractionDigits: maxFrac });
            }
            const sign = match[1] || '';
            const intFormatted = match[2].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            let frac = (match[3] || '').slice(0, maxFrac).replace(/0+$/, '');
            while (frac.length < minFrac) frac += '0';
            return `${sign}${intFormatted},${frac}`;
        };

        const escapeHtml = (val) => String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');

        const totalNilaiJuta = (meta.total_nilai_juta_usd !== undefined) ? meta.total_nilai_juta_usd : (result.total_nilai ?? 0);
        document.getElementById('kpiTotalNilai').textContent = `US$ ${Number(totalNilaiJuta).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2})} Juta`;
        const exactNilaiRaw = meta.total_nilai_usd_exact ?? meta.total_nilai_usd;
        const exactNilaiFormatted = formatDecimalId(exactNilaiRaw, 6, 6);
        document.getElementById('kpiTotalNilaiExact').textContent = exactNilaiFormatted ? `Exact: US$ ${exactNilaiFormatted}` : '';

        const totalBeratRibu = (meta.total_berat_ribu_ton !== undefined) ? meta.total_berat_ribu_ton : (result.total_berat ?? 0);
        document.getElementById('kpiTotalBerat').textContent = `${Number(totalBeratRibu).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2})} Ribu Ton`;
        const exactBeratRaw = meta.total_berat_kg_exact ?? meta.total_berat_kg;
        const exactBeratFormatted = formatDecimalId(exactBeratRaw, 6, 6);
        document.getElementById('kpiTotalBeratExact').textContent = exactBeratFormatted ? `Exact: ${exactBeratFormatted} Kg` : '';

        const nonMigasRaw = meta.non_migas_nilai_usd_exact ?? meta.non_migas_nilai_usd;
        const migasRaw = meta.migas_nilai_usd_exact ?? meta.migas_nilai_usd;
        const nonMigasJuta = (nonMigasRaw !== undefined && nonMigasRaw !== null) ? (Number(nonMigasRaw) / 1000000) : 0;
        const migasJuta = (migasRaw !== undefined && migasRaw !== null) ? (Number(migasRaw) / 1000000) : 0;
        document.getElementById('kpiNonMigas').textContent = `Non-Migas: US$ ${Number(nonMigasJuta).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2})} Juta`;
        document.getElementById('kpiMigas').textContent = `Migas: US$ ${Number(migasJuta).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2})} Juta`;

        // Banner Duplikasi
        if (meta.duplikasi_batch && meta.duplikasi_batch.exists) {
            document.getElementById('bannerDuplikasi').style.display = 'flex';
            document.getElementById('textDuplikasi').textContent = `Periode data ini sudah pernah tercatat pada sistem (Batch #${meta.duplikasi_batch.batch_id}). Data yang sudah ada tidak boleh ditimpa tanpa verifikasi.`;
        } else {
            document.getElementById('bannerDuplikasi').style.display = 'none';
        }

        // Banner Unmapped
        if (meta.unmapped && meta.unmapped.count > 0) {
            document.getElementById('bannerUnmapped').style.display = 'flex';
            document.getElementById('textUnmapped').textContent = `Terdapat ${meta.unmapped.count} kode HS yang belum terdaftar di Master HS resmi BPS. Kode dipertahankan dengan flag status unmapped sesuai aturan metodologi BPS.`;
        } else {
            document.getElementById('bannerUnmapped').style.display = 'none';
        }

        // Render Sample Table
        const tbody = document.getElementById('tbodyPreviewSample');
        tbody.innerHTML = '';

        const formatRowMetric = (rawVal, statusFlag, rawSourceVal, isCurrency) => {
            if (statusFlag === 'invalid') {
                const rawLabel = rawSourceVal !== undefined && rawSourceVal !== null ? escapeHtml(rawSourceVal) : 'tidak valid';
                return `<span style="color: #dc2626; font-weight: 600;" title="Gagal diproses (${rawLabel})">Format Tidak Valid</span>`;
            }
            if (statusFlag === 'null' || rawVal === null || rawVal === undefined || String(rawVal).trim() === '') {
                return `<span style="color: #94a3b8;" title="Nilai tidak tersedia / kosong (null)">&mdash;</span>`;
            }
            const formatted = formatDecimalId(rawVal, 2, 6);
            if (formatted === null || Number.isNaN(formatted)) {
                return `<span style="color: #dc2626; font-weight: 600;">Format Tidak Valid</span>`;
            }
            return isCurrency ? `$${formatted}` : formatted;
        };

        const sampleRows = meta.preview_sample || result.sample_rows || [];
        if (sampleRows.length > 0) {
            sampleRows.slice(0, 10).forEach((row, idx) => {
                const tr = document.createElement('tr');
                const hsCode = row.hs_code ?? row.hs ?? row.kd_hs ?? '—';
                const uraian = row.komoditas ?? row.uraian ?? row.hs_desc ?? row.commodity ?? 'Komoditas Perdagangan';
                const negara = row.negara ?? row.nama_negara ?? row.country ?? '—';
                const pelabuhan = row.pelabuhan ?? row.nama_pelabuhan ?? row.port ?? '—';
                const rawNilai = row.nilai_usd !== undefined ? row.nilai_usd : (row.fob ?? row.cif ?? row.nilai ?? row.total_nilai ?? null);
                const rawBerat = row.berat_kg !== undefined ? row.berat_kg : (row.netto ?? row.berat ?? row.total_berat ?? null);
                const nilaiHtml = formatRowMetric(rawNilai, row.nilai_status, row.nilai_raw, true);
                const beratHtml = formatRowMetric(rawBerat, row.berat_status, row.berat_raw, false);
                const isMapped = row.mapping_status ? (row.mapping_status === 'mapped') : (row.is_mapped !== false);
                const isRowError = row.status === 'ERROR';
                const statusBadge = isRowError
                    ? `<span class="badge-tag-red" style="font-size: 0.7rem; padding: 2px 6px;" title="${escapeHtml(row.pesan || '')}">ERROR</span>${row.pesan ? `<div style="font-size: 0.68rem; color: #b91c1c; margin-top: 2px; text-align: left; max-width: 220px; white-space: normal;">${escapeHtml(row.pesan)}</div>` : ''}`
                    : `<span class="${isMapped ? 'badge-tag-blue' : 'badge-tag-amber'}" style="font-size: 0.7rem; padding: 2px 6px;">${isMapped ? 'TERPETAKAN' : 'UNMAPPED'}</span>`;

                tr.innerHTML = `
                    <td style="text-align: center; color: #94a3b8;">${idx + 1}</td>
                    <td><strong>${escapeHtml(hsCode)}</strong></td>
                    <td style="max-width: 240px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="${escapeHtml(uraian)}">${escapeHtml(uraian)}</td>
                    <td>${escapeHtml(negara)}</td>
                    <td>${escapeHtml(pelabuhan)}</td>
                    <td style="text-align: right; font-weight: 600;">${nilaiHtml}</td>
                    <td style="text-align: right;">${beratHtml}</td>
                    <td style="text-align: center;">${statusBadge}</td>
                `;
                tbody.appendChild(tr);
            });
        } else {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: #94a3b8; padding: 1.5rem;">Pratinjau sampel baris tidak tersedia.</td></tr>';
        }
    }

    function backToUploadStage() {
        document.getElementById('cardStagePreview').style.display = 'none';
        document.getElementById('cardStageUpload').style.display = 'block';
        updateStepperUI(1);
    }

    function showConfirmSaveModal() {
        if (!previewDataCache) return;
        const meta = previewDataCache.data || previewDataCache;

        document.getElementById('modalConfirmFileName').textContent = activeFile ? activeFile.name : '-';
        document.getElementById('modalConfirmScope').textContent = `${(previewDataCache.sumber_data || meta.sumber_data || 'Distribusi').toUpperCase()} \u2022 ${(previewDataCache.jenis_data || meta.jenis_transaksi || 'Ekspor').toUpperCase()}`;
        document.getElementById('modalConfirmStatus').textContent = document.querySelector('input[name="status_final"]:checked')?.value || 'PRIVATE';
        document.getElementById('modalConfirmRows').textContent = `${(meta.total_baris || previewDataCache.jumlah_baris || 0).toLocaleString('id-ID')} Baris Transaksi`;

        document.getElementById('modalConfirmSave').style.display = 'flex';
    }

    function closeConfirmSaveModal() {
        document.getElementById('modalConfirmSave').style.display = 'none';
    }

    // Eksekusi Penyimpanan Final (Langkah 5 & 6)
    async function executeProcessSave() {
        if (isSaveRunning) {
            return;
        }
        if (!activePreviewToken && !activeFile) {
            showAlert('Berkas Belum Siap', 'Silakan pilih dan pratinjau berkas terlebih dahulu.', 'error');
            return;
        }

        isSaveRunning = true;
        closeConfirmSaveModal();

        const btnSimpan = document.getElementById('btnSimpanDatabase');
        const btnConfirm = document.getElementById('btnConfirmSaveSubmit');
        if (btnSimpan) btnSimpan.disabled = true;
        if (btnConfirm) btnConfirm.disabled = true;

        updateStepperUI(5);
        if (typeof window !== 'undefined' && window.SidatexUI?.showLoading) {
            window.SidatexUI.showLoading(
                'Menyimpan & Mengagregasi Data...',
                'Sistem sedang menyimpan transaksi secara atomik dan membangun Two-Tier Data Mart BRS.'
            );
        }

        const startTs = Date.now();
        const elapsedTimer = setInterval(() => {
            const sec = Math.floor((Date.now() - startTs) / 1000);
            const descEl = document.getElementById('sdxLoadingDesc');
            if (descEl) {
                descEl.textContent = `Menyimpan transaksi secara chunk dan membangun analytical mart BRS... (${sec} detik)`;
            }
        }, 1000);

        const sumber = document.querySelector('input[name="sumber_data_final"]:checked')?.value || 'distribusi';
        const jenis = document.querySelector('input[name="jenis_data_final"]:checked')?.value || 'Ekspor';
        const status = document.querySelector('input[name="status_final"]:checked')?.value || 'PRIVATE';

        const formData = new FormData();
        if (activePreviewToken) {
            formData.append('preview_token', activePreviewToken);
        } else if (activeFile) {
            formData.append('excel_file_final', activeFile);
        }
        formData.append('jenis_data_final', jenis);
        formData.append('sumber_data_final', sumber);
        formData.append('status_final', status);

        const renderSuccessResult = (resData, message) => {
            if (typeof window !== 'undefined' && window.SidatexUI?.hideLoading) {
                window.SidatexUI.hideLoading(true);
            }
            document.getElementById('cardStagePreview').style.display = 'none';
            document.getElementById('cardStageProcessing').style.display = 'none';
            document.getElementById('cardStageSuccess').style.display = 'block';
            updateStepperUI(6);
            activePreviewToken = null;

            document.getElementById('resBatchId').textContent = `Batch #${resData.batch_id || '--'}`;
            document.getElementById('resStatus').textContent = resData.status || status;
            document.getElementById('resTotalRows').textContent = `${(resData.total_transactions || 0).toLocaleString('id-ID')} Transaksi`;
            document.getElementById('resTotalNilai').textContent = `US$ ${Number(resData.total_nilai_juta_usd || 0).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2})} Juta`;
            document.getElementById('successSummaryText').textContent = message || 'Seluruh transaksi berhasil diverifikasi dan disimpan.';
        };

        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 180000);

        try {
            const response = await fetch("{{ route('upload.process', [], false) }}", {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData,
                signal: controller.signal
            });

            const contentType = (response.headers.get('content-type') || '').toLowerCase();
            if (response.status === 419) {
                throw new Error('Token sesi (CSRF) telah kedaluwarsa (HTTP 419). Muat ulang halaman sebelum menyimpan ulang.');
            }
            if (response.status === 401 || response.status === 403) {
                throw new Error('Sesi login tidak valid atau akses ditolak (HTTP ' + response.status + ').');
            }
            if (response.status === 413) {
                throw new Error('Ukuran payload melebihi batas unggahan server (HTTP 413).');
            }
            if (!contentType.includes('application/json')) {
                const rawText = await response.text();
                throw new Error(`Server mengembalikan respons non-JSON (HTTP ${response.status}). ${rawText.slice(0, 140).replace(/<[^>]*>/g, ' ').trim()}`);
            }

            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || `Gagal menyimpan dan memproses berkas ke basis data (HTTP ${response.status}).`);
            }

            renderSuccessResult(result.data || {}, result.message);

        } catch (err) {
            const isNetworkDrop = err.name === 'AbortError' || (err.name === 'TypeError' && /failed to fetch|networkerror/i.test(err.message));

            // Jika koneksi terputus di tengah proses, cek status batch riil di backend agar tidak terjadi penyimpanan ganda
            if (isNetworkDrop && previewDataCache) {
                const meta = previewDataCache.data || previewDataCache;
                const tahunCheck = previewDataCache.tahun || meta.tahun;
                const bulanCheck = previewDataCache.bulan || meta.bulan;

                if (tahunCheck && bulanCheck) {
                    try {
                        const statusUrl = `{{ route('upload.check-status', [], false) }}?sumber_data=${encodeURIComponent(sumber)}&jenis_data=${encodeURIComponent(jenis)}&tahun=${encodeURIComponent(tahunCheck)}&bulan=${encodeURIComponent(bulanCheck)}`;
                        const checkRes = await fetch(statusUrl, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                        });
                        if (checkRes.ok) {
                            const checkJson = await checkRes.json();
                            if (checkJson.exists) {
                                renderSuccessResult(
                                    checkJson,
                                    `Koneksi sempat terputus, namun verifikasi server memastikan Batch #${checkJson.batch_id} (${checkJson.total_transactions.toLocaleString('id-ID')} transaksi, status ${checkJson.status}) sudah tersimpan aman tanpa duplikasi.`
                                );
                                return;
                            }
                        }
                    } catch (_) {
                        // Lanjut tampilkan pesan diagnostik di bawah
                    }
                }
            }

            document.getElementById('cardStageProcessing').style.display = 'none';
            document.getElementById('cardStagePreview').style.display = 'block';
            updateStepperUI(4);

            const friendlyMsg = err.name === 'AbortError'
                ? 'Permintaan penyimpanan melebihi batas waktu 180 detik. Periksa menu Manajemen Data terlebih dahulu sebelum mencoba ulang.'
                : (isNetworkDrop
                    ? 'Koneksi ke server terputus (Failed to fetch) atau berkas dikunci aplikasi lain (mis. DBF Viewer). Server belum mengonfirmasi penyimpanan; tutup berkas di aplikasi lain dan periksa Manajemen Data sebelum mengulang.'
                    : err.message);

            showAlert('Penyimpanan Data Gagal', friendlyMsg, 'error');
        } finally {
            clearTimeout(timeoutId);
            clearInterval(elapsedTimer);
            if (typeof window !== 'undefined' && window.SidatexUI?.hideLoading) {
                window.SidatexUI.hideLoading(true);
            }
            isSaveRunning = false;
            if (btnSimpan) btnSimpan.disabled = false;
            if (btnConfirm) btnConfirm.disabled = false;
        }
    }

    function resetToNewUpload() {
        cancelSelectedFile();
        previewDataCache = null;
        activePreviewToken = null;
        document.getElementById('cardStageSuccess').style.display = 'none';
        document.getElementById('cardStageUpload').style.display = 'block';
        updateStepperUI(1);
    }

    if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('btnUploadCloseAlert')?.addEventListener('click', closeAlert);

            document.querySelectorAll('[data-action="trigger-file-input"]').forEach(btn => {
                btn.addEventListener('click', function() {
                    realFileInput?.click();
                });
            });

            document.getElementById('btnCancelSelectedFile')?.addEventListener('click', cancelSelectedFile);
            btnPeriksaBerkas?.addEventListener('click', executePreview);
            document.getElementById('btnBackToUploadStage')?.addEventListener('click', backToUploadStage);
            document.getElementById('btnSimpanDatabase')?.addEventListener('click', showConfirmSaveModal);
            document.getElementById('btnResetToNewUpload')?.addEventListener('click', resetToNewUpload);

            document.querySelectorAll('[data-action="close-confirm-save-modal"]').forEach(btn => {
                btn.addEventListener('click', closeConfirmSaveModal);
            });
            document.getElementById('btnConfirmSaveSubmit')?.addEventListener('click', executeProcessSave);

            // Switcher tab Panduan Template Excel vs Struktur DBF (CSP-safe)
            const guideTabBtns = document.querySelectorAll('[data-guide-tab]');
            guideTabBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    const targetTab = this.dataset.guideTab;
                    guideTabBtns.forEach(b => {
                        const isActive = b === this;
                        b.classList.toggle('active', isActive);
                        b.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    });
                    const excelPanel = document.getElementById('guidePanelExcel');
                    const dbfPanel = document.getElementById('guidePanelDbf');
                    if (excelPanel) excelPanel.style.display = targetTab === 'excel' ? 'block' : 'none';
                    if (dbfPanel) dbfPanel.style.display = targetTab === 'dbf' ? 'block' : 'none';
                });
            });

            // Switcher sub-tab Skema 4 Jenis DBF
            const dbfSchemaBtns = document.querySelectorAll('[data-dbf-schema]');
            dbfSchemaBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    const targetSchema = this.dataset.dbfSchema;
                    dbfSchemaBtns.forEach(b => b.classList.toggle('active', b === this));
                    document.querySelectorAll('.dbf-schema-panel').forEach(panel => {
                        panel.style.display = panel.id === `dbfSchemaPanel_${targetSchema}` ? 'block' : 'none';
                    });
                });
            });
        });
    }
</script>
@endpush
@endsection
