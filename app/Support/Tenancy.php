<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Ekhon kon client (tenant) er kaj cholche. ResolveTenant middleware protita request e set kore.
 * Tenant set na thakle id() error dey, tai vul kore onno client er data kokhono ashe na.
 */
class Tenancy
{
    /** Ager ek-client er site: central domain ei tenant ke dekhay */
    public const DEFAULT_ID = 1;

    private static ?Tenant $current = null;

    public static function set(?Tenant $tenant): void
    {
        self::$current = $tenant;
    }

    public static function current(): ?Tenant
    {
        return self::$current;
    }

    public static function id(): int
    {
        if (! self::$current) {
            throw new RuntimeException('No client (tenant) selected for this query.');
        }

        return (int) self::$current->id;
    }

    /** Cache key client onujayi alada */
    public static function key(string $key): string
    {
        return 't' . self::id() . ':' . $key;
    }

    /** Upload folder: default client er purono folder, baki shobar nijer folder */
    public static function dir(string $dir): string
    {
        $dir = trim($dir, '/');

        return self::id() === self::DEFAULT_ID ? $dir : 't' . self::id() . '/' . $dir;
    }

    /** DB::table() er bodole: shudhu ei client er row */
    public static function table(string $table): Builder
    {
        return DB::table($table)->where($table . '.tenant_id', self::id());
    }

    /** Client er plan e ei feature ache kina */
    public static function can(string $feature): bool
    {
        return in_array($feature, self::features(), true);
    }

    /** @return string[] */
    public static function features(): array
    {
        return self::$current?->planInfo()['features'] ?? [];
    }

    /** Plan er limit (max_grounds / max_users); null = unlimited */
    public static function limit(string $key): ?int
    {
        $v = self::$current?->planInfo()[$key] ?? null;

        return $v === null ? null : (int) $v;
    }

    /** Onno client er hoye chhoto kaj kore abar ager client e fire ashe */
    public static function run(Tenant $tenant, \Closure $callback): mixed
    {
        $old = self::$current;
        self::$current = $tenant;
        try {
            return $callback();
        } finally {
            self::$current = $old;
        }
    }
}
