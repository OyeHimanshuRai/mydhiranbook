<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dhiran_settings', function (Blueprint $t) {
            $t->decimal('gold_rate_per_gram', 12, 4)->nullable();   // 24K; blank = no check
            $t->decimal('silver_rate_per_gram', 12, 4)->nullable(); // 999; blank = no check
            $t->decimal('rate_tolerance_percent', 5, 2)->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('dhiran_settings', fn (Blueprint $t) => $t->dropColumn(['gold_rate_per_gram', 'silver_rate_per_gram', 'rate_tolerance_percent']));
    }
};
