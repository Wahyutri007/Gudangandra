<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('warehouse.simulation') || DB::connection()->getDatabaseName() === 'gudangandra_simulation') {
    throw new RuntimeException('Jalankan pemeriksaan dari konfigurasi aplikasi usaha.');
}
$original = DB::connection()->getConfig();
config(['database.connections.simulation_check' => array_replace($original, ['database' => 'gudangandra_simulation', 'url' => null])]);
$report = [];
foreach ([DB::getDefaultConnection(), 'simulation_check'] as $name) {
    $connection = DB::connection($name);
    $report[$connection->getDatabaseName()] = [
        'documents' => $connection->table('documents')->count(),
        'simulation_marked_documents' => $connection->table('documents')->where('notes', 'like', '%SIMULASI Payakumbuh%')->count(),
        'harvest_groups' => $connection->table('farmer_crops')->count(),
        'closed_days' => $connection->table('daily_closings')->where('status', '!=', 'open')->count(),
    ];
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
