<?php

use App\Services\SimulationData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
SimulationData::assertIsolatedConnection();
echo 'SIMULASI: '.DB::connection()->getDatabaseName().PHP_EOL;
