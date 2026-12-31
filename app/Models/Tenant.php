<?php

namespace App\Models;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Ekjon SaaS client */
class Tenant extends Model
{
    protected $fillable = ['name', 'slug', 'domain', 'plan_id', 'status', 'expires_at', 'owner_name', 'owner_email', 'owner_phone', 'note', 'block_reason', 'block_message', 'blocked_at', 'extra_features', 'discount_type', 'discount_value'];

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
        return ['expires_at' => 'date', 'blocked_at' => 'datetime', 'extra_features' => 'array', 'discount_value' => 'float'];
    }

    protected static function booted(): void
    {
        $flush = function (self $t) {
            $keys = ['saas.id:' . $t->id];
            foreach (array_filter([$t->slug, $t->getOriginal('slug')]) as $s) {
                $keys[] = 'saas.slug:' . $s;
            }
            foreach (array_filter([$t->domain, $t->getOriginal('domain')]) as $d) {
                $keys[] = 'saas.domain:' . $d;
            }
            $forget = fn () => array_map(fn ($k) => Cache::forget($k), $keys);
            $forget();
            // transaction shesh howar age onno request purono row abar cache korle setao muche
            DB::afterCommit($forget);
        };
        static::saved($flush);
        static::deleted($flush);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Plan + ei client ke alada kore dewa extra feature */
    public function planInfo(): array
    {
        $plan = Plan::cached()[$this->plan_id] ?? ['name' => '', 'features' => [], 'max_grounds' => 0, 'max_users' => 0];
        if ($this->extra_features) {
            $plan['features'] = array_values(array_unique([...$plan['features'], ...$this->extra_features]));
        }

        return $plan;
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

    /** Bondho, kintu taka dilei khulbe: owner login kore My Plan page e dhukte pare */
    public function canRenew(): bool
    {
        return (int) $this->id !== Tenancy::DEFAULT_ID && ! $this->isLive()
            && (! $this->isBlocked() || in_array($this->block_reason, [null, 'payment'], true));
    }

    /** Ajke theke koto din baki (0 = ajke shesh din); meyad na thakle null */
    public function daysLeft(): ?int
    {
        return $this->expires_at ? (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay(), false) : null;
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

            return preg_match('/^[a-z0-9-]{1,63}$/', $slug) ? (self::lookup('slug', $slug) ?? self::byOldSlug($slug)) : null;
        }

        return self::lookup('domain', preg_replace('/^www\./', '', $host));
    }

    /** Purono link; query shudhu tokhon-i chole jokhon ekhonkar kono link mile na */
    private static function byOldSlug(string $slug): ?self
    {
        $id = DB::table('tenant_old_slugs')->where('slug', $slug)->value('tenant_id');

        return $id ? self::lookup('id', (string) $id) : null;
    }

    /** Purono link diye dhukle notun link er host, na hole null */
    public function movedHost(string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));
        $base = '.' . config('app.tenant_domain');
        $now = $this->slug . $base;

        return ! self::isCentral($host) && str_ends_with($host, $base) && $host !== $now ? $now : null;
    }

    /** Link bodlano: purono ta mone rakhe, jate redirect kora jay */
    public function changeSlug(string $slug): void
    {
        if ($slug === $this->slug) {
            return;
        }
        DB::transaction(function () use ($slug) {
            DB::table('tenant_old_slugs')->where('tenant_id', $this->id)->where('slug', $slug)->delete();   // ager link e ferot
            DB::table('tenant_old_slugs')->insert(['slug' => $this->slug, 'tenant_id' => $this->id, 'created_at' => now()]);
            $this->update(['slug' => $slug]);
        });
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
            $row = static::where($column, $value)->toBase()->first(['id', 'name', 'slug', 'domain', 'plan_id', 'status', 'expires_at', 'block_reason', 'block_message', 'extra_features']);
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
