<?php

use App\Models\Document;
use App\Models\User;
use App\Services\SimulationData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
SimulationData::assertIsolatedConnection();
$email = 'browser-simulation@gudangandra.test';
if (($argv[1] ?? '') === 'delete') {
    $user = User::where('email', $email)->first();
    if ($user && ! Document::where('user_id', $user->id)->exists()) {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->delete();
    }
} elseif (($argv[1] ?? '') === 'create' && strlen(getenv('SIMULATION_QA_PASSWORD') ?: '') >= 32) {
    User::updateOrCreate(['email' => $email], ['name' => 'Pemeriksaan SIMULASI', 'password' => getenv('SIMULATION_QA_PASSWORD'), 'role' => 'owner', 'active' => true]);
} else {
    throw new RuntimeException('Perintah fixture tidak valid.');
}
