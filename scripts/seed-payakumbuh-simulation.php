<?php

use App\Models\User;
use App\Services\Closing;
use App\Services\Forecasts;
use App\Services\SimulationData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$options = getopt('', ['days:']);
$days = filter_var($options['days'] ?? 730, FILTER_VALIDATE_INT);
if ($days === false || $days < 7 || $days > 730) {
    throw new RuntimeException('Gunakan --days=7 sampai --days=730.');
}
$original = config('database.connections.'.config('database.default'));
if (($original['driver'] ?? '') !== 'mysql') {
    throw new RuntimeException('Setup lokal simulasi ini memerlukan koneksi MySQL.');
}
$owners = DB::table('users')->where('role', 'owner')->where('active', true)
    ->get(['id', 'name', 'email', 'password', 'role', 'active', 'created_at', 'updated_at']);
if ($owners->isEmpty()) {
    throw new RuntimeException('Buat akun pemilik pada aplikasi usaha terlebih dahulu.');
}
DB::statement('CREATE DATABASE IF NOT EXISTS `gudangandra_simulation` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$target = array_replace($original, ['database' => 'gudangandra_simulation', 'url' => null]);
config(['database.connections.simulation_setup' => $target, 'database.default' => 'simulation_setup',
    'warehouse.simulation' => true, 'app.url' => 'http://127.0.0.1:8014']);
DB::setDefaultConnection('simulation_setup');
if (Schema::hasTable('documents') && DB::table('documents')->exists()
    && (! Schema::hasTable('settings') || ! DB::table('settings')->where('key', 'simulation_manifest')->exists())) {
    throw new RuntimeException('Database tujuan berisi transaksi tanpa manifest simulasi; tidak diubah.');
}
Artisan::call('migrate', ['--database' => 'simulation_setup', '--force' => true]);
if (! DB::table('users')->exists()) {
    foreach ($owners as $owner) {
        DB::table('users')->insert((array) $owner);
    }
}
$owner = User::where('role', 'owner')->where('active', true)->firstOrFail();
$service = app(SimulationData::class);
$summary = $service->seed($owner, $days, static function (int $done, int $total, string $date): void {
    echo 'SIMULASI '.$done.'/'.$total.' hari; checkpoint '.$date.PHP_EOL;
    flush();
});
echo 'Menghitung prediksi pada data simulasi...'.PHP_EOL;
$run = app(Forecasts::class)->refresh(true);
echo 'Menutup hari historis simulasi...'.PHP_EOL;
$closed = 0;
do {
    $batch = app(Closing::class)->recover();
    $closed += $batch;
} while ($batch === 366);
$archive = $service->export(storage_path('app/private/simulation'));
echo json_encode(['type' => 'SIMULASI', 'database' => 'gudangandra_simulation', 'summary' => $summary,
    'forecasts' => $run->result_count, 'closed_days' => $closed, 'archive' => $archive], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
