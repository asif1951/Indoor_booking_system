<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Advance payment: paid_amount = ja ekhon porjonto pawa geche. due_amount = price - paid (DB e auto, index shoho => fast).
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'paid_amount')) {
            Schema::table('bookings', function (Blueprint $t) {
                $t->decimal('paid_amount', 10, 2)->default(0)->after('price');
            });
            // Ager shob booking e pura taka paid dhora hoy (income hishab jemon chilo temon thake)
            DB::statement('UPDATE bookings SET paid_amount = price');
        }

        if (! Schema::hasColumn('bookings', 'due_amount')) {
            Schema::table('bookings', function (Blueprint $t) {
                $t->decimal('due_amount', 10, 2)->storedAs('price - paid_amount')->after('paid_amount');
            });
        }

        if (! Schema::hasIndex('bookings', 'bookings_due_status_index')) {
            Schema::table('bookings', fn (Blueprint $t) => $t->index(['due_amount', 'status'], 'bookings_due_status_index'));
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->dropIndex('bookings_due_status_index');
            $t->dropColumn(['due_amount', 'paid_amount']);
        });
    }
};
