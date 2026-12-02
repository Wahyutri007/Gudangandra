<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmer_crops', function (Blueprint $table) {
            $table->string('location')->nullable()->change();
            $table->date('planted_on')->nullable()->change();
            $table->date('last_harvest_on')->nullable()->change();
            $table->unsignedSmallInteger('harvest_interval_days')->nullable()->default(null)->change();
            $table->unsignedSmallInteger('expected_harvests')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        // Receipt-only records have no planting dates; keep these columns nullable on rollback.
    }
};
