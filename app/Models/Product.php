<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = ['id'];

    public function getImageUrlAttribute(): string
    {
        if ($this->image_path) return route('products.image', $this);
        $key = collect(\App\Services\Catalog::PRODUCTS)->first(fn ($key, $name) => mb_strtolower($name) === mb_strtolower($this->name));

        return asset('images/products/'.($key ?: 'sayur').($key ? '.webp' : '.svg'));
    }

    public function grades()
    {
        return $this->hasMany(ProductGrade::class);
    }
}
