<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BarangMasukDetail extends Model
{
    protected $fillable = [
        'barang_masuk_id', 'nama_barang', 'grade',
        'harga_perkilo', 'jumlah_kilo', 'total_harga'
    ];

    protected $table = 'barang_masuk_details';

    public function barangMasuk()
    {
        return $this->belongsTo(BarangMasuk::class);
    }
}
