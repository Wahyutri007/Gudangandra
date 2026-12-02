<?php

namespace Tests\Unit;

use App\Support\SignalRegression;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SignalRegressionTest extends TestCase
{
    private function history(): array
    {
        $dates = $rows = [];
        $date = new DateTimeImmutable('2025-01-01');
        for ($i = 0; $i < 240; $i++) {
            $signal = sin($i * .7);
            $dates[] = $date->modify("+$i days")->format('Y-m-d');
            $rows[] = ['price' => $i === 0 ? 10000 : $rows[$i - 1]['price'] * exp(.03 * sin(($i - 1) * .7)),
                'signals' => ['supply_gap' => $signal, 'rain_index' => cos($i * .3), 'market_available' => 1.0]];
        }

        return [$dates, $rows];
    }

    public function test_learns_a_signal_from_mature_targets_and_predicts_positive_prices(): void
    {
        [$dates, $rows] = $this->history();
        $signals = $rows[count($rows) - 1]['signals'];
        $prediction = (new SignalRegression)->estimate($dates, $rows, 1, $signals);
        $expected = $rows[count($rows) - 1]['price'] * exp(.03 * $signals['supply_gap']);
        $this->assertNotNull($prediction);
        $this->assertEqualsWithDelta($expected, $prediction, 5);
    }

    public function test_unmatured_signal_observations_cannot_leak_into_training(): void
    {
        [$dates, $rows] = $this->history();
        $model = new SignalRegression;
        $signals = ['supply_gap' => .5, 'rain_index' => .25, 'market_available' => 1.0];
        $before = $model->estimate($dates, $rows, 30, $signals);
        // These rows have no known 30-day target within the training cutoff.
        for ($i = count($rows) - 30; $i < count($rows); $i++) {
            $rows[$i]['signals'] = ['supply_gap' => 999, 'rain_index' => 999, 'market_available' => 1.0];
        }
        $this->assertSame($before, $model->estimate($dates, $rows, 30, $signals));
    }

    public function test_missing_or_constant_signal_history_does_not_claim_a_combined_model(): void
    {
        [$dates, $rows] = $this->history();
        foreach ($rows as &$row) {
            $row['signals'] = ['supply_gap' => 0.0];
        }
        $this->assertNull((new SignalRegression)->estimate($dates, $rows, 30, ['supply_gap' => 0.0]));
        $this->assertNull((new SignalRegression)->estimate($dates, array_slice($rows, 0, 5), 30, ['supply_gap' => 0.0]));
    }
}
