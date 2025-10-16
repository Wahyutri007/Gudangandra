<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = ['nama_supplier', 'alamat', 'kontak'];
    protected $table = 'suppliers';

    public function barangMasuk()
    {
        return $this->hasMany(BarangMasuk::class);
    }
}
