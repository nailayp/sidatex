<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;

/**
 * Single Source of Truth klasifikasi Migas / Non-Migas SIDATEX.
 *
 * Mengacu strictly pada master_hs.oilgrp_code:
 * - 1 (non-placeholder) => MIGAS
 * - 0 (non-placeholder) => NON_MIGAS
 * - NULL, placeholder (is_placeholder = 1), atau HS unmapped => UNCLASSIFIED (tidak pernah masuk MIGAS).
 */
class HsMigasClassifier
{
    public const CATEGORY_MIGAS = 'MIGAS';
    public const CATEGORY_NON_MIGAS = 'NON_MIGAS';
    public const CATEGORY_UNCLASSIFIED = 'UNCLASSIFIED';

    public function classify(?object $hs): string
    {
        if ($hs === null || (bool) ($hs->is_placeholder ?? false)) {
            return self::CATEGORY_UNCLASSIFIED;
        }

        $oilgrpCode = $hs->oilgrp_code ?? null;
        if ($oilgrpCode === null || $oilgrpCode === '') {
            return self::CATEGORY_UNCLASSIFIED;
        }

        $code = (int) $oilgrpCode;
        if ($code === 1) {
            return self::CATEGORY_MIGAS;
        }
        if ($code === 0) {
            return self::CATEGORY_NON_MIGAS;
        }

        return self::CATEGORY_UNCLASSIFIED;
    }

    public function isMigas(?object $hs): bool
    {
        return $this->classify($hs) === self::CATEGORY_MIGAS;
    }

    public function isNonMigas(?object $hs): bool
    {
        return $this->classify($hs) === self::CATEGORY_NON_MIGAS;
    }

    public function previewLabel(?object $hs): string
    {
        return match ($this->classify($hs)) {
            self::CATEGORY_MIGAS => 'MIGAS',
            self::CATEGORY_NON_MIGAS => 'NON MIGAS',
            default => 'UNMAPPED',
        };
    }

    public function migasSqlCondition(string $hsAlias = 'h'): string
    {
        return "({$hsAlias}.hs_id IS NOT NULL AND COALESCE({$hsAlias}.is_placeholder, 0) = 0 AND {$hsAlias}.oilgrp_code = 1)";
    }

    public function nonMigasSqlCondition(string $hsAlias = 'h'): string
    {
        return "({$hsAlias}.hs_id IS NOT NULL AND COALESCE({$hsAlias}.is_placeholder, 0) = 0 AND {$hsAlias}.oilgrp_code = 0)";
    }

    public function applyMigasFilter(Builder $query, string $hsAlias = 'h'): Builder
    {
        return $query->whereRaw($this->migasSqlCondition($hsAlias));
    }

    public function applyNonMigasFilter(Builder $query, string $hsAlias = 'h'): Builder
    {
        return $query->whereRaw($this->nonMigasSqlCondition($hsAlias));
    }

    public function applyFilter(Builder $query, string $filterValue, string $hsAlias = 'h'): Builder
    {
        return $filterValue === 'Migas'
            ? $this->applyMigasFilter($query, $hsAlias)
            : $this->applyNonMigasFilter($query, $hsAlias);
    }
}
