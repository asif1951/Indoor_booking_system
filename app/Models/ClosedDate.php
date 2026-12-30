<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClosedDate extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    // ground_id null = shob ground; start_time null = puro din
    protected $fillable = ['closed_date', 'ground_id', 'start_time', 'end_time', 'batch_id', 'reason'];

    protected function casts(): array
    {
        return ['closed_date' => 'date'];
    }

    public function ground(): BelongsTo
    {
        return $this->belongsTo(Ground::class);
    }

    /** "HH:MM[:SS]" range -> [minute, minute]; sesh 00:00 mane raat 12 ta */
    public static function range($start, $end): array
    {
        $min = fn ($t) => (int) substr((string) $t, 0, 2) * 60 + (int) substr((string) $t, 3, 2);
        $s = $min($start);
        $e = $min($end);

        return [$s, $e <= $s ? 1440 : $e];
    }

    /** Ei closure ei ground er ei somoyer slot bondho kore kina */
    public function covers($groundId, $start, $end): bool
    {
        if ($this->ground_id !== null && ($groundId === null || (int) $groundId !== (int) $this->ground_id)) {
            return false;
        }
        if ($this->start_time === null) {
            return true;
        }
        [$cs, $ce] = self::range($this->start_time, $this->end_time);
        [$s, $e] = self::range($start, $end);

        return $s < $ce && $e > $cs;
    }

    /**
     * Ek date e kon ground PURO DIN bondho. ['all' => true] hole shob ground bondho.
     *
     * @return array{all: bool, ids: int[]}
     */
    public static function closedGrounds(string $date): array
    {
        $rows = static::whereDate('closed_date', $date)->whereNull('start_time')->pluck('ground_id');

        return [
            'all' => $rows->contains(fn ($v) => $v === null),
            'ids' => $rows->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->unique()->values()->all(),
        ];
    }

    /** Ei date er shudhu kichu somoyer closure gulo */
    public static function partial(string $date)
    {
        return static::whereDate('closed_date', $date)->whereNotNull('start_time')->orderBy('start_time')->get();
    }

    /** Ei ground puro din bondho, ba $slots er kono ekta bondho somoye pore. */
    public static function isClosedFor(string $date, $groundId, iterable $slots = []): bool
    {
        $slots = collect($slots);

        return static::whereDate('closed_date', $date)->get()->contains(function (self $c) use ($groundId, $slots) {
            if ($c->start_time === null) {
                return $c->covers($groundId, '00:00', '00:00');
            }

            return $slots->contains(fn ($s) => $c->covers($groundId, $s->start_time, $s->end_time));
        });
    }

    /** "2:00 PM – 5:00 PM" */
    public function hoursLabel(): string
    {
        $f = fn ($t) => date('g:i A', strtotime((string) $t));

        return $this->start_time === null ? '' : $f($this->start_time) . ' – ' . $f($this->end_time);
    }
}
