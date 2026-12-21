@extends('layouts.app')

@section('title', 'Analisis Perdagangan | SIDATEX BPS Riau')
@section('page_breadcrumb', 'Analisis & Eksplorasi')
@section('page_title', 'Analisis Perdagangan Luar Negeri')
@section('page_context', 'Struktur Komoditas, Mitra & Pelabuhan')

@push('styles')
<style>
    .analisis-wrapper {
        min-height: calc(100vh - 80px);
        font-family: inherit;
    }
    .page-heading {
        background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        padding: 1.35rem 1.75rem;
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(15, 30, 61, 0.04);
        margin-bottom: 1.25rem;
        border: 1px solid #e2e8f0;
        border-top: 3px solid #1d4ed8;
    }
    .page-heading h1 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.42rem;
        font-weight: 800;
        color: #0f1e3d;
        margin: 0.2rem 0 0 0;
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
    .filter-bar {
        display: flex;
        align-items: center;
        gap: 0.9rem;
        background: #ffffff;
        padding: 0.95rem 1.35rem;
        border-radius: 14px;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        border: 1px solid #e2e8f0;
        margin-bottom: 1.35rem;
        flex-wrap: wrap;
    }
    .filter-select {
        padding: 0.48rem 0.9rem;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 600;
        color: #1e293b;
        background: #f8fafc;
        outline: none;
    }
    .filter-select:focus {
        border-color: #1d4ed8;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.14);
    }
    .btn-filter {
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        color: white;
        border: none;
        padding: 0.52rem 1.25rem;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 2px 6px rgba(29, 78, 216, 0.22);
        transition: all 0.15s ease;
    }
    .btn-filter:hover { background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%); transform: translateY(-1px); }
    
    .grid-2 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
        gap: 1.25rem;
        margin-bottom: 1.25rem;
    }
    .chart-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 8px rgba(15, 30, 61, 0.04);
        padding: 1.35rem 1.5rem;
        min-width: 0;
    }
    .chart-card h2 {
        font-family: var(--sdx-font-display, 'Roboto', sans-serif);
        font-size: 1.05rem;
        font-weight: 800;
        color: #0f1e3d;
        margin: 0 0 0.2rem;
    }
    .chart-card p {
        font-size: 0.8rem;
        color: #64748b;
        margin: 0 0 1rem;
    }
    .analisis-chart-wrap {
        position: relative;
        height: 250px;
        margin-bottom: 1rem;
    }
    .item-list {
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .item-row {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        background: #f8fafc;
        padding: 0.6rem 0.85rem;
        border-radius: 8px;
        border: 1px solid #f1f5f9;
        transition: background 0.15s ease;
    }
    .item-row:hover {
        background: #ffffff;
        box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
    .item-header {
        display: flex;
        justify-content: space-between;
        font-size: 0.82rem;
    }
    .item-title { font-weight: 600; color: #1e293b; }
    .item-val { font-weight: 700; color: #0284c7; }
    .progress-bar-bg {
        width: 100%;
        height: 6px;
        background: #e2e8f0;
        border-radius: 3px;
        overflow: hidden;
    }
    .progress-bar-fill {
        height: 100%;
        background: #0284c7;
        border-radius: 3px;
    }
</style>
@endpush

@section('content')
    <section class="page-heading">
        <span class="eyebrow">BPS PROVINSI RIAU</span>
        <h1>Analisis Perdagangan Luar Negeri</h1>
        <p>Struktur komoditas unggulan, negara tujuan/asal utama, dan kinerja pelabuhan Provinsi Riau.</p>
    </section>

    <!-- Controls -->
    <div class="filter-bar">
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <label for="analisisTahun" style="font-size: 0.85rem; font-weight: 600; color: #475569;">Tahun:</label>
            <select id="analisisTahun" class="filter-select">
                <option value="ALL" {{ (string) $selectedYear === 'ALL' ? 'selected' : '' }}>Semua Tahun</option>
                @foreach($availableYears as $y)
                    <option value="{{ $y }}" {{ (string) $selectedYear === (string) $y ? 'selected' : '' }}>{{ $y }}</option>
                @endforeach
            </select>
        </div>

        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <label for="analisisJenis" style="font-size: 0.85rem; font-weight: 600; color: #475569;">Jenis:</label>
            <select id="analisisJenis" class="filter-select">
                <option value="Ekspor" {{ ($selectedJenis == 'Ekspor') ? 'selected' : '' }}>Ekspor</option>
                <option value="Impor" {{ ($selectedJenis == 'Impor') ? 'selected' : '' }}>Impor</option>
            </select>
        </div>

        <button type="button" id="btnRefreshAnalisis" class="btn-filter">Perbarui Analisis</button>
    </div>

    <div class="grid-2">
        <!-- Top Komoditas -->
        <div class="chart-card">
            <h2>Top 10 Komoditas Unggulan</h2>
            <p>Berdasarkan Golongan HS 2 Digit dan Pangsa Nilai FOB</p>
            <div class="analisis-chart-wrap">
                <canvas id="chartAnalisisKomoditas"></canvas>
            </div>
            <div class="item-list" id="listKomoditas">
                <div style="color: #64748b; font-size: 0.85rem;">Memuat data komoditas...</div>
            </div>
        </div>

        <!-- Top Negara -->
        <div class="chart-card">
            <h2>Top 10 Negara Mitra Dagang</h2>
            <p>Negara tujuan/asal utama perdagangan luar negeri Riau</p>
            <div class="analisis-chart-wrap">
                <canvas id="chartAnalisisNegara"></canvas>
            </div>
            <div class="item-list" id="listNegara">
                <div style="color: #64748b; font-size: 0.85rem;">Memuat data negara...</div>
            </div>
        </div>
    </div>

    <!-- Pelabuhan -->
    <div class="chart-card" style="margin-bottom: 2rem;">
        <h2>Peran Pelabuhan Muat / Bongkar</h2>
        <p>Kontribusi arus logistik perdagangan ekspor-impor Provinsi Riau</p>
        <div class="analisis-chart-wrap" style="height: 240px;">
            <canvas id="chartAnalisisPelabuhan"></canvas>
        </div>
        <div class="item-list" id="listPelabuhan">
            <div style="color: #64748b; font-size: 0.85rem;">Memuat data pelabuhan...</div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous" referrerpolicy="no-referrer" nonce="{{ $cspNonce ?? '' }}"></script>
<script nonce="{{ $cspNonce ?? '' }}">
document.addEventListener('DOMContentLoaded', function () {
    function escapeHtml(text) {
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text ?? '').replace(/[&<>"']/g, m => map[m]);
    }
    if (typeof Chart !== 'undefined' && Chart.defaults?.font) {
        Chart.defaults.font.family = "'Open Sans', sans-serif";
    }
    const selTahun = document.getElementById('analisisTahun');
    const selJenis = document.getElementById('analisisJenis');
    const btnRefresh = document.getElementById('btnRefreshAnalisis');
    const yearsByJenis = @json($yearsByJenis ?? ['Ekspor' => $availableYears, 'Impor' => $availableYears]);
    const analisisCharts = {};

    function syncAnalisisYearOptions() {
        if (!selTahun || !selJenis) return;
        const jenis = selJenis.value || 'Ekspor';
        const list = Array.isArray(yearsByJenis[jenis]) ? yearsByJenis[jenis] : [];
        const prev = selTahun.value;

        selTahun.innerHTML = '';
        const allOpt = document.createElement('option');
        allOpt.value = 'ALL';
        allOpt.textContent = 'Semua Tahun';
        selTahun.appendChild(allOpt);

        const yearStrings = list.map(y => String(y));
        list.forEach(y => {
            const opt = document.createElement('option');
            opt.value = String(y);
            opt.textContent = String(y);
            selTahun.appendChild(opt);
        });

        if (prev === 'ALL' || yearStrings.includes(String(prev))) {
            selTahun.value = String(prev);
        } else if (yearStrings.length > 0) {
            selTahun.value = yearStrings[0];
        } else {
            selTahun.value = 'ALL';
        }
    }

    function renderMiniChart(canvasId, items, labelFn, valueFn, colorHex) {
        const ctx = document.getElementById(canvasId);
        if (!ctx || typeof Chart === 'undefined') return;
        if (analisisCharts[canvasId]) {
            analisisCharts[canvasId].destroy();
        }
        const slice = (items || []).slice(0, 8);
        analisisCharts[canvasId] = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: slice.map(i => {
                    const text = labelFn(i) || '—';
                    return text.length > 26 ? text.slice(0, 24) + '…' : text;
                }),
                datasets: [{
                    data: slice.map(i => Number(valueFn(i) || 0)),
                    backgroundColor: colorHex + 'cc',
                    borderColor: colorHex,
                    borderWidth: 1,
                    borderRadius: 6,
                    barThickness: 18
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(15, 30, 61, 0.94)',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: c => ` US$ ${Number(c.raw || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })} Juta`
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { color: '#f1f5f9' },
                        ticks: { font: { size: 11 }, callback: v => `${v} Jt` }
                    },
                    y: {
                        grid: { display: false },
                        ticks: { font: { size: 11, weight: '600' }, color: '#334155' }
                    }
                }
            }
        });
    }

    function loadAnalisis() {
        const tahun = selTahun.value;
        const jenis = selJenis.value;

        window.SidatexUI?.showLoading('Memuat Analisis Perdagangan...', 'Mengambil peringkat komoditas, negara mitra, dan pelabuhan.');
        fetch(`{{ route('analisis-perdagangan.data') }}?tahun=${tahun}&jenis=${jenis}`)
            .then(res => res.json())
            .then(res => {
                if (!res.success) return;

                renderMiniChart('chartAnalisisKomoditas', res.top_komoditas, i => `HS ${i.hs2} - ${i.komoditas}`, i => i.total_fob_juta, '#1d4ed8');
                renderMiniChart('chartAnalisisNegara', res.top_negara, i => `${i.kode_negara} - ${i.negara}`, i => i.total_fob_juta, '#059669');
                renderMiniChart('chartAnalisisPelabuhan', res.top_pelabuhan, i => i.pelabuhan, i => i.total_fob_juta, '#0891b2');

                // Render Komoditas
                const listKom = document.getElementById('listKomoditas');
                listKom.innerHTML = '';
                if (res.top_komoditas.length === 0) {
                    listKom.innerHTML = '<div style="color: #64748b; font-size: 0.85rem;">Tidak ada transaksi tersedia untuk periode ini.</div>';
                } else {
                    res.top_komoditas.forEach(item => {
                        listKom.innerHTML += `
                            <div class="item-row">
                                <div class="item-header">
                                    <span class="item-title">HS ${escapeHtml(item.hs2)} - ${escapeHtml(item.komoditas)}</span>
                                    <span class="item-val">US$ ${item.total_fob_juta.toLocaleString('id-ID')} Jt (${item.share_persen}%)</span>
                                </div>
                                <div class="progress-bar-bg">
                                    <div class="progress-bar-fill" style="width: ${item.share_persen}%;"></div>
                                </div>
                            </div>
                        `;
                    });
                }

                // Render Negara
                const listNeg = document.getElementById('listNegara');
                listNeg.innerHTML = '';
                if (res.top_negara.length === 0) {
                    listNeg.innerHTML = '<div style="color: #64748b; font-size: 0.85rem;">Tidak ada transaksi tersedia untuk periode ini.</div>';
                } else {
                    res.top_negara.forEach(item => {
                        listNeg.innerHTML += `
                            <div class="item-row">
                                <div class="item-header">
                                    <span class="item-title">${escapeHtml(item.kode_negara)} - ${escapeHtml(item.negara)}</span>
                                    <span class="item-val">US$ ${item.total_fob_juta.toLocaleString('id-ID')} Jt (${item.share_persen}%)</span>
                                </div>
                                <div class="progress-bar-bg">
                                    <div class="progress-bar-fill" style="width: ${item.share_persen}%; background: #16a34a;"></div>
                                </div>
                            </div>
                        `;
                    });
                }

                // Render Pelabuhan
                const listPel = document.getElementById('listPelabuhan');
                listPel.innerHTML = '';
                if (res.top_pelabuhan.length === 0) {
                    listPel.innerHTML = '<div style="color: #64748b; font-size: 0.85rem;">Tidak ada transaksi tersedia untuk periode ini.</div>';
                } else {
                    res.top_pelabuhan.forEach(item => {
                        listPel.innerHTML += `
                            <div class="item-row">
                                <div class="item-header">
                                    <span class="item-title">${escapeHtml(item.pelabuhan)}</span>
                                    <span class="item-val">US$ ${item.total_fob_juta.toLocaleString('id-ID')} Jt (${item.share_persen}%)</span>
                                </div>
                                <div class="progress-bar-bg">
                                    <div class="progress-bar-fill" style="width: ${item.share_persen}%; background: #ea580c;"></div>
                                </div>
                            </div>
                        `;
                    });
                }
            })
            .catch(err => {
                console.error(err);
                window.SidatexUI?.toast('Gagal memuat data analisis perdagangan.', 'error');
            })
            .finally(() => {
                window.SidatexUI?.hideLoading(true);
            });
    }

    selJenis.addEventListener('change', function () {
        syncAnalisisYearOptions();
        loadAnalisis();
    });
    selTahun.addEventListener('change', loadAnalisis);
    btnRefresh.addEventListener('click', loadAnalisis);
    loadAnalisis();
});
</script>
@endpush
