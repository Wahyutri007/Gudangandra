<?php

namespace App\Services;

use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class SimulationData
{
    private const VERSION = 'payakumbuh-v1';

    private const BASE_PRICES = [6500, 5000, 7500, 8000, 6500, 9000, 11000, 4500, 32000, 8500, 4500, 5000];

    private const PICKS = [10, 1, 10, 10, 1, 8, 6, 10, 15, 1, 1, 1];

    private int $cash;

    public function seed(User $owner, int $days = 730, ?callable $progress = null): array
    {
        self::assertIsolatedConnection();
        Gate::forUser($owner)->authorize('manage');
        if ($days < 7 || $days > 730) {
            throw new RuntimeException('Jumlah hari simulasi harus antara 7 dan 730.');
        }
        $manifest = json_decode(DB::table('settings')->where('key', 'simulation_manifest')->value('value') ?? 'null', true);
        $end = $manifest['end_date'] ?? today()->toDateString();
        $start = $manifest['start_date'] ?? today()->subDays($days - 1)->toDateString();
        if (! $manifest && Document::exists()) {
            throw new RuntimeException('Database berisi transaksi tanpa manifest simulasi; proses ditolak.');
        }
        if ($manifest && ($manifest['version'] !== self::VERSION || $manifest['days'] !== $days || $end > today()->toDateString())) {
            throw new RuntimeException('Rentang/versi berbeda dari simulasi yang sudah ada; database tidak ditimpa.');
        }
        $manifest ??= ['type' => 'SIMULASI', 'version' => self::VERSION, 'region' => 'Payakumbuh, Sumatera Barat (skenario)',
            'start_date' => $start, 'end_date' => $end, 'days' => $days, 'last_completed_on' => null,
            'assumptions' => 'Orang, transaksi, harga, panen dan cuaca dibuat dengan rumus deterministik; bukan survei atau catatan usaha nyata.'];
        $this->setting('simulation_manifest', $manifest);
        $masters = $this->masters($owner, $start);
        $this->cash = (int) DB::table('cash_accounts')->orderBy('id')->value('id');
        if (! Document::exists()) {
            $this->post($owner, $start, 'opening', ['account_code' => 'CASH', 'amount' => '250000000', 'notes' => 'Modal awal skenario']);
        }
        for ($day = 0; $day < $days; $day++) {
            $date = Carbon::parse($start)->addDays($day)->toDateString();
            if ($manifest['last_completed_on'] && $date <= $manifest['last_completed_on']) {
                continue;
            }
            DB::transaction(function () use ($owner, $masters, $day, $days, $date, &$manifest) {
                $this->day($owner, $masters, $day, $days, $date);
                $manifest['last_completed_on'] = $date;
                $this->setting('simulation_manifest', $manifest);
            });
            if ($progress && (($day + 1) % 30 === 0 || $day === $days - 1)) {
                $progress($day + 1, $days, $date);
            }
        }
        $this->context($masters, $end);
        $manifest['status'] = 'completed';
        $manifest['counts'] = $this->summary();
        $this->setting('simulation_manifest', $manifest);

        return $manifest['counts'];
    }

    public static function assertIsolatedConnection(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $test = app()->runningUnitTests() && $connection->getDriverName() === 'sqlite' && $database === ':memory:';
        if (! config('warehouse.simulation') || (! $test && $database !== 'gudangandra_simulation')) {
            throw new RuntimeException('Penulisan simulasi hanya di mode simulasi dan database gudangandra_simulation.');
        }
    }

    private function masters(User $owner, string $start): array
    {
        app(Catalog::class)->prepare($owner);
        $products = Product::orderBy('id')->get();
        foreach ($products as $product) {
            $first = $product->grades()->orderBy('id')->first();
            if ($first->name === 'Utama') {
                $first->update(['name' => 'A']);
            }
            $product->grades()->firstOrCreate(['name' => 'B'], ['active' => true]);
        }
        $products->load(['grades' => fn ($q) => $q->orderBy('id')]);
        $parties = [];
        foreach (['farmer' => 24, 'customer' => 6, 'vendor' => 2, 'employee' => 3] as $type => $count) {
            $label = config('warehouse.party_types.'.$type);
            for ($i = 1; $i <= $count; $i++) {
                $parties[$type][] = Party::firstOrCreate(['type' => $type, 'name' => $label.' '.str_pad((string) $i, 2, '0', STR_PAD_LEFT).' — SIMULASI'],
                    ['address' => 'Payakumbuh dan sekitarnya — lokasi skenario, bukan alamat orang nyata', 'active' => true]);
            }
        }
        $categories = [];
        foreach (['Transportasi', 'BBM', 'Listrik', 'Pupuk'] as $name) {
            $categories[$name] = DB::table('categories')->where('type', 'expense')->where('name', $name)->value('id')
                ?: DB::table('categories')->insertGetId(['type' => 'expense', 'name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('settings')->updateOrInsert(['key' => 'warehouse_name'], ['value' => 'Gudang Andra — SIMULASI Payakumbuh']);
        DB::table('settings')->updateOrInsert(['key' => 'warehouse_address'], ['value' => 'Payakumbuh, Sumatera Barat — seluruh data merupakan skenario buatan']);
        $farm = DB::table('farms')->where('name', 'Ladang internal — SIMULASI')->value('id')
            ?: DB::table('farms')->insertGetId(['name' => 'Ladang internal — SIMULASI', 'location' => 'Payakumbuh — skenario', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $cycle = DB::table('crop_cycles')->where('farm_id', $farm)->value('id')
            ?: DB::table('crop_cycles')->insertGetId(['farm_id' => $farm, 'name' => 'Produksi internal — SIMULASI', 'started_on' => $start, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return compact('products', 'parties', 'categories', 'cycle');
    }

    private function day(User $owner, array $masters, int $day, int $days, string $date): void
    {
        $quotes = [];
        $saleGroups = [[], [], []];
        $ledger = app(Ledger::class);
        $trading = $day < 180 || $day % 3 === 0 || $day === $days - 1;
        foreach ($masters['products'] as $index => $product) {
            $wave = .18 * sin(2 * M_PI * ($day + $index * 23) / 365) + .07 * sin(($day + $index * 5) / 21);
            $trend = .00012 * $day * (($index % 3) - 1) + .0014 * max(0, $day - $days + 60) * ($index % 2 ? -1 : 1);
            $buy = round(self::BASE_PRICES[$index] * exp($wave + $trend + .025 * sin($day * 1.7 + $index)) / 50) * 50;
            $sell = round($buy * (1.19 + .035 * sin(($day + $index) / 13)) / 50) * 50;
            $farmer = $masters['parties']['farmer'][$index * 2 + $day % 2];
            $current = $trading ? app(FarmerCrops::class)->current($farmer->id, $product->id) : null;
            $pick = $current ? app(FarmerCrops::class)->nextHarvest($current->id) : 1;
            $shape = self::PICKS[$index] > 1 ? .75 + .4 * sin(M_PI * $pick / (self::PICKS[$index] + 1)) : 1;
            $quantity = round((75 + $index * 12) * $shape * (1 + .16 * sin(($day + $index * 3) / 17) - .07 * sin($wave * 4)), 1);
            $good = round($quantity * (.77 + .04 * sin($day / 8 + $index)), 1);
            $parts = [$good, round($quantity - $good, 1)];
            $items = [];
            foreach ($product->grades as $quality => $grade) {
                $factor = $quality ? .74 : 1;
                $buyPrice = $this->number(round($buy * $factor / 50) * 50);
                $sellPrice = $this->number(round($sell * $factor / 50) * 50);
                $items[] = ['product_grade_id' => $grade->id, 'quantity' => $this->number($parts[$quality], 3),
                    'price' => $buyPrice, 'price_reason' => 'SIMULASI: harga skenario, bukan harga pasar aktual', 'harvest_number' => $pick];
                foreach (['buy' => $buyPrice, 'sell' => $sellPrice] as $side => $price) {
                    $quotes[] = ['product_grade_id' => $grade->id, 'party_id' => null, 'effective_date' => $date, 'side' => $side,
                        'price' => $price, 'reason' => 'SIMULASI Payakumbuh — rumus harga buatan', 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()];
                }
                $saleGroups[$index % 3][] = ['product_grade_id' => $grade->id, 'price' => $sellPrice, 'price_reason' => 'SIMULASI: harga jual skenario'];
            }
            DB::table('price_histories')->insert(array_splice($quotes, 0));
            if ($trading) {
                $total = Decimal::sum(array_map(fn ($item) => Decimal::total($item['quantity'], $item['price']), $items));
                $debt = $ledger->balance('AR_FARMER', $farmer->id);
                $deduction = min((float) $debt, round((float) $total * .08, 2));
                $doc = $this->post($owner, $date, 'purchase', ['party_id' => $farmer->id, 'items' => $items,
                    'weights' => [['product_id' => $product->id, 'gross' => $this->number($quantity + 2, 3), 'tare' => '2']],
                    'paid' => $this->number(((float) $total - $deduction) * .7), 'deduction' => $this->number($deduction),
                    'notes' => 'Penerimaan hasil panen ke-'.$pick]);
                if ($pick >= self::PICKS[$index]) {
                    app(FarmerCrops::class)->finish($owner, $doc->items->first()->farmerCrop, ['finished_on' => $date]);
                }
            }
            foreach (['producer' => $buy, 'wholesale' => $sell] as $level => $price) {
                DB::table('market_prices')->insert(['product_id' => $product->id, 'observed_on' => $date, 'source' => 'SIMULASI harga Payakumbuh',
                    'region' => 'Payakumbuh — skenario', 'level' => $level, 'price' => round($price * (1 + .02 * sin($day / 7)), 2),
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach ($trading ? $saleGroups : [] as $group => $items) {
            foreach ($items as &$item) {
                $stock = (float) DB::table('inventory_lots')->where('product_grade_id', $item['product_grade_id'])->sum('remaining_quantity');
                $item['quantity'] = $this->number(floor($stock * (.92 + .025 * sin($day / 9)) * 10) / 10, 3);
            }
            unset($item);
            $total = Decimal::sum(array_map(fn ($item) => Decimal::total($item['quantity'], $item['price']), $items));
            $this->post($owner, $date, 'sale', ['party_id' => $masters['parties']['customer'][$group + 3 * ($day % 2)]->id,
                'items' => $items, 'paid' => $this->number((float) $total * .75), 'notes' => 'Penjualan multi sayur, pembayaran sebagian']);
        }
        $this->post($owner, $date, 'expense', ['category_id' => $masters['categories']['Transportasi'],
            'amount' => (string) (175000 + $day % 7 * 15000), 'notes' => 'Angkut dan bongkar muat harian']);
        if ($day % 7 === 6) {
            foreach (['farmer' => ['AP_FARMER', 'farmer_payment'], 'customer' => ['AR_CUSTOMER', 'customer_receipt']] as $type => [$code, $transaction]) {
                foreach ($masters['parties'][$type] as $party) {
                    $due = abs((float) $ledger->balance($code, $party->id));
                    if ($due > 1) {
                        $this->post($owner, $date, $transaction, ['party_id' => $party->id, 'amount' => $this->number($due * .65), 'notes' => 'Penyelesaian tagihan mingguan']);
                    }
                }
            }
            $loss = DB::table('inventory_lots')->selectRaw('product_grade_id, SUM(remaining_quantity) as quantity')->groupBy('product_grade_id')->get()
                ->map(fn ($row) => ['product_grade_id' => $row->product_grade_id, 'quantity' => $this->number(floor((float) $row->quantity * .025 * 10) / 10, 3), 'price' => '0'])
                ->filter(fn ($row) => (float) $row['quantity'] > 0)->values()->all();
            if ($loss) {
                $this->post($owner, $date, 'loss', ['items' => $loss, 'notes' => 'Sortir barang layu dan rusak — kerugian skenario']);
            }
        }
        if ($day % 30 === 5) {
            foreach (array_slice($masters['parties']['farmer'], (intdiv($day, 30) % 4) * 6, 6) as $farmer) {
                $this->post($owner, $date, 'advance', ['party_id' => $farmer->id, 'amount' => '250000', 'notes' => 'Kasbon biaya kebun skenario']);
                $this->post($owner, $date, 'fertilizer', ['party_id' => $farmer->id, 'related_party_id' => $masters['parties']['vendor'][0]->id,
                    'amount' => '175000', 'notes' => 'Pupuk melalui pemasok, menjadi kasbon petani']);
            }
            $this->post($owner, $date, 'vendor_payment', ['party_id' => $masters['parties']['vendor'][0]->id, 'amount' => '1050000', 'notes' => 'Pelunasan pembelian pupuk']);
        }
        if ($day % 30 === 20) {
            foreach ($masters['parties']['employee'] as $index => $employee) {
                $salary = 2800000 + $index * 300000;
                $this->post($owner, $date, 'employee_advance', ['party_id' => $employee->id, 'amount' => '150000', 'notes' => 'Kasbon karyawan skenario']);
                $this->post($owner, $date, 'payroll', ['party_id' => $employee->id, 'amount' => (string) $salary,
                    'paid' => (string) ($salary - 150000), 'deduction' => '150000', 'notes' => 'Gaji bulanan nominal skenario; bukan acuan upah daerah']);
            }
            $this->post($owner, $date, 'farm_expense', ['crop_cycle_id' => $masters['cycle'], 'category_id' => $masters['categories']['Pupuk'], 'amount' => '500000', 'notes' => 'Biaya produksi ladang internal']);
            $product = $masters['products']->first();
            $this->post($owner, $date, 'harvest', ['crop_cycle_id' => $masters['cycle'],
                'items' => [['product_grade_id' => $product->grades->first()->id, 'quantity' => '100', 'price' => '5000']],
                'weights' => [['product_id' => $product->id, 'gross' => '102', 'tare' => '2']], 'notes' => 'Hasil ladang sendiri, transfer biaya produksi']);
        }
    }

    private function context(array $masters, string $asOf): void
    {
        $points = [];
        foreach ($masters['products'] as $product) {
            $points[$product->id] = ['location' => 'Payakumbuh — SIMULASI', 'latitude' => -.23, 'longitude' => 100.63];
            foreach (['demand' => ['Pesanan tambahan skenario', 7, 14, 750, null], 'logistics' => ['Ongkos angkut skenario', 0, 90, null, 450]] as $kind => [$name, $start, $end, $quantity, $cost]) {
                DB::table('forecast_factors')->updateOrInsert(['product_id' => $product->id, 'kind' => $kind, 'name' => 'SIMULASI: '.$name],
                    ['starts_on' => Carbon::parse($asOf)->addDays($start)->toDateString(), 'ends_on' => Carbon::parse($asOf)->addDays($end)->toDateString(),
                        'quantity_kg' => $quantity, 'cost_per_kg' => $cost, 'notes' => 'Data buatan, bukan pesanan/ongkos nyata.', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->setting('forecast_weather_locations', $points);
        for ($i = 0; $i <= 6; $i++) {
            $month = Carbon::parse($asOf)->startOfMonth()->addMonths($i);
            $rain = (int) (250 + 100 * sin($month->month / 12 * 2 * M_PI));
            DB::table('climate_forecasts')->updateOrInsert(['location_key' => ForecastSources::locationKey(-.23, 100.63), 'forecast_month' => $month->toDateString()],
                ['location' => 'Payakumbuh — SIMULASI', 'latitude' => -.23, 'longitude' => 100.63,
                    'rain_range' => ($rain - 50).'-'.($rain + 50), 'category' => 'Skenario hujan buatan',
                    'source' => 'SIMULASI, bukan data BMKG', 'source_url' => 'http://127.0.0.1:8014/prediksi', 'retrieved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function post(User $owner, string $date, string $type, array $data): Document
    {
        $data['notes'] = 'SIMULASI Payakumbuh — '.($data['notes'] ?? 'Data buatan');

        return app(Warehouse::class)->submit($owner, $type, $data + ['operational_date' => $date,
            'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'cash_account_id' => $this->cash]);
    }

    private function number(float $value, int $scale = 2): string
    {
        return number_format($value, $scale, '.', '');
    }

    private function setting(string $key, array $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value, JSON_THROW_ON_ERROR)]);
    }

    public function summary(): array
    {
        return ['products' => Product::count(), 'grades' => DB::table('product_grades')->count(),
            'farmers' => Party::where('type', 'farmer')->count(), 'customers' => Party::where('type', 'customer')->count(),
            'documents' => Document::count(), 'harvest_groups' => FarmerCrop::count(),
            'price_observations' => DB::table('price_histories')->count(), 'market_observations' => DB::table('market_prices')->count()];
    }

    public function export(string $directory): string
    {
        self::assertIsolatedConnection();
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder ekspor simulasi tidak dapat dibuat.');
        }
        $manifest = DB::table('settings')->where('key', 'simulation_manifest')->value('value');
        file_put_contents($directory.'/manifest.json', $manifest);
        $files = [$directory.'/manifest.json'];
        foreach (['products', 'product_grades', 'parties', 'documents', 'document_items', 'farmer_crops', 'weighing_entries',
            'price_histories', 'market_prices', 'climate_forecasts', 'forecast_factors', 'inventory_lots', 'inventory_movements',
            'cash_accounts', 'journal_entries', 'journal_lines', 'payment_allocations', 'price_forecasts', 'farms', 'crop_cycles', 'daily_closings',
            'categories', 'ledger_accounts', 'forecast_runs'] as $table) {
            $path = $directory.'/'.$table.'.csv';
            $file = fopen($path, 'wb');
            fwrite($file, "\xEF\xBB\xBF");
            $header = false;
            foreach (DB::table($table)->orderBy($table === 'ledger_accounts' ? 'code' : 'id')->cursor() as $row) {
                $values = (array) $row;
                if (! $header) {
                    fputcsv($file, ['data_type', ...array_keys($values)], ',', '"', '');
                    $header = true;
                }
                fputcsv($file, ['SIMULASI', ...array_values($values)], ',', '"', '');
            }
            fclose($file);
            $files[] = $path;
        }
        $zipPath = $directory.'/simulasi-payakumbuh.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP simulasi tidak dapat dibuat.');
        }
        foreach ($files as $path) {
            $zip->addFile($path, basename($path));
        }
        $zip->close();

        return $zipPath;
    }
}
