<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dhiran_settings', function (Blueprint $t) {
            $t->decimal('renewal_min_rate_monthly', 5, 2)->default(0.01); // a renewal may not be priced below this; 0 allows interest-free renewals
            $t->unsignedSmallInteger('max_renewals')->nullable();          // how many times one loan may be renewed in a row; blank = no limit
        });
    }

    public function down(): void
    {
        Schema::table('dhiran_settings', fn (Blueprint $t) => $t->dropColumn(['renewal_min_rate_monthly', 'max_renewals']));
    }
};
