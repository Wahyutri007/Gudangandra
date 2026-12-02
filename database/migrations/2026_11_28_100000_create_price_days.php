<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_days', function (Blueprint $table) {
            $table->id();
            $table->date('operational_date')->unique();
            $table->string('choice', 12);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('copied_prices')->default(0);
            $table->timestamp('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_days');
    }
};
