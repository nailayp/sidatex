<?php

namespace App\Support;

class ExportFilename
{
    /**
     * Sanitize segmen nama file agar aman di Windows dan sistem berkas modern.
     */
    public static function sanitize(string $text): string
    {
        $clean = preg_replace('/[\\\\\/:\*\?"<>\|]+/', '_', $text) ?? '';
        $clean = preg_replace('/[^A-Za-z0-9\-_]+/', '_', $clean) ?? '';
        $clean = preg_replace('/_+/', '_', $clean) ?? '';

        return trim($clean, '_-') ?: 'Laporan_SIDATEX';
    }

    /**
     * Penanda waktu WIB agar unduhan berulang tidak menimpa berkas sebelumnya.
     */
    public static function timestamp(): string
    {
        return now()->timezone('Asia/Jakarta')->format('Y-m-d_His');
    }

    /**
     * Nama berkas PDF visualisasi Dashboard sesuai judul visual, jenis, dan periode.
     *
     * @param array<string, mixed> $payload
     */
    public static function dashboardPdf(string $chartKey, array $payload): string
    {
        $chartKey = strtolower(trim($chartKey));
        $jenisRaw = (string) ($payload['jenis'] ?? 'Ekspor');
        $jenisSlug = match ($jenisRaw) {
            'Impor' => 'Impor',
            'Neraca' => 'Neraca',
            default => 'Ekspor',
        };
        $ctx = $payload['filter_context'] ?? [];
        $periodeSlug = trim((string) ($ctx['periode_slug'] ?? ''));

        $base = match ($chartKey) {
            'all' => $jenisSlug === 'Neraca'
                ? 'Dashboard_Neraca_Perdagangan'
                : "Dashboard_{$jenisSlug}",
            'tren_nilai' => "Tren_Nilai_{$jenisSlug}",
            'tren_netto' => "Perkembangan_Volume_{$jenisSlug}",
            'migas_nilai' => "Perbandingan_Nilai_Migas_{$jenisSlug}",
            'migas_netto' => "Perbandingan_Volume_Migas_{$jenisSlug}",
            'top_negara' => "Peringkat_Negara_Mitra_{$jenisSlug}",
            'top_komoditi' => "Peringkat_Komoditas_{$jenisSlug}",
            'pertumbuhan_mom' => "Pertumbuhan_MoM_{$jenisSlug}",
            'peta_kabkota' => "Peta_Wilayah_Riau_{$jenisSlug}",
            'kabkota_bar' => "Distribusi_KabKota_Riau_{$jenisSlug}",
            'neraca_compare' => 'Komparasi_Ekspor_Impor',
            'proporsi_migas' => "Proporsi_Migas_Non_Migas_{$jenisSlug}",
            default => "Visualisasi_{$jenisSlug}",
        };

        $parts = array_filter([$base, $periodeSlug !== '' ? $periodeSlug : null, self::timestamp()]);

        return self::sanitize(implode('_', $parts)) . '.pdf';
    }

    /**
     * Nama berkas Excel tabel Dashboard sesuai judul tabel, jenis, metodologi, dan periode.
     *
     * @param array<string, mixed> $payload
     */
    public static function dashboardExcel(string $tableKey, array $payload): string
    {
        $tableKey = strtolower(trim($tableKey));
        $jenisRaw = (string) ($payload['jenis'] ?? 'Ekspor');
        $jenisSlug = match ($jenisRaw) {
            'Impor' => 'Impor',
            'Neraca' => 'Neraca',
            default => 'Ekspor',
        };
        $sumberSlug = strtolower((string) ($payload['tipe_sumber'] ?? 'distribusi')) === 'neraca'
            ? 'Neraca'
            : 'Distribusi';
        $ctx = $payload['filter_context'] ?? [];
        $periodeSlug = trim((string) ($ctx['periode_slug'] ?? ''));

        $base = match ($tableKey) {
            'ts_bulan_fob' => "Rekap_{$jenisSlug}_Bulanan",
            'ts_bulan_netto' => "Rekap_Volume_Netto_{$jenisSlug}_Bulanan",
            'ts_triwulan_fob' => "Rekap_{$jenisSlug}_Triwulanan",
            'negara_detail' => "Rincian_Negara_Mitra_{$jenisSlug}",
            'komoditi_detail' => "Rincian_Komoditas_{$jenisSlug}",
            'pelabuhan_detail' => "Rincian_Pelabuhan_{$jenisSlug}",
            'growth_mom' => "Pertumbuhan_MoM_{$jenisSlug}",
            'growth_qoq' => "Pertumbuhan_QoQ_{$jenisSlug}",
            'trade_balance_monthly' => 'Neraca_Perdagangan_Bulanan',
            default => "Data_{$jenisSlug}",
        };

        $parts = array_filter([$base, $sumberSlug, $periodeSlug !== '' ? $periodeSlug : null, self::timestamp()]);

        return self::sanitize(implode('_', $parts)) . '.xlsx';
    }

    /**
     * Nama berkas Excel daftar batch Manajemen Data.
     */
    public static function batchListExcel(?string $tipeSumber = null, ?string $jenisData = null, ?string $status = null): string
    {
        $parts = ['Daftar_Batch_Data'];
        if ($tipeSumber && strtoupper($tipeSumber) !== 'ALL') {
            $parts[] = ucfirst(strtolower(trim($tipeSumber)));
        }
        if ($jenisData && strtoupper($jenisData) !== 'ALL') {
            $parts[] = ucfirst(strtolower(trim($jenisData)));
        }
        if ($status && strtoupper($status) !== 'ALL') {
            $parts[] = strtoupper(trim($status));
        }
        $parts[] = self::timestamp();

        return self::sanitize(implode('_', $parts)) . '.xlsx';
    }

    /**
     * Nama berkas Excel detail transaksi per batch tanpa menggunakan nama file DBF mentah.
     */
    public static function batchDetailExcel(object $batch): string
    {
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $jenis = ucfirst(strtolower(trim((string) ($batch->jenis_data ?? 'Perdagangan'))));
        $bulanInt = (int) ($batch->periode_bulan ?? 0);
        $tahunInt = (int) ($batch->periode_tahun ?? 0);

        $parts = ['Transaksi', $jenis];
        if ($bulanInt >= 1 && $bulanInt <= 12) {
            $parts[] = $namaBulan[$bulanInt];
        }
        if ($tahunInt >= 2000 && $tahunInt <= 2099) {
            $parts[] = sprintf('%04d', $tahunInt);
        }
        $parts[] = 'Batch_' . (int) ($batch->batch_id ?? 0);
        $parts[] = self::timestamp();

        return self::sanitize(implode('_', $parts)) . '.xlsx';
    }
}
