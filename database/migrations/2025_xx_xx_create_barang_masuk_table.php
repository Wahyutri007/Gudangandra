<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('barang_masuk')) return;
        Schema::create('barang_masuk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->onDelete('cascade');
            $table->date('tanggal_masuk');
            $table->string('status')->default('Diproses'); // Diproses, Lunas
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('barang_masuk');
    }
};
