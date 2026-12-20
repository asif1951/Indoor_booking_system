<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL-specific (SHOW INDEX, DROP FOREIGN KEY, generated column) — test e SQLite hole skip
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // ─── ১. বিদ্যমান index চেক ───
        $indexes = collect(DB::select('SHOW INDEX FROM bookings'))
            ->pluck('Key_name')
            ->unique()
            ->toArray();

        // ─── ২. পুরনো ভুল index থাকলে FK-aware drop ───
        if (in_array('slot_date_status_unique', $indexes)) {

            // FK আছে কিনা চেক
            $fk = DB::selectOne("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'bookings'
                  AND REFERENCED_TABLE_NAME IS NOT NULL
                  AND COLUMN_NAME = 'recurring_slot_id'
            ");

            if ($fk) {
                DB::statement("ALTER TABLE bookings DROP FOREIGN KEY {$fk->CONSTRAINT_NAME}");
            }

            DB::statement('ALTER TABLE bookings DROP INDEX slot_date_status_unique');

            if ($fk) {
                DB::statement('
                    ALTER TABLE bookings
                    ADD CONSTRAINT ' . $fk->CONSTRAINT_NAME . '
                    FOREIGN KEY (recurring_slot_id) REFERENCES recurring_slots(id)
                    ON DELETE CASCADE
                ');
            }
        }

        // ─── ৩. active_key column ───
        if (! Schema::hasColumn('bookings', 'active_key')) {
            DB::statement("
                ALTER TABLE bookings
                ADD COLUMN active_key VARCHAR(50)
                GENERATED ALWAYS AS (
                    CASE
                        WHEN status IN ('pending', 'confirmed')
                        THEN CONCAT(recurring_slot_id, '::', booking_date)
                        ELSE NULL
                    END
                ) STORED
            ");
        }

        // ─── ৪. নতুন unique index ───
        $indexes = collect(DB::select('SHOW INDEX FROM bookings'))
            ->pluck('Key_name')
            ->unique()
            ->toArray();

        if (! in_array('uniq_active_slot', $indexes)) {
            DB::statement('CREATE UNIQUE INDEX uniq_active_slot ON bookings (active_key)');
        }
    }

    public function down(): void
    {
        // rollback — কিছুই করি না (idempotent)
    }
};