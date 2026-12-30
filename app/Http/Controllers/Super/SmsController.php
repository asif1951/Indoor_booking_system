<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Services\SmsStats;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SmsController extends Controller
{
    public function index(Request $request)
    {
        $period = SmsStats::period($request->query('period'));

        return Inertia::render('Super/Sms', [
            'period' => $period,
            'overview' => SmsStats::overview(0),
            'history' => SmsStats::history(0, $period),
            'clients' => SmsStats::byClient($period)->paginate(20)->withQueryString(),
        ]);
    }
}
