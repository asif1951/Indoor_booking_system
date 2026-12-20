<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClosedDate extends Model
{
    // ground_id = null  => shob ground bondho; naile shudhu oi ground
    protected $fillable = ['closed_date', 'ground_id', 'reason'];

    protected function casts(): array
    {
        return ['closed_date' => 'date'];
    }

    public function ground(): BelongsTo
    {
        return $this->belongsTo(Ground::class);
    }

    /**
     * Ek date e kon ground bondho. ['all' => true] hole shob ground bondho.
     *
     * @return array{all: bool, ids: int[]}
     */
    public static function closedGrounds(string $date): array
    {
        $rows = static::whereDate('closed_date', $date)->pluck('ground_id');

        return [
            'all' => $rows->contains(fn ($v) => $v === null),
            'ids' => $rows->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->unique()->values()->all(),
        ];
    }

    /** Ei date e ei ground (null = ground chhara purono slot) bondho kina. */
    public static function isClosedFor(string $date, $groundId): bool
    {
        $c = static::closedGrounds($date);

        return $c['all'] || ($groundId !== null && in_array((int) $groundId, $c['ids'], true));
    }
}
