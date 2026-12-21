<?php

namespace App\Services;

use App\Services\Contracts\DbfParserInterface;
use App\Services\Parsers\ImportDistributionDbfParser;
use Generator;

/**
 * Adapter kompatibilitas mundur untuk ImportDistributionParser lama.
 * Mewarisi implementasi baru ImportDistributionDbfParser agar seluruh pemanggil
 * legacy secara otomatis mendapatkan fitur pembacaan numerik bebas float.
 *
 * @deprecated Tidak lagi digunakan pada pipeline upload aktif. Gunakan
 *             \App\Services\Parsers\ImportDistributionDbfParser melalui
 *             \App\Services\DbfUploadValidationService::resolveParser() dan
 *             \App\Services\BrsDataProcessingService.
 */
class ImportDistributionParser implements DbfParserInterface
{
    protected ImportDistributionDbfParser $parser;

    public function __construct(DbfReaderService $dbfReader)
    {
        $this->parser = new ImportDistributionDbfParser($dbfReader);
    }

    public function inspect(string $filePath, ?string $originalFilename = null): array
    {
        return $this->parser->inspect($filePath, $originalFilename);
    }

    public function parseStream(string $filePath, ?int $limit = null, int $offset = 0, ?string $originalFilename = null): Generator
    {
        return $this->parser->parseStream($filePath, $limit, $offset, $originalFilename);
    }
}
