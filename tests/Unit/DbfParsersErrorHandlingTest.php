<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DbfReaderService;
use App\Services\Parsers\ExportDistributionDbfParser;
use App\Services\Parsers\ExportNeracaDbfParser;
use App\Services\Parsers\ImportDistributionDbfParser;
use App\Services\Parsers\ImportNeracaDbfParser;
use Exception;
use Tests\TestCase;

class DbfParsersErrorHandlingTest extends TestCase
{
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_string($file) && file_exists($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_all_four_parsers_throw_file_not_found_before_format_check(): void
    {
        $reader = new DbfReaderService();
        $parsers = [
            ExportNeracaDbfParser::class => new ExportNeracaDbfParser($reader),
            ExportDistributionDbfParser::class => new ExportDistributionDbfParser($reader),
            ImportDistributionDbfParser::class => new ImportDistributionDbfParser($reader),
            ImportNeracaDbfParser::class => new ImportNeracaDbfParser($reader),
        ];

        $missingPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nonexistent_dbf_' . uniqid('', true) . '.dbf';

        foreach ($parsers as $name => $parser) {
            try {
                $parser->inspect($missingPath);
                $this->fail("{$name} wajib melempar Exception saat file tidak ditemukan.");
            } catch (Exception $e) {
                $this->assertStringContainsString('Berkas DBF tidak ditemukan', $e->getMessage(), "{$name} harus melaporkan file tidak ditemukan, bukan format tidak valid.");
                $this->assertStringNotContainsString('bukan format DBF', $e->getMessage());
            }
        }
    }

    public function test_all_four_parsers_throw_invalid_format_when_file_exists_with_corrupt_header(): void
    {
        $reader = new DbfReaderService();
        $parsers = [
            ExportNeracaDbfParser::class => new ExportNeracaDbfParser($reader),
            ExportDistributionDbfParser::class => new ExportDistributionDbfParser($reader),
            ImportDistributionDbfParser::class => new ImportDistributionDbfParser($reader),
            ImportNeracaDbfParser::class => new ImportNeracaDbfParser($reader),
        ];

        $invalidFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invalid_format_' . uniqid('', true) . '.dbf';
        file_put_contents($invalidFile, 'NOT_A_VALID_DBASE_HEADER_CONTENT');
        $this->tempFiles[] = $invalidFile;

        foreach ($parsers as $name => $parser) {
            try {
                $parser->inspect($invalidFile);
                $this->fail("{$name} wajib melempar Exception saat format DBF tidak valid.");
            } catch (Exception $e) {
                $this->assertStringContainsString('Berkas bukan format DBF (dBase III) yang valid.', $e->getMessage(), "{$name} gagal mengenali format DBF tidak valid.");
            }
        }
    }

    public function test_all_four_parsers_still_inspect_valid_dbf_files_successfully(): void
    {
        $reader = new DbfReaderService();
        $cases = [
            [
                new ExportNeracaDbfParser($reader),
                base_path('referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2601_PROVORIG_based.DBF'),
                2026,
                1,
            ],
            [
                new ExportDistributionDbfParser($reader),
                base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2601_POD_based.DBF'),
                2026,
                1,
            ],
            [
                new ImportDistributionDbfParser($reader),
                base_path('referensi_bps/impor_distribusi/2026/14_impor_atap_kdprov_0126.DBF'),
                2026,
                1,
            ],
            [
                new ImportNeracaDbfParser($reader),
                base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_0126.DBF'),
                2026,
                1,
            ],
        ];

        foreach ($cases as [$parser, $path, $expectedYear, $expectedMonth]) {
            $this->assertFileExists($path);
            $meta = $parser->inspect($path, basename($path));
            $this->assertSame($expectedYear, (int) ($meta['tahun'] ?? 0));
            $this->assertSame($expectedMonth, (int) ($meta['bulan'] ?? 0));
            $this->assertGreaterThan(0, (int) ($meta['total_baris'] ?? 0));
        }
    }
}
