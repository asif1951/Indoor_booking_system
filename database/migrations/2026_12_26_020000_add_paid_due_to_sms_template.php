<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = 'Dear {name}, {indoor} booking confirmed: {date}, {start}-{end}. Help: {phone}';

    private const NEW = 'Dear {name}, {indoor} booking confirmed: {date}, {start}-{end}. Paid: Tk{paid}, Due: Tk{due}. Help: {phone}';

    // Shudhu purono default template bodlay; admin nije likhle seta thake.
    public function up(): void
    {
        DB::table('sms_settings')->where('template', self::OLD)->update(['template' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('sms_settings')->where('template', self::NEW)->update(['template' => self::OLD]);
    }
};
