<?php

namespace Tests\Feature;

use App\Services\Reports;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReportFilterTest extends TestCase
{
    public function test_annual_range_and_empty_inputs_are_normalized(): void
    {
        $f = app(Reports::class)->filters(['year' => '2024', 'from' => '', 'to' => '']);
        $this->assertSame('2024-01-01', $f['from']);
        $this->assertSame('2024-12-31', $f['to']);
    }

    public function test_amount_above_decimal_database_capacity_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        Decimal::total('99999999999', '99999999999');
    }
}
