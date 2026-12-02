<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductGrade extends Model
{
    protected $guarded = ['id'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getLabelAttribute(): string
    {
        return $this->product->name.' · '.$this->name;
    }
}
