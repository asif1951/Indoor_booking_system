<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // ground_id null = shob ground; start_time null = puro din
        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->string('title', 100)->nullable();
            $t->foreignId('ground_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->time('start_time')->nullable();
            $t->time('end_time')->nullable();
            $t->unsignedTinyInteger('percent');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['is_active', 'end_date']);
        });

        // confirm howa customer: ek number = ek row
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('phone', 20)->unique();
            $t->string('name', 150);
            $t->timestamps();
        });

        // ager confirmed booking gulo theke list bhora (shesh naam ta thake)
        DB::table('bookings')->where('status', 'confirmed')->select(['id', 'customer_name', 'customer_phone'])
            ->chunkById(500, fn ($rows) => Customer::remember($rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('offers');
    }
};
