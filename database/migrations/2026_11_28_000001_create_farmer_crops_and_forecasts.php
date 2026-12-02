<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('market_commodity', 120)->nullable();
        });
        Schema::create('farmer_crops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('party_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->string('location');
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->decimal('area_m2', 14, 2)->nullable();
            $t->date('planted_on');
            $t->date('first_harvest_on');
            $t->date('last_harvest_on');
            $t->unsignedSmallInteger('harvest_interval_days')->default(7);
            $t->unsignedSmallInteger('expected_harvests')->default(1);
            $t->decimal('expected_kg', 15, 3)->nullable();
            $t->string('status', 20)->default('growing')->index();
            $t->string('condition', 20)->default('healthy');
            $t->date('finished_on')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['party_id', 'product_id', 'status']);
        });
        Schema::table('document_items', function (Blueprint $t) {
            $t->foreignId('farmer_crop_id')->nullable()->constrained()->restrictOnDelete();
            $t->unsignedSmallInteger('harvest_number')->nullable();
            $t->index(['farmer_crop_id', 'harvest_number']);
        });
        Schema::create('market_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->date('observed_on')->index();
            $t->string('source', 120);
            $t->string('region', 120);
            $t->string('level', 20);
            $t->decimal('price', 18, 2);
            $t->text('source_url')->nullable();
            $t->timestamps();
            $t->unique(['product_id', 'observed_on', 'source', 'region', 'level'], 'market_price_observation');
        });
        Schema::create('forecast_factors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('kind', 30);
            $t->string('name');
            $t->string('region', 120)->nullable();
            $t->date('starts_on')->index();
            $t->date('ends_on')->index();
            $t->decimal('quantity_kg', 15, 3)->nullable();
            $t->decimal('cost_per_kg', 18, 2)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('climate_forecasts', function (Blueprint $t) {
            $t->id();
            $t->string('location_key', 60);
            $t->string('location');
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->date('forecast_month');
            $t->string('rain_range', 80);
            $t->string('category', 80)->nullable();
            $t->string('source', 120);
            $t->text('source_url');
            $t->timestamp('retrieved_at');
            $t->timestamps();
            $t->unique(['location_key', 'forecast_month']);
        });
        Schema::create('forecast_runs', function (Blueprint $t) {
            $t->id();
            $t->string('status', 20);
            $t->string('fingerprint', 64)->nullable();
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('result_count')->default(0);
            $t->text('message')->nullable();
            $t->timestamps();
        });
        Schema::create('price_forecasts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('forecast_run_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_grade_id')->constrained()->restrictOnDelete();
            $t->date('as_of')->index();
            $t->string('side', 4);
            $t->unsignedSmallInteger('horizon_days');
            $t->string('status', 30);
            $t->decimal('current_price', 18, 2)->nullable();
            $t->decimal('predicted_price', 18, 2)->nullable();
            $t->decimal('lower_price', 18, 2)->nullable();
            $t->decimal('upper_price', 18, 2)->nullable();
            $t->decimal('change_pct', 10, 2)->nullable();
            $t->decimal('mae', 18, 2)->nullable();
            $t->decimal('baseline_mae', 18, 2)->nullable();
            $t->unsignedInteger('backtest_count')->default(0);
            $t->unsignedInteger('observation_days')->default(0);
            $t->string('model', 40)->nullable();
            $t->json('details');
            $t->timestamps();
            $t->unique(['product_grade_id', 'as_of', 'side', 'horizon_days'], 'forecast_target');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_forecasts');
        Schema::dropIfExists('forecast_runs');
        Schema::dropIfExists('climate_forecasts');
        Schema::dropIfExists('forecast_factors');
        Schema::dropIfExists('market_prices');
        Schema::table('document_items', function (Blueprint $t) {
            $t->dropForeign(['farmer_crop_id']);
            $t->dropIndex(['farmer_crop_id', 'harvest_number']);
            $t->dropColumn(['farmer_crop_id', 'harvest_number']);
        });
        Schema::dropIfExists('farmer_crops');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('market_commodity'));
    }
};
