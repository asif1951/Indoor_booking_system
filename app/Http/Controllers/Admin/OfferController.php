<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ground;
use App\Models\Offer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OfferController extends Controller
{
    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $tab = in_array($request->query('tab'), ['ended', 'all'], true) ? $request->query('tab') : 'current';

        $offers = Offer::with('ground:id,name')
            ->when($tab === 'current', fn ($q) => $q->whereDate('end_date', '>=', $today)->orderBy('start_date'))
            ->when($tab === 'ended', fn ($q) => $q->whereDate('end_date', '<', $today)->orderByDesc('end_date'))
            ->orderByDesc('id')
            ->paginate(12)->withQueryString()
            ->through(fn (Offer $o) => [
                'id'         => $o->id,
                'title'      => $o->title,
                'percent'    => $o->percent,
                'ground_id'  => $o->ground_id,
                'ground'     => $o->ground?->name ?? 'All grounds',
                'start_date' => $o->start_date->toDateString(),
                'end_date'   => $o->end_date->toDateString(),
                'start_time' => $o->start_time ? substr($o->start_time, 0, 5) : '',
                'end_time'   => $o->end_time ? substr($o->end_time, 0, 5) : '',
                'dates'      => $o->dateLabel(),
                'hours'      => $o->timeLabel(),
                'state'      => ! $o->is_active ? 'off' : ($o->end_date->toDateString() < $today ? 'ended'
                    : ($o->start_date->toDateString() > $today ? 'upcoming' : 'running')),
                'is_active'  => $o->is_active,
            ]);

        return Inertia::render('Admin/Offers/Index', [
            'offers'  => $offers,
            'grounds' => Ground::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'today'   => $today,
            'filters' => ['tab' => $tab],
        ]);
    }

    public function store(Request $request)
    {
        Offer::create($this->validated($request));

        return back()->with('success', 'Offer created. It is now visible on the website.');
    }

    public function update(Request $request, Offer $offer)
    {
        $offer->update($this->validated($request));

        return back()->with('success', 'Offer updated.');
    }

    public function toggle(Offer $offer)
    {
        $offer->update(['is_active' => ! $offer->is_active]);

        return back()->with('success', $offer->is_active ? 'Offer turned on.' : 'Offer turned off.');
    }

    public function destroy(Offer $offer)
    {
        $offer->delete();

        return back()->with('success', 'Offer deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title'      => ['nullable', 'string', 'max:100'],
            'percent'    => ['required', 'integer', 'min:1', 'max:99'],
            'ground_id'  => ['nullable', 'integer', Rule::exists('grounds', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date'   => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time'   => ['nullable', 'date_format:H:i', 'required_with:start_time'],
        ]);

        // sesh 00:00 mane raat 12 ta
        if (! empty($data['start_time']) && $data['end_time'] !== '00:00' && $data['end_time'] <= $data['start_time']) {
            throw ValidationException::withMessages(['end_time' => 'End time must be after start time.']);
        }

        return $data + ['title' => null, 'ground_id' => null, 'start_time' => null, 'end_time' => null];
    }
}
