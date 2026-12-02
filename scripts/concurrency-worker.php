<?php

use App\Models\User;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! preg_match('/_(qa|test)$/D', config('database.connections.'.config('database.default').'.database'))) {
    throw new RuntimeException('Dedicated test database required.');
}
$job = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
try {
    $d = app(Warehouse::class)->submit(User::findOrFail($job['user_id']), $job['type'], $job['input']);
    echo json_encode(['id' => $d->id, 'ok' => true]);
} catch (ValidationException $e) {
    echo json_encode(['ok' => false, 'errors' => $e->errors()]);
}
