<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farm_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->foreignId('close_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['farm_id', 'number']);
        });
        Schema::create('farm_period_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unique(['farm_period_id', 'product_id']);
        });
        Schema::table('crop_cycles', function (Blueprint $table) {
            $table->foreignId('farm_period_id')->nullable()->constrained()->restrictOnDelete();
        });
        DB::transaction(function () {
            foreach (DB::table('farms')->orderBy('id')->get() as $farm) {
                $products = DB::table('farm_products')->where('farm_id', $farm->id)->pluck('product_id');
                $cycles = DB::table('crop_cycles')->where('farm_id', $farm->id)->get();
                if ($products->isEmpty() && $cycles->isEmpty()) {
                    continue;
                }
                $start = $cycles->min('started_on') ?: today()->toDateString();
                $period = DB::table('farm_periods')->insertGetId(['farm_id' => $farm->id, 'number' => 1, 'started_on' => $start, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('crop_cycles')->where('farm_id', $farm->id)->update(['farm_period_id' => $period]);
                foreach ($products as $product) {
                    DB::table('farm_period_products')->insert(['farm_period_id' => $period, 'product_id' => $product]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('crop_cycles', fn (Blueprint $table) => $table->dropConstrainedForeignId('farm_period_id'));
        Schema::dropIfExists('farm_period_products');
        Schema::dropIfExists('farm_periods');
    }
};
