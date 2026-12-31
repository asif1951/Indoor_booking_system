<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Client er purono link: notun link e redirect hoy, ar onno keu nite pare na. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_old_slugs', function (Blueprint $t) {
            $t->string('slug', 63)->primary();
            $t->unsignedBigInteger('tenant_id')->index();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_old_slugs');
    }
};
