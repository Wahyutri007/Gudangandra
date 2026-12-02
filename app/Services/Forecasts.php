<?php

namespace App\Services;

use App\Models\ForecastRun;
use App\Models\ProductGrade;
use App\Support\PriceForecast;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class Forecasts
{
    public function refresh(bool $force = false): ForecastRun
    {
        return Cache::lock('warehouse:forecast-refresh', 600)->block(2, function () use ($force) {
            $date = today()->toDateString();
            $fingerprint = $this->fingerprint($date);
            $previous = ForecastRun::where('status', 'completed')->latest('id')->first();
            if (! $force && $previous?->fingerprint === $fingerprint) {
                return $previous;
            }
            $run = ForecastRun::create(['status' => 'running', 'fingerprint' => $fingerprint, 'started_at' => now()]);
            try {
                $series = $this->series($date);
                $flows = $this->flows($date);
                $signals = app(ForecastSignals::class);
                $context = $signals->records($date);
                $grades = ProductGrade::with('product')->where('active', true)->whereHas('product', fn ($q) => $q->where('active', true))->get();
                $rows = [];
                $engine = new PriceForecast;
                foreach ($grades as $grade) {
                    foreach (['buy', 'sell'] as $side) {
                        foreach (config('forecasting.horizons') as $horizon) {
                            $history = $series[$grade->id][$side] ?? [];
                            ksort($history);
                            $current = $signals->recordFeatures($grade->product_id, $flows[$grade->product_id] ?? [], $context);
                            $snapshots = array_map(fn ($snapshot) => array_intersect_key($snapshot, $current),
                                $signals->snapshots($date, $grade->id, $side, $horizon));
                            foreach ($history as $day => &$observation) {
                                if (isset($snapshots[$day])) {
                                    $observation['signals'] = $snapshots[$day];
                                }
                            }
                            unset($observation);
                            $result = $engine->predict($history, $horizon, $date, $current);
                            $result['details']['signals'] = $current;
                            $result['details']['signal_snapshot_days'] = count($snapshots);
                            $result['details']['harvest'] = $context['harvests'][$grade->product_id] ?? [];
                            $result['details']['flow'] = $flows[$grade->product_id] ?? [];
                            $result['details']['reason'] = $this->reasons($result, $side);
                            $result['details'] = json_encode($result['details'], JSON_THROW_ON_ERROR);
                            $rows[] = $result + ['forecast_run_id' => $run->id, 'product_grade_id' => $grade->id,
                                'as_of' => $date, 'side' => $side, 'horizon_days' => $horizon,
                                'created_at' => now(), 'updated_at' => now()];
                        }
                    }
                }
                if ($fingerprint !== $this->fingerprint($date)) {
                    $run->update(['status' => 'superseded', 'finished_at' => now(), 'message' => 'Data berubah selama perhitungan; jadwal berikutnya menghitung ulang.']);

                    return $run;
                }
                DB::transaction(function () use ($rows, $run) {
                    foreach (array_chunk($rows, 100) as $chunk) {
                        DB::table('price_forecasts')->upsert($chunk, ['product_grade_id', 'as_of', 'side', 'horizon_days'],
                            ['forecast_run_id', 'status', 'current_price', 'predicted_price', 'lower_price', 'upper_price', 'change_pct', 'mae', 'baseline_mae', 'backtest_count', 'observation_days', 'model', 'details', 'updated_at']);
                    }
                    $run->update(['status' => 'completed', 'finished_at' => now(), 'result_count' => count($rows)]);
                });
            } catch (Throwable $error) {
                $run->update(['status' => 'failed', 'finished_at' => now(), 'message' => 'Perhitungan gagal. Hasil terakhir dipertahankan; periksa log aplikasi.']);
                report($error);
                throw $error;
            }

            return $run->fresh();
        });
    }

    public function fingerprint(string $date): string
    {
        $hash = hash_init('sha256');
        hash_update($hash, $date.'|warehouse-records-v4|'.json_encode(config('forecasting.horizons')));
        foreach ([
            'documents' => ['id', 'status', 'type', 'operational_date', 'request_hash', 'finalized_at', 'updated_at'],
            'products' => ['id', 'name', 'active'],
            'product_grades' => ['id', 'product_id', 'active', 'name'],
            'document_items' => ['id', 'document_id', 'farmer_crop_id', 'harvest_number', 'product_grade_id', 'quantity', 'total', 'disposition'],
            'farmer_crops' => ['id', 'party_id', 'product_id', 'status', 'finished_on'],
        ] as $table => $fields) {
            hash_update($hash, $table);
            foreach (DB::table($table)->select($fields)->orderBy('id')->cursor() as $row) {
                hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
            }
        }
        foreach (DB::table('settings')->where('key', 'forecast_weather_locations')->get(['key', 'value']) as $setting) {
            hash_update($hash, json_encode($setting, JSON_THROW_ON_ERROR));
        }

        return hash_final($hash);
    }

    public function series(string $date): array
    {
        $result = [];
        $transactions = DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->where('d.status', 'final')->whereNotNull('d.finalized_at')->whereIn('d.type', ['purchase', 'sale'])
            ->whereBetween('d.operational_date', [Carbon::parse($date)->subYears(3)->toDateString(), $date])
            ->where('i.disposition', 'saleable')->where('i.price', '>', 0)
            ->selectRaw('i.product_grade_id, d.type, d.operational_date, SUM(i.total) as value, SUM(i.quantity) as quantity')
            ->groupBy('i.product_grade_id', 'd.type', 'd.operational_date')->get();
        foreach ($transactions as $row) {
            $side = $row->type === 'purchase' ? 'buy' : 'sell';
            $result[$row->product_grade_id][$side][$row->operational_date] = [
                'price' => (float) $row->value / (float) $row->quantity,
                'quantity' => (float) $row->quantity, 'source' => 'transaction',
            ];
        }

        return $result;
    }

    public function flows(string $date): array
    {
        $rows = DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->join('product_grades as g', 'g.id', '=', 'i.product_grade_id')
            ->where('d.status', 'final')->whereNotNull('d.finalized_at')
            ->whereBetween('d.operational_date', [Carbon::parse($date)->subDays(59)->toDateString(), $date])
            ->whereIn('d.type', ['purchase', 'sale', 'harvest', 'loss'])
            ->select('g.product_id', 'd.type', 'd.operational_date', 'i.quantity', 'i.disposition')->get()->groupBy('product_id');
        $result = [];
        $cutoff = Carbon::parse($date)->subDays(29)->toDateString();
        foreach ($rows as $id => $items) {
            $current = $items->where('operational_date', '>=', $cutoff);
            $previous = $items->where('operational_date', '<', $cutoff);
            $inbound = fn ($collection) => (float) $collection->whereIn('type', ['purchase', 'harvest'])->where('disposition', 'saleable')->sum('quantity');
            $incoming = $inbound($current);
            $old = $inbound($previous);
            $result[$id] = [
                'incoming_kg' => $incoming, 'previous_incoming_kg' => $old,
                'supply_change_pct' => $old > 0 ? round(($incoming / $old - 1) * 100, 1) : null,
                'sold_kg' => (float) $current->where('type', 'sale')->sum('quantity'),
                'loss_kg' => (float) $current->where('type', 'loss')->sum('quantity'),
                'harvest_kg' => (float) $current->where('type', 'harvest')->where('disposition', 'saleable')->sum('quantity'),
            ];
        }

        return $result;
    }

    private function reasons(array $result, string $side): array
    {
        $reasons = [];
        if ($result['model']) {
            $reasons[] = 'Model '.PriceForecast::MODELS[$result['model']].' berdasarkan harga '.($side === 'buy' ? 'beli' : 'jual').' transaksi final.';
        }
        $flow = $result['details']['flow'];
        if (($flow['supply_change_pct'] ?? null) !== null) {
            $reasons[] = 'Pasokan 30 hari berubah '.$flow['supply_change_pct'].'% dibanding 30 hari sebelumnya.';
        }
        $harvest = $result['details']['harvest'];
        if (($harvest['active_count'] ?? 0) > 0) {
            $reasons[] = $harvest['active_count'].' rangkaian panen berjalan dari '.$harvest['farmer_count'].' petani tercatat.';
        }
        if (($harvest['pick_change_pct'] ?? null) !== null) {
            $reasons[] = 'Hasil petik terakhir berubah '.$harvest['pick_change_pct'].'% terhadap petik sebelumnya pada rangkaian yang memiliki kedua catatan.';
        }
        $reasons[] = $result['model'] === 'signals'
            ? 'Sinyal panen dan acuan harian dipelajari dari snapshot terdahulu dan dipilih melalui pengujian maju.'
            : 'Hasil panen tercatat dipakai setelah riwayatnya cukup untuk pengujian.';
        $reasons[] = 'Menggunakan harga dan barang pada transaksi gudang yang sudah final.';

        return $reasons;
    }
}
