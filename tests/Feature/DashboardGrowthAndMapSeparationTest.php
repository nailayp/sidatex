<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StatisticsCalculationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DashboardGrowthAndMapSeparationTest extends TestCase
{
    /** @var int[] */
    private array $createdBatchIds = [];

    /** @var int[] */
    private array $createdUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if ($activeDriver !== 'sqlite' || $activeDb !== ':memory:') {
            $this->fail("UNSAFE TEST DATABASE: {$activeDriver} / {$activeDb}");
        }
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdBatchIds)) {
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('neraca_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
        }
        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }

        parent::tearDown();
    }

    private function getOrCreateAdmin(): User
    {
        $existing = User::where('role_id', 1)->first();
        if ($existing) {
            return $existing;
        }

        $username = 'growth_admin_' . uniqid();
        $id = DB::table('users')->insertGetId([
            'name' => 'Admin Audit Growth',
            'username' => $username,
            'email' => "{$username}@sidatex.test",
            'password' => Hash::make('TestPass123!'),
            'role_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = (int) $id;

        return User::findOrFail($id);
    }

    private function seedTx(
        string $sourceType,
        string $jenis,
        int $tahun,
        int $bulan,
        string $nilai,
        string $berat,
        ?int $kabkotaId = null,
        bool $syncMart = true,
        int $negaraOffset = 0
    ): int {
        $hs = DB::table('master_hs')->where('hs2', '!=', '27')->first() ?? DB::table('master_hs')->first();
        $negara = DB::table('master_negara')->offset($negaraOffset)->first() ?? DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();
        $now = now();

        $tahunCode = sprintf('%04d', $tahun);
        $bulanCode = sprintf('%02d', $bulan);

        $batchId = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => "gm_{$sourceType}_{$jenis}_{$tahunCode}_{$bulanCode}_" . uniqid() . '.DBF',
            'jenis_data' => $jenis,
            'periode_tahun' => $tahunCode,
            'periode_bulan' => $bulanCode,
            'tipe_sumber' => $sourceType,
            'ukuran_file' => '0.10',
            'status' => 'RILIS',
            'uploaded_by' => 1,
            'uploaded_at' => $now,
            'released_by' => 1,
            'released_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdBatchIds[] = $batchId;

        $txTable = ($sourceType === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
        $row = [
            'batch_id' => $batchId,
            'hs_id' => $hs?->hs_id,
            'negara_id' => $negara?->negara_id,
            'provinsi_id' => 4,
            'kabkota_id' => $kabkotaId,
            'pelabuhan_id' => $pelabuhan?->pelabuhan_id,
            'jenis_transaksi' => $jenis,
            'tipe_sumber' => $sourceType,
            'bulan' => $bulanCode,
            'tahun' => $tahunCode,
            'berat' => $berat,
            'nilai' => $nilai,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if ($sourceType === 'distribusi') {
            $row['provorig'] = '1473';
        } else {
            $row['hs_code_raw'] = $hs?->hs_code ?? '15111000';
            $row['mapping_status'] = $hs ? 'mapped' : 'unmapped';
        }
        DB::table($txTable)->insert($row);

        if ($syncMart) {
            DB::table('monthly_trade_summaries')->insert([
                'batch_id' => $batchId,
                'status_visibilitas' => 'RILIS',
                'tipe_sumber' => $sourceType,
                'jenis_transaksi' => $jenis,
                'tahun' => $tahunCode,
                'bulan' => $bulanCode,
                'hs_id' => $hs?->hs_id,
                'hs2' => $hs?->hs2,
                'mapping_status' => $hs ? 'mapped' : 'unmapped',
                'is_migas' => 0,
                'sektor' => $hs?->sektor ?? 'INDUSTRI PENGOLAHAN',
                'bec_category' => $hs?->bec_desc,
                'provorig_key' => $sourceType === 'neraca' ? '' : '1473',
                'negara_id' => $negara?->negara_id,
                'provinsi_id' => 4,
                'pelabuhan_id' => $pelabuhan?->pelabuhan_id,
                'pelabuhan_key' => $pelabuhan?->pelabuhan_id ?? 0,
                'total_nilai' => $nilai,
                'total_berat' => $berat,
                'jumlah_transaksi' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $batchId;
    }

    public function test_statistics_service_computes_qtoq_volume_ctoc_volume_and_handles_zero_or_incomplete(): void
    {
        // Tahun terisolasi 2088-2089:
        // Q1 2088 (Jan-Mar): Nilai = 100 each (300), Berat = 1000 each (3000)
        // Q2 2088 (Apr-Jun): Nilai = 200 each (600), Berat = 500 each (1500)
        // Q1 2089 (Jan-Mar): Nilai = 150 each (450 -> +50% YoY/CtoC), Berat = 2000 each (6000 -> +100% YoY/CtoC)
        // Q2 2089 (Apr-Jun): Nilai = 300 each (900 -> QtoQ +100% vs Q1 450, YoY +50%), Berat = 1000 each (3000 -> QtoQ -50% vs Q1 6000, YoY +100%)
        // Q3 2089 (Jul only): Parsial (1 bulan -> QtoQ nilai & volume WAJIB null)
        foreach ([1, 2, 3] as $m) {
            $this->seedTx('distribusi', 'Ekspor', 2088, $m, '100.000000', '1000.000000', 12);
            $this->seedTx('distribusi', 'Ekspor', 2089, $m, '150.000000', '2000.000000', 12);
        }
        foreach ([4, 5, 6] as $m) {
            $this->seedTx('distribusi', 'Ekspor', 2088, $m, '200.000000', '500.000000', 12);
            $this->seedTx('distribusi', 'Ekspor', 2089, $m, '300.000000', '1000.000000', 12);
        }

        /** @var StatisticsCalculationService $svc */
        $svc = app(StatisticsCalculationService::class);
        $fullQ2 = $svc->getOfficialDashboardMetrics(2089, 'Ekspor', 'distribusi', ['RILIS']);

        // Pastikan Nilai tidak berubah & berbeda dari Volume
        $this->assertEquals(0.0, $fullQ2['mtom']); // Jun 300 vs Mei 300
        $this->assertEquals(100.0, $fullQ2['qtoq']); // Q2 900 vs Q1 450
        $this->assertEquals(50.0, $fullQ2['yony']); // Jun 300 vs Jun 200
        $this->assertEquals(50.0, $fullQ2['ctoc']); // Jan-Jun 1350 vs Jan-Jun 900

        // Verifikasi indikator Volume resmi BPS
        $this->assertEquals(0.0, $fullQ2['mtom_volume']); // Jun 1000 vs Mei 1000
        $this->assertEquals(-50.0, $fullQ2['qtoq_volume']); // Q2 3000 vs Q1 6000
        $this->assertEquals(100.0, $fullQ2['yony_volume']); // Jun 1000 vs Jun 500
        // CtoC Volume: Jan-Jun 2089 = 9000 vs Jan-Jun 2088 = 4500 -> +100.0%
        $this->assertEquals(100.0, $fullQ2['ctoc_volume']);

        // Tambah Juli 2089 saja -> Q3 tidak lengkap (hanya 1 dari 3 bulan) -> qtoq & qtoq_volume WAJIB null
        // Sekaligus Juli 2088 belum tersedia -> C-to-C Jan-Jul 2089 vs 2088 wajib null (Phase 7.2)
        $this->seedTx('distribusi', 'Ekspor', 2089, 7, '400.000000', '500.000000', 12);
        $partialQ3 = $svc->getOfficialDashboardMetrics(2089, 'Ekspor', 'distribusi', ['RILIS']);
        $this->assertNull($partialQ3['qtoq']);
        $this->assertNull($partialQ3['qtoq_volume']);
        $this->assertNull($partialQ3['ctoc']);
        $this->assertNull($partialQ3['ctoc_volume']);
        $this->assertStringContainsString('periode pembanding belum lengkap', (string) ($partialQ3['ctoc_reason'] ?? ''));

        // Penyebut volume = 0.000000 -> wajib mengembalikan null (bukan 0% dan bukan DivisionByZeroError)
        $this->seedTx('distribusi', 'Impor', 2088, 1, '100.000000', '0.000000', 12);
        $this->seedTx('distribusi', 'Impor', 2089, 1, '150.000000', '500.000000', 12);
        $zeroDenom = $svc->getOfficialDashboardMetrics(2089, 'Impor', 'distribusi', ['RILIS']);
        $this->assertEquals(50.0, $zeroDenom['yony']);
        $this->assertNull($zeroDenom['yony_volume']);
        $this->assertNull($zeroDenom['ctoc_volume']);
    }

    public function test_dashboard_data_supports_all_modes_and_kabkota_provinsi_filters_for_nilai_and_volume(): void
    {
        $admin = $this->getOrCreateAdmin();

        // Neraca Ekspor tahun 2086-2087 dengan 2 Kab/Kota terpisah:
        // Kabkota #12 (Kota Dumai):
        //   2086 Q4 (10-12): Nilai=100, Berat=100 each (300 total)
        //   2087 Q1 (01-03): Nilai=200 each (600 -> +100% QtoQ vs Q4 2086), Berat=50 each (150 -> -50% QtoQ vs Q4 2086)
        //   2086 Q1 (01-03): Nilai=150 each (450), Berat=200 each (600)
        //     => Q1 2087 YoY/CtoC: Nilai +33.33% (600/450), Volume -75.0% (150/600)
        //   2087 Apr (04): Nilai=400 (+100% MoM vs Mar 200), Berat=25 (-50% MoM vs Mar 50)
        //     => Apr 2086 kosong -> CtoC Jan-Apr 2087 vs Jan-Apr 2086 wajib null (Phase 7.2)
        // Kabkota #4 (Pelalawan) diberi angka jauh lebih besar agar filter kabkota_id=12 terbukti mengisolasi hasil!
        foreach ([10, 11, 12] as $m) {
            $this->seedTx('neraca', 'Ekspor', 2086, $m, '100.000000', '100.000000', 12);
        }
        foreach ([1, 2, 3] as $m) {
            $this->seedTx('neraca', 'Ekspor', 2086, $m, '150.000000', '200.000000', 12, true, 0);
            $this->seedTx('neraca', 'Ekspor', 2087, $m, '200.000000', '50.000000', 12, true, 0);
            $this->seedTx('neraca', 'Ekspor', 2086, $m, '5000.000000', '5000.000000', 4, true, 1);
            $this->seedTx('neraca', 'Ekspor', 2087, $m, '5000.000000', '5000.000000', 4, true, 1);
        }
        $this->seedTx('neraca', 'Ekspor', 2087, 4, '400.000000', '25.000000', 12);

        // 1. Mode Bulanan terfilter kabkota_id=12 & provinsi_id=4 pada Maret 2087 (Rollover Q1 vs Q4 2086!)
        $resBulanMar = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2087',
            'bulan' => '3',
            'periode_mode' => 'bulanan',
            'kabkota_id' => '12',
            'provinsi_id' => '4',
        ]));
        $resBulanMar->assertStatus(200);
        $this->assertEquals(0.0, $resBulanMar->json('summary.mtom'));
        $this->assertEquals(0.0, $resBulanMar->json('summary.mtom_volume'));
        $this->assertEquals(100.0, $resBulanMar->json('summary.qtoq'));
        $this->assertEquals(-50.0, $resBulanMar->json('summary.qtoq_volume'));
        $this->assertEquals(33.33, $resBulanMar->json('summary.yony'));
        $this->assertEquals(-75.0, $resBulanMar->json('summary.yony_volume'));
        $this->assertEquals(33.33, $resBulanMar->json('summary.ctoc'));
        $this->assertEquals(-75.0, $resBulanMar->json('summary.ctoc_volume'));
        $this->assertEquals('Kota Dumai', $resBulanMar->json('kabkota_distribusi.0.kabkota'));

        // 2. Mode Bulanan April 2087 kabkota_id=12
        $resBulanApr = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2087',
            'bulan' => '4',
            'periode_mode' => 'bulanan',
            'kabkota_id' => '12',
        ]));
        $resBulanApr->assertStatus(200);
        $this->assertEquals(100.0, $resBulanApr->json('summary.mtom'));
        $this->assertEquals(-50.0, $resBulanApr->json('summary.mtom_volume'));
        $this->assertNull($resBulanApr->json('summary.ctoc'), 'Apr 2086 kosong -> CtoC Nilai wajib null.');
        $this->assertNull($resBulanApr->json('summary.ctoc_volume'), 'Apr 2086 kosong -> CtoC Volume wajib null.');
        $this->assertNull($resBulanApr->json('summary.qtoq_volume'), 'Q2 tidak lengkap (hanya Apr) wajib null.');

        // 3. Mode Triwulanan (Q1 2087 terfilter kabkota_id=12)
        $resTw = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2087',
            'triwulan' => 'Tw-I',
            'periode_mode' => 'triwulanan',
            'kabkota_id' => '12',
        ]));
        $resTw->assertStatus(200);
        $this->assertNull($resTw->json('summary.mtom'));
        $this->assertNull($resTw->json('summary.mtom_volume'));
        $this->assertNull($resTw->json('summary.ctoc'));
        $this->assertNull($resTw->json('summary.ctoc_volume'));
        $this->assertEquals(100.0, $resTw->json('summary.qtoq'));
        $this->assertEquals(-50.0, $resTw->json('summary.qtoq_volume'));
        $this->assertEquals(33.33, $resTw->json('quarterly_yoy.0.fob_yoy'));
        $this->assertEquals(-75.0, $resTw->json('quarterly_yoy.0.volume_yoy'));

        // 4. Mode Tahunan (2087 terfilter kabkota_id=12 -> matched months Jan-Mar)
        $resTahun = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'tahun' => '2087',
            'periode_mode' => 'tahunan',
            'kabkota_id' => '12',
        ]));
        $resTahun->assertStatus(200);
        $this->assertEquals(33.33, $resTahun->json('period_analysis.annual_yoy.fob_yoy'));
        $this->assertEquals(-75.0, $resTahun->json('period_analysis.annual_yoy.volume_yoy'));
        $this->assertEquals(33.33, $resTahun->json('summary.yony'));
        $this->assertEquals(-75.0, $resTahun->json('summary.yony_volume'));
    }

    public function test_dashboard_cards_and_leaflet_map_normalization_in_node_vm(): void
    {
        $admin = $this->getOrCreateAdmin();
        $html = $this->actingAs($admin)->get(route('dashboard'))->assertStatus(200)->getContent();

        // Pastikan tepat 5 kartu di #groupGrowthNilai dan tepat 5 kartu di #groupGrowthVolume
        $nilaiStart = strpos($html, 'id="groupGrowthNilai"');
        $volStart = strpos($html, 'id="groupGrowthVolume"');
        $afterVol = strpos($html, 'id="periodComparisonNotice"');
        $this->assertNotFalse($nilaiStart);
        $this->assertNotFalse($volStart);
        $this->assertNotFalse($afterVol);

        $nilaiSlice = substr($html, $nilaiStart, $volStart - $nilaiStart);
        $volSlice = substr($html, $volStart, $afterVol - $volStart);
        $this->assertSame(5, substr_count($nilaiSlice, 'class="growth-highlight-card'));
        $this->assertSame(5, substr_count($volSlice, 'class="growth-highlight-card'));

        // Ambil script JS terakhir untuk dieksekusi pada Node VM
        preg_match_all('/<script\b[^>]*>(.*?)<\/script>/is', $html, $matches);
        $script = trim((string) end($matches[1]));
        $this->assertNotEmpty($script);

        $scriptJson = json_encode($script, JSON_THROW_ON_ERROR);

        $jsRunner = <<<JS
const vm = require('vm');

function makeElement(id, tag = 'div', initialValue = 'ALL') {
    return {
        id, tagName: tag.toUpperCase(), _text: '', _innerHTML: '', value: initialValue,
        className: '', title: '', style: {}, children: [],
        get innerHTML() { return this._innerHTML; },
        set innerHTML(v) { this._innerHTML = String(v ?? ''); this._text = this._innerHTML.replace(/<[^>]+>/g, ''); },
        classList: { add() {}, remove() {}, toggle() {} },
        get textContent() { return this._text; },
        set textContent(v) { this._text = String(v ?? ''); },
        appendChild(c) { this.children.push(c); return c; },
        getContext() { return {}; }
    };
}

const ids = [
    'mapInteractive', 'mapRegionNotice',
    'titleGrowthNilaiYoy', 'titleGrowthVolYoy',
    'kpiMtom', 'kpiQtoq', 'kpiYony', 'kpiYonyTriwulanNilai', 'kpiCtoc',
    'kpiMtomVolume', 'kpiQtoqVolume', 'kpiYonyVolume', 'kpiYonyTriwulanVolume', 'kpiCtocVolume',
    'dirGrowthNilaiMtom', 'dirGrowthNilaiQtoq', 'dirGrowthNilaiYoy', 'dirGrowthNilaiYoyQtr', 'dirGrowthNilaiCtoc',
    'dirGrowthVolMtom', 'dirGrowthVolQtoq', 'dirGrowthVolYoy', 'dirGrowthVolYoyQtr', 'dirGrowthVolCtoc',
    'periodGrowthNilaiYoy', 'periodGrowthVolYoy', 'filterTriwulan', 'filterTahun', 'subtitleGroupGrowthNilai',
    'periodGrowthNilaiYoyQtr', 'periodGrowthVolYoyQtr',
];
const elements = Object.fromEntries(ids.map(id => [id, makeElement(id)]));
const plottedMarkers = [];

const sandbox = {
    console: { error: () => {}, log: () => {} },
    Number, String, Boolean, Array, Math, Object, Error, Promise, Date, URLSearchParams, setTimeout,
    Chart: class { destroy() {} resize() {} },
    L: {
        map: () => ({ setView: () => ({ invalidateSize() {} }), invalidateSize() {} }),
        tileLayer: () => ({ addTo() {} }),
        layerGroup: () => ({ addTo() { return this; }, clearLayers() { plottedMarkers.length = 0; } }),
        circleMarker: (coords, opts) => ({
            coords, opts, popupHtml: '',
            bindPopup(h) { this.popupHtml = h; return this; },
            addTo() { plottedMarkers.push({ coords: this.coords, popupHtml: this.popupHtml }); }
        })
    },
    document: {
        addEventListener() {},
        getElementById(id) { return elements[id] || null; },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        createElement(t) { return makeElement('', t); },
        createTextNode(t) { return { textContent: String(t) }; }
    },
    fetch: async () => ({ ok: true, json: async () => ({ success: true }) })
};

vm.runInNewContext({$scriptJson}, sandbox);

// 1. Uji semua 12 Kab/Kota dengan variasi awalan Kab., Kabupaten, Kota, spasi & kapitalisasi + Daerah Lain + tak dikenal
const kabInputs = [
    { kabkota: 'Kota Pekanbaru', fob: 1000, netto: 200 },
    { kabkota: 'Kota Dumai', fob: 9000, netto: 8000 },
    { kabkota: 'Kab. Bengkalis', fob: 500, netto: 100 },
    { kabkota: '  kabupaten   Siak ', fob: 600, netto: 120 },
    { kabkota: 'KAB. KAMPAR', fob: 400, netto: 90 },
    { kabkota: 'Kab. Rokan Hilir', fob: 300, netto: 80 },
    { kabkota: 'Kabupaten Rokan Hulu', fob: 250, netto: 70 },
    { kabkota: 'Kab Indragiri Hilir', fob: 700, netto: 150 },
    { kabkota: 'Kab. Indragiri Hulu', fob: 150, netto: 40 },
    { kabkota: 'kab. pelalawan', fob: 800, netto: 210 },
    { kabkota: 'Kab. Kuantan Singingi', fob: 120, netto: 30 },
    { kabkota: 'Kabupaten Kepulauan Meranti', fob: 220, netto: 55 },
    { kabkota: 'Daerah Lain', fob: 512207.75, netto: 4167590.07 },
    { kabkota: 'Wilayah Tidak Dikenal', fob: 99, netto: 11 }
];

sandbox.renderLeafletMap(kabInputs);

// 2. Uji mode Tahunan -> YoY Nilai & Volume berpindah ke Tahunan sedangkan YoY Triwulanan tetap berbeda
sandbox.renderGrowthHighlights({
    periode_mode: 'tahunan',
    summary: { total_fob: 100, total_netto: 50, yony: 12.34, yony_volume: -4.56 },
    quarterly_yoy: [{ triwulan: 3, has_curr_data: true, curr_fob: 80, curr_netto: 40, fob_yoy: 9.87, volume_yoy: 6.54, is_partial: false }],
    period_analysis: {
        tahun: 2026,
        comparison_label: 'Tahunan 2026 vs 2025',
        annual_yoy: { fob_yoy: 12.34, volume_yoy: -4.56, curr_fob_matched: 100, prev_fob_matched: 89, curr_netto_matched: 50, prev_netto_matched: 52.39 }
    }
});

const out = {
    markerCount: plottedMarkers.length,
    markerCoords: plottedMarkers.map(m => ({ coords: m.coords, hasNilai: m.popupHtml.includes('Nilai:') })),
    daerahLainCoord: sandbox.resolveKabkotaCoords('Daerah Lain'),
    unknownCoord: sandbox.resolveKabkotaCoords('Wilayah Tidak Dikenal'),
    mapNotice: elements.mapRegionNotice.textContent,
    tahunan: {
        titleNilaiYoy: elements.titleGrowthNilaiYoy.textContent,
        titleVolYoy: elements.titleGrowthVolYoy.textContent,
        kpiYony: elements.kpiYony.textContent,
        kpiYonyVolume: elements.kpiYonyVolume.textContent,
        kpiYonyTriwulanNilai: elements.kpiYonyTriwulanNilai.textContent,
        kpiYonyTriwulanVolume: elements.kpiYonyTriwulanVolume.textContent,
        kpiMtom: elements.kpiMtom.textContent,
        kpiMtomVolume: elements.kpiMtomVolume.textContent,
    }
};
process.stdout.write(JSON.stringify(out));
JS;

        $tmpJs = tempnam(sys_get_temp_dir(), 'sdx_map_');
        file_put_contents($tmpJs, $jsRunner);
        try {
            $proc = new Process(['node', $tmpJs]);
            $proc->run();
            $this->assertSame(0, $proc->getExitCode(), $proc->getErrorOutput());
            $res = json_decode($proc->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            @unlink($tmpJs);
        }

        // Tepat 12 marker (Daerah Lain & Wilayah Tidak Dikenal TIDAK diplot!)
        $this->assertSame(12, $res['markerCount']);
        $uniqueCoords = array_unique(array_map(fn ($m) => implode(',', $m['coords']), $res['markerCoords']));
        $this->assertCount(12, $uniqueCoords, 'Seluruh 12 Kab/Kota wajib menempati 12 koordinat berbeda (tidak menumpuk di Pekanbaru).');
        foreach ($res['markerCoords'] as $m) {
            $this->assertTrue($m['hasNilai']);
        }
        $this->assertNull($res['daerahLainCoord']);
        $this->assertNull($res['unknownCoord']);
        $this->assertStringContainsString('Daerah Lain', $res['mapNotice']);
        $this->assertStringContainsString('Wilayah Tidak Dikenal', $res['mapNotice']);

        // Verifikasi mode Tahunan UI tidak menduplikasi YoY Tahunan dan YoY Triwulanan
        $this->assertSame('Nilai YoY (Tahunan)', $res['tahunan']['titleNilaiYoy']);
        $this->assertSame('Volume YoY (Tahunan)', $res['tahunan']['titleVolYoy']);
        $this->assertSame('▲ +12,34%', $res['tahunan']['kpiYony']);
        $this->assertSame('▼ -4,56%', $res['tahunan']['kpiYonyVolume']);
        $this->assertSame('▲ +9,87%', $res['tahunan']['kpiYonyTriwulanNilai']);
        $this->assertSame('▲ +6,54%', $res['tahunan']['kpiYonyTriwulanVolume']);
        $this->assertSame('—', $res['tahunan']['kpiMtom']);
        $this->assertSame('—', $res['tahunan']['kpiMtomVolume']);
    }

    public function test_missing_months_return_null_instead_of_zero_while_real_filtered_zero_preserves_zero(): void
    {
        $admin = $this->getOrCreateAdmin();
        $this->seedTx('distribusi', 'Impor', 2094, 1, '1500.000000', '300.000000');
        $this->seedTx('distribusi', 'Impor', 2094, 2, '2000.000000', '400.000000');

        $res = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Impor',
            'tahun' => 2094,
        ]))->assertStatus(200)->json();

        // Jan & Feb tersedia; Mar..Des harus null (bukan 0) agar line chart tidak jatuh ke nol
        $this->assertTrue($res['monthly']['availableMonths'][0]);
        $this->assertTrue($res['monthly']['availableMonths'][1]);
        $this->assertSame(1500.0, (float) $res['monthly']['fobValues'][0]);
        $this->assertSame(2000.0, (float) $res['monthly']['fobValues'][1]);

        for ($idx = 2; $idx < 12; $idx++) {
            $this->assertFalse($res['monthly']['availableMonths'][$idx], "Bulan index {$idx} seharusnya belum tersedia.");
            $this->assertNull($res['monthly']['fobValues'][$idx], "Bulan kosong tidak boleh diisi 0.");
            $this->assertNull($res['monthly']['nettoValues'][$idx]);
            $this->assertNull($res['monthly']['migasFob'][$idx]);
            $this->assertNull($res['monthly']['nonMigasFob'][$idx]);
        }

        // Q1 tersedia parsial (2 bulan), Q2..Q4 null
        $this->assertTrue($res['quarterly']['availableQuarters'][0]);
        $this->assertSame(2, $res['quarterly']['quarterMonthCounts'][0]);
        $this->assertSame(3500.0, (float) $res['quarterly']['fobValues'][0]);
        for ($q = 1; $q < 4; $q++) {
            $this->assertFalse($res['quarterly']['availableQuarters'][$q]);
            $this->assertNull($res['quarterly']['fobValues'][$q]);
        }

        // Filter Migas pada bulan yg batch-nya ada (Non-Migas saja): Jan & Feb bernilai riil 0.0, Mar..Des tetap null
        $resMigas = $this->actingAs($admin)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'distribusi',
            'jenis' => 'Impor',
            'tahun' => 2094,
            'migas' => 'Migas',
        ]))->assertStatus(200)->json();
        $this->assertTrue($resMigas['monthly']['availableMonths'][0]);
        $this->assertNotNull($resMigas['monthly']['fobValues'][0]);
        $this->assertEquals(0.0, (float) $resMigas['monthly']['fobValues'][0]);
        $this->assertNull($resMigas['monthly']['fobValues'][2]);

        // SVG line chart tidak menggambar circle untuk titik null (hanya 2 circle untuk Jan & Feb)
        $svgUri = app(\App\Services\DashboardPdfExportService::class)->svgLineChart(
            $res['monthly']['labels'],
            [['label' => 'CIF (US$)', 'values' => $res['monthly']['fobValues'], 'color' => '#C45824']],
            'currency'
        );
        $rawSvg = base64_decode(substr($svgUri, strpos($svgUri, ',') + 1));
        $this->assertSame(2, substr_count($rawSvg, '<circle '));
    }
}
