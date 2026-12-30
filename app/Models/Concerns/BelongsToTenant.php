<?php

namespace App\Models\Concerns;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;

/** Model er shob query nijer client e atkay, ar notun row te tenant_id nije boshay. */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', fn (Builder $q) => $q->where($q->getModel()->qualifyColumn('tenant_id'), Tenancy::id()));
        static::creating(function ($model) {
            $model->tenant_id = Tenancy::id();
        });
    }
}
