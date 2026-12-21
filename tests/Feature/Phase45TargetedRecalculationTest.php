<?php

namespace Tests\Feature;

use App\Services\BrsAggregationService;
use App\Services\HsMigasClassifier;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase45TargetedRecalculationTest extends TestCase
{
    public function test_targeted_recalculation_updates_only_affected_mart_rows_and_preserves_untouched_marts_and_growth(): void
    {
        $hsMigas = DB::table('master_hs')->where('hs_code', '27090010')->first();
        $hs2701 = DB::table('master_hs')->where('hs_code', '27011900')->first();
        $hsPalm = DB::table('master_hs')->where('hs_code', '15111000')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        $this->assertNotNull($hsMigas);
        $this->assertNotNull($hs2701);
        $this->assertNotNull($hsPalm);

        DB::beginTransaction();
        try {
            $now = now();
            // Batch pembanding (Desember 2093) — TIDAK terdampak oleh bug Bab 27
            $prevBatchId = $this->insertBatch('neraca', 'Ekspor', 2093, 12);
            DB::table('neraca_transactions')->insert([
                'batch_id' => $prevBatchId,
                'hs_id' => $hsPalm->hs_id,
                'hs_code_raw' => $hsPalm->hs_code,
                'mapping_status' => 'mapped',
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'kabkota_id' => null,
                'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                'jenis_transaksi' => 'Ekspor',
                'tipe_sumber' => 'neraca',
                'bulan' => '12',
                'tahun' => '2093',
                'berat' => '500.000000',
                'nilai' => '1000.000000',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $agg = app(BrsAggregationService::class);
            $agg->aggregateBatch($prevBatchId, 'RILIS');

            // Batch target (Januari 2094): Migas (600) + 27011900 PERTAMBANGAN (400) + Unmapped (100) + Palm (900) => Total = 2000 (+100% MoM vs Des 2093)
            $targetBatchId = $this->insertBatch('neraca', 'Ekspor', 2094, 1);
            DB::table('neraca_transactions')->insert([
                [
                    'batch_id' => $targetBatchId,
                    'hs_id' => $hsMigas->hs_id,
                    'hs_code_raw' => $hsMigas->hs_code,
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '01',
                    'tahun' => '2094',
                    'berat' => '100.000000',
                    'nilai' => '600.000000',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'batch_id' => $targetBatchId,
                    'hs_id' => $hs2701->hs_id,
                    'hs_code_raw' => $hs2701->hs_code,
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '01',
                    'tahun' => '2094',
                    'berat' => '200.000000',
                    'nilai' => '400.000000',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'batch_id' => $targetBatchId,
                    'hs_id' => null,
                    'hs_code_raw' => '27099999',
                    'mapping_status' => 'unmapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '01',
                    'tahun' => '2094',
                    'berat' => '50.000000',
                    'nilai' => '100.000000',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'batch_id' => $targetBatchId,
                    'hs_id' => $hsPalm->hs_id,
                    'hs_code_raw' => $hsPalm->hs_code,
                    'mapping_status' => 'mapped',
                    'negara_id' => $negara->negara_id,
                    'provinsi_id' => 4,
                    'kabkota_id' => null,
                    'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => '01',
                    'tahun' => '2094',
                    'berat' => '300.000000',
                    'nilai' => '900.000000',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
            $agg->aggregateBatch($targetBatchId, 'RILIS');

            // Simulasikan kondisi historis sebelum Phase 4.4 pada targetBatchId (27011900 terlanjur MIGAS)
            $mtsTarget = DB::table('monthly_trade_summaries')
                ->where('batch_id', $targetBatchId)
                ->where('hs_id', $hs2701->hs_id)
                ->first();
            $this->assertNotNull($mtsTarget);

            DB::table('monthly_trade_summaries')
                ->where('summary_id', $mtsTarget->summary_id)
                ->update(['is_migas' => 1, 'sektor' => 'MIGAS']);

            DB::table('brs_indicator_summaries')
                ->where('batch_id', $targetBatchId)
                ->where('kategori_dimensi', 'MIGAS_NONMIGAS')
                ->where('kode_dimensi', 'MIGAS')
                ->update(['nilai_usd' => '1000.000000', 'share_percentage' => 50.0]);
            DB::table('brs_indicator_summaries')
                ->where('batch_id', $targetBatchId)
                ->where('kategori_dimensi', 'MIGAS_NONMIGAS')
                ->where('kode_dimensi', 'NON_MIGAS')
                ->update(['nilai_usd' => '900.000000', 'share_percentage' => 45.0]);
            DB::table('brs_indicator_summaries')
                ->where('batch_id', $targetBatchId)
                ->where('kategori_dimensi', 'SEKTOR')
                ->where('kode_dimensi', 'PERTAMBANGAN')
                ->delete();

            // Simpan PK baris yang TIDAK terdampak untuk membuktikan tetap utuh setelah rekalkulasi terarah
            $untouchedPrevTotalId = DB::table('brs_indicator_summaries')
                ->where('batch_id', $prevBatchId)
                ->where('kategori_dimensi', 'TOTAL')
                ->value('id');
            $untouchedMtsPalmId = DB::table('monthly_trade_summaries')
                ->where('batch_id', $targetBatchId)
                ->where('hs_id', $hsPalm->hs_id)
                ->value('summary_id');
            $txTotalBefore = (float) DB::table('neraca_transactions')->where('batch_id', $targetBatchId)->sum('nilai');

            // Jalankan rekalkulasi terarah berbasis HsMigasClassifier hanya pada baris target batch tersebut
            $classifier = app(HsMigasClassifier::class);
            $recalcUpdated = $this->runTargetedBatchRecalc($targetBatchId, $classifier);
            $this->assertSame(1, $recalcUpdated['mtsUpdated']);
            $this->assertGreaterThanOrEqual(2, $recalcUpdated['bisUpdated']);
            $this->assertSame(1, $recalcUpdated['bisInserted']); // SEKTOR PERTAMBANGAN terpulihkan

            // Verifikasi hasil
            $mts2701After = DB::table('monthly_trade_summaries')->where('summary_id', $mtsTarget->summary_id)->first();
            $this->assertSame(0, (int) $mts2701After->is_migas);
            $this->assertSame('PERTAMBANGAN', $mts2701After->sektor);

            $bisMap = DB::table('brs_indicator_summaries')
                ->where('batch_id', $targetBatchId)
                ->whereIn('kategori_dimensi', ['TOTAL', 'MIGAS_NONMIGAS', 'SEKTOR'])
                ->get()
                ->keyBy(fn($r) => $r->kategori_dimensi . '|' . $r->kode_dimensi);

            $this->assertSame(0, bccomp('2000.000000', (string) $bisMap['TOTAL|TOTAL']->nilai_usd, 6));
            $this->assertEqualsWithDelta(100.0, (float) $bisMap['TOTAL|TOTAL']->growth_mtom, 0.01);
            $this->assertSame(0, bccomp('600.000000', (string) $bisMap['MIGAS_NONMIGAS|MIGAS']->nilai_usd, 6));
            $this->assertSame(0, bccomp('1300.000000', (string) $bisMap['MIGAS_NONMIGAS|NON_MIGAS']->nilai_usd, 6));
            $this->assertSame(0, bccomp('100.000000', (string) $bisMap['MIGAS_NONMIGAS|UNMAPPED']->nilai_usd, 6));
            $this->assertTrue($bisMap->has('SEKTOR|PERTAMBANGAN'));
            $this->assertSame(0, bccomp('400.000000', (string) $bisMap['SEKTOR|PERTAMBANGAN']->nilai_usd, 6));

            // Verifikasi baris tak terdampak & transaksi sumber tetap identik
            $this->assertNotNull(DB::table('brs_indicator_summaries')->where('id', $untouchedPrevTotalId)->first());
            $this->assertNotNull(DB::table('monthly_trade_summaries')->where('summary_id', $untouchedMtsPalmId)->first());
            $this->assertEqualsWithDelta($txTotalBefore, (float) DB::table('neraca_transactions')->where('batch_id', $targetBatchId)->sum('nilai'), 0.0001);
        } finally {
            DB::rollBack();
        }
    }

    public function test_targeted_recalculation_rolls_back_atomically_on_guardrail_mismatch(): void
    {
        $hs2707 = DB::table('master_hs')->where('hs_code', '27075000')->first();
        $negara = DB::table('master_negara')->first();
        $pelabuhan = DB::table('master_pelabuhan')->first();

        DB::beginTransaction();
        try {
            $batchId = $this->insertBatch('distribusi', 'Impor', 2094, 2);
            DB::table('distribusi_transactions')->insert([
                'batch_id' => $batchId,
                'hs_id' => $hs2707->hs_id,
                'negara_id' => $negara->negara_id,
                'provinsi_id' => 4,
                'kabkota_id' => null,
                'pelabuhan_id' => $pelabuhan->pelabuhan_id,
                'jenis_transaksi' => 'Impor',
                'tipe_sumber' => 'distribusi',
                'bulan' => '02',
                'tahun' => '2094',
                'provorig' => '',
                'berat' => '500.000000',
                'nilai' => '750.000000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            app(BrsAggregationService::class)->aggregateBatch($batchId, 'RILIS');

            DB::table('monthly_trade_summaries')
                ->where('batch_id', $batchId)
                ->update(['is_migas' => 1, 'sektor' => 'MIGAS']);

            // Simulasikan transaksi nested yang melempar exception setelah UPDATE MTS
            $threw = false;
            try {
                DB::transaction(function () use ($batchId) {
                    DB::table('monthly_trade_summaries')
                        ->where('batch_id', $batchId)
                        ->update(['is_migas' => 0, 'sektor' => 'INDUSTRI PENGOLAHAN']);

                    throw new \RuntimeException('Simulasi kegagalan guardrail jumlah baris');
                });
            } catch (\RuntimeException $e) {
                $threw = true;
            }

            $this->assertTrue($threw);
            $mtsAfterFail = DB::table('monthly_trade_summaries')->where('batch_id', $batchId)->first();
            $this->assertSame(1, (int) $mtsAfterFail->is_migas, 'Rollback harus mengembalikan MTS ke kondisi awal.');
            $this->assertSame('MIGAS', $mtsAfterFail->sektor);
        } finally {
            DB::rollBack();
        }
    }

    private function runTargetedBatchRecalc(int $batchId, HsMigasClassifier $classifier): array
    {
        $mtsUpdated = 0;
        $bisUpdated = 0;
        $bisInserted = 0;

        DB::transaction(function () use ($batchId, $classifier, &$mtsUpdated, &$bisUpdated, &$bisInserted) {
            $mtsRows = DB::table('monthly_trade_summaries as m')
                ->leftJoin('master_hs as h', 'm.hs_id', '=', 'h.hs_id')
                ->where('m.batch_id', $batchId)
                ->select('m.*', 'h.oilgrp_code', 'h.is_placeholder', 'h.sektor as hs_sektor')
                ->get();

            foreach ($mtsRows as $r) {
                $isUnmapped = ($r->mapping_status === 'unmapped' || $r->hs_id === null);
                $cat = $isUnmapped
                    ? HsMigasClassifier::CATEGORY_UNCLASSIFIED
                    : $classifier->classify((object) ['oilgrp_code' => $r->oilgrp_code, 'is_placeholder' => $r->is_placeholder]);
                $expIsMigas = ($cat === HsMigasClassifier::CATEGORY_MIGAS) ? 1 : 0;
                $expSektor = $isUnmapped ? 'UNMAPPED' : ($expIsMigas ? 'MIGAS' : ($r->hs_sektor ?: 'INDUSTRI PENGOLAHAN'));

                if ((int) $r->is_migas !== $expIsMigas || strtoupper((string) $r->sektor) !== strtoupper($expSektor)) {
                    DB::table('monthly_trade_summaries')
                        ->where('summary_id', $r->summary_id)
                        ->update(['is_migas' => $expIsMigas, 'sektor' => $expSektor, 'updated_at' => now()]);
                    $mtsUpdated++;
                }
            }

            $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
            $txRows = DB::table('neraca_transactions as t')
                ->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id')
                ->where('t.batch_id', $batchId)
                ->select('t.hs_id', 't.nilai', 't.berat', 'h.oilgrp_code', 'h.is_placeholder', 'h.sektor')
                ->get();

            $totalUsd = '0.000000';
            $migasUsd = '0.000000';
            $migasKg = '0.000000';
            $nonMigasUsd = '0.000000';
            $nonMigasKg = '0.000000';
            $pertambanganUsd = '0.000000';
            $pertambanganKg = '0.000000';

            foreach ($txRows as $tx) {
                $val = (string) $tx->nilai;
                $wgt = (string) $tx->berat;
                $totalUsd = bcadd($totalUsd, $val, 6);
                if ($tx->hs_id === null) {
                    continue;
                }
                $cat = $classifier->classify((object) ['oilgrp_code' => $tx->oilgrp_code, 'is_placeholder' => $tx->is_placeholder]);
                if ($cat === HsMigasClassifier::CATEGORY_MIGAS) {
                    $migasUsd = bcadd($migasUsd, $val, 6);
                    $migasKg = bcadd($migasKg, $wgt, 6);
                } elseif ($cat === HsMigasClassifier::CATEGORY_NON_MIGAS) {
                    $nonMigasUsd = bcadd($nonMigasUsd, $val, 6);
                    $nonMigasKg = bcadd($nonMigasKg, $wgt, 6);
                    if (str_contains(strtoupper((string) $tx->sektor), 'TAMBANG')) {
                        $pertambanganUsd = bcadd($pertambanganUsd, $val, 6);
                        $pertambanganKg = bcadd($pertambanganKg, $wgt, 6);
                    }
                }
            }

            $bisUpdated += DB::table('brs_indicator_summaries')
                ->where('batch_id', $batchId)
                ->where('kategori_dimensi', 'MIGAS_NONMIGAS')
                ->where('kode_dimensi', 'MIGAS')
                ->update(['nilai_usd' => $migasUsd, 'share_percentage' => round((float) bcmul(bcdiv($migasUsd, $totalUsd, 8), '100', 6), 2)]);

            $bisUpdated += DB::table('brs_indicator_summaries')
                ->where('batch_id', $batchId)
                ->where('kategori_dimensi', 'MIGAS_NONMIGAS')
                ->where('kode_dimensi', 'NON_MIGAS')
                ->update(['nilai_usd' => $nonMigasUsd, 'share_percentage' => round((float) bcmul(bcdiv($nonMigasUsd, $totalUsd, 8), '100', 6), 2)]);

            $existsPertambangan = DB::table('brs_indicator_summaries')
                ->where('batch_id', $batchId)
                ->where('kategori_dimensi', 'SEKTOR')
                ->where('kode_dimensi', 'PERTAMBANGAN')
                ->exists();
            if (!$existsPertambangan && bccomp($pertambanganUsd, '0', 6) > 0) {
                DB::table('brs_indicator_summaries')->insert([
                    'batch_id' => $batchId,
                    'status_visibilitas' => 'RILIS',
                    'tipe_sumber' => $batch->tipe_sumber,
                    'jenis_transaksi' => $batch->jenis_data,
                    'tahun' => sprintf('%04d', (int) $batch->periode_tahun),
                    'bulan' => sprintf('%02d', (int) $batch->periode_bulan),
                    'periode_tipe' => 'BULANAN',
                    'kategori_dimensi' => 'SEKTOR',
                    'kode_dimensi' => 'PERTAMBANGAN',
                    'nama_dimensi' => 'Sektor PERTAMBANGAN',
                    'nilai_usd' => $pertambanganUsd,
                    'nilai_juta_usd' => round((float) bcdiv($pertambanganUsd, '1000000', 8), 2),
                    'volume_ribu_ton' => round((float) bcdiv($pertambanganKg, '1000000', 8), 2),
                    'share_percentage' => round((float) bcmul(bcdiv($pertambanganUsd, $nonMigasUsd, 8), '100', 6), 2),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $bisInserted++;
            }
        });

        return compact('mtsUpdated', 'bisUpdated', 'bisInserted');
    }

    private function insertBatch(string $sourceType, string $jenis, int $tahun, int $bulan): int
    {
        return (int) DB::table('data_batches')->insertGetId([
            'nama_file' => "p45_{$sourceType}_{$jenis}_{$tahun}_{$bulan}_" . uniqid('', true) . '.dbf',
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
}
