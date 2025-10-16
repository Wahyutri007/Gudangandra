<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('barang_grades', function (Blueprint $table) {
            $table->id();
            $table->string('nama_barang');
            $table->string('grade'); // A, B, Super, BS
            $table->decimal('harga_perkilo', 10, 2);
            $table->date('tanggal');
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('barang_grades');
    }
};
