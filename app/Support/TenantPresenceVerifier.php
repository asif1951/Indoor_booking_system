<?php

namespace App\Support;

use Illuminate\Validation\DatabasePresenceVerifier;

/** Validation er exists / unique rule gulo-o shudhu nijer client er row dekhe. */
class TenantPresenceVerifier extends DatabasePresenceVerifier
{
    private const TABLES = [
        'recurring_slots', 'manage_sports', 'grounds', 'expense_categories', 'income_categories',
        'products', 'users', 'offers', 'bookings', 'staff', 'customers', 'settings',
    ];

    protected function table($table)
    {
        $query = parent::table($table);

        return in_array($table, self::TABLES, true) ? $query->where('tenant_id', Tenancy::id()) : $query;
    }
}
