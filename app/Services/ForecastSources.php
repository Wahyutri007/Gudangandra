<?php

namespace App\Services;

use App\Models\FarmerCrop;
use App\Models\Product;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ForecastSources
{
    private const MONTHS = ['januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12];

    public function sync(): array
    {
        if (config('warehouse.simulation')) {
            return ['weather' => 0, 'market' => 0, 'errors' => [], 'checked_at' => now()->toIso8601String(), 'simulation' => true];
        }

        return Cache::lock('warehouse:forecast-sources', 600)->block(2, function () {
            $result = ['weather' => 0, 'market' => 0, 'errors' => [], 'checked_at' => now()->toIso8601String()];
            try {
                $result['weather'] = $this->weather($result['errors']);
            } catch (Throwable $error) {
                report($error);
                $result['errors'][] = 'Hujan BMKG melalui Si-PERDITAN belum berhasil diperbarui. Data lama tetap tersedia.';
            }
            try {
                $result['market'] = $this->market();
            } catch (Throwable $error) {
                report($error);
                $result['errors'][] = 'Harga produsen Bapanas melalui Kementan belum berhasil diperbarui. Data lama tetap tersedia.';
            }
            DB::table('settings')->updateOrInsert(['key' => 'forecast_source_status'], ['value' => json_encode($result, JSON_THROW_ON_ERROR)]);

            return $result;
        });
    }

    public static function locationKey(float|string $latitude, float|string $longitude): string
    {
        return number_format((float) $latitude, 5, '.', '').','.number_format((float) $longitude, 5, '.', '');
    }

    private function request(string $url, array $query = [])
    {
        return Http::connectTimeout(3)->timeout(8)->withHeaders(['User-Agent' => 'GudangAndra/1.0'])->get($url, $query)->throw();
    }

    private function weather(array &$errors): int
    {
        $locations = FarmerCrop::whereIn('status', FarmerCrops::ACTIVE)->whereNotNull('latitude')->whereNotNull('longitude')
            ->select('latitude', 'longitude', 'location')->orderBy('id')->get()->map(fn ($crop) => (object) $crop->toArray());
        $points = json_decode(DB::table('settings')->where('key', 'forecast_weather_locations')->value('value') ?? '[]', true);
        $locations = $locations->concat(array_map(fn ($point) => (object) $point, $points))
            ->unique(fn ($point) => self::locationKey($point->latitude, $point->longitude))->values();
        if ($locations->isEmpty()) {
            return 0;
        }
        $base = config('forecasting.weather_url');
        $layers = $this->request($base, ['f' => 'json'])->json('layers');
        if (! is_array($layers) || ! $layers) {
            throw new RuntimeException('Monthly weather layer catalogue is unavailable.');
        }
        $saved = 0;
        $failures = 0;
        $cursor = (int) DB::table('settings')->where('key', 'forecast_weather_cursor')->value('value') % $locations->count();
        $batch = $locations->slice($cursor)->concat($locations->take($cursor))->take(10);
        DB::table('settings')->updateOrInsert(['key' => 'forecast_weather_cursor'], ['value' => (string) (($cursor + $batch->count()) % $locations->count())]);
        foreach ($batch as $location) {
            foreach ($layers as $layer) {
                $month = $this->month($layer['name'] ?? '');
                if (! $month || $month < today()->startOfMonth()->toDateString() || $month > today()->addMonths(6)->endOfMonth()->toDateString() || ! isset($layer['id']) || ! is_numeric($layer['id'])) {
                    continue;
                }
                try {
                    $url = $base.'/'.(int) $layer['id'].'/query';
                    $data = $this->request($url, [
                        'f' => 'json', 'geometry' => (float) $location->longitude.','.(float) $location->latitude,
                        'geometryType' => 'esriGeometryPoint', 'inSR' => 4326, 'spatialRel' => 'esriSpatialRelIntersects',
                        'outFields' => '*', 'returnGeometry' => 'false',
                    ])->json();
                    if (isset($data['error'])) {
                        throw new RuntimeException('Weather geometry query was rejected.');
                    }
                    $attributes = $data['features'][0]['attributes'] ?? null;
                    if (! $attributes) {
                        continue;
                    }
                    $attrs = array_change_key_case($attributes, CASE_LOWER);
                    $rain = $attrs['curahhujan'] ?? $attrs['rentang ni'] ?? null;
                    $category = $attrs['kategori'] ?? $attrs['katagori'] ?? $attrs['katagori_1'] ?? null;
                    if (! is_string($rain) || ! preg_match('/\d/', $rain)) {
                        continue;
                    }
                    $publishedMonth = isset($attrs['periode']) ? $this->month($attrs['periode']) : $month;
                    if ($publishedMonth && $publishedMonth !== $month) {
                        continue;
                    }
                    DB::table('climate_forecasts')->updateOrInsert(
                        ['location_key' => self::locationKey($location->latitude, $location->longitude), 'forecast_month' => $month],
                        ['location' => $location->location, 'latitude' => $location->latitude, 'longitude' => $location->longitude,
                            'rain_range' => mb_substr($rain, 0, 80), 'category' => is_string($category) ? mb_substr($category, 0, 80) : null,
                            'source' => 'BMKG melalui Si-PERDITAN Kementan', 'source_url' => $base,
                            'retrieved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                    $saved++;
                } catch (Throwable $error) {
                    $failures++;
                    report($error);
                }
            }
        }
        if ($failures) {
            $errors[] = $failures.' pemeriksaan hujan gagal. Hasil yang berhasil disimpan; data lainnya memakai hasil terakhir.';
        }

        return $saved;
    }

    private function month(string $text): ?string
    {
        if (! preg_match('/('.implode('|', array_keys(self::MONTHS)).')\s+(\d{4})/iu', $text, $match)) {
            return null;
        }

        return sprintf('%04d-%02d-01', (int) $match[2], self::MONTHS[mb_strtolower($match[1])]);
    }

    private function market(): int
    {
        $url = config('forecasting.market_url');
        $html = $this->request($url, ['level' => 1, 'periode' => 'harian', 'wilayah' => 0])->body();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $table = $xpath->query('//table[contains(@class,"panel-table")]')->item(0);
        if (! $table) {
            throw new RuntimeException('Public market price table is unavailable.');
        }
        $dates = [];
        foreach ($xpath->query('.//thead//th', $table) as $index => $cell) {
            $label = trim($cell->textContent);
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/D', $label)) {
                $date = Carbon::createFromFormat('!d-m-Y', $label)->toDateString();
                if ($date <= today()->toDateString()) {
                    $dates[$index] = $date;
                }
            }
        }
        $products = Product::where('active', true)->whereNotNull('market_commodity')->get()->groupBy(fn ($p) => mb_strtolower(trim($p->market_commodity)));
        $names = [];
        $saved = 0;
        foreach ($xpath->query('.//tbody/tr', $table) as $row) {
            $cells = $xpath->query('./td', $row);
            if (! $cells->length) {
                continue;
            }
            $name = trim($cells->item(0)->textContent);
            $names[] = $name;
            foreach ($products->get(mb_strtolower($name), collect()) as $product) {
                foreach ($dates as $index => $date) {
                    $raw = trim($cells->item($index)?->textContent ?? '');
                    if (! preg_match('/^\d[\d.]*(,\d{1,2})?$/D', $raw)) {
                        continue;
                    }
                    $price = str_replace(['.', ','], ['', '.'], $raw);
                    if ((float) $price <= 0) {
                        continue;
                    }
                    DB::table('market_prices')->updateOrInsert([
                        'product_id' => $product->id, 'observed_on' => $date, 'source' => 'Bapanas melalui Kementan',
                        'region' => 'Nasional', 'level' => 'producer',
                    ], ['price' => $price, 'source_url' => $url, 'created_at' => now(), 'updated_at' => now()]);
                    $saved++;
                }
            }
        }
        DB::table('settings')->updateOrInsert(['key' => 'forecast_market_commodities'], ['value' => json_encode(array_values(array_unique($names)), JSON_THROW_ON_ERROR)]);

        return $saved;
    }
}
