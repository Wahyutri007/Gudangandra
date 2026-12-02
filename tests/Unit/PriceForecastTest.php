<?php

namespace Tests\Unit;

use App\Support\PriceForecast;
use PHPUnit\Framework\TestCase;

class PriceForecastTest extends TestCase
{
    private function series(int $count): array
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $date = (new \DateTimeImmutable('2026-01-01'))->modify("+$i days")->format('Y-m-d');
            $rows[$date] = ['price' => 10000 + $i * 10, 'quantity' => 100 + $i % 7];
        }

        return $rows;
    }

    public function test_sparse_data_does_not_invent_a_price_or_confidence(): void
    {
        $result = (new PriceForecast)->predict($this->series(3), 30, '2026-01-03');
        $this->assertSame('insufficient', $result['status']);
        $this->assertNull($result['predicted_price']);
        $this->assertNull($result['lower_price']);
    }

    public function test_trend_is_selected_using_historical_forward_predictions(): void
    {
        $result = (new PriceForecast)->predict($this->series(240), 30, '2026-08-28');
        $this->assertSame('ready', $result['status']);
        $this->assertGreaterThanOrEqual(8, $result['backtest_count']);
        $this->assertLessThan($result['baseline_mae'], $result['mae']);
        $this->assertEqualsWithDelta(12690, $result['predicted_price'], 1);
        $this->assertLessThanOrEqual($result['predicted_price'], $result['upper_price']);
        $this->assertGreaterThanOrEqual($result['lower_price'], $result['predicted_price']);
    }

    public function test_future_values_are_ignored_and_backtests_do_not_read_them(): void
    {
        $series = $this->series(180);
        $engine = new PriceForecast;
        $before = $engine->predict($series, 7, '2026-06-29');
        $series['2026-12-31'] = ['price' => 99999999, 'quantity' => 1];
        $this->assertSame($before, $engine->predict($series, 7, '2026-06-29'));
    }

    public function test_old_observations_are_marked_stale_and_long_horizons_unvalidated(): void
    {
        $engine = new PriceForecast;
        $this->assertSame('stale', $engine->predict($this->series(20), 7, '2026-02-28')['status']);
        $result = $engine->predict($this->series(40), 180, '2026-02-09');
        $this->assertSame('limited', $result['status']);
        $this->assertNull($result['lower_price']);
        $this->assertSame(0, $result['backtest_count']);
    }

    public function test_prior_year_seasonality_can_compete_after_its_lookback_is_available(): void
    {
        $series = [];
        $start = new \DateTimeImmutable('2024-01-01');
        for ($i = 0; $i < 1095; $i++) {
            $series[$start->modify("+$i days")->format('Y-m-d')] = ['price' => 10000 + 4000 * sin(2 * M_PI * $i / 365)];
        }
        $result = (new PriceForecast)->predict($series, 180, array_key_last($series));
        $this->assertSame('seasonal365', $result['model']);
        $this->assertLessThan(1, $result['mae']);
        $this->assertLessThanOrEqual($result['details']['evaluation_from'], $result['details']['selection_target_to']);
    }

    public function test_combined_signals_compete_only_after_forward_evaluation_is_available(): void
    {
        $series = [];
        $start = new \DateTimeImmutable('2024-01-01');
        $price = 10000.0;
        for ($i = 0; $i < 480; $i++) {
            if ($i > 0) {
                $price *= exp(.04 * sin(($i - 1) * .7));
            }
            $signals = ['supply_gap' => sin($i * .7), 'rain_index' => cos($i * .7), 'market_available' => 1.0];
            $series[$start->modify("+$i days")->format('Y-m-d')] = ['price' => $price, 'signals' => $signals];
        }
        $result = (new PriceForecast)->predict($series, 7, array_key_last($series), $signals);
        $this->assertSame('signals', $result['model']);
        $this->assertLessThan($result['baseline_mae'] * .1, $result['mae']);
        $this->assertGreaterThanOrEqual(8, $result['backtest_count']);

        $nextDay = $start->modify('+480 days')->format('Y-m-d');
        $withoutNewPrice = (new PriceForecast)->predict($series, 7, $nextDay, $signals);
        $this->assertNotSame('signals', $withoutNewPrice['model']);
        $this->assertSame($start->modify('+487 days')->format('Y-m-d'), $withoutNewPrice['details']['target_on']);
    }
}
