<?php

namespace App\Services;

use App\Models\User;
use App\Support\PeriodYearHelper;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StatisticsCalculationService
{
    protected HsMigasClassifier $migasClassifier;

    public function __construct(?HsMigasClassifier $migasClassifier = null)
    {
        $this->migasClassifier = $migasClassifier ?? app(HsMigasClassifier::class);
    }
    /**
     * Menentukan daftar status visibilitas yang diizinkan berdasarkan peran pengguna.
     * - Role 1 (Super Admin) & Role 3 (Viewer Eksekutif): RILIS + PRIVATE
     * - Role 2 (Pegawai BPS) atau unauthenticated: HANYA RILIS
     * - Data di Trash tidak pernah diizinkan pada kalkulasi dashboard.
     *
     * @param mixed $user
     * @return array<int, string>
     */
    public function getAllowedStatusesForUser($user): array
    {
        if ($user instanceof User) {
            return Gate::forUser($user)->allows('view-private-data') ? ['RILIS', 'PRIVATE'] : ['RILIS'];
        }

        if ($user && in_array((int) ($user->role_id ?? 0), [1, 3], true)) {
            return ['RILIS', 'PRIVATE'];
        }

        return ['RILIS'];
    }

    /**
     * Memastikan daftar status visibilitas hanya memuat nilai sah ('RILIS', 'PRIVATE').
     *
     * @param array<int, string> $allowedStatuses
     * @return array<int, string>
     */
    public function sanitizeAllowedStatuses(array $allowedStatuses): array
    {
        $clean = [];
        foreach ($allowedStatuses as $status) {
            $upper = strtoupper(trim((string) $status));
            if (in_array($upper, ['RILIS', 'PRIVATE'], true)) {
                $clean[$upper] = $upper;
            }
        }

        return !empty($clean) ? array_values($clean) : ['RILIS'];
    }

    /**
     * Menerapkan filter visibilitas (RILIS/PRIVATE) dan eksklusi Trash secara terpusat
     * pada query tabel `monthly_trade_summaries` untuk mencegah duplikasi logika.
     *
     * - Baris historis (`batch_id IS NULL`): mengikuti `status_visibilitas` (Keputusan A-1: PRIVATE).
     * - Baris ter-link (`batch_id IS NOT NULL`): wajib cocok pada `status_visibilitas` mart,
     *   `data_batches.status`, serta tidak sedang berada di `trash` (`restored_at IS NULL`).
     *
     * @param Builder $query
     * @param array<int, string> $allowedStatuses
     * @param string $alias
     * @return Builder
     */
    public function applyMonthlySummaryVisibility(
        Builder $query,
        array $allowedStatuses = ['RILIS'],
        string $alias = 'mts'
    ): Builder {
        $statuses = $this->sanitizeAllowedStatuses($allowedStatuses);

        return $query
            ->leftJoin('data_batches as b_vis', "{$alias}.batch_id", '=', 'b_vis.batch_id')
            ->whereIn("{$alias}.status_visibilitas", $statuses)
            ->where(function ($outer) use ($alias, $statuses) {
                $outer->whereNull("{$alias}.batch_id")
                    ->orWhere(function ($linked) use ($alias, $statuses) {
                        $linked->whereIn('b_vis.status', $statuses)
                            ->whereNotIn("{$alias}.batch_id", function ($sub) {
                                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
                            });
                    });
            });
    }

    /**
     * Formula pertumbuhan resmi BPS menggunakan BCMath scale 8 lalu pembulatan akhir 2 desimal.
     * Mengembalikan null jika periode pembanding tidak tersedia atau penyebut <= 0 (Aturan 7).
     * Mengembalikan 0.0 hanya jika perubahan datar riil ($curr === $prev > 0).
     */
    public function calcBpsGrowth(?string $currVal, ?string $prevVal): ?float
    {
        if ($currVal === null || $prevVal === null) {
            return null;
        }

        if (bccomp($prevVal, '0', 6) <= 0) {
            return null;
        }

        $diff = bcsub($currVal, $prevVal, 6);
        $pct = bcdiv(bcmul($diff, '100', 8), $prevVal, 8);

        return round((float) $pct, 2);
    }

    /**
     * Menghitung ringkasan statistik resmi perdagangan luar negeri BPS Provinsi Riau.
     * Default hanya membaca data berstatus 'RILIS' dan selalu mengecualikan PRIVATE & Trash.
     *
     * @param int|null $tahun Tahun periode (default: tahun terbaru yang sesuai izin visibilitas)
     * @param string $jenis 'Ekspor' atau 'Impor'
     * @param string $tipeSumber 'distribusi' atau 'neraca'
     * @param array<int, string> $allowedStatuses Daftar status diizinkan (default: ['RILIS'])
     * @return array<string, mixed>
     */
    public function getOfficialDashboardMetrics(
        ?int $tahun = null,
        string $jenis = 'Ekspor',
        string $tipeSumber = 'distribusi',
        array $allowedStatuses = ['RILIS']
    ): array {
        $tipeSumber = strtolower(trim($tipeSumber));
        if (!in_array($tipeSumber, ['distribusi', 'neraca'], true)) {
            $tipeSumber = 'distribusi';
        }

        $statuses = $this->sanitizeAllowedStatuses($allowedStatuses);

        // 1. Tentukan tahun acuan jika tidak disediakan (terfilter visibilitas & non-Trash)
        if (!$tahun) {
            $latestYearQuery = DB::table('monthly_trade_summaries as mts')
                ->where('mts.jenis_transaksi', $jenis)
                ->where('mts.tipe_sumber', $tipeSumber);
            $this->applyMonthlySummaryVisibility($latestYearQuery, $statuses, 'mts');
            $latestYear = $latestYearQuery->max('mts.tahun');

            if (!$latestYear) {
                // Fallback dinamis ke tabel transaksi sesuai sumber metodologi (Distribusi vs Neraca)
                $txTable = ($tipeSumber === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';
                $latestYear = DB::table("{$txTable} as t")
                    ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
                    ->where('t.jenis_transaksi', $jenis)
                    ->where('t.tipe_sumber', $tipeSumber)
                    ->where('b.tipe_sumber', $tipeSumber)
                    ->whereIn('b.status', $statuses)
                    ->whereNotIn('t.batch_id', function ($sub) {
                        $sub->select('batch_id')->from('trash')->whereNull('restored_at');
                    })
                    ->max('t.tahun');
            }

            $tahun = $latestYear ? (int) $latestYear : (int) date('Y');
        }

        // 2. Ambil agregasi dari monthly_trade_summaries dengan isolasi visibilitas & non-Trash
        // Matriks cakupan Distribusi:
        // - Periode < 2026/07: Key 0 (historis tanpa pelabuhan, mengikuti Keputusan A-1 PRIVATE)
        // - Periode >= 2026/07: pelabuhan_key > 0 (DBF pabean resmi)
        $tahunStr = sprintf('%04d', $tahun);
        $prevTahunStr = sprintf('%04d', $tahun - 1);

        $summariesQuery = DB::table('monthly_trade_summaries as mts')
            ->where('mts.jenis_transaksi', $jenis)
            ->where('mts.tipe_sumber', $tipeSumber)
            ->whereIn('mts.tahun', [$tahunStr, $prevTahunStr]);

        $this->applyMonthlySummaryVisibility($summariesQuery, $statuses, 'mts');

        if ($tipeSumber === 'distribusi') {
            $summariesQuery->where(function ($q) {
                $q->where('mts.tahun', '<', '2026')
                    ->orWhere(function ($q2) {
                        $q2->where('mts.tahun', '2026')
                            ->where('mts.bulan', '<', '07');
                    })
                    ->orWhere('mts.pelabuhan_key', '>', 0);
            });
        }

        $summaries = $summariesQuery
            ->select(
                'mts.bulan',
                'mts.tahun',
                DB::raw('COUNT(*) as row_count'),
                DB::raw('SUM(mts.total_nilai) as nilai'),
                DB::raw('SUM(mts.total_berat) as berat')
            )
            ->groupBy('mts.tahun', 'mts.bulan')
            ->get();

        // 3. Kelompokkan nilai per tahun & bulan dengan BCMath scale 6 + flag keberadaan bulan eksplisit
        $nilaiBulanCurrent = array_fill(1, 12, '0.000000');
        $beratBulanCurrent = array_fill(1, 12, '0.000000');
        $nilaiBulanPrev = array_fill(1, 12, '0.000000');
        $beratBulanPrev = array_fill(1, 12, '0.000000');
        $hasMonthCurrent = array_fill(1, 12, false);
        $hasMonthPrev = array_fill(1, 12, false);

        foreach ($summaries as $t) {
            $bln = (int) $t->bulan;
            if ($bln < 1 || $bln > 12) {
                continue;
            }

            $valStr = bcadd((string) ($t->nilai ?? '0'), '0', 6);
            $wgtStr = bcadd((string) ($t->berat ?? '0'), '0', 6);
            $hasRow = (int) ($t->row_count ?? 1) > 0;

            if ((int) $t->tahun === $tahun) {
                $nilaiBulanCurrent[$bln] = bcadd($nilaiBulanCurrent[$bln], $valStr, 6);
                $beratBulanCurrent[$bln] = bcadd($beratBulanCurrent[$bln], $wgtStr, 6);
                if ($hasRow || bccomp($nilaiBulanCurrent[$bln], '0', 6) > 0 || bccomp($beratBulanCurrent[$bln], '0', 6) > 0) {
                    $hasMonthCurrent[$bln] = true;
                }
            } elseif ((int) $t->tahun === ($tahun - 1)) {
                $nilaiBulanPrev[$bln] = bcadd($nilaiBulanPrev[$bln], $valStr, 6);
                $beratBulanPrev[$bln] = bcadd($beratBulanPrev[$bln], $wgtStr, 6);
                if ($hasRow || bccomp($nilaiBulanPrev[$bln], '0', 6) > 0 || bccomp($beratBulanPrev[$bln], '0', 6) > 0) {
                    $hasMonthPrev[$bln] = true;
                }
            }
        }

        $totalFobStr = '0.000000';
        $totalNettoStr = '0.000000';
        $latestMonth = 1;
        $hasData = false;

        for ($m = 1; $m <= 12; $m++) {
            $totalFobStr = bcadd($totalFobStr, $nilaiBulanCurrent[$m], 6);
            $totalNettoStr = bcadd($totalNettoStr, $beratBulanCurrent[$m], 6);
            if ($hasMonthCurrent[$m]) {
                $latestMonth = $m;
                $hasData = true;
            }
        }

        // Default seluruh pertumbuhan adalah null (unavailable / '—') bila tidak dapat dihitung valid
        $mtom = null;
        $mtomVolume = null;
        $qtoq = null;
        $qtoqVolume = null;
        $yony = null;
        $yonyVolume = null;
        $ctoc = null;
        $ctocVolume = null;
        $hasPrevM = false;
        $valPrevM = '0.000000';
        $volPrevM = '0.000000';

        if ($hasData) {
            $valLatest = $nilaiBulanCurrent[$latestMonth];
            $beratLatest = $beratBulanCurrent[$latestMonth];

            // 4. M-to-M (Nilai & Volume): Bulan $latestMonth vs bulan tepat sebelumnya ($latestMonth - 1, wrap Jan -> Des Y-1)
            $prevMonth = ($latestMonth === 1) ? 12 : ($latestMonth - 1);
            $hasPrevM = ($latestMonth === 1) ? $hasMonthPrev[12] : $hasMonthCurrent[$prevMonth];
            $valPrevM = ($latestMonth === 1) ? $nilaiBulanPrev[12] : $nilaiBulanCurrent[$prevMonth];
            $volPrevM = ($latestMonth === 1) ? $beratBulanPrev[12] : $beratBulanCurrent[$prevMonth];
            if ($hasPrevM) {
                $mtom = $this->calcBpsGrowth($valLatest, $valPrevM);
                $mtomVolume = $this->calcBpsGrowth($beratLatest, $volPrevM);
            }

            // 5. Q-to-Q Nilai & Volume (Kebijakan B): Wajib kelengkapan 3 bulan penuh pada KEDUA triwulan
            // ($currentQuarter vs $prevQuarter), termasuk menolak celah bulan internal; tanpa fallback.
            $currentQuarter = (int) ceil($latestMonth / 3);
            $currQStart = ($currentQuarter - 1) * 3 + 1;
            $currQEnd = $currentQuarter * 3;
            $currQComplete = true;
            $qCurrentSum = '0.000000';
            $qCurrentVolSum = '0.000000';

            for ($m = $currQStart; $m <= $currQEnd; $m++) {
                if (!$hasMonthCurrent[$m]) {
                    $currQComplete = false;
                    break;
                }
                $qCurrentSum = bcadd($qCurrentSum, $nilaiBulanCurrent[$m], 6);
                $qCurrentVolSum = bcadd($qCurrentVolSum, $beratBulanCurrent[$m], 6);
            }

            $prevQuarter = ($currentQuarter === 1) ? 4 : ($currentQuarter - 1);
            $prevQStart = ($prevQuarter - 1) * 3 + 1;
            $prevQEnd = $prevQuarter * 3;
            $prevQComplete = true;
            $qPrevSum = '0.000000';
            $qPrevVolSum = '0.000000';

            for ($m = $prevQStart; $m <= $prevQEnd; $m++) {
                $hasM = ($currentQuarter === 1) ? $hasMonthPrev[$m] : $hasMonthCurrent[$m];
                $valM = ($currentQuarter === 1) ? $nilaiBulanPrev[$m] : $nilaiBulanCurrent[$m];
                $volM = ($currentQuarter === 1) ? $beratBulanPrev[$m] : $beratBulanCurrent[$m];
                if (!$hasM) {
                    $prevQComplete = false;
                    break;
                }
                $qPrevSum = bcadd($qPrevSum, $valM, 6);
                $qPrevVolSum = bcadd($qPrevVolSum, $volM, 6);
            }

            if ($currQComplete && $prevQComplete) {
                $qtoq = $this->calcBpsGrowth($qCurrentSum, $qPrevSum);
                $qtoqVolume = $this->calcBpsGrowth($qCurrentVolSum, $qPrevVolSum);
            }

            // 6. Y-on-Y (Nilai FOB/CIF & Volume Netto): Bulan $latestMonth tahun ini vs bulan sama tahun lalu
            if ($hasMonthPrev[$latestMonth]) {
                $yony = $this->calcBpsGrowth($valLatest, $nilaiBulanPrev[$latestMonth]);
                $yonyVolume = $this->calcBpsGrowth($beratLatest, $beratBulanPrev[$latestMonth]);
            }

            // 7. C-to-C (Nilai & Volume): Kumulatif Jan–$latestMonth tahun ini vs Jan–$latestMonth tahun lalu.
            // Wajib lengkap pada KEDUA tahun (1..$latestMonth) agar perbandingan kumulatif sebanding.
            $cumCurrent = '0.000000';
            $cumPrev = '0.000000';
            $cumVolCurrent = '0.000000';
            $cumVolPrev = '0.000000';
            $currCtocMissing = [];
            $prevCtocMissing = [];

            for ($m = 1; $m <= $latestMonth; $m++) {
                if (!$hasMonthCurrent[$m]) {
                    $currCtocMissing[] = $m;
                } else {
                    $cumCurrent = bcadd($cumCurrent, $nilaiBulanCurrent[$m], 6);
                    $cumVolCurrent = bcadd($cumVolCurrent, $beratBulanCurrent[$m], 6);
                }
                if (!$hasMonthPrev[$m]) {
                    $prevCtocMissing[] = $m;
                } else {
                    $cumPrev = bcadd($cumPrev, $nilaiBulanPrev[$m], 6);
                    $cumVolPrev = bcadd($cumVolPrev, $beratBulanPrev[$m], 6);
                }
            }

            if (empty($currCtocMissing) && empty($prevCtocMissing)) {
                $ctoc = $this->calcBpsGrowth($cumCurrent, $cumPrev);
                $ctocVolume = $this->calcBpsGrowth($cumVolCurrent, $cumVolPrev);
            }
        }

        $periodCompleteness = $this->buildCompletenessFromMonthFlags($hasMonthCurrent, $hasMonthPrev, $tahun);
        $ctocCompleteness = [
            'target_month' => $hasData ? $latestMonth : null,
            'curr_complete' => $hasData && empty($currCtocMissing ?? []),
            'prev_complete' => $hasData && empty($prevCtocMissing ?? []),
            'curr_missing_months' => $hasData ? ($currCtocMissing ?? []) : [],
            'prev_missing_months' => $hasData ? ($prevCtocMissing ?? []) : [],
        ];
        $ctocReason = null;
        if (!$hasData) {
            $ctocReason = 'Tidak dapat dihitung karena data periode berjalan belum tersedia.';
        } elseif (!empty($prevCtocMissing)) {
            $ctocReason = 'Tidak dapat dihitung karena data periode pembanding belum lengkap.';
        } elseif (!empty($currCtocMissing)) {
            $ctocReason = 'Tidak dapat dihitung karena data periode berjalan belum lengkap.';
        } elseif ($ctoc === null) {
            $ctocReason = 'Tidak dapat dihitung karena nilai kumulatif periode pembanding bernilai nol.';
        }

        // 8. Hitung YoY Triwulanan (Q1–Q4 tahun berjalan vs Q sama tahun lalu)
        $quarterlyYoy = $this->buildQuarterlyYoyComparison(
            $nilaiBulanCurrent,
            $beratBulanCurrent,
            $hasMonthCurrent,
            $nilaiBulanPrev,
            $beratBulanPrev,
            $hasMonthPrev,
            $tahun
        );

        // 9. Bentuk Tren Bulanan 12 Bulan (Januari–Desember)
        $namaBulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthlyTrend = [];
        for ($m = 1; $m <= 12; $m++) {
            $mVal = (float) $nilaiBulanCurrent[$m];
            $mWgt = (float) $beratBulanCurrent[$m];
            $monthlyTrend[] = [
                'bulan' => $m,
                'kode_bulan' => sprintf('%02d', $m),
                'nama_bulan' => $namaBulan[$m],
                'nilai' => $mVal,
                'nilai_juta_usd' => round((float) bcdiv($nilaiBulanCurrent[$m], '1000000', 8), 2),
                'berat' => $mWgt,
            ];
        }

        $totalFob = (float) $totalFobStr;
        $totalNetto = (float) $totalNettoStr;

        return [
            'has_data' => $hasData,
            'tahun' => $tahun,
            'bulan_terakhir' => $latestMonth,
            'kode_bulan_terakhir' => sprintf('%02d', $latestMonth),
            'nama_bulan_terakhir' => $namaBulan[$latestMonth],
            'jenis' => $jenis,
            'total_fob' => $totalFob,
            'total_fob_juta_usd' => round((float) bcdiv($totalFobStr, '1000000', 8), 2),
            'total_netto' => $totalNetto,
            'total_netto_ribu_ton' => round((float) bcdiv($totalNettoStr, '1000000', 8), 2),
            'mtom' => $mtom,
            'mtom_volume' => $mtomVolume,
            'qtoq' => $qtoq,
            'qtoq_volume' => $qtoqVolume,
            'yony' => $yony,
            'yony_volume' => $yonyVolume,
            'volume_unit' => 'kg',
            'latest_month_nilai' => $hasData ? (float) $nilaiBulanCurrent[$latestMonth] : null,
            'prev_month_nilai' => ($hasData && $hasPrevM) ? (float) $valPrevM : null,
            'prev_year_month_nilai' => ($hasData && $hasMonthPrev[$latestMonth]) ? (float) $nilaiBulanPrev[$latestMonth] : null,
            'latest_month_volume' => $hasData ? (float) $beratBulanCurrent[$latestMonth] : null,
            'prev_month_volume' => ($hasData && $hasPrevM) ? (float) $volPrevM : null,
            'prev_year_month_volume' => ($hasData && $hasMonthPrev[$latestMonth]) ? (float) $beratBulanPrev[$latestMonth] : null,
            'ctoc' => $ctoc,
            'ctoc_volume' => $ctocVolume,
            'ctoc_reason' => $ctocReason,
            'period_completeness' => $periodCompleteness,
            'ctoc_completeness' => $ctocCompleteness,
            'quarterly_yoy' => $quarterlyYoy,
            'monthly_trend' => $monthlyTrend,
        ];
    }

    /**
     * Mengambil daftar opsi filter aktual yang benar-benar didukung oleh data transaksi/mart
     * per metodologi (Distribusi vs Neraca) dan hak visibilitas pengguna.
     *
     * @param array<int, string> $allowedStatuses
     * @return array<string, mixed>
     */
    public function getAvailableFilterOptions(array $allowedStatuses): array
    {
        $statuses = $this->sanitizeAllowedStatuses($allowedStatuses);
        $dist = $this->buildSourceFilterOptions($statuses, 'distribusi');
        $neraca = $this->buildSourceFilterOptions($statuses, 'neraca');

        $years = PeriodYearHelper::sanitizeSortedYears(array_merge($dist['years'], $neraca['years']));

        $mergeMasters = function (array $a, array $b, string $idField, string $sortField) {
            $map = [];
            foreach (array_merge($a, $b) as $row) {
                $key = (string) ($row->{$idField} ?? '');
                if ($key !== '' && !isset($map[$key])) {
                    $map[$key] = $row;
                }
            }
            $vals = array_values($map);
            usort($vals, fn ($x, $y) => strcmp((string) ($x->{$sortField} ?? ''), (string) ($y->{$sortField} ?? '')));
            return collect($vals);
        };

        $migasCombined = array_values(array_unique(array_merge($dist['migas_options'], $neraca['migas_options'])));

        return [
            'years' => $years,
            'komoditis' => $mergeMasters($dist['komoditis']->all(), $neraca['komoditis']->all(), 'hs2', 'hs2'),
            'kabkotas' => $mergeMasters($dist['kabkotas']->all(), $neraca['kabkotas']->all(), 'kabkota_id', 'nama_kabkota'),
            'negaras' => $mergeMasters($dist['negaras']->all(), $neraca['negaras']->all(), 'negara_id', 'nama_negara'),
            'pelabuhans' => $mergeMasters($dist['pelabuhans']->all(), $neraca['pelabuhans']->all(), 'pelabuhan_id', 'nama_pelabuhan'),
            'migas_options' => $migasCombined,
            'by_source' => [
                'distribusi' => $this->serializeSourceFilterOptions($dist),
                'neraca' => $this->serializeSourceFilterOptions($neraca),
            ],
        ];
    }

    /**
     * @param array<int, string> $statuses
     * @return array<string, mixed>
     */
    private function buildSourceFilterOptions(array $statuses, string $source): array
    {
        $txTable = ($source === 'neraca') ? 'neraca_transactions' : 'distribusi_transactions';

        $baseTx = fn () => DB::table("{$txTable} as t")
            ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
            ->whereIn('b.status', $statuses)
            ->where('t.tipe_sumber', $source)
            ->where('b.tipe_sumber', $source)
            ->whereNotIn('t.batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            });

        $baseMts = function () use ($statuses, $source) {
            $q = DB::table('monthly_trade_summaries as mts')
                ->where('mts.tipe_sumber', $source);
            return $this->applyMonthlySummaryVisibility($q, $statuses, 'mts');
        };

        $txYears = $baseTx()->distinct()->pluck('t.tahun')->toArray();
        $mtsYears = $baseMts()->distinct()->pluck('mts.tahun')->toArray();
        $years = PeriodYearHelper::sanitizeSortedYears(array_merge($txYears, $mtsYears));

        $yearsByJenis = [];
        foreach (['Ekspor', 'Impor'] as $jenisItem) {
            $jTxYears = $baseTx()->where('t.jenis_transaksi', $jenisItem)->distinct()->pluck('t.tahun')->toArray();
            $jMtsYears = $baseMts()->where('mts.jenis_transaksi', $jenisItem)->distinct()->pluck('mts.tahun')->toArray();
            $yearsByJenis[$jenisItem] = PeriodYearHelper::sanitizeSortedYears(array_merge($jTxYears, $jMtsYears));
        }

        $txJenis = $baseTx()->whereNotNull('t.jenis_transaksi')->distinct()->pluck('t.jenis_transaksi')->toArray();
        $mtsJenis = $baseMts()->whereNotNull('mts.jenis_transaksi')->distinct()->pluck('mts.jenis_transaksi')->toArray();
        $jenisList = array_values(array_unique(array_filter(array_merge($txJenis, $mtsJenis))));

        $txHsIds = $baseTx()->whereNotNull('t.hs_id')->distinct()->pluck('t.hs_id')->toArray();
        $mtsHsIds = $baseMts()->whereNotNull('mts.hs_id')->distinct()->pluck('mts.hs_id')->toArray();
        $mtsHs2 = $baseMts()->whereNotNull('mts.hs2')->distinct()->pluck('mts.hs2')->toArray();

        $allHsIds = array_values(array_unique(array_map('intval', array_merge($txHsIds, $mtsHsIds))));
        $hs2FromIds = !empty($allHsIds)
            ? DB::table('master_hs')->whereIn('hs_id', $allHsIds)->whereNotNull('hs2')->distinct()->pluck('hs2')->toArray()
            : [];

        $rawHs2 = [];
        if ($source === 'neraca') {
            $rawHs2 = $baseTx()
                ->whereNull('t.hs_id')
                ->whereNotNull('t.hs_code_raw')
                ->selectRaw('DISTINCT SUBSTR(t.hs_code_raw, 1, 2) as hs2')
                ->pluck('hs2')
                ->toArray();
        }

        $usedHs2 = array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v),
            array_merge($hs2FromIds, $mtsHs2, $rawHs2)
        ), fn ($v) => $v !== '')));

        $komoditis = !empty($usedHs2)
            ? DB::table('master_hs')
                ->whereIn('hs2', $usedHs2)
                ->whereNotNull('hs2')
                ->whereNotNull('hs2_desc')
                ->select('hs2', 'hs2_desc')
                ->distinct()
                ->orderBy('hs2')
                ->get()
            : collect();

        $kabIds = $baseTx()->whereNotNull('t.kabkota_id')->distinct()->pluck('t.kabkota_id')->toArray();
        $kabkotas = !empty($kabIds)
            ? DB::table('master_kabkota')->whereIn('kabkota_id', $kabIds)->orderBy('nama_kabkota')->get()
            : collect();

        $kabEksporIds = $baseTx()->where('t.jenis_transaksi', 'Ekspor')->whereNotNull('t.kabkota_id')->distinct()->pluck('t.kabkota_id')->toArray();
        $kabImporIds = $baseTx()->where('t.jenis_transaksi', 'Impor')->whereNotNull('t.kabkota_id')->distinct()->pluck('t.kabkota_id')->toArray();
        $kabkotasByJenis = [
            'Ekspor' => !empty($kabEksporIds)
                ? DB::table('master_kabkota')->whereIn('kabkota_id', $kabEksporIds)->orderBy('nama_kabkota')->get()
                : collect(),
            'Impor' => !empty($kabImporIds)
                ? DB::table('master_kabkota')->whereIn('kabkota_id', $kabImporIds)->orderBy('nama_kabkota')->get()
                : collect(),
        ];

        $txNegIds = $baseTx()->whereNotNull('t.negara_id')->distinct()->pluck('t.negara_id')->toArray();
        $mtsNegIds = $baseMts()->whereNotNull('mts.negara_id')->distinct()->pluck('mts.negara_id')->toArray();
        $negIds = array_values(array_unique(array_map('intval', array_merge($txNegIds, $mtsNegIds))));
        $negaras = !empty($negIds)
            ? DB::table('master_negara')->whereIn('negara_id', $negIds)->orderBy('nama_negara')->get()
            : collect();

        $txPelIds = $baseTx()->whereNotNull('t.pelabuhan_id')->distinct()->pluck('t.pelabuhan_id')->toArray();
        $mtsPelIds = $baseMts()->whereNotNull('mts.pelabuhan_id')->distinct()->pluck('mts.pelabuhan_id')->toArray();
        $pelIds = array_values(array_unique(array_map('intval', array_merge($txPelIds, $mtsPelIds))));
        $pelabuhans = !empty($pelIds)
            ? DB::table('master_pelabuhan')->whereIn('pelabuhan_id', $pelIds)->orderBy('nama_pelabuhan')->get()
            : collect();

        $hasMigasTx = $this->migasClassifier->applyMigasFilter(
            $baseTx()->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id'),
            'h'
        )->exists();
        $hasMigasMts = $this->migasClassifier->applyMigasFilter(
            $baseMts()->leftJoin('master_hs as h', 'mts.hs_id', '=', 'h.hs_id'),
            'h'
        )->exists();
        $hasMigas = $hasMigasTx || $hasMigasMts;

        $hasNonMigasTx = $this->migasClassifier->applyNonMigasFilter(
            $baseTx()->leftJoin('master_hs as h', 't.hs_id', '=', 'h.hs_id'),
            'h'
        )->exists();
        $hasNonMigasMts = $this->migasClassifier->applyNonMigasFilter(
            $baseMts()->leftJoin('master_hs as h', 'mts.hs_id', '=', 'h.hs_id'),
            'h'
        )->exists();
        $hasNonMigas = $hasNonMigasTx || $hasNonMigasMts;

        $migasOptions = [];
        if ($hasNonMigas) {
            $migasOptions[] = 'Non-Migas';
        }
        if ($hasMigas) {
            $migasOptions[] = 'Migas';
        }

        return [
            'years' => $years,
            'years_by_jenis' => $yearsByJenis,
            'jenis_list' => $jenisList,
            'komoditis' => $komoditis,
            'kabkotas' => $kabkotas,
            'kabkotas_by_jenis' => $kabkotasByJenis,
            'negaras' => $negaras,
            'pelabuhans' => $pelabuhans,
            'migas_options' => $migasOptions,
        ];
    }

    /**
     * @param array<string, mixed> $sourceOpts
     * @return array<string, mixed>
     */
    private function serializeSourceFilterOptions(array $sourceOpts): array
    {
        $mapKab = fn ($k) => [
            'kabkota_id' => (int) $k->kabkota_id,
            'nama_kabkota' => (string) $k->nama_kabkota,
        ];

        return [
            'years' => $sourceOpts['years'],
            'years_by_jenis' => $sourceOpts['years_by_jenis'] ?? ['Ekspor' => [], 'Impor' => []],
            'jenis_list' => $sourceOpts['jenis_list'],
            'migas_options' => $sourceOpts['migas_options'],
            'komoditis' => $sourceOpts['komoditis']->map(fn ($k) => [
                'hs2' => (string) $k->hs2,
                'hs2_desc' => (string) $k->hs2_desc,
            ])->values()->all(),
            'kabkotas' => $sourceOpts['kabkotas']->map($mapKab)->values()->all(),
            'kabkotas_by_jenis' => [
                'Ekspor' => ($sourceOpts['kabkotas_by_jenis']['Ekspor'] ?? collect())->map($mapKab)->values()->all(),
                'Impor' => ($sourceOpts['kabkotas_by_jenis']['Impor'] ?? collect())->map($mapKab)->values()->all(),
            ],
            'negaras' => $sourceOpts['negaras']->map(fn ($n) => [
                'negara_id' => (int) $n->negara_id,
                'kode_negara' => (string) ($n->kode_negara ?? ''),
                'nama_negara' => (string) $n->nama_negara,
            ])->values()->all(),
            'pelabuhans' => $sourceOpts['pelabuhans']->map(fn ($p) => [
                'pelabuhan_id' => (int) $p->pelabuhan_id,
                'nama_pelabuhan' => (string) $p->nama_pelabuhan,
            ])->values()->all(),
        ];
    }

    /**
     * Menghitung perbandingan YoY Triwulanan (Q1–Q4 tahun berjalan vs Q yang sama tahun sebelumnya)
     * untuk Nilai (FOB/CIF) dan Volume (Netto kg), termasuk penanganan triwulan parsial/tidak lengkap.
     *
     * @param array<int, string> $nilaiCurrent
     * @param array<int, string> $beratCurrent
     * @param array<int, bool> $hasCurrent
     * @param array<int, string> $nilaiPrev
     * @param array<int, string> $beratPrev
     * @param array<int, bool> $hasPrev
     * @return array<int, array<string, mixed>>
     */
    public function buildQuarterlyYoyComparison(
        array $nilaiCurrent,
        array $beratCurrent,
        array $hasCurrent,
        array $nilaiPrev,
        array $beratPrev,
        array $hasPrev,
        int $tahun
    ): array {
        $namaBulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];
        $prevYear = $tahun - 1;
        $result = [];

        for ($q = 1; $q <= 4; $q++) {
            $start = ($q - 1) * 3 + 1;
            $end = $q * 3;
            $currMonths = [];
            $prevMonths = [];
            $currFobFull = '0.000000';
            $currBeratFull = '0.000000';
            $prevFobFull = '0.000000';
            $prevBeratFull = '0.000000';

            for ($m = $start; $m <= $end; $m++) {
                if (!empty($hasCurrent[$m])) {
                    $currMonths[] = $m;
                    $currFobFull = bcadd($currFobFull, $nilaiCurrent[$m] ?? '0.000000', 6);
                    $currBeratFull = bcadd($currBeratFull, $beratCurrent[$m] ?? '0.000000', 6);
                }
                if (!empty($hasPrev[$m])) {
                    $prevMonths[] = $m;
                    $prevFobFull = bcadd($prevFobFull, $nilaiPrev[$m] ?? '0.000000', 6);
                    $prevBeratFull = bcadd($prevBeratFull, $beratPrev[$m] ?? '0.000000', 6);
                }
            }

            $sharedMonths = array_values(array_intersect($currMonths, $prevMonths));
            $currCount = count($currMonths);
            $prevCount = count($prevMonths);
            $isPartial = ($currCount > 0 && $currCount < 3) || ($prevCount > 0 && $prevCount < 3);
            $isMatchedAdjusted = false;
            $fobYoy = null;
            $volumeYoy = null;

            $currNames = array_map(fn ($m) => $namaBulan[$m], $currMonths);
            $sharedNames = array_map(fn ($m) => $namaBulan[$m], $sharedMonths);
            $currCoverageText = !empty($currNames) ? implode(', ', $currNames) : 'Belum ada data';

            if ($currCount === 0) {
                $note = "Data Triwulan {$roman[$q]} {$tahun} belum tersedia.";
            } elseif (empty($sharedMonths)) {
                $missingCurrMonths = array_values(array_diff(range($start, $end), $currMonths));
                $missingCurrNames = array_map(fn ($m) => $namaBulan[$m], $missingCurrMonths);
                $note = !empty($missingCurrNames)
                    ? "Cakupan {$tahun}: {$currCoverageText} (" . implode(', ', $missingCurrNames) . " belum tersedia). Data pembanding Triwulan {$roman[$q]} {$prevYear} pada bulan yang setara ({$currCoverageText}) belum tersedia."
                    : "Cakupan penuh {$tahun} ({$currCoverageText}). Data pembanding Triwulan {$roman[$q]} {$prevYear} belum tersedia.";
            } elseif ($currMonths === $prevMonths) {
                $fobYoy = $this->calcBpsGrowth($currFobFull, $prevFobFull);
                $volumeYoy = $this->calcBpsGrowth($currBeratFull, $prevBeratFull);
                $note = $currCount === 3
                    ? "Triwulan penuh (3 bulan lengkap: {$currCoverageText}) dibandingkan Triwulan {$roman[$q]} {$prevYear}."
                    : "Triwulan parsial ({$currCoverageText} {$tahun}) dibandingkan periode setara ({$currCoverageText} {$prevYear}).";
            } else {
                // Jangan bandingkan 1-2 bulan dengan 3 bulan penuh secara mentah: sejajarkan pada bulan irisan yang setara
                $currMatchedFob = '0.000000';
                $prevMatchedFob = '0.000000';
                $currMatchedBerat = '0.000000';
                $prevMatchedBerat = '0.000000';

                foreach ($sharedMonths as $m) {
                    $currMatchedFob = bcadd($currMatchedFob, $nilaiCurrent[$m] ?? '0.000000', 6);
                    $prevMatchedFob = bcadd($prevMatchedFob, $nilaiPrev[$m] ?? '0.000000', 6);
                    $currMatchedBerat = bcadd($currMatchedBerat, $beratCurrent[$m] ?? '0.000000', 6);
                    $prevMatchedBerat = bcadd($prevMatchedBerat, $beratPrev[$m] ?? '0.000000', 6);
                }

                $fobYoy = $this->calcBpsGrowth($currMatchedFob, $prevMatchedFob);
                $volumeYoy = $this->calcBpsGrowth($currMatchedBerat, $prevMatchedBerat);
                $isMatchedAdjusted = true;
                $isPartial = true;
                $missingInPrev = array_values(array_diff($currMonths, $sharedMonths));
                $missingPrevNames = array_map(fn ($m) => $namaBulan[$m], $missingInPrev);
                $sharedLabel = implode(', ', $sharedNames);
                $missingPrevText = !empty($missingPrevNames)
                    ? '; pembanding ' . $prevYear . ' untuk ' . implode(', ', $missingPrevNames) . ' belum tersedia'
                    : '';
                $note = "Data triwulan belum lengkap (cakupan {$tahun}: {$currCoverageText}{$missingPrevText}). Pertumbuhan YoY dihitung setara hanya untuk bulan {$sharedLabel}.";
            }

            $result[$q] = [
                'triwulan' => $q,
                'label' => "Triwulan {$roman[$q]} ({$namaBulan[$start]}–{$namaBulan[$end]})",
                'short_label' => "Tw-{$roman[$q]}",
                'has_curr_data' => ($currCount > 0),
                'has_prev_data' => ($prevCount > 0),
                'curr_fob' => ($currCount > 0) ? (float) $currFobFull : null,
                'prev_fob' => ($prevCount > 0) ? (float) $prevFobFull : null,
                'curr_netto' => ($currCount > 0) ? (float) $currBeratFull : null,
                'prev_netto' => ($prevCount > 0) ? (float) $prevBeratFull : null,
                'fob_yoy' => $fobYoy,
                'volume_yoy' => $volumeYoy,
                'curr_months' => array_map(fn ($m) => sprintf('%02d', $m), $currMonths),
                'prev_months' => array_map(fn ($m) => sprintf('%02d', $m), $prevMonths),
                'matched_months' => array_map(fn ($m) => sprintf('%02d', $m), $sharedMonths),
                'is_complete' => ($currCount === 3 && $prevCount === 3),
                'is_partial' => $isPartial,
                'is_matched_months_adjusted' => $isMatchedAdjusted,
                'comparison_note' => $note,
            ];
        }

        return $result;
    }

    /**
     * Susun ringkasan ketersediaan bulan dan triwulan (1..12 & Q1..Q4) secara terpisah
     * untuk membedakan periode tidak tersedia (null) vs nilai kalkulasi riil nol (0.0).
     *
     * @param array<int, bool> $hasCurr
     * @param array<int, bool> $hasPrev
     * @return array<string, mixed>
     */
    public function buildCompletenessFromMonthFlags(array $hasCurr, array $hasPrev, int $tahun): array
    {
        $buildSide = static function (array $flags, int $year): array {
            $availMonths = [];
            $missingMonths = [];
            for ($m = 1; $m <= 12; $m++) {
                if (!empty($flags[$m])) {
                    $availMonths[] = $m;
                } else {
                    $missingMonths[] = $m;
                }
            }

            $quarters = [];
            $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];
            for ($q = 1; $q <= 4; $q++) {
                $start = ($q - 1) * 3 + 1;
                $qAvail = [];
                $qMiss = [];
                for ($m = $start; $m <= $start + 2; $m++) {
                    if (!empty($flags[$m])) {
                        $qAvail[] = $m;
                    } else {
                        $qMiss[] = $m;
                    }
                }
                $status = count($qAvail) === 3 ? 'complete' : (count($qAvail) > 0 ? 'partial' : 'empty');
                $quarters[] = [
                    'quarter' => $q,
                    'label' => "Tw-{$roman[$q]}",
                    'available_months' => $qAvail,
                    'missing_months' => $qMiss,
                    'is_complete' => count($qAvail) === 3,
                    'status' => $status,
                ];
            }

            return [
                'tahun' => $year,
                'available_months' => $availMonths,
                'missing_months' => $missingMonths,
                'available_count' => count($availMonths),
                'is_complete_year' => count($availMonths) === 12,
                'quarters' => $quarters,
            ];
        };

        return [
            'current' => $buildSide($hasCurr, $tahun),
            'previous' => $buildSide($hasPrev, $tahun - 1),
        ];
    }

    /**
     * Audit ketersediaan periode bulanan & triwulanan secara terpisah untuk 4 cakupan utama SIDATEX:
     * Distribusi Ekspor, Distribusi Impor, Neraca Ekspor, dan Neraca Impor.
     *
     * @param array<int, string> $allowedStatuses
     * @return array<string, mixed>
     */
    public function getAllScopesPeriodSummary(int $tahun, array $allowedStatuses): array
    {
        $statuses = $this->sanitizeAllowedStatuses($allowedStatuses);
        $targetYears = [sprintf('%04d', $tahun), sprintf('%04d', $tahun - 1)];

        $scopeFlags = [];
        foreach (['distribusi', 'neraca'] as $src) {
            foreach (['Ekspor', 'Impor'] as $jns) {
                $scopeFlags["{$src}|{$jns}"] = [
                    $tahun => array_fill(1, 12, false),
                    $tahun - 1 => array_fill(1, 12, false),
                ];
            }

            $txTable = $src === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';
            $rows = DB::table("{$txTable} as t")
                ->join('data_batches as b', 't.batch_id', '=', 'b.batch_id')
                ->where('b.tipe_sumber', $src)
                ->whereIn('b.status', $statuses)
                ->whereIn('t.tahun', $targetYears)
                ->whereNotIn('b.batch_id', function ($q) {
                    $q->select('batch_id')->from('trash')->whereNull('restored_at');
                })
                ->selectRaw('LOWER(b.jenis_data) as jenis_lower, t.tahun, t.bulan')
                ->distinct()
                ->get();

            foreach ($rows as $row) {
                $jKey = strtolower(trim((string) $row->jenis_lower)) === 'impor' ? 'Impor' : 'Ekspor';
                $yInt = (int) $row->tahun;
                $mInt = (int) $row->bulan;
                if (isset($scopeFlags["{$src}|{$jKey}"][$yInt][$mInt])) {
                    $scopeFlags["{$src}|{$jKey}"][$yInt][$mInt] = true;
                }
            }
        }

        $result = [];
        foreach ($scopeFlags as $key => $yearsMap) {
            $safeKey = str_replace('|', '_', strtolower($key));
            $result[$safeKey] = $this->buildCompletenessFromMonthFlags(
                $yearsMap[$tahun],
                $yearsMap[$tahun - 1],
                $tahun
            );
        }

        return $result;
    }
}
