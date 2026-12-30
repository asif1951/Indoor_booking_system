<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Offer extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['title', 'ground_id', 'start_date', 'end_date', 'start_time', 'end_time', 'percent', 'is_active'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'percent' => 'integer', 'is_active' => 'boolean'];
    }

    public function ground(): BelongsTo
    {
        return $this->belongsTo(Ground::class);
    }

    /** Ei date e cholche emon offer */
    public static function forDate(string $date): Collection
    {
        if (! \App\Support\Tenancy::can('offers')) {
            return collect();
        }

        return static::where('is_active', true)
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->get();
    }

    /** Slot ta offer er ground ar somoyer bhitore porle true */
    public function covers($groundId, $start, $end): bool
    {
        if ($this->ground_id !== null && (int) $groundId !== (int) $this->ground_id) {
            return false;
        }
        if ($this->start_time === null) {
            return true;
        }
        [$from, $to] = ClosedDate::range($this->start_time, $this->end_time);
        [$s, $e] = ClosedDate::range($start, $end);

        return $s >= $from && $e <= $to;
    }

    /** Ek slot e ekadhik offer mille shobcheye boro ta (jog hoy na) */
    public static function percentFor(Collection $offers, $slot): int
    {
        return (int) $offers->filter(fn (self $o) => $o->covers($slot->ground_id, $slot->start_time, $slot->end_time))->max('percent');
    }

    public static function apply(float $price, int $percent): float
    {
        return $percent > 0 ? (float) round($price * (100 - $percent) / 100) : $price;
    }

    public function dateLabel(): string
    {
        $from = $this->start_date->format('d M');

        return $this->start_date->equalTo($this->end_date) ? $from : $from . ' to ' . $this->end_date->format('d M');
    }

    public function timeLabel(): string
    {
        $f = fn ($t) => date('g:i A', strtotime((string) $t));

        return $this->start_time === null ? '' : $f($this->start_time) . ' - ' . $f($this->end_time);
    }
}
