<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BarangMasuk extends Model
{
    /**
     * Nama tabel yang digunakan model ini.
     */
    protected $table = 'barang_masuk';

    /**
     * Kolom yang bisa diisi secara massal.
     */
    protected $fillable = [
        'supplier_id',
        'tanggal_masuk',
        'status',
    ];

    /**
     * Relasi ke tabel supplier.
     * Satu barang_masuk milik satu supplier.
     */
    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Relasi ke tabel barang_masuk_details.
     * Satu barang_masuk punya banyak detail barang.
     */
    public function details()
    {
        return $this->hasMany(BarangMasukDetail::class);
    }
}
