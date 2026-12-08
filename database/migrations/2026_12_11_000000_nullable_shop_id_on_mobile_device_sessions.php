<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pre-onboarding owners have shop_id = null until their shop is created; allow mobile sessions to reflect pending setup state cleanly. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_device_sessions', function (Blueprint $t) {
            $t->unsignedBigInteger('shop_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('mobile_device_sessions', function (Blueprint $t) {
            $t->unsignedBigInteger('shop_id')->nullable(false)->change();
        });
    }
};
