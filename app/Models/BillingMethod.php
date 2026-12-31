<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Super admin er payment number: client ekhane subscription er taka pathay */
class BillingMethod extends Model
{
    protected $fillable = ['name', 'number', 'type', 'instructions', 'is_active'];

    /** Client app e kon option chapbe; type dekhe bojha na gele null (vul kotha bola jabe na) */
    public function action(): ?string
    {
        $type = strtolower((string) $this->type);

        return match (true) {
            str_contains($type, 'bank') => 'Bank Transfer',
            str_contains($type, 'personal') => 'Send Money',
            str_contains($type, 'merchant') => 'Payment',
            str_contains($type, 'agent') => 'Cash Out',
            default => null,
        };
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
