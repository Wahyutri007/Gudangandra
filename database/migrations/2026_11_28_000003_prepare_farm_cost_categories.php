<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['Bibit', 'Pupuk', 'Pestisida', 'Pengairan', 'Peralatan ladang', 'Transportasi ladang', 'Kebutuhan ladang lainnya'] as $name) {
            DB::table('categories')->insertOrIgnore(['type' => 'farm_expense', 'name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! DB::table('farms')->exists()) {
            foreach (['Ladang A', 'Ladang B', 'Ladang C'] as $name) {
                DB::table('farms')->insert(['name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Reference data may already be used in bookkeeping and remains available after rollback.
    }
};
