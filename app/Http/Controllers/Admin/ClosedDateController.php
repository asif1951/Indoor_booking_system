<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClosedDate;
use App\Models\Ground;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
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
            ->paginate($perPage)
            ->withQueryString();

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

    public function store(Request $request)
    {
        $data = $request->validate([
            'closed_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ground_id'   => ['nullable', 'integer', 'exists:grounds,id'],
            'reason'      => ['nullable', 'string', 'max:255'],
        ]);

        $data['ground_id'] = $data['ground_id'] ?? null;

        // Ek date + ek ground (ba "All grounds") duibar na
        $dup = ClosedDate::whereDate('closed_date', $data['closed_date'])
            ->when(
                $data['ground_id'],
                fn ($q) => $q->where('ground_id', $data['ground_id']),
                fn ($q) => $q->whereNull('ground_id')
            )->exists();
        if ($dup) {
            return back()->withErrors([
                'closed_date' => $data['ground_id']
                    ? 'এই ground-এর জন্য এই তারিখ আগেই বন্ধ করা আছে।'
                    : 'এই তারিখ সব ground-এর জন্য আগেই বন্ধ করা আছে।',
            ]);
        }

        ClosedDate::create($data);

        return back()->with('success', 'Closed date যোগ হয়েছে।');
    }

    public function destroy(ClosedDate $closedDate)
    {
        $closedDate->delete();
        return back()->with('success', 'Closed date মুছে ফেলা হয়েছে।');
    }
}