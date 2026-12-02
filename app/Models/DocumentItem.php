<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'price' => 'decimal:2', 'total' => 'decimal:2', 'cost' => 'decimal:2'];
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function grade()
    {
        return $this->belongsTo(ProductGrade::class, 'product_grade_id');
    }

    public function farmerCrop()
    {
        return $this->belongsTo(FarmerCrop::class);
    }
}
