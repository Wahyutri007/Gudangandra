<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ForecastInputs
{
    public const LEVELS = ['producer' => 'Petani / produsen', 'wholesale' => 'Pedagang besar', 'retail' => 'Eceran'];

    public const KINDS = ['demand' => 'Pesanan / permintaan', 'unmet_demand' => 'Permintaan belum terpenuhi', 'holiday' => 'Hari besar / musim permintaan', 'pest' => 'Hama / penyakit', 'logistics' => 'Transportasi / akses jalan', 'supply' => 'Kabar pasokan daerah'];

    public function market(User $user, array $input): void
    {
        Gate::forUser($user)->authorize('manage');
        if (isset($input['price'])) {
            $input['price'] = Decimal::input((string) $input['price']);
        }
        $data = validator($input, [
            'product_id' => 'required|integer|exists:products,id', 'observed_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'source' => 'required|string|max:120', 'region' => 'required|string|max:120',
            'level' => ['required', Rule::in(array_keys(self::LEVELS))], 'price' => 'required|numeric|gt:0|max:9999999999999999',
            'source_url' => 'nullable|url:http,https|max:2000',
        ])->validate();
        $keys = array_intersect_key($data, array_flip(['product_id', 'observed_on', 'source', 'region', 'level']));
        DB::transaction(function () use ($user, $keys, $data) {
            $before = DB::table('market_prices')->where($keys)->first();
            DB::table('market_prices')->updateOrInsert($keys, $data + ['created_at' => now(), 'updated_at' => now()]);
            app(Warehouse::class)->audit($user->id, 'forecast.market', 'market_price', null, $before ? (array) $before : null, $data);
        });
    }

    public function factor(User $user, array $input): void
    {
        Gate::forUser($user)->authorize('manage');
        foreach (['quantity_kg', 'cost_per_kg'] as $key) {
            if (isset($input[$key]) && $input[$key] !== '') {
                $input[$key] = Decimal::input((string) $input[$key], $key === 'quantity_kg' ? 3 : 2);
            }
        }
        $data = validator($input, [
            'product_id' => 'nullable|integer|exists:products,id', 'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'name' => 'required|string|max:200', 'region' => 'nullable|string|max:120',
            'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
            'quantity_kg' => 'nullable|numeric|gt:0|max:999999999999', 'cost_per_kg' => 'nullable|numeric|gt:0|max:9999999999999999',
            'notes' => 'nullable|string|max:2000',
        ])->validate();
        DB::transaction(function () use ($user, $data) {
            $id = DB::table('forecast_factors')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
            app(Warehouse::class)->audit($user->id, 'forecast.factor', 'forecast_factor', $id, null, $data);
        });
    }

    public function mapping(User $user, array $input): void
    {
        Gate::forUser($user)->authorize('manage');
        $names = json_decode(DB::table('settings')->where('key', 'forecast_market_commodities')->value('value') ?? '[]', true);
        $data = validator($input, [
            'product_id' => 'required|integer|exists:products,id',
            'market_commodity' => ['nullable', 'string', 'max:120', Rule::in($names)],
        ])->validate();
        $product = Product::findOrFail($data['product_id']);
        DB::transaction(function () use ($user, $product, $data) {
            $before = $product->toArray();
            $product->update(['market_commodity' => $data['market_commodity'] ?? null]);
            app(Warehouse::class)->audit($user->id, 'forecast.mapping', 'product', $product->id, $before, $product->toArray());
        });
    }

    public function weatherLocation(User $user, array $input): void
    {
        Gate::forUser($user)->authorize('manage');
        $data = validator($input, [
            'product_id' => 'required|integer|exists:products,id', 'remove' => 'nullable|boolean',
            'location' => 'required_unless:remove,1|nullable|string|max:255',
            'latitude' => 'required_unless:remove,1|nullable|numeric|between:-90,90',
            'longitude' => 'required_unless:remove,1|nullable|numeric|between:-180,180',
        ])->validate();
        DB::transaction(function () use ($user, $data) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $before = json_decode(DB::table('settings')->where('key', 'forecast_weather_locations')->value('value') ?? '[]', true);
            $points = $before;
            if ($data['remove'] ?? false) {
                unset($points[$data['product_id']]);
            } else {
                $points[$data['product_id']] = ['location' => $data['location'], 'latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude']];
            }
            DB::table('settings')->updateOrInsert(['key' => 'forecast_weather_locations'], ['value' => json_encode($points, JSON_THROW_ON_ERROR)]);
            app(Warehouse::class)->audit($user->id, 'forecast.weather_location', 'product', (int) $data['product_id'], $before, $points);
        });
    }
}
