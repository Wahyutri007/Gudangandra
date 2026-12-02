<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeighingEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['gross' => 'decimal:3', 'tare' => 'decimal:3', 'net' => 'decimal:3'];
    }
}
