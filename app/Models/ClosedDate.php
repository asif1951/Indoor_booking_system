<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClosedDate extends Model
{
    protected $fillable = ['closed_date', 'reason'];

    protected function casts(): array
    {
        return ['closed_date' => 'date'];
    }
}