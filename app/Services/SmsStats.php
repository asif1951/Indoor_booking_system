<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Koyta SMS gelo: din / shoptaho / mash / bochor onujayi counter (sms_counts).
 * Protita SMS e counter bare, tai lakh SMS holeo hishab ek jhotkay ashe. tenant_id 0 = shob client er mot.
 */
class SmsStats
{
    public const PERIODS = ['day' => 'd', 'week' => 'w', 'month' => 'm', 'year' => 'y'];

    private const SHOW = ['day' => 30, 'week' => 12, 'month' => 12, 'year' => 5];

    public static function start(string $period, ?Carbon $at = null): Carbon
    {
        $at = ($at ?? now())->copy();

        return match ($period) {
            'week' => $at->startOfWeek(Carbon::MONDAY),
            'month' => $at->startOfMonth(),
            'year' => $at->startOfYear(),
            default => $at->startOfDay(),
        };
    }

    public static function record(int $tenantId, bool $ok): void
    {
        $rows = [];
        foreach (self::PERIODS as $period => $code) {
            foreach ([$tenantId, 0] as $id) {
                $rows[] = ['tenant_id' => $id, 'period' => $code, 'starts_on' => self::start($period)->toDateString(), 'sent' => (int) $ok, 'failed' => (int) ! $ok];
            }
        }
        DB::table('sms_counts')->upsert($rows, ['tenant_id', 'period', 'starts_on'], $ok
            ? ['sent' => DB::raw('sms_counts.sent + 1')]
            : ['failed' => DB::raw('sms_counts.failed + 1')]);
    }

    /** Aj / ei shoptaho / ei mash / ei bochor */
    public static function overview(int $tenantId): array
    {
        $rows = DB::table('sms_counts')->where('tenant_id', $tenantId)
            ->where(function ($q) {
                foreach (self::PERIODS as $period => $code) {
                    $q->orWhere(fn ($w) => $w->where('period', $code)->where('starts_on', self::start($period)->toDateString()));
                }
            })->get()->keyBy('period');

        return collect(self::PERIODS)->map(fn ($code) => [
            'sent' => (int) ($rows[$code]->sent ?? 0), 'failed' => (int) ($rows[$code]->failed ?? 0),
        ])->all();
    }

    /** Ager hishab, notun ta upore */
    public static function history(int $tenantId, string $period): array
    {
        return DB::table('sms_counts')->where('tenant_id', $tenantId)->where('period', self::PERIODS[$period])
            ->orderByDesc('starts_on')->limit(self::SHOW[$period])->get()
            ->map(fn ($r) => ['label' => self::label($period, Carbon::parse($r->starts_on)), 'sent' => (int) $r->sent, 'failed' => (int) $r->failed])->all();
    }

    /** Ekhonkar period e kon client koyta pathiyeche */
    public static function byClient(string $period): Builder
    {
        return DB::table('sms_counts')->join('tenants', 'tenants.id', '=', 'sms_counts.tenant_id')
            ->where('period', self::PERIODS[$period])->where('starts_on', self::start($period)->toDateString())
            ->orderByDesc('sent')->select('tenants.id', 'tenants.name', 'sms_counts.sent', 'sms_counts.failed');
    }

    public static function period($value): string
    {
        return is_string($value) && isset(self::PERIODS[$value]) ? $value : 'month';
    }

    private static function label(string $period, Carbon $d): string
    {
        return match ($period) {
            'week' => $d->format('d M') . ' - ' . $d->copy()->addDays(6)->format('d M Y'),
            'month' => $d->format('F Y'),
            'year' => $d->format('Y'),
            default => $d->format('D, d M Y'),
        };
    }
}
