<?php

namespace App\Models;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/** Ekjon SaaS client */
class Tenant extends Model
{
    protected $fillable = ['name', 'slug', 'domain', 'plan_id', 'status', 'expires_at', 'owner_name', 'owner_email', 'owner_phone', 'note', 'block_reason', 'block_message', 'blocked_at'];

    /** Block er karon (status = suspended) */
    public const BLOCK_REASONS = [
        'payment' => 'Payment overdue',
        'terms' => 'Terms violation',
        'security' => 'Security problem',
        'request' => 'Client asked for it',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'date', 'blocked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saved(function (self $t) {
            foreach (array_filter([$t->slug, $t->getOriginal('slug')]) as $s) {
                Cache::forget('saas.slug:' . $s);
            }
            foreach (array_filter([$t->domain, $t->getOriginal('domain')]) as $d) {
                Cache::forget('saas.domain:' . $d);
            }
            Cache::forget('saas.id:' . $t->id);
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function planInfo(): array
    {
        return Plan::cached()[$this->plan_id] ?? ['name' => '', 'features' => [], 'max_grounds' => 0, 'max_users' => 0];
    }

    /** Super admin block koreche */
    public function isBlocked(): bool
    {
        return $this->status === 'suspended';
    }

    public function block(string $reason, ?string $message, ?string $note, ?string $by): void
    {
        $this->update(['status' => 'suspended', 'block_reason' => $reason, 'block_message' => $message, 'blocked_at' => now()]);
        TenantBlock::create(['tenant_id' => $this->id, 'reason' => $reason, 'message' => $message, 'note' => $note, 'blocked_by' => $by, 'blocked_at' => now()]);
    }

    public function unblock(?string $by): void
    {
        $this->update(['status' => 'active', 'block_reason' => null, 'block_message' => null, 'blocked_at' => null]);
        TenantBlock::where('tenant_id', $this->id)->whereNull('unblocked_at')->update(['unblocked_by' => $by, 'unblocked_at' => now()]);
    }

    /** Chalu ache ar meyad ache */
    public function isLive(): bool
    {
        return $this->status === 'active' && (! $this->expires_at || $this->expires_at->toDateString() >= now()->toDateString());
    }

    /** Host theke client; paoa gele 10 minute cache (na paoa gele cache hoy na, tai vul host diye cache vora jay na) */
    public static function forHost(string $host): ?self
    {
        $host = strtolower(rtrim($host, '.'));
        if (self::isCentral($host)) {
            return self::lookup('id', (string) Tenancy::DEFAULT_ID);
        }
        $base = '.' . config('app.tenant_domain');
        if (str_ends_with($host, $base)) {
            $slug = substr($host, 0, -strlen($base));

            return preg_match('/^[a-z0-9-]{1,63}$/', $slug) ? self::lookup('slug', $slug) : null;
        }

        return self::lookup('domain', preg_replace('/^www\./', '', $host));
    }

    public static function isCentral(string $host): bool
    {
        return in_array(strtolower($host), [config('app.tenant_domain'), 'www.' . config('app.tenant_domain'), 'localhost', '127.0.0.1'], true);
    }

    public static function lookup(string $column, string $value): ?self
    {
        $key = "saas.{$column}:{$value}";
        $row = Cache::get($key);
        if (! $row) {
            $row = static::where($column, $value)->toBase()->first(['id', 'name', 'slug', 'domain', 'plan_id', 'status', 'expires_at', 'block_message']);
            if (! $row) {
                return null;
            }
            $row = (array) $row;
            Cache::put($key, $row, 600);
        }

        return (new static)->newFromBuilder($row);
    }

    public function url(): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $host = (int) $this->id === Tenancy::DEFAULT_ID
            ? config('app.tenant_domain')
            : ($this->domain ?: $this->slug . '.' . config('app.tenant_domain'));

        return $scheme . '://' . $host;
    }
}
