<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsAggregationService;
use App\Services\BrsDataProcessingService;
use App\Services\DbfUploadValidationService;
use App\Services\DistributionStatisticsService;
use App\Services\HsMigasClassifier;
use App\Services\StatisticsCalculationService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HsMigasSingleSourceOfTruthTest extends TestCase
{
    public function test_classifier_follows_oilgrp_code_strictly_without_hs2_or_gas_fallback(): void
    {
        $classifier = app(HsMigasClassifier::class);

        $hsMigasOil = DB::table('master_hs')->where('hs_code', '27090010')->first();
        $hsMigasGas = DB::table('master_hs')->where('hs_code', '27111200')->first();
        $hsCoalCh27 = DB::table('master_hs')->where('hs_code', '27011900')->first();
        $hsAromaticCh27 = DB::table('master_hs')->where('hs_code', '27075000')->first();
        $hsOutsideCh27 = DB::table('master_hs')->where('hs_code', '15111000')->first();
        $hsPlaceholder = DB::table('master_hs')->where('hs_code', '270000')->first();

        $this->assertNotNull($hsMigasOil);
        $this->assertNotNull($hsMigasGas);
        $this->assertNotNull($hsCoalCh27);
        $this->assertNotNull($hsAromaticCh27);
        $this->assertNotNull($hsOutsideCh27);
        $this->assertNotNull($hsPlaceholder);

        // 1. HS Migas (oilgrp_code = 1)
        $this->assertSame(HsMigasClassifier::CATEGORY_MIGAS, $classifier->classify($hsMigasOil));
        $this->assertTrue($classifier->isMigas($hsMigasOil));
        $this->assertFalse($classifier->isNonMigas($hsMigasOil));
        $this->assertSame('MIGAS', $classifier->previewLabel($hsMigasOil));

        $this->assertSame(HsMigasClassifier::CATEGORY_MIGAS, $classifier->classify($hsMigasGas));
        $this->assertTrue($classifier->isMigas($hsMigasGas));

        // 2. HS Nonmigas Bab 27 (oilgrp_code = 0)
        $this->assertSame(HsMigasClassifier::CATEGORY_NON_MIGAS, $classifier->classify($hsCoalCh27));
        $this->assertFalse($classifier->isMigas($hsCoalCh27));
        $this->assertTrue($classifier->isNonMigas($hsCoalCh27));
        $this->assertSame('NON MIGAS', $classifier->previewLabel($hsCoalCh27));

        $this->assertSame(HsMigasClassifier::CATEGORY_NON_MIGAS, $classifier->classify($hsAromaticCh27));
        $this->assertFalse($classifier->isMigas($hsAromaticCh27));
        $this->assertTrue($classifier->isNonMigas($hsAromaticCh27));

        // 3. HS Nonmigas di luar Bab 27 (oilgrp_code = 0)
        $this->assertSame(HsMigasClassifier::CATEGORY_NON_MIGAS, $classifier->classify($hsOutsideCh27));
        $this->assertFalse($classifier->isMigas($hsOutsideCh27));
        $this->assertTrue($classifier->isNonMigas($hsOutsideCh27));

        // 4. HS dengan oilgrp_code NULL meskipun hs2 = '27' & sektor mengandung 'Gas'
        $syntheticNullOilgrp = (object) [
            'hs_id' => 999991,
            'hs_code' => '27999911',
            'hs2' => '27',
            'sektor' => 'Minyak dan Gas',
            'oilgrp_code' => null,
            'oilgrp_desc' => 'MIGAS',
            'is_placeholder' => false,
        ];
        $this->assertSame(HsMigasClassifier::CATEGORY_UNCLASSIFIED, $classifier->classify($syntheticNullOilgrp));
        $this->assertFalse($classifier->isMigas($syntheticNullOilgrp));
        $this->assertFalse($classifier->isNonMigas($syntheticNullOilgrp));
        $this->assertSame('UNMAPPED', $classifier->previewLabel($syntheticNullOilgrp));

        // 5. HS tidak terpetakan (null)
        $this->assertSame(HsMigasClassifier::CATEGORY_UNCLASSIFIED, $classifier->classify(null));
        $this->assertFalse($classifier->isMigas(null));
        $this->assertFalse($classifier->isNonMigas(null));
        $this->assertSame('UNMAPPED', $classifier->previewLabel(null));

        // 6. Placeholder (is_placeholder = true), bahkan jika oilgrp_code diisi 1
        $syntheticPlaceholder = (object) [
            'hs_id' => $hsPlaceholder->hs_id,
            'hs_code' => '270000',
            'hs2' => '27',
            'sektor' => null,
            'oilgrp_code' => 1,
            'is_placeholder' => true,
        ];
        $this->assertSame(HsMigasClassifier::CATEGORY_UNCLASSIFIED, $classifier->classify($syntheticPlaceholder));
        $this->assertFalse($classifier->isMigas($syntheticPlaceholder));
        $this->assertFalse($classifier->isNonMigas($syntheticPlaceholder));
        $this->assertSame(HsMigasClassifier::CATEGORY_UNCLASSIFIED, $classifier->classify($hsPlaceholder));
    }

    public function test_thirteen_audit_transactions_are_reconciled_across_all_modules_preserving_totals_and_sector(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        $hsMigas = DB::table('master_hs')->where('hs_code', '27090010')->first();
        $hs27075000 = DB::table('master_hs')->where('hs_code', '27075000')->first();
        $hs27011900 = DB::table('master_hs')->where('hs_code', '27011900')->first();
        $hsPalm = DB::table('master_hs')->where('hs_code', '15111000')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        $this->assertNotNull($hsMigas);
        $this->assertNotNull($hs27075000);
        $this->assertNotNull($hs27011900);
        $this->assertNotNull($hsPalm);

        DB::beginTransaction();
        try {
            $aggService = app(BrsAggregationService::class);
            $distStatService = app(DistributionStatisticsService::class);

            // Tahun terisolasi 2095 (memetakan temuan 2025) dan 2096 (memetakan temuan 2026)
            $imporDistPeriods = [
                [2095, 2, '190512.000000', '144000.000000'],
                [2095, 6, '70308.000000', '54000.000000'],
                [2095, 7, '210924.000000', '162000.000000'],
                [2095, 10, '232848.000000', '180000.000000'],
                [2096, 8, '252399.000000', '170000.000000'],
            ];

            // 5 transaksi Impor Distribusi (27075000) + pembanding Migas (27090010) & Nonmigas luar Bab 27 (15111000)
            foreach ($imporDistPeriods as [$y, $m, $val, $wgt]) {
                $bId = $this->createBatch('distribusi', 'Impor', $y, $m);
                DB::table('distribusi_transactions')->insert([
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hs27075000->hs_id,
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Impor',
                        'tipe_sumber' => 'distribusi',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'provorig' => '',
                        'berat' => $wgt,
                        'nilai' => $val,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hsMigas->hs_id,
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Impor',
                        'tipe_sumber' => 'distribusi',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'provorig' => '',
                        'berat' => '1000.000000',
                        'nilai' => '100000.000000',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hsPalm->hs_id,
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Impor',
                        'tipe_sumber' => 'distribusi',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'provorig' => '',
                        'berat' => '2000.000000',
                        'nilai' => '200000.000000',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                ]);
                $aggService->aggregateBatch($bId, 'RILIS');
            }

            // 5 transaksi Impor Neraca (27075000) + pembanding Migas (27090010)
            foreach ($imporDistPeriods as [$y, $m, $val, $wgt]) {
                $bId = $this->createBatch('neraca', 'Impor', $y, $m);
                DB::table('neraca_transactions')->insert([
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hs27075000->hs_id,
                        'hs_code_raw' => $hs27075000->hs_code,
                        'mapping_status' => 'mapped',
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Impor',
                        'tipe_sumber' => 'neraca',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'berat' => $wgt,
                        'nilai' => $val,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hsMigas->hs_id,
                        'hs_code_raw' => $hsMigas->hs_code,
                        'mapping_status' => 'mapped',
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Impor',
                        'tipe_sumber' => 'neraca',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'berat' => '500.000000',
                        'nilai' => '50000.000000',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                ]);
                $aggService->aggregateBatch($bId, 'RILIS');
            }

            // 3 transaksi Ekspor Neraca (27011900 - PERTAMBANGAN) + pembanding Migas (27090010)
            $eksporNeracaPeriods = [
                [2095, 1, '502694.430000', '7502902.000000'],
                [2095, 5, '369247.720000', '5511160.000000'],
                [2095, 6, '472854.380000', '7505625.000000'],
            ];
            foreach ($eksporNeracaPeriods as [$y, $m, $val, $wgt]) {
                $bId = $this->createBatch('neraca', 'Ekspor', $y, $m);
                DB::table('neraca_transactions')->insert([
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hs27011900->hs_id,
                        'hs_code_raw' => $hs27011900->hs_code,
                        'mapping_status' => 'mapped',
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Ekspor',
                        'tipe_sumber' => 'neraca',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'berat' => $wgt,
                        'nilai' => $val,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'batch_id' => $bId,
                        'hs_id' => $hsMigas->hs_id,
                        'hs_code_raw' => $hsMigas->hs_code,
                        'mapping_status' => 'mapped',
                        'negara_id' => $negara->negara_id,
                        'provinsi_id' => 4,
                        'kabkota_id' => null,
                        'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                        'jenis_transaksi' => 'Ekspor',
                        'tipe_sumber' => 'neraca',
                        'bulan' => sprintf('%02d', $m),
                        'tahun' => sprintf('%04d', $y),
                        'berat' => '500.000000',
                        'nilai' => '50000.000000',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                ]);
                $aggService->aggregateBatch($bId, 'RILIS');
            }

            // Ekspor Distribusi: 27011900 + 27090010 untuk memastikan DistributionStatisticsService, Ekspor Distribusi & Analisis selaras
            $expDistBatch = $this->createBatch('distribusi', 'Ekspor', 2095, 3);
            DB::table('distribusi_transactions')->insert([
                [
                    'batch_id' => $expDistBatch,
                    'hs_id' => $hs27011900->hs_id,
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'distribusi',
                    'bulan' => '03',
                    'tahun' => '2095',
                    'provorig' => '1471',
                    'berat' => '500000.000000',
                    'nilai' => '2500000.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'batch_id' => $expDistBatch,
                    'hs_id' => $hsMigas->hs_id,
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'distribusi',
                    'bulan' => '03',
                    'tahun' => '2095',
                    'provorig' => '1471',
                    'berat' => '100000.000000',
                    'nilai' => '1500000.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            $aggService->aggregateBatch($expDistBatch, 'RILIS');

            // ─── 1. VERIFIKASI BRS AGGREGATION (MTS + BIS + Sektor) ───────────────
            $mts2701 = DB::table('monthly_trade_summaries')
                ->where('tipe_sumber', 'neraca')
                ->where('jenis_transaksi', 'Ekspor')
                ->whereIn('tahun', ['2095'])
                ->where('hs_id', $hs27011900->hs_id)
                ->get();
            $this->assertCount(3, $mts2701);
            foreach ($mts2701 as $row) {
                $this->assertFalse((bool) $row->is_migas, 'HS 27011900 tidak boleh ditandai is_migas=1.');
                $this->assertSame('PERTAMBANGAN', strtoupper((string) $row->sektor), 'Sektor resmi PERTAMBANGAN tidak boleh ditimpa menjadi MIGAS.');
            }

            $sektorJan = DB::table('brs_indicator_summaries')
                ->where('tipe_sumber', 'neraca')
                ->where('jenis_transaksi', 'Ekspor')
                ->where('tahun', '2095')
                ->where('bulan', '01')
                ->where('kategori_dimensi', 'SEKTOR')
                ->get()
                ->keyBy('kode_dimensi');
            $this->assertTrue($sektorJan->has('PERTAMBANGAN'));
            $this->assertSame(0, bccomp('502694.430000', (string) $sektorJan['PERTAMBANGAN']->nilai_usd, 6));
            $this->assertSame(0, bccomp('50000.000000', (string) $sektorJan['MIGAS']->nilai_usd, 6));

            // ─── 2. VERIFIKASI DASHBOARD CONTROLLER (/dashboard/data) ─────────────
            // Impor Distribusi 2095: 4x 27075000 (704.592) + 4x 15111000 (800.000) = Non-Migas 1.504.592; Migas = 4x 100.000 = 400.000; Total = 1.904.592
            $dashImpDist95 = $this->actingAs($admin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Impor',
                'tahun' => 2095,
            ]))->assertStatus(200)->json('summary');
            $this->assertEqualsWithDelta(400000.0, $dashImpDist95['migas_fob'], 0.01);
            $this->assertEqualsWithDelta(1504592.0, $dashImpDist95['non_migas_fob'], 0.01);
            $this->assertEqualsWithDelta(1904592.0, $dashImpDist95['total_fob'], 0.01);

            // Impor Distribusi 2096: 1x 27075000 (252.399) + 1x 15111000 (200.000) = Non-Migas 452.399; Migas = 100.000; Total = 552.399
            $dashImpDist96 = $this->actingAs($admin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Impor',
                'tahun' => 2096,
            ]))->assertStatus(200)->json('summary');
            $this->assertEqualsWithDelta(100000.0, $dashImpDist96['migas_fob'], 0.01);
            $this->assertEqualsWithDelta(452399.0, $dashImpDist96['non_migas_fob'], 0.01);
            $this->assertEqualsWithDelta(552399.0, $dashImpDist96['total_fob'], 0.01);

            // Ekspor Neraca 2095: 3x 27011900 (1.344.796,53) + 3x 27090010 (150.000) = Total 1.494.796,53
            $dashEksNeraca95 = $this->actingAs($admin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'neraca',
                'jenis' => 'Ekspor',
                'tahun' => 2095,
            ]))->assertStatus(200)->json('summary');
            $this->assertEqualsWithDelta(150000.0, $dashEksNeraca95['migas_fob'], 0.01);
            $this->assertEqualsWithDelta(1344796.53, $dashEksNeraca95['non_migas_fob'], 0.01);
            $this->assertEqualsWithDelta(1494796.53, $dashEksNeraca95['total_fob'], 0.01);

            // ─── 3. VERIFIKASI NERACA CONTROLLER (/neraca/metrics) ─────────────────
            $neraca95 = $this->actingAs($admin)->getJson(route('neraca.metrics', [
                'tahun' => 2095,
            ]))->assertStatus(200)->json();
            $this->assertEqualsWithDelta(1494796.53, $neraca95['summary']['total_ekspor_fob'], 0.01);
            $this->assertEqualsWithDelta(150000.0, $neraca95['summary']['migas_ekspor'], 0.01);
            $this->assertEqualsWithDelta(1344796.53, $neraca95['summary']['non_migas_ekspor'], 0.01);
            $this->assertEqualsWithDelta(200000.0, $neraca95['summary']['migas_impor'], 0.01);
            $this->assertEqualsWithDelta(704592.0, $neraca95['summary']['non_migas_impor'], 0.01);
            $this->assertEqualsWithDelta(904592.0, $neraca95['summary']['total_impor_cif'], 0.01);

            $neracaSektor = collect($neraca95['sektor'])->keyBy('sektor_nama');
            $this->assertTrue($neracaSektor->has('PERTAMBANGAN'));

            // ─── 4. VERIFIKASI DISTRIBUTION STATISTICS SERVICE & ANALISIS ──────────
            $distExp2095 = $distStatService->getSummaryMetrics(2095, 3, 'ekspor');
            $this->assertEqualsWithDelta(4.0, $distExp2095['bulan_ini']['nilai_total_juta'], 0.01);
            $this->assertEqualsWithDelta(1.5, $distExp2095['bulan_ini']['nilai_migas_juta'], 0.01);
            $this->assertEqualsWithDelta(2.5, $distExp2095['bulan_ini']['nilai_nonmigas_juta'], 0.01);

            $distImpOct2095 = $distStatService->getSummaryMetrics(2095, 10, 'impor');
            // Kumulatif Impor Distribusi 2095 (Feb+Jun+Jul+Okt): Migas 0.40 Jt, Nonmigas (0.704592 + 0.800) = 1.504592 -> 1.50 Jt
            $this->assertEqualsWithDelta(0.40, $distImpOct2095['kumulatif']['nilai_migas_juta'], 0.01);
            $this->assertEqualsWithDelta(1.50, $distImpOct2095['kumulatif']['nilai_nonmigas_juta'], 0.01);
            $this->assertEqualsWithDelta(1.90, $distImpOct2095['kumulatif']['nilai_total_juta'], 0.01);

            $analisis95 = $this->actingAs($admin)->getJson(route('analisis-perdagangan.data', [
                'tahun' => 2095,
                'jenis' => 'Ekspor',
            ]))->assertStatus(200)->json();
            $this->assertEqualsWithDelta(4000000.0, $analisis95['grand_total_fob'], 0.01);

            // ─── 5. VERIFIKASI FILTERING CONTROLLER (13 transaksi non-migas) ──────
            $filterDistMigas = $this->actingAs($admin)->getJson(route('filtering-data.query', [
                'tipe_sumber' => 'distribusi',
                'jenis_transaksi' => 'Impor',
                'tahun' => 2095,
                'hs2' => '27',
                'migas' => 'Migas',
            ]))->assertStatus(200)->json('summary');
            $this->assertSame(4, (int) $filterDistMigas['total_rows']);
            $this->assertEqualsWithDelta(400000.0, (float) $filterDistMigas['total_nilai_fob'], 0.01);

            $filterDistNonMigasCh27 = $this->actingAs($admin)->getJson(route('filtering-data.query', [
                'tipe_sumber' => 'distribusi',
                'jenis_transaksi' => 'Impor',
                'tahun' => 2095,
                'hs2' => '27',
                'migas' => 'Non-Migas',
            ]))->assertStatus(200)->json('summary');
            $this->assertSame(4, (int) $filterDistNonMigasCh27['total_rows']);
            $this->assertEqualsWithDelta(704592.0, (float) $filterDistNonMigasCh27['total_nilai_fob'], 0.01);

            $filterNeracaNonMigas2095 = $this->actingAs($admin)->getJson(route('filtering-data.query', [
                'tipe_sumber' => 'neraca',
                'jenis_transaksi' => 'Ekspor',
                'tahun' => 2095,
                'migas' => 'Non-Migas',
            ]))->assertStatus(200)->json('summary');
            $this->assertSame(3, (int) $filterNeracaNonMigas2095['total_rows']);
            $this->assertEqualsWithDelta(1344796.53, (float) $filterNeracaNonMigas2095['total_nilai_fob'], 0.01);
        } finally {
            DB::rollBack();
        }
    }

    public function test_unmapped_null_oilgrp_and_placeholder_never_enter_migas_and_preserve_overall_totals(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $hsMigas = DB::table('master_hs')->where('hs_code', '27090010')->first();
        $hsNonMigas = DB::table('master_hs')->where('hs_code', '27011900')->first();
        $hsPlaceholder = DB::table('master_hs')->where('hs_code', '270000')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        DB::beginTransaction();
        try {
            // Pastikan placeholder 270000 bertanda is_placeholder = true
            DB::table('master_hs')->where('hs_id', $hsPlaceholder->hs_id)->update(['is_placeholder' => true]);

            // Sisipkan HS sintetik Bab 27 + teks Gas tetapi oilgrp_code NULL
            $nullOilgrpHsId = (int) DB::table('master_hs')->insertGetId([
                'hs_code' => '27999901',
                'is_placeholder' => false,
                'hs2' => '27',
                'hs2_desc' => 'Bahan Bakar Mineral',
                'oilgrp_code' => null,
                'oilgrp_desc' => null,
                'sektor' => 'Gas Petroleum Uji',
                'comm_desc' => 'Sintetik Oilgrp NULL',
            ]);

            $neracaBatch = $this->createBatch('neraca', 'Ekspor', 2093, 4);
            DB::table('neraca_transactions')->insert([
                // 1. Valid Migas (600)
                [
                    'batch_id' => $neracaBatch,
                    'hs_id' => $hsMigas->hs_id,
                    'hs_code_raw' => $hsMigas->hs_code,
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '04',
                    'tahun' => '2093',
                    'berat' => '600.000000',
                    'nilai' => '600.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                // 2. Valid Nonmigas Bab 27 (300)
                [
                    'batch_id' => $neracaBatch,
                    'hs_id' => $hsNonMigas->hs_id,
                    'hs_code_raw' => $hsNonMigas->hs_code,
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '04',
                    'tahun' => '2093',
                    'berat' => '300.000000',
                    'nilai' => '300.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                // 3. HS tidak terpetakan Bab 27 (100)
                [
                    'batch_id' => $neracaBatch,
                    'hs_id' => null,
                    'hs_code_raw' => '27099999',
                    'mapping_status' => 'unmapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '04',
                    'tahun' => '2093',
                    'berat' => '100.000000',
                    'nilai' => '100.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                // 4. Placeholder 270000 (150)
                [
                    'batch_id' => $neracaBatch,
                    'hs_id' => $hsPlaceholder->hs_id,
                    'hs_code_raw' => '270000',
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '04',
                    'tahun' => '2093',
                    'berat' => '150.000000',
                    'nilai' => '150.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                // 5. HS oilgrp_code NULL dengan sektor Gas & hs2=27 (250)
                [
                    'batch_id' => $neracaBatch,
                    'hs_id' => $nullOilgrpHsId,
                    'hs_code_raw' => '27999901',
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '04',
                    'tahun' => '2093',
                    'berat' => '250.000000',
                    'nilai' => '250.000000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            // Total keseluruhan = 600 + 300 + 100 + 150 + 250 = 1400; Migas = 600; Non-Migas = 300; Unmapped/Unclassified = 500
            app(BrsAggregationService::class)->aggregateBatch($neracaBatch, 'RILIS');

            $bis = DB::table('brs_indicator_summaries')
                ->where('batch_id', $neracaBatch)
                ->where('kategori_dimensi', 'MIGAS_NONMIGAS')
                ->get()
                ->keyBy('kode_dimensi');

            $this->assertSame(0, bccomp('600.000000', (string) $bis['MIGAS']->nilai_usd, 6));
            $this->assertSame(0, bccomp('300.000000', (string) $bis['NON_MIGAS']->nilai_usd, 6));
            $this->assertSame(0, bccomp('500.000000', (string) $bis['UNMAPPED']->nilai_usd, 6));

            $dash = $this->actingAs($admin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'neraca',
                'jenis' => 'Ekspor',
                'tahun' => 2093,
            ]))->assertStatus(200)->json();

            $this->assertEqualsWithDelta(1400.0, $dash['summary']['total_fob'], 0.01);
            $this->assertEqualsWithDelta(600.0, $dash['summary']['migas_fob'], 0.01);
            $this->assertEqualsWithDelta(300.0, $dash['summary']['non_migas_fob'], 0.01);
            $this->assertEqualsWithDelta(600.0, $dash['monthly']['migasFob'][3], 0.01);
            $this->assertEqualsWithDelta(300.0, $dash['monthly']['nonMigasFob'][3], 0.01);

            $neracaMetrics = $this->actingAs($admin)->getJson(route('neraca.metrics', [
                'tahun' => 2093,
            ]))->assertStatus(200)->json('summary');
            $this->assertEqualsWithDelta(1400.0, $neracaMetrics['total_ekspor_fob'], 0.01);
            $this->assertEqualsWithDelta(600.0, $neracaMetrics['migas_ekspor'], 0.01);
            $this->assertEqualsWithDelta(300.0, $neracaMetrics['non_migas_ekspor'], 0.01);

            $filterMigas = $this->actingAs($admin)->getJson(route('filtering-data.query', [
                'tipe_sumber' => 'neraca',
                'jenis_transaksi' => 'Ekspor',
                'tahun' => 2093,
                'migas' => 'Migas',
            ]))->assertStatus(200)->json('summary');
            $this->assertSame(1, (int) $filterMigas['total_rows']);
            $this->assertEqualsWithDelta(600.0, (float) $filterMigas['total_nilai_fob'], 0.01);

            $filterNonMigas = $this->actingAs($admin)->getJson(route('filtering-data.query', [
                'tipe_sumber' => 'neraca',
                'jenis_transaksi' => 'Ekspor',
                'tahun' => 2093,
                'migas' => 'Non-Migas',
            ]))->assertStatus(200)->json('summary');
            $this->assertSame(1, (int) $filterNonMigas['total_rows']);
            $this->assertEqualsWithDelta(300.0, (float) $filterNonMigas['total_nilai_fob'], 0.01);
        } finally {
            DB::rollBack();
        }
    }

    public function test_dbf_validation_and_brs_processing_services_use_oilgrp_code_for_ekspor_and_impor_preview(): void
    {
        $tmpNeracaExp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ssot_neraca_exp_' . uniqid('', true) . '.dbf';
        $tmpDistImp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ssot_dist_imp_' . uniqid('', true) . '.dbf';

        try {
            // 1. Ekspor Neraca: 27011900 (Nonmigas PERTAMBANGAN) + 27090010 (Migas) + Unmapped 27099999
            $this->createSyntheticDbf(
                $tmpNeracaExp,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVORIG2', 'type' => 'C', 'length' => 2],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
                    ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 5],
                    ['name' => 'NETTO', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                    ['name' => 'FOB', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                    ['name' => 'KETERANGAN', 'type' => 'C', 'length' => 10],
                ],
                [
                    [
                        'YEAR' => '2091', 'MTH' => '01', 'KODE_HS' => '27011900', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '14', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '31434', 'NETTO' => '1000.000000', 'FOB' => '500.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                    [
                        'YEAR' => '2091', 'MTH' => '01', 'KODE_HS' => '27090010', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '14', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '31434', 'NETTO' => '2000.000000', 'FOB' => '800.000000', 'KETERANGAN' => 'Migas',
                    ],
                    [
                        'YEAR' => '2091', 'MTH' => '01', 'KODE_HS' => '27099999', 'PEL_MUAT' => 'IDCGK',
                        'PROVORIG2' => '14', 'PROVORIG' => '1471', 'NGRTUJUAN' => 'SG', 'NEGARA' => '122',
                        'PELABUHAN' => '31434', 'NETTO' => '300.000000', 'FOB' => '100.000000', 'KETERANGAN' => 'Nonmigas',
                    ],
                ]
            );

            $valService = app(DbfUploadValidationService::class);
            $brsService = app(BrsDataProcessingService::class);

            $valNeraca = $valService->validateAndPreview($tmpNeracaExp, 'neraca_exp_ssot.dbf', 'neraca', 'ekspor');
            $this->assertSame('VALID', $valNeraca['status_validasi']);
            $this->assertEqualsWithDelta(800.0, $valNeraca['dashboard_simulation']['kpi']['migas_fob'], 0.01);
            $this->assertEqualsWithDelta(500.0, $valNeraca['dashboard_simulation']['kpi']['non_migas_fob'], 0.01);
            $this->assertEqualsWithDelta(1400.0, $valNeraca['dashboard_simulation']['kpi']['total_fob'], 0.01);

            $prevNeraca = $brsService->generatePreview($tmpNeracaExp, 'neraca_exp_ssot.dbf', 'neraca', 'ekspor', 15);
            $this->assertSame(0, bccomp('800.000000', (string) $prevNeraca['kpi']['migas_nilai_usd'], 6));
            $this->assertSame(0, bccomp('500.000000', (string) $prevNeraca['kpi']['non_migas_nilai_usd'], 6));
            $this->assertSame(0, bccomp('1400.000000', (string) $prevNeraca['kpi']['total_nilai_usd'], 6));
            $this->assertSame(0, bccomp('500.000000', (string) $prevNeraca['sektor_summary']['PERTAMBANGAN']['nilai_usd'], 6));
            $this->assertSame('NON MIGAS', $prevNeraca['sample_rows'][0]['is_migas']);
            $this->assertSame('MIGAS', $prevNeraca['sample_rows'][1]['is_migas']);
            $this->assertSame('UNMAPPED', $prevNeraca['sample_rows'][2]['is_migas']);

            // 2. Impor Distribusi: 27075000 (Nonmigas INDUSTRI PENGOLAHAN) + 27090010 (Migas)
            $this->createSyntheticDbf(
                $tmpDistImp,
                [
                    ['name' => 'TIPE', 'type' => 'C', 'length' => 1],
                    ['name' => 'JENIS', 'type' => 'C', 'length' => 2],
                    ['name' => 'HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'K_NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'NEG_ASAL', 'type' => 'C', 'length' => 2],
                    ['name' => 'NM_NEGARA', 'type' => 'C', 'length' => 20],
                    ['name' => 'K_PELB', 'type' => 'C', 'length' => 5],
                    ['name' => 'PEL_BONG', 'type' => 'C', 'length' => 5],
                    ['name' => 'NM_PELABUH', 'type' => 'C', 'length' => 20],
                    ['name' => 'KD_PROV', 'type' => 'C', 'length' => 2],
                    ['name' => 'NM_PROP', 'type' => 'C', 'length' => 15],
                    ['name' => 'B0227', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                    ['name' => 'N0227', 'type' => 'N', 'length' => 16, 'decimals' => 6],
                ],
                [
                    [
                        'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '27075000', 'K_NEGARA' => '122', 'NEG_ASAL' => 'SG',
                        'NM_NEGARA' => 'SINGAPORE', 'K_PELB' => '14225', 'PEL_BONG' => 'IDDUM', 'NM_PELABUH' => 'DUMAI',
                        'KD_PROV' => '14', 'NM_PROP' => 'RIAU', 'B0227' => '170000.000000', 'N0227' => '252399.000000',
                    ],
                    [
                        'TIPE' => 'I', 'JENIS' => 'M', 'HS' => '27090010', 'K_NEGARA' => '122', 'NEG_ASAL' => 'SG',
                        'NM_NEGARA' => 'SINGAPORE', 'K_PELB' => '14225', 'PEL_BONG' => 'IDDUM', 'NM_PELABUH' => 'DUMAI',
                        'KD_PROV' => '14', 'NM_PROP' => 'RIAU', 'B0227' => '50000.000000', 'N0227' => '100000.000000',
                    ],
                ]
            );

            $valDist = $valService->validateAndPreview($tmpDistImp, '14_impor_atap_kdprov_0227.dbf', 'distribusi', 'impor');
            $this->assertSame('VALID', $valDist['status_validasi']);
            $this->assertEqualsWithDelta(100000.0, $valDist['dashboard_simulation']['kpi']['migas_fob'], 0.01);
            $this->assertEqualsWithDelta(252399.0, $valDist['dashboard_simulation']['kpi']['non_migas_fob'], 0.01);

            $prevDist = $brsService->generatePreview($tmpDistImp, '14_impor_atap_kdprov_0227.dbf', 'distribusi', 'impor', 15);
            $this->assertSame(0, bccomp('100000.000000', (string) $prevDist['kpi']['migas_nilai_usd'], 6));
            $this->assertSame(0, bccomp('252399.000000', (string) $prevDist['kpi']['non_migas_nilai_usd'], 6));
            $this->assertSame('NON MIGAS', $prevDist['sample_rows'][0]['is_migas']);
            $this->assertSame('MIGAS', $prevDist['sample_rows'][1]['is_migas']);
        } finally {
            @unlink($tmpNeracaExp);
            @unlink($tmpDistImp);
        }
    }

    public function test_filter_options_on_stale_mts_read_oilgrp_code_without_false_migas_option(): void
    {
        $hs27075000 = DB::table('master_hs')->where('hs_code', '27075000')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        DB::beginTransaction();
        try {
            // Hapus/isolasi hanya ke pengujian StatisticsCalculationService terhadap MTS usang
            // Sisipkan 1 baris MTS tahun 2090 berstatus is_migas=true namun menunjuk 27075000 (oilgrp_code=0)
            $bId = $this->createBatch('distribusi', 'Impor', 2090, 1);
            DB::table('monthly_trade_summaries')->insert([
                'batch_id' => $bId,
                'status_visibilitas' => 'RILIS',
                'tipe_sumber' => 'distribusi',
                'jenis_transaksi' => 'Impor',
                'tahun' => '2090',
                'bulan' => '01',
                'hs_id' => $hs27075000->hs_id,
                'hs2' => '27',
                'mapping_status' => 'mapped',
                'is_migas' => true, // Data mart lama sebelum rekalkulasi
                'sektor' => 'MIGAS',
                'bec_category' => $hs27075000->bec_desc,
                'provorig_key' => '',
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                'pelabuhan_key' => $pelabuhan->pelabuhan_id,
                'total_berat' => '170000.000000',
                'total_nilai' => '252399.000000',
                'jumlah_transaksi' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $admin = User::where('role_id', 1)->firstOrFail();
            $resMigas = $this->actingAs($admin)->getJson(route('dashboard.data', [
                'tipe_sumber' => 'distribusi',
                'jenis' => 'Impor',
                'tahun' => 2090,
                'migas' => 'Migas',
            ]))->assertStatus(200)->json();
            // Growth / summary membaca master_hs.oilgrp_code (bukan mts.is_migas lama)
            $this->assertEquals(0.0, (float) $resMigas['summary']['total_fob']);
            $this->assertEquals(0.0, (float) $resMigas['monthly']['fobValues'][0]);

            // Uji buildSourceFilterOptions hanya terhadap MTS usang tersebut
            // Pastikan tidak ada transaksi/MTS lain agar kita benar-benar membuktikan 27075000 tidak memicu opsi 'Migas'
            DB::table('distribusi_transactions')->delete();
            DB::table('monthly_trade_summaries')->where('batch_id', '!=', $bId)->delete();
            $opts = app(StatisticsCalculationService::class)->getAvailableFilterOptions(['RILIS']);
            $this->assertSame(['Non-Migas'], $opts['by_source']['distribusi']['migas_options']);
        } finally {
            DB::rollBack();
        }
    }

    private function createBatch(string $sourceType, string $jenis, int $tahun, int $bulan): int
    {
        return (int) DB::table('data_batches')->insertGetId([
            'nama_file' => "ssot_{$sourceType}_{$jenis}_{$tahun}_{$bulan}_" . uniqid('', true) . '.dbf',
            'jenis_data' => $jenis,
            'periode_tahun' => sprintf('%04d', $tahun),
            'periode_bulan' => sprintf('%02d', $bulan),
            'tipe_sumber' => $sourceType,
            'ukuran_file' => '0.10',
            'status' => 'RILIS',
            'uploaded_by' => 1,
            'uploaded_at' => now(),
            'released_by' => 1,
            'released_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSyntheticDbf(string $path, array $fields, array $rows): void
    {
        $headerLength = 32 + (count($fields) * 32) + 1;
        $recordLength = 1 + array_sum(array_column($fields, 'length'));

        $header = pack(
            'CCCCVvvxxxxxxxxxxxxxxxxxxxx',
            0x03,
            25,
            1,
            1,
            count($rows),
            $headerLength,
            $recordLength
        );

        foreach ($fields as $f) {
            $header .= str_pad(substr($f['name'], 0, 10), 11, "\x00")
                . $f['type']
                . pack('V', 0)
                . pack('CC', $f['length'], $f['decimals'] ?? 0)
                . str_repeat("\x00", 14);
        }
        $header .= "\x0D";

        $body = '';
        foreach ($rows as $row) {
            $rec = ' ';
            foreach ($fields as $f) {
                $val = (string) ($row[$f['name']] ?? '');
                $rec .= $f['type'] === 'N'
                    ? str_pad(substr($val, -$f['length']), $f['length'], ' ', STR_PAD_LEFT)
                    : str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
            }
            $body .= $rec;
        }
        file_put_contents($path, $header . $body . "\x1A");
    }
}
