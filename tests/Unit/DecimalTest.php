<?php

namespace Tests\Unit;

use App\Support\Decimal;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public function test_exact_decimal_weight_and_rounding(): void
    {
        $this->assertSame('0.30', Decimal::sum(['0.1', '0.2']));
        $this->assertSame('177500.00', Decimal::total('35.5', '5000'));
        $this->assertSame('0.01', Decimal::total('0.001', '5'));
        $this->assertSame('35.500', Decimal::input('35,5', 3));
    }
}
