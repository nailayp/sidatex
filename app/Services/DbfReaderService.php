<?php

namespace App\Services;

use Exception;
use Generator;

/**
 * Native PHP reader for dBase III (.DBF) files.
 * Membaca struktur dan data dBase III secara streaming tanpa ekstensi eksternal C.
 * Mematuhi prinsip unslop: Zero Boilerplate, PSR-12, dan Clean Query Optimization.
 *
 * Catatan Presisi Numerik:
 * Seluruh field numerik ('N' dan 'F') dipertahankan sebagai representasi string ASCII asli
 * atau dinormalisasi via sanitizeDecimalString() untuk mencegah distorsi floating-point IEEE 754.
 */
class DbfReaderService
{
    /**
     * Memeriksa apakah berkas memiliki signature valid dBase III (0x03, 0x83, 0x8B).
     */
    public function isDbf(string $filePath): bool
    {
        if (!file_exists($filePath)) {
            return false;
        }

        if (!is_readable($filePath)) {
            throw new Exception("Berkas DBF sedang terkunci atau tidak memiliki izin akses baca oleh sistem operasi.");
        }

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            throw new Exception("Berkas DBF tidak dapat dibuka karena sedang dikunci oleh aplikasi lain (misalnya DBF Viewer atau Excel). Tutup aplikasi tersebut terlebih dahulu lalu coba lagi.");
        }

        $firstByte = ord(fread($fp, 1));
        fclose($fp);

        return in_array($firstByte, [0x03, 0x83, 0x8B], true);
    }

    /**
     * Memastikan berkas ada di disk dan memiliki header format dBase III yang valid.
     *
     * @throws Exception
     */
    public function assertValidDbf(string $filePath): void
    {
        if (!file_exists($filePath)) {
            throw new Exception("Berkas DBF tidak ditemukan: {$filePath}");
        }

        if (!$this->isDbf($filePath)) {
            throw new Exception("Berkas bukan format DBF (dBase III) yang valid.");
        }
    }

    /**
     * Membaca metadata dan struktur field dari header berkas DBF.
     *
     * @param string $filePath
     * @return array
     * @throws Exception
     */
    public function getHeader(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new Exception("Berkas DBF tidak ditemukan: {$filePath}");
        }

        if (!is_readable($filePath)) {
            throw new Exception("Berkas DBF sedang terkunci atau tidak memiliki izin akses baca oleh sistem operasi: {$filePath}");
        }

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            throw new Exception("Gagal membuka berkas DBF (mungkin sedang terkunci): {$filePath}");
        }

        $headerRaw = fread($fp, 32);
        if (strlen($headerRaw) < 32) {
            fclose($fp);
            throw new Exception("Berkas DBF corrupt atau tidak valid (header kurang dari 32 byte).");
        }

        $header = unpack('Cversion/Cy/Cm/Cd/Vnum_records/vheader_len/vrecord_len', $headerRaw);
        $numRecords = $header['num_records'];
        $headerLen = $header['header_len'];
        $recordLen = $header['record_len'];

        $fields = [];
        while (ftell($fp) < $headerLen - 1) {
            $fieldHeader = fread($fp, 32);
            if (strlen($fieldHeader) < 32 || ord($fieldHeader[0]) === 0x0D) {
                break;
            }
            $name = rtrim(substr($fieldHeader, 0, 11), "\0 ");
            $type = chr(ord($fieldHeader[11]));
            $len = ord($fieldHeader[16]);
            $dec = ord($fieldHeader[17]);

            $fields[$name] = [
                'name' => $name,
                'type' => $type,
                'len' => $len,
                'dec' => $dec,
            ];
        }

        fclose($fp);

        return [
            'version' => $header['version'],
            'last_update' => sprintf('%04d-%02d-%02d', 1900 + $header['y'], $header['m'], $header['d']),
            'num_records' => $numRecords,
            'header_len' => $headerLen,
            'record_len' => $recordLen,
            'fields' => $fields,
        ];
    }

    /**
     * Stream baris data DBF menggunakan generator untuk efisiensi memori (flat memory usage).
     *
     * @param string $filePath
     * @param int|null $limit
     * @param int $offset
     * @param bool $rawNumericString Jika true, field N/F dikembalikan apa adanya sebagai string teks asli tanpa konversi float
     * @return Generator
     * @throws Exception
     */
    public function streamRecords(string $filePath, ?int $limit = null, int $offset = 0, bool $rawNumericString = true): Generator
    {
        $meta = $this->getHeader($filePath);
        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            throw new Exception("Gagal membuka berkas DBF untuk pembacaan stream: {$filePath}");
        }

        $fields = $meta['fields'];
        $recordLen = $meta['record_len'];
        $totalRecords = $meta['num_records'];

        $startPos = $meta['header_len'] + ($offset * $recordLen);
        fseek($fp, $startPos);

        $yielded = 0;
        for ($i = $offset; $i < $totalRecords; $i++) {
            if ($limit !== null && $yielded >= $limit) {
                break;
            }

            $raw = fread($fp, $recordLen);
            if (strlen($raw) < $recordLen) {
                break;
            }

            // 0x2A (*) menandakan record ditandai terhapus (deleted record dBase)
            if (ord($raw[0]) === 0x2A) {
                continue;
            }

            $record = [];
            $pos = 1; // Lewati byte deletion flag

            foreach ($fields as $fieldName => $fieldMeta) {
                $rawVal = substr($raw, $pos, $fieldMeta['len']);
                $pos += $fieldMeta['len'];

                // Bersihkan spasi kosong dan null byte
                $val = trim($rawVal, " \t\n\r\0\x0B");

                if ($rawNumericString) {
                    // Simpan representasi string murni tanpa float casting untuk menjaga presisi penuh
                    $record[$fieldName] = $val;
                } else {
                    // Fallback kompatibilitas jika pemanggil meminta casting lama
                    if ($fieldMeta['type'] === 'N' || $fieldMeta['type'] === 'F') {
                        if ($val === '') {
                            $record[$fieldName] = 0;
                        } elseif ($fieldMeta['dec'] > 0) {
                            $record[$fieldName] = (float)$val;
                        } else {
                            $record[$fieldName] = (int)$val;
                        }
                    } else {
                        $record[$fieldName] = $val;
                    }
                }
            }

            yield $record;
            $yielded++;
        }

        fclose($fp);
    }

    /**
     * Membaca seluruh baris data ke dalam array (khusus sampel atau berkas kecil).
     *
     * @param string $filePath
     * @param int|null $limit
     * @return array
     * @throws Exception
     */
    public function readAll(string $filePath, ?int $limit = null): array
    {
        $records = [];
        foreach ($this->streamRecords($filePath, $limit) as $rec) {
            $records[] = $rec;
        }

        return $records;
    }

    /**
     * Mem-parsing string numerik mentah menjadi struktur eksplisit yang membedakan:
     * - 'null'    : kosong / tidak tersedia / null (JANGAN diubah menjadi 0)
     * - 'ok'      : angka valid (termasuk 0 asli dan notasi ilmiah e/E)
     * - 'invalid' : string bukan angka yang gagal diproses
     *
     * @param string|null $rawValue
     * @param int $decimals
     * @return array{status:string, value:?string, raw:?string}
     */
    public static function parseNullableDecimal(?string $rawValue, int $decimals = 6): array
    {
        if ($rawValue === null) {
            return ['status' => 'null', 'value' => null, 'raw' => null];
        }

        $clean = trim($rawValue);
        if ($clean === '') {
            return ['status' => 'null', 'value' => null, 'raw' => ''];
        }

        $expanded = self::expandScientificDecimal($clean);
        if ($expanded === null || !preg_match('/^-?(?:\d+\.?\d*|\.\d+)$/', $expanded)) {
            return ['status' => 'invalid', 'value' => null, 'raw' => $clean];
        }

        return [
            'status' => 'ok',
            'value' => self::formatNormalizedDecimal($expanded, $decimals),
            'raw' => $clean,
        ];
    }

    /**
     * Mem-parsing string angka dari sel Excel/spreadsheet (mendukung pemisah ribuan/desimal
     * gaya Indonesia maupun AS) tanpa mengonversi null menjadi nol.
     *
     * @return array{status:string, value:?string, raw:?string}
     */
    public static function parseSpreadsheetNumeric(?string $rawValue, int $decimals = 6): array
    {
        if ($rawValue === null) {
            return ['status' => 'null', 'value' => null, 'raw' => null];
        }

        $trimmed = trim($rawValue);
        if ($trimmed === '') {
            return ['status' => 'null', 'value' => null, 'raw' => ''];
        }

        $clean = str_replace([' ', "\xc2\xa0"], '', $trimmed);
        if (str_contains($clean, '.') && str_contains($clean, ',')) {
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', $clean);
        }

        return self::parseNullableDecimal($clean, $decimals);
    }

    /**
     * Sanitasi dan normalisasi string angka desimal untuk penyimpanan presisi tinggi ke MySQL DECIMAL(20,6).
     * Bekerja murni pada level manipulasi string tanpa pernah mengonversi ke float.
     *
     * @param string|null $rawValue
     * @param int $decimals Skala desimal target (default 6 desimal)
     * @return string
     */
    public static function sanitizeDecimalString(?string $rawValue, int $decimals = 6): string
    {
        $parsed = self::parseNullableDecimal($rawValue, $decimals);
        if ($parsed['status'] === 'ok' && $parsed['value'] !== null) {
            return $parsed['value'];
        }

        return '0.' . str_repeat('0', $decimals);
    }

    /**
     * Mengubah notasi ilmiah (mis. 1.25E+4 atau 5.2e-3) menjadi string desimal tanpa float casting.
     */
    private static function expandScientificDecimal(string $value): ?string
    {
        $clean = trim($value);
        if (!preg_match('/^([+-])?(?:(\d+)(?:\.(\d*))?|\.(\d+))(?:[eE]([+-]?\d+))?$/', $clean, $m)) {
            return null;
        }

        $sign = (($m[1] ?? '') === '-') ? '-' : '';
        $intPart = $m[2] ?? '';
        $fracPart = ($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? '');
        $exp = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : 0;

        $digits = $intPart . $fracPart;
        $decPos = strlen($intPart) + $exp;

        if ($decPos <= 0) {
            return $sign . '0.' . str_repeat('0', -$decPos) . $digits;
        }

        if ($decPos >= strlen($digits)) {
            return $sign . $digits . str_repeat('0', $decPos - strlen($digits));
        }

        return $sign . substr($digits, 0, $decPos) . '.' . substr($digits, $decPos);
    }

    /**
     * Memformat string desimal polos ke skala desimal tetap tanpa kehilangan presisi.
     */
    private static function formatNormalizedDecimal(string $plainDecimal, int $decimals): string
    {
        $sign = '';
        $clean = $plainDecimal;
        if (str_starts_with($clean, '-')) {
            $sign = '-';
            $clean = substr($clean, 1);
        }

        if (str_contains($clean, '.')) {
            [$intPart, $fracPart] = explode('.', $clean, 2);
        } else {
            $intPart = $clean;
            $fracPart = '';
        }

        $intPart = ltrim($intPart, '0');
        if ($intPart === '') {
            $intPart = '0';
        }

        $fracPart = rtrim($fracPart);
        if (strlen($fracPart) > $decimals) {
            $fracPart = substr($fracPart, 0, $decimals);
        } else {
            $fracPart = str_pad($fracPart, $decimals, '0', STR_PAD_RIGHT);
        }

        // Hindari representasi '-0.000000'
        if ($sign === '-' && $intPart === '0' && trim($fracPart, '0') === '') {
            $sign = '';
        }

        return $sign . $intPart . '.' . $fracPart;
    }

    /**
     * Mengekstrak pasangan kolom dinamis volume (BMMYY) / nilai (NMMYY) dan periode aktual
     * untuk berkas DBF Impor. Beberapa berkas historis BPS (mis. Impor Neraca 2025)
     * menggunakan ulang header template B1026/N1026 sementara periode aslinya tercatat
     * pada nama berkas (mis. *_0125.dbf untuk Januari 2025).
     *
     * @param array<int, string> $fields
     * @return array{vol_col:string, val_col:string, bulan:int, tahun:int}
     * @throws Exception
     */
    public static function resolveImportDynamicColumns(
        array $fields,
        ?string $originalFilename = null,
        string $contextLabel = 'Impor'
    ): array {
        $volCols = [];
        $valCols = [];
        $fallbackVolCol = null;
        $fallbackValCol = null;
        $colBulan = null;
        $colTahun = null;

        foreach ($fields as $f) {
            if (preg_match('/^B(\d{2})(\d{2})$/i', $f, $matches)) {
                $mm = (int) $matches[1];
                $yy = (int) $matches[2];
                $fallbackVolCol = $f;
                if ($mm >= 1 && $mm <= 12) {
                    $volCols[sprintf('%02d%02d', $mm, $yy)] = $f;
                    $colBulan = $mm;
                    $colTahun = 2000 + $yy;
                }
            } elseif (preg_match('/^N(\d{2})(\d{2})$/i', $f, $matches)) {
                $mm = (int) $matches[1];
                $yy = (int) $matches[2];
                $fallbackValCol = $f;
                if ($mm >= 1 && $mm <= 12) {
                    $valCols[sprintf('%02d%02d', $mm, $yy)] = $f;
                    if ($colBulan === null) {
                        $colBulan = $mm;
                        $colTahun = 2000 + $yy;
                    }
                }
            }
        }

        if (!$fallbackVolCol || !$fallbackValCol) {
            throw new Exception("Kolom dinamis volume (BMMYY) atau nilai (NMMYY) tidak ditemukan pada berkas {$contextLabel}.");
        }

        $volCol = $fallbackVolCol;
        $valCol = $fallbackValCol;
        $bulan = $colBulan;
        $tahun = $colTahun;

        $filenamePeriod = self::extractImportPeriodFromFilename($originalFilename);
        if ($filenamePeriod !== null) {
            $bulan = $filenamePeriod['bulan'];
            $tahun = $filenamePeriod['tahun'];
            $periodKey = sprintf('%02d%02d', $bulan, $tahun % 100);
            if (isset($volCols[$periodKey])) {
                $volCol = $volCols[$periodKey];
            }
            if (isset($valCols[$periodKey])) {
                $valCol = $valCols[$periodKey];
            }
        }

        if ($bulan === null || $bulan < 1 || $bulan > 12 || $tahun === null || $tahun < 2000) {
            throw new Exception("Periode transaksi (bulan/tahun) tidak valid pada berkas {$contextLabel}.");
        }

        return [
            'vol_col' => $volCol,
            'val_col' => $valCol,
            'bulan' => $bulan,
            'tahun' => $tahun,
        ];
    }

    /**
     * Mengekstrak periode bulan & tahun dari nama berkas DBF Impor (mis. _0125.dbf -> 01/2025).
     * Mengabaikan angka di tengah prefiks panjang (mis. timestamp 10 digit atau kode KPPBC 6 digit).
     *
     * @return array{bulan:int, tahun:int}|null
     */
    public static function extractImportPeriodFromFilename(?string $originalFilename): ?array
    {
        if ($originalFilename === null || trim($originalFilename) === '') {
            return null;
        }

        $stem = pathinfo(basename($originalFilename), PATHINFO_FILENAME);
        if ($stem === '') {
            return null;
        }

        // Format eksplisit tahun 4 digit: YYYY-MM atau YYYYMM
        if (preg_match_all('/(?:^|[^0-9])(20\d{2})[-_\s]?(0[1-9]|1[0-2])(?=[^0-9]|$)/', $stem, $matches) && !empty($matches[0])) {
            return [
                'tahun' => (int) end($matches[1]),
                'bulan' => (int) end($matches[2]),
            ];
        }

        // Format eksplisit MM-YYYY / MM_YYYY
        if (preg_match_all('/(?:^|[^0-9])(0[1-9]|1[0-2])[-_\s](20\d{2})(?=[^0-9]|$)/', $stem, $matches) && !empty($matches[0])) {
            return [
                'bulan' => (int) end($matches[1]),
                'tahun' => (int) end($matches[2]),
            ];
        }

        // Format baku BPS Impor: token 4 digit MMYY berdiri sendiri (mis. _0125, _1026, _0125 (1))
        if (preg_match_all('/(?:^|[^0-9])(0[1-9]|1[0-2])([123]\d)(?=[^0-9]|$)/', $stem, $matches) && !empty($matches[0])) {
            return [
                'bulan' => (int) end($matches[1]),
                'tahun' => 2000 + (int) end($matches[2]),
            ];
        }

        return null;
    }

    /**
     * Mengonversi nilai serial date Excel (epoch 1900) atau string tanggal ke DateTimeImmutable.
     */
    public static function parseExcelDateValue(mixed $rawValue): ?\DateTimeImmutable
    {
        if ($rawValue === null) {
            return null;
        }

        if ($rawValue instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($rawValue);
        }

        $str = trim((string) $rawValue);
        if ($str === '') {
            return null;
        }

        // Excel serial date 1970-01-01 (25569) s.d. 2099-12-31 (73050)
        if (is_numeric($str)) {
            $num = (float) $str;
            if ($num >= 25569 && $num <= 73050) {
                $days = (int) floor($num);
                return (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))->modify("+{$days} days");
            }
            return null;
        }

        // ISO / Y-M-D atau Y/M/D atau Y-M
        if (preg_match('/^(20\d{2})[-\/.](0?[1-9]|1[0-2])(?:[-\/.](\d{1,2}))?(?:\s+.*)?$/', $str, $m)) {
            $day = isset($m[3]) ? max(1, min(28, (int) $m[3])) : 1;
            return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], $day), new \DateTimeZone('UTC'));
        }

        // DD/MM/YYYY atau MM/DD/YYYY (fallback bila bulan > 12) atau MM/YYYY
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](20\d{2})(?:\s+.*)?$/', $str, $m)) {
            $first = (int) $m[1];
            $second = (int) $m[2];
            $month = ($second >= 1 && $second <= 12) ? $second : (($first >= 1 && $first <= 12) ? $first : null);
            if ($month !== null) {
                return new \DateTimeImmutable(sprintf('%04d-%02d-01', (int) $m[3], $month), new \DateTimeZone('UTC'));
            }
        }

        if (preg_match('/^(0?[1-9]|1[0-2])[-\/.](20\d{2})$/', $str, $m)) {
            return new \DateTimeImmutable(sprintf('%04d-%02d-01', (int) $m[2], (int) $m[1]), new \DateTimeZone('UTC'));
        }

        return null;
    }

    /**
     * Mem-parsing nilai sel Excel menjadi tahun 4 digit (mendukung angka 2/4 digit, string tanggal, & Excel serial date).
     */
    public static function parseSpreadsheetYear(mixed $rawValue): ?int
    {
        if ($rawValue === null) {
            return null;
        }

        $str = trim((string) $rawValue);
        if ($str === '') {
            return null;
        }

        if (is_numeric($str)) {
            $num = (float) $str;
            if (abs($num - round($num)) < 0.000001) {
                $intVal = (int) round($num);
                if ($intVal >= 2000 && $intVal <= 2099) {
                    return $intVal;
                }
                if ($intVal >= 0 && $intVal <= 99) {
                    return 2000 + $intVal;
                }
            }
        }

        $date = self::parseExcelDateValue($rawValue);
        return $date ? (int) $date->format('Y') : null;
    }

    /**
     * Mem-parsing nilai sel Excel menjadi nomor bulan 1..12 (mendukung angka, nama bulan ID/EN, tanggal, & serial date).
     */
    public static function parseSpreadsheetMonth(mixed $rawValue): ?int
    {
        if ($rawValue === null) {
            return null;
        }

        $str = trim((string) $rawValue);
        if ($str === '') {
            return null;
        }

        if (is_numeric($str)) {
            $num = (float) $str;
            if (abs($num - round($num)) < 0.000001) {
                $intVal = (int) round($num);
                if ($intVal >= 1 && $intVal <= 12) {
                    return $intVal;
                }
            }
        }

        $lower = mb_strtolower($str);
        $monthMap = [
            'januari' => 1, 'january' => 1, 'jan' => 1,
            'februari' => 2, 'february' => 2, 'feb' => 2,
            'maret' => 3, 'march' => 3, 'mar' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'june' => 6, 'jun' => 6,
            'juli' => 7, 'july' => 7, 'jul' => 7,
            'agustus' => 8, 'august' => 8, 'agu' => 8, 'ags' => 8, 'aug' => 8,
            'september' => 9, 'sep' => 9, 'sept' => 9,
            'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
            'november' => 11, 'nov' => 11,
            'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
        ];
        if (isset($monthMap[$lower])) {
            return $monthMap[$lower];
        }

        $date = self::parseExcelDateValue($rawValue);
        return $date ? (int) $date->format('n') : null;
    }
}
