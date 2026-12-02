<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        // Legacy filenames sort details before their parent tables on a fresh install.
        if(!Schema::hasTable('suppliers')) Schema::create('suppliers',function(Blueprint $t){$t->id();$t->string('nama_supplier');$t->string('kontak')->nullable();$t->string('alamat')->nullable();$t->timestamps();});
        if(!Schema::hasTable('barang_masuk')) Schema::create('barang_masuk',function(Blueprint $t){$t->id();$t->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();$t->date('tanggal_masuk');$t->string('status')->default('Diproses');$t->timestamps();});
    }
    public function down(): void { /* Existing archived data must survive this prerequisite rollback. */ }
};
