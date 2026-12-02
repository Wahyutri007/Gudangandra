<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $guarded = ['id'];

    public function setOperationalDateAttribute($value): void
    {
        $this->attributes['operational_date'] = Carbon::parse($value)->toDateString();
    }

    public function setDueDateAttribute($value): void
    {
        $this->attributes['due_date'] = $value ? Carbon::parse($value)->toDateString() : null;
    }

    protected function casts(): array
    {
        return ['payload' => 'array', 'operational_date' => 'date', 'due_date' => 'date', 'total' => 'decimal:2', 'paid' => 'decimal:2', 'deduction' => 'decimal:2', 'cost' => 'decimal:2'];
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function relatedParty()
    {
        return $this->belongsTo(Party::class, 'related_party_id');
    }

    public function items()
    {
        return $this->hasMany(DocumentItem::class);
    }

    public function weighings()
    {
        return $this->hasMany(WeighingEntry::class);
    }

    public function movements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function reference()
    {
        return $this->belongsTo(self::class, 'reference_id');
    }
}
