<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FarmerCrop extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'planted_on' => 'date', 'first_harvest_on' => 'date', 'last_harvest_on' => 'date',
            'finished_on' => 'date', 'expected_kg' => 'decimal:3', 'area_m2' => 'decimal:2',
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7',
        ];
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function items()
    {
        return $this->hasMany(DocumentItem::class);
    }
}
