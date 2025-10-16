<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BarangGrade extends Model
{
    protected $fillable = ['nama_barang', 'grade', 'harga_perkilo', 'tanggal'];
    protected $table = 'barang_grades';
}
