<?php

namespace Tests\Unit;

use App\Support\PeriodYearHelper;
use PHPUnit\Framework\TestCase;

class PeriodYearHelperTest extends TestCase
{
    public function test_parse_quarter_number_accepts_numeric_and_aliases_case_insensitively(): void
    {
        $this->assertSame(1, PeriodYearHelper::parseQuarterNumber(1));
        $this->assertSame(2, PeriodYearHelper::parseQuarterNumber('2'));
        $this->assertSame(3, PeriodYearHelper::parseQuarterNumber(' 3 '));
        $this->assertSame(4, PeriodYearHelper::parseQuarterNumber('4'));

        $this->assertSame(1, PeriodYearHelper::parseQuarterNumber('Tw-I'));
        $this->assertSame(2, PeriodYearHelper::parseQuarterNumber('tw-ii'));
        $this->assertSame(3, PeriodYearHelper::parseQuarterNumber('  TW-III  '));
        $this->assertSame(4, PeriodYearHelper::parseQuarterNumber('Tw-iV'));

        $this->assertSame(1, PeriodYearHelper::parseQuarterNumber('Triwulan I'));
        $this->assertSame(2, PeriodYearHelper::parseQuarterNumber('triwulan ii'));
        $this->assertSame(3, PeriodYearHelper::parseQuarterNumber(' TRIWULAN III '));
        $this->assertSame(4, PeriodYearHelper::parseQuarterNumber('Triwulan iv'));
    }

    public function test_parse_quarter_number_returns_null_for_all_empty_null_and_invalid_inputs(): void
    {
        $this->assertNull(PeriodYearHelper::parseQuarterNumber(null));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber(''));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber('   '));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber('ALL'));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber(' all '));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber('0'));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber('5'));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber('Tw-V'));
        $this->assertNull(PeriodYearHelper::parseQuarterNumber('invalid'));
    }

    public function test_quarter_month_codes_returns_expected_two_digit_months(): void
    {
        $this->assertSame(['01', '02', '03'], PeriodYearHelper::quarterMonthCodes(1));
        $this->assertSame(['04', '05', '06'], PeriodYearHelper::quarterMonthCodes(2));
        $this->assertSame(['07', '08', '09'], PeriodYearHelper::quarterMonthCodes(3));
        $this->assertSame(['10', '11', '12'], PeriodYearHelper::quarterMonthCodes(4));
    }
}
