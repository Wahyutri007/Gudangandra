<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable();
        });
        Schema::table('parties', function (Blueprint $table) {
            $table->string('collection_plan', 30)->default('flexible');
            $table->unsignedBigInteger('legacy_supplier_id')->nullable()->unique();
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->string('collection_plan', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('collection_plan'));
        Schema::table('parties', function (Blueprint $table) {
            $table->dropUnique(['legacy_supplier_id']);
            $table->dropColumn(['collection_plan', 'legacy_supplier_id']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('image_path'));
    }
};
