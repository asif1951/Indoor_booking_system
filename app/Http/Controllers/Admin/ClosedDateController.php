<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\Ground;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ClosedDateController extends Controller
{
    public function index(Request $request)
    {
        $today  = now()->toDateString();
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');  // all | upcoming | today | past
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        // Base query
        $query = ClosedDate::query()->with('ground:id,name');

        // Status filter (backend)
        if ($status === 'upcoming') {
            $query->whereDate('closed_date', '>', $today);
        } elseif ($status === 'today') {
            $query->whereDate('closed_date', '=', $today);
        } elseif ($status === 'past') {
            $query->whereDate('closed_date', '<', $today);
        }

        // Search (backend) — reason or date
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('reason', 'like', $like)
                  ->orWhere('closed_date', 'like', $like);
            });
        }

        // Pagination (backend)
        $closedDates = $query
            ->orderByDesc('closed_date')
            ->orderBy('start_time')
            ->paginate($perPage)
            ->withQueryString();

        $sizes = ClosedDate::whereIn('batch_id', $closedDates->pluck('batch_id')->filter()->unique())
            ->selectRaw('batch_id, COUNT(*) AS c')->groupBy('batch_id')->pluck('c', 'batch_id');
        $closedDates->through(fn (ClosedDate $c) => array_merge($c->toArray(), [
            'closed_date' => $c->closed_date->toDateString(), // time zone chhara, nahole page e Invalid Date
            'hours'      => $c->hoursLabel(),
            'batch_size' => (int) ($sizes[$c->batch_id] ?? 1),
        ]));

        // Stats (backend — always full counts, NOT filtered)
        $stats = [
            'total'    => ClosedDate::count(),
            'upcoming' => ClosedDate::whereDate('closed_date', '>', $today)->count(),
            'today'    => ClosedDate::whereDate('closed_date', '=', $today)->count(),
            'past'     => ClosedDate::whereDate('closed_date', '<', $today)->count(),
        ];

        return Inertia::render('Admin/ClosedDates/Index', [
            'closedDates' => $closedDates,
            'stats'       => $stats,
            'grounds'     => Ground::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'filters'     => [
                'search'   => $search,
                'status'   => $status,
                'per_page' => $perPage,
            ],
        ]);
    }

    private const MAX_DAYS = 92;

    /** Ek din ba date range; puro din ba nirdisto somoy */
    public function store(Request $request)
    {
        $data = $request->validate([
            'closed_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to_date'     => ['nullable', 'date_format:Y-m-d', 'after_or_equal:closed_date'],
            'type'        => ['nullable', 'in:full,hours'],
            'start_time'  => ['required_if:type,hours', 'nullable', 'date_format:H:i'],
            'end_time'    => ['required_if:type,hours', 'nullable', 'date_format:H:i'],
            'ground_id'   => ['nullable', 'integer', 'exists:grounds,id'],
            'reason'      => ['nullable', 'string', 'max:255'],
        ], [
            'to_date.after_or_equal' => 'The end date cannot be before the start date.',
            'start_time.required_if' => 'Choose the start time.',
            'end_time.required_if'   => 'Choose the end time.',
        ]);

        $hours = ($data['type'] ?? 'full') === 'hours';
        $start = $hours ? $data['start_time'] : null;
        $end = $hours ? $data['end_time'] : null;
        // 00:00 sesh somoy = raat 12 ta
        if ($hours && $end !== '00:00' && $end <= $start) {
            throw ValidationException::withMessages(['end_time' => 'The end time must be after the start time.']);
        }

        $ground = isset($data['ground_id']) ? (int) $data['ground_id'] : null;
        $from = Carbon::createFromFormat('Y-m-d', $data['closed_date'])->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', $data['to_date'] ?? $data['closed_date'])->startOfDay();
        $days = (int) $from->diffInDays($to) + 1;
        if ($days > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to_date' => 'You can close up to ' . self::MAX_DAYS . ' days at once.']);
        }

        // ager theke bondho thaka din gulo (ekoi ground) bad
        $existing = ClosedDate::whereDate('closed_date', '>=', $from->toDateString())
            ->whereDate('closed_date', '<=', $to->toDateString())
            ->when($ground, fn ($q) => $q->where('ground_id', $ground), fn ($q) => $q->whereNull('ground_id'))
            ->get()->groupBy(fn ($c) => $c->closed_date->toDateString());

        $dates = [];
        for ($d = $from->copy(); $d <= $to; $d->addDay()) {
            $date = $d->toDateString();
            $taken = ($existing[$date] ?? collect())->contains(fn ($c) => $c->start_time === null
                || ($hours && $c->covers($ground, $start, $end)));
            if (! $taken) {
                $dates[] = $date;
            }
        }
        if (! $dates) {
            throw ValidationException::withMessages(['closed_date' => $days > 1
                ? 'These days are already closed.'
                : 'This day or time is already closed.']);
        }

        $batch = count($dates) > 1 ? (string) Str::uuid() : null;
        DB::transaction(function () use ($dates, $ground, $start, $end, $batch, $data) {
            foreach ($dates as $date) {
                ClosedDate::create([
                    'closed_date' => $date, 'ground_id' => $ground, 'start_time' => $start,
                    'end_time' => $end, 'batch_id' => $batch, 'reason' => $data['reason'] ?? null,
                ]);
            }
        });

        $message = count($dates) > 1 ? count($dates) . ' days closed.' : 'Closed date added.';
        if ($days > count($dates)) {
            $message .= ' ' . ($days - count($dates)) . ' already closed, skipped.';
        }
        if ($booked = $this->bookedCount($dates, $ground, $start, $end)) {
            $message .= " Note: {$booked} booking(s) already exist in this time. Check the Bookings page.";
        }

        return back()->with('success', $message);
    }

    /** Bondho kora somoye age theke koyta slot booking ache */
    private function bookedCount(array $dates, ?int $ground, ?string $start, ?string $end): int
    {
        $closure = new ClosedDate(['ground_id' => $ground, 'start_time' => $start, 'end_time' => $end]);
        $wanted = array_flip($dates);

        return Booking::whereIn('status', ['pending', 'confirmed'])
            ->whereDate('booking_date', '>=', $dates[0])
            ->whereDate('booking_date', '<=', end($dates))
            ->with('slot:id,ground_id,start_time,end_time')
            ->get(['id', 'recurring_slot_id', 'booking_date'])
            ->filter(fn ($b) => $b->slot && isset($wanted[$b->booking_date->toDateString()])
                && $closure->covers($b->slot->ground_id, $b->slot->start_time, $b->slot->end_time))
            ->count();
    }

    public function destroy(Request $request, ClosedDate $closedDate)
    {
        if ($request->query('scope') === 'batch' && $closedDate->batch_id) {
            $count = ClosedDate::where('batch_id', $closedDate->batch_id)->delete();

            return back()->with('success', $count . ' closed days removed.');
        }
        $closedDate->delete();

        return back()->with('success', 'Closed date removed.');
    }
}
