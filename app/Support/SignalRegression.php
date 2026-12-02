<?php

namespace App\Support;

use DateTimeImmutable;

class SignalRegression
{
    public function estimate(array $dates, array $rows, int $horizon, array $signals): ?float
    {
        $count = min(count($dates), count($rows));
        if ($count < 61 || ! $signals || $horizon < 1) {
            return null;
        }
        ksort($signals);
        $keys = array_keys($signals);
        $records = [];
        $j = 1;
        for ($i = 0; $i < $count - 1; $i++) {
            $features = $rows[$i]['signals'] ?? null;
            if (! is_array($features) || count($features) !== count($keys)) {
                continue;
            }
            ksort($features);
            if (array_keys($features) !== $keys || ! $this->finite($features)) {
                continue;
            }
            $target = (new DateTimeImmutable($dates[$i]))->modify("+$horizon days");
            $j = max($j, $i + 1);
            while ($j < $count && $dates[$j] < $target->format('Y-m-d')) {
                $j++;
            }
            if ($j >= $count) {
                break;
            }
            if ((int) $target->diff(new DateTimeImmutable($dates[$j]))->format('%a') > 3 || $rows[$i]['price'] <= 0 || $rows[$j]['price'] <= 0) {
                continue;
            }
            $records[] = ['x' => array_values($features), 'y' => log($rows[$j]['price'] / $rows[$i]['price'])];
        }
        $records = array_slice($records, -180);
        $n = count($records);
        if ($n < 60 || ! $this->finite($signals)) {
            return null;
        }
        $columns = [];
        foreach ($keys as $index => $key) {
            $values = array_map(fn ($row) => (float) $row['x'][$index], $records);
            $mean = array_sum($values) / $n;
            $variance = array_sum(array_map(fn ($value) => ($value - $mean) ** 2, $values)) / $n;
            if ($variance > 1e-12) {
                $columns[] = ['index' => $index, 'mean' => $mean, 'sd' => sqrt($variance), 'current' => (float) $signals[$key]];
            }
        }
        $dimensions = count($columns);
        if (! $dimensions || $n < 4 * $dimensions) {
            return null;
        }
        $meanY = array_sum(array_column($records, 'y')) / $n;
        $matrix = array_fill(0, $dimensions, array_fill(0, $dimensions, 0.0));
        $right = array_fill(0, $dimensions, 0.0);
        foreach ($records as $record) {
            $x = array_map(fn ($column) => ($record['x'][$column['index']] - $column['mean']) / $column['sd'], $columns);
            for ($a = 0; $a < $dimensions; $a++) {
                $right[$a] += $x[$a] * ($record['y'] - $meanY);
                for ($b = 0; $b < $dimensions; $b++) {
                    $matrix[$a][$b] += $x[$a] * $x[$b];
                }
            }
        }
        // Ridge regularization applies after standardization; it is not a hand-set price impact.
        for ($a = 0; $a < $dimensions; $a++) {
            $matrix[$a][$a] += 1.0;
        }
        $coefficients = $this->solve($matrix, $right);
        if ($coefficients === null) {
            return null;
        }
        $change = $meanY;
        foreach ($columns as $index => $column) {
            $change += $coefficients[$index] * ($column['current'] - $column['mean']) / $column['sd'];
        }
        $prediction = (float) $rows[$count - 1]['price'] * exp($change);

        return is_finite($prediction) && $prediction >= .01 && $prediction < 1e16 ? $prediction : null;
    }

    private function finite(array $values): bool
    {
        foreach ($values as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                return false;
            }
        }

        return true;
    }

    private function solve(array $matrix, array $right): ?array
    {
        $n = count($right);
        for ($column = 0; $column < $n; $column++) {
            $pivot = $column;
            for ($row = $column + 1; $row < $n; $row++) {
                if (abs($matrix[$row][$column]) > abs($matrix[$pivot][$column])) {
                    $pivot = $row;
                }
            }
            if (abs($matrix[$pivot][$column]) < 1e-12) {
                return null;
            }
            [$matrix[$column], $matrix[$pivot]] = [$matrix[$pivot], $matrix[$column]];
            [$right[$column], $right[$pivot]] = [$right[$pivot], $right[$column]];
            $scale = $matrix[$column][$column];
            for ($k = $column; $k < $n; $k++) {
                $matrix[$column][$k] /= $scale;
            }
            $right[$column] /= $scale;
            for ($row = 0; $row < $n; $row++) {
                if ($row === $column) {
                    continue;
                }
                $factor = $matrix[$row][$column];
                for ($k = $column; $k < $n; $k++) {
                    $matrix[$row][$k] -= $factor * $matrix[$column][$k];
                }
                $right[$row] -= $factor * $right[$column];
            }
        }

        return $right;
    }
}
