<?php

use App\Services\SimulationData;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
SimulationData::assertIsolatedConnection();
echo app(SimulationData::class)->export(storage_path('app/private/simulation')).PHP_EOL;
