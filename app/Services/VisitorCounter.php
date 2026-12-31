<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Website visitor counter.
 *  - ekta browser ekdin e ekbar gona hoy (cookie 'vd' = ajker date)
 *  - bot / crawler gona hoy na
 *  - page browser e sotti khular PORE browser nije janay (POST /visit): scanner bad, page o slow hoy na
 *  - stats 30 second cache kora, table chhoto (din-e 1 row)
 */
class VisitorCounter
{
    private const COOKIE = 'vd';
    private const BOT    = '/scan|inspect|censys|leakix|go-http|okhttp|java\/|nuclei|nmap|zgrab|bot|crawl|spider|slurp|bing|facebookexternalhit|preview|monitor|uptime|curl|wget|python|httpclient|headless|lighthouse|pingdom/i';

    /** Ei browser ke ajke gona baki kina */
    public function needed(Request $request): bool
    {
        $agent = trim((string) $request->userAgent());

        return $agent !== '' && ! preg_match(self::BOT, $agent)
            && $request->cookie(self::COOKIE) !== Carbon::now('Asia/Dhaka')->toDateString();
    }

    public function record(Request $request): void
    {
        if (! $this->needed($request)) {
            return;
        }
        try {
            $now   = Carbon::now('Asia/Dhaka');
            $today = $now->toDateString();
            $ts    = now();
            // MySQL (live) e ager-i query; SQLite (test) e ON CONFLICT
            $upsert = DB::getDriverName() === 'mysql'
                ? 'ON DUPLICATE KEY UPDATE visits = visits + 1, updated_at = VALUES(updated_at)'
                : 'ON CONFLICT(tenant_id, visit_date) DO UPDATE SET visits = visits + 1, updated_at = excluded.updated_at';
            DB::statement(
                'INSERT INTO visitor_days (tenant_id, visit_date, visits, created_at, updated_at) VALUES (?, ?, 1, ?, ?) ' . $upsert,
                [\App\Support\Tenancy::id(), $today, $ts, $ts]
            );

            // aj raat 12 ta porjonto cookie thakbe
            Cookie::queue(self::COOKIE, $today, max(1, (int) $now->diffInMinutes($now->copy()->endOfDay())));
        } catch (\Throwable $e) {
            Log::warning('Visitor count failed: ' . $e->getMessage());
        }
    }

    /** @return array{today:int,week:int,month:int,year:int,total:int,days:array<int,array{date:string,label:string,visits:int}>} */
    public function stats(): array
    {
        return Cache::remember(\App\Support\Tenancy::key('visitor.stats.v2:' . Carbon::now('Asia/Dhaka')->toDateString()), 30, function () {
            $now   = Carbon::now('Asia/Dhaka');
            $today = $now->toDateString();

            $r = DB::selectOne(
                'SELECT
                    COALESCE(SUM(CASE WHEN visit_date = ? THEN visits END), 0) AS today,
                    COALESCE(SUM(CASE WHEN visit_date >= ? THEN visits END), 0) AS week,
                    COALESCE(SUM(CASE WHEN visit_date >= ? THEN visits END), 0) AS month,
                    COALESCE(SUM(CASE WHEN visit_date >= ? THEN visits END), 0) AS year,
                    COALESCE(SUM(visits), 0) AS total
                 FROM visitor_days WHERE tenant_id = ?',
                [
                    $today,
                    $now->copy()->subDays(6)->toDateString(),   // last 7 din (aj shoho), Monday reset hoy na
                    $now->copy()->startOfMonth()->toDateString(),
                    $now->copy()->startOfYear()->toDateString(),
                    \App\Support\Tenancy::id(),
                ]
            );

            // last 7 din (admin chart er jonno)
            $from = $now->copy()->subDays(6)->toDateString();
            $rows = \App\Support\Tenancy::table('visitor_days')->where('visit_date', '>=', $from)->pluck('visits', 'visit_date');
            $days = [];
            for ($i = 6; $i >= 0; $i--) {
                $d      = $now->copy()->subDays($i);
                $days[] = [
                    'date'   => $d->toDateString(),
                    'label'  => $d->format('D'),
                    'visits' => (int) ($rows[$d->toDateString()] ?? 0),
                ];
            }

            return [
                'today' => (int) $r->today,
                'week'  => (int) $r->week,
                'month' => (int) $r->month,
                'year'  => (int) $r->year,
                'total' => (int) $r->total,
                'days'  => $days,
            ];
        });
    }
}
