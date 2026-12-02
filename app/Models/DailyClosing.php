<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class DailyClosing extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    public function setOperationalDateAttribute($value): void
    {
        $this->attributes['operational_date'] = Carbon::parse($value)->toDateString();
    }

    protected function casts(): array
    {
        return ['summary' => 'array', 'cash_verification' => 'array', 'operational_date' => 'date'];
    }
}
