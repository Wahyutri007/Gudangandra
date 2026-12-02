<?php

use App\Models\Party;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gudangandra_priceflow_preview') {
    throw new RuntimeException('Adaptive fixtures only support gudangandra_priceflow_preview.');
}
$suffix = bin2hex(random_bytes(3));
$employee = Party::create(['name' => 'Karyawan QA '.$suffix, 'type' => 'employee', 'active' => true]);
$customer = Party::create(['name' => 'Pembeli QA '.$suffix, 'type' => 'customer', 'active' => true]);
echo json_encode(['employeeId' => $employee->id, 'customerId' => $customer->id, 'suffix' => $suffix], JSON_THROW_ON_ERROR);
