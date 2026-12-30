<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManageSports extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $table = 'manage_sports';

    protected $fillable = [
        'ground_id',
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function ground(): BelongsTo
    {
        return $this->belongsTo(Ground::class, 'ground_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(RecurringSlot::class, 'sport_id');
    }
}