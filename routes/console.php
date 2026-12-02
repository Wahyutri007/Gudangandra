<?php

use App\Models\User;
use App\Services\Backup;
use App\Services\Closing;
use App\Services\Forecasts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('warehouse:close {--date=}', function (Closing $closing) {
    if ($date = $this->option('date')) {
        $p = $closing->close($date);
        $this->info($p->operational_date->toDateString().' '.$p->status);
    } else {
        $this->info('Periode dipulihkan: '.$closing->recover());
    }
})->purpose('Tutup dan pulihkan hari operasional sebelum hari ini');
Schedule::command('warehouse:close')->dailyAt('00:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('warehouse:close')->hourly()->timezone('Asia/Jakarta')->withoutOverlapping();

Artisan::command('warehouse:forecast {--force}', function (Forecasts $forecasts) {
    $run = $forecasts->refresh((bool) $this->option('force'));
    $this->info('Prediksi #'.$run->id.': '.$run->status.'; '.$run->result_count.' hasil.');
})->purpose('Perbarui prediksi harga dan pasokan dari data terbaru');
Schedule::command('warehouse:forecast')->everyFiveMinutes()->timezone('Asia/Jakarta')->withoutOverlapping(10);

Artisan::command('warehouse:forecast-sources', function () {
    $this->info('Prediksi otomatis memakai catatan gudang. Sinkron sumber luar tidak digunakan.');
})->purpose('Informasi sumber prediksi gudang');

Artisan::command('warehouse:owner', function () {
    $name = $this->ask('Nama pemilik');
    $email = $this->ask('Email');
    $password = $this->secret('Kata sandi (minimal 12 karakter)');
    validator(compact('name', 'email', 'password'), ['name' => 'required|string|max:100', 'email' => 'required|email|unique:users,email', 'password' => 'required|string|min:12'])->validate();
    User::create(compact('name', 'email', 'password') + ['role' => 'owner', 'active' => true]);
    $this->info('Akun pemilik berhasil dibuat.');
});
Artisan::command('warehouse:backup', function (Backup $backup) {
    $this->info($backup->create());
});
Artisan::command('warehouse:restore {archive}', function (Backup $backup) {
    if (! $this->confirm('Pulihkan ke database tujuan baru yang sudah dimigrasi? Data operasional yang ada akan ditolak.')) {
        return;
    }
    $backup->restore($this->argument('archive'));
    $this->info('Pemulihan berhasil. Periksa laporan dan lampiran sebelum digunakan.');
});

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
