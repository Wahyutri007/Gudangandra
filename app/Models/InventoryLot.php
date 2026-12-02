<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class InventoryLot extends Model
{
    protected $guarded = ['id'];

    public function setReceivedOnAttribute($value): void
    {
        $this->attributes['received_on'] = Carbon::parse($value)->toDateString();
    }

    protected function casts(): array
    {
        return ['remaining_quantity' => 'decimal:3', 'remaining_cost' => 'decimal:2', 'received_on' => 'date'];
    }

    public function grade()
    {
        return $this->belongsTo(ProductGrade::class, 'product_grade_id');
    }

    public function item()
    {
        return $this->belongsTo(DocumentItem::class, 'document_item_id');
    }
}
