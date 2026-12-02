<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class Backup
{
    public function create(): string
    {
        $path = Storage::disk('local')->path('backups/gudang-andra-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.zip');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new \RuntimeException('Backup tidak dapat dibuat. Periksa ruang disk.');
        }
        try {
            DB::transaction(function () use ($zip) {
                DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
                $schema = DB::connection()->getSchemaBuilder();
                $tables = collect($schema->getTables($schema->getCurrentSchemaName()))->pluck('name')->reject(fn ($name) => in_array($name, ['sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches']))->values();
                $manifest = ['version' => 1, 'created_at' => now()->toIso8601String(), 'tables' => $tables->all()];
                foreach ($tables as $table) {
                    $rows = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
                    $zip->addFromString('tables/'.$table.'.enc', Crypt::encryptString(json_encode($rows, JSON_THROW_ON_ERROR)));
                }
                $files = array_merge(Storage::disk('local')->allFiles('evidence'), Storage::disk('local')->allFiles('product-images'));
                $manifest['files'] = $files;
                foreach ($files as $file) {
                    $zip->addFromString($file.'.enc', Crypt::encryptString(Storage::disk('local')->get($file)));
                }
                $zip->addFromString('manifest.enc', Crypt::encryptString(json_encode($manifest, JSON_THROW_ON_ERROR)));
            });
        } finally {
            $zip->close();
        }

        return $path;
    }

    public function restore(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Arsip tidak valid.');
        }
        try {
            $manifest = json_decode(Crypt::decryptString($zip->getFromName('manifest.enc')), true, 512, JSON_THROW_ON_ERROR);
            if (($manifest['version'] ?? null) !== 1) {
                throw new \RuntimeException('Versi backup tidak didukung.');
            }
            $schema = DB::connection()->getSchemaBuilder();
            $tables = collect($schema->getTables($schema->getCurrentSchemaName()))->pluck('name')->all();
            $rows = [];
            foreach ($manifest['tables'] as $table) {
                if (! in_array($table, $tables, true)) {
                    throw new \RuntimeException('Skema tujuan belum sesuai. Jalankan migration terlebih dahulu.');
                }
                $rows[$table] = json_decode(Crypt::decryptString($zip->getFromName('tables/'.$table.'.enc')), true, 512, JSON_THROW_ON_ERROR);
            }
            // Restore only into a freshly migrated database; never overwrite operational records.
            foreach (['documents', 'users', 'suppliers', 'barang_masuk', 'barang_grades', 'parties', 'products'] as $table) {
                if (DB::table($table)->exists()) {
                    throw new \RuntimeException('Database tujuan berisi data. Gunakan database baru yang sudah dimigrasi.');
                }
            }
            $evidence = [];
            foreach ($manifest['files'] ?? [] as $file) {
                if (! preg_match('~^(evidence/[a-zA-Z0-9_-]+\.(pdf|jpg|jpeg|png)|product-images/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp))$~D', $file)) {
                    throw new \RuntimeException('Nama lampiran backup tidak valid.');
                }
                $evidence[$file] = Crypt::decryptString($zip->getFromName($file.'.enc'));
            }
            $schema->disableForeignKeyConstraints();
            try {
                DB::transaction(function () use ($rows) {
                    foreach ($rows as $table => $values) {
                        DB::table($table)->delete();
                        foreach (array_chunk($values, 100) as $chunk) {
                            DB::table($table)->insert($chunk);
                        }
                    }
                });
            } finally {
                $schema->enableForeignKeyConstraints();
            }
            foreach ($evidence as $file => $content) {
                Storage::disk('local')->put($file, $content);
            }
        } finally {
            $zip->close();
        }
    }
}
