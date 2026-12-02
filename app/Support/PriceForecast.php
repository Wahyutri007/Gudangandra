<?php

namespace App\Support;

use DateTimeImmutable;
use InvalidArgumentException;

class PriceForecast
{
    public const MODELS = ['last' => 'Harga terakhir', 'mean7' => 'Rata-rata 7 pengamatan', 'trend28' => 'Tren 28 hari', 'seasonal365' => 'Musim tahun sebelumnya', 'signals' => 'Acuan harian gabungan'];

    public function predict(array $series, int $horizon, string $asOf, array $signals = []): array
    {
        if (! in_array($horizon, [7, 30, 60, 90, 180], true)) {
            throw new InvalidArgumentException('Horizon prediksi tidak didukung.');
        }
        $series = array_filter($series, fn ($row, $date) => $date <= $asOf && is_numeric($row['price'] ?? null) && is_finite((float) $row['price']) && $row['price'] > 0, ARRAY_FILTER_USE_BOTH);
        ksort($series);
        $dates = array_keys($series);
        $rows = array_values($series);
        $count = count($rows);
        $lastDate = $count ? $dates[$count - 1] : null;
        $current = $count ? (float) $rows[$count - 1]['price'] : null;
        $result = [
            'status' => 'insufficient', 'current_price' => $current, 'predicted_price' => null,
            'lower_price' => null, 'upper_price' => null, 'change_pct' => null,
            'mae' => null, 'baseline_mae' => null, 'backtest_count' => 0,
            'observation_days' => $count, 'model' => null,
            'details' => ['last_observed_on' => $lastDate, 'target_on' => $this->shift($asOf, $horizon), 'interval_note' => 'Rentang belum tersedia: perlu pengujian historis yang cukup.'],
        ];
        if ($lastDate && $this->days($lastDate, $asOf) > 7) {
            $result['status'] = 'stale';

            return $result;
        }
        if ($count < 14) {
            return $result;
        }
        $errors = [];
        $stride = max(1, (int) floor($count / 100));
        for ($i = 13; $i < $count; $i += $stride) {
            $target = $this->shift($dates[$i], $horizon);
            $j = $i + 1;
            while ($j < $count && $dates[$j] < $target) {
                $j++;
            }
            if ($j >= $count || $this->days($target, $dates[$j]) > 3) {
                continue;
            }
            $trainDates = array_slice($dates, 0, $i + 1);
            $train = array_slice($rows, 0, $i + 1);
            $entry = ['cutoff' => $dates[$i], 'target' => $dates[$j]];
            foreach (array_keys(self::MODELS) as $model) {
                $estimate = $this->estimate($model, $trainDates, $train, $target, $horizon, $train[count($train) - 1]['signals'] ?? []);
                $entry[$model] = $estimate === null ? null : (float) $rows[$j]['price'] - $estimate;
            }
            $errors[] = $entry;
        }
        $model = 'last';
        $evaluated = [];
        $candidates = array_values(array_filter(array_keys(self::MODELS), fn ($candidate) => $this->estimate($candidate, $dates, $rows, $this->shift($asOf, $horizon), $horizon, $signals) !== null));
        $common = array_values(array_filter($errors, function ($row) use ($candidates) {
            foreach ($candidates as $candidate) {
                if ($row[$candidate] === null) {
                    return false;
                }
            }

            return true;
        }));
        if (count($common) >= 24) {
            $errors = $common;
        }
        if (count($errors) >= 24) {
            $split = (int) floor(count($errors) * 2 / 3);
            // Purge overlapping targets so model selection never sees outcomes after the first evaluation origin.
            $selection = array_values(array_filter(array_slice($errors, 0, $split), fn ($row) => $row['target'] <= $errors[$split]['cutoff']));
            $scores = [];
            foreach ($candidates as $candidate) {
                $available = array_filter(array_column($selection, $candidate), fn ($e) => $e !== null);
                if ($selection && count($available) === count($selection)) {
                    $scores[$candidate] = array_sum(array_map('abs', $available)) / count($available);
                }
            }
            asort($scores);
            $model = array_key_first($scores) ?? 'last';
            $evaluated = array_slice($errors, $split);
            if (count(array_filter(array_column($evaluated, $model), fn ($v) => $v !== null)) !== count($evaluated)) {
                $model = 'last';
            }
            $result['mae'] = round($this->mae($evaluated, $model), 2);
            $result['baseline_mae'] = round($this->mae($evaluated, 'last'), 2);
            $result['backtest_count'] = count($evaluated);
            $result['details']['evaluation_from'] = $evaluated[0]['cutoff'];
            $result['details']['evaluation_to'] = $evaluated[count($evaluated) - 1]['target'];
            $result['details']['selection_target_to'] = $selection ? $selection[count($selection) - 1]['target'] : null;
        }
        $predicted = $this->estimate($model, $dates, $rows, $this->shift($asOf, $horizon), $horizon, $signals) ?? $current;
        $result['status'] = $evaluated ? 'ready' : 'limited';
        $result['model'] = $model;
        $result['predicted_price'] = round($predicted, 2);
        $result['change_pct'] = round(($predicted / $current - 1) * 100, 2);
        if ($evaluated) {
            $residuals = array_column($evaluated, $model);
            sort($residuals, SORT_NUMERIC);
            $result['lower_price'] = round(max(0.01, $predicted + min(0, $this->quantile($residuals, .1))), 2);
            $result['upper_price'] = round($predicted + max(0, $this->quantile($residuals, .9)), 2);
            $result['details']['interval_note'] = 'Rentang empiris dari persentil 10–90 kesalahan pengujian maju; cakupan masa depan belum dijamin.';
        }

        return $result;
    }

    private function estimate(string $model, array $dates, array $rows, string $target, int $horizon = 0, array $signals = []): ?float
    {
        $last = count($rows) - 1;
        $current = (float) $rows[$last]['price'];
        if ($model === 'signals') {
            if ($this->days($dates[$last], $target) !== $horizon) {
                return null;
            }

            return (new SignalRegression)->estimate($dates, $rows, $horizon, $signals);
        }
        if ($model === 'last') {
            return $current;
        }
        if ($model === 'mean7') {
            return array_sum(array_column(array_slice($rows, -7), 'price')) / min(7, count($rows));
        }
        if ($model === 'seasonal365') {
            $wanted = $this->shift($target, -365);
            if ($wanted >= $dates[$last]) {
                return null;
            }
            foreach ($dates as $i => $date) {
                if ($date >= $wanted && abs($this->days($wanted, $date)) <= 3) {
                    return (float) $rows[$i]['price'];
                }
            }

            return null;
        }
        $x = $y = [];
        foreach ($dates as $i => $date) {
            $age = $this->days($date, $dates[$last]);
            if ($age <= 28) {
                $x[] = -$age;
                $y[] = (float) $rows[$i]['price'];
            }
        }
        if (count($x) < 7) {
            return null;
        }
        $meanX = array_sum($x) / count($x);
        $meanY = array_sum($y) / count($y);
        $numerator = $denominator = 0.0;
        foreach ($x as $i => $value) {
            $numerator += ($value - $meanX) * ($y[$i] - $meanY);
            $denominator += ($value - $meanX) ** 2;
        }
        $slope = $denominator > 0 ? $numerator / $denominator : 0;

        return max(.01, $meanY + $slope * ($this->days($dates[$last], $target) - $meanX));
    }

    private function mae(array $errors, string $model): float
    {
        return array_sum(array_map(fn ($row) => abs($row[$model]), $errors)) / count($errors);
    }

    private function quantile(array $values, float $p): float
    {
        return $values[(int) floor((count($values) - 1) * $p)];
    }

    private function shift(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
    }

    private function days(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');
    }
}
