<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per signed-in phone: lets an owner see and end devices, and lets the API refuse a revoked session at once. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_device_sessions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('token_id')->nullable()->unique(); // personal_access_tokens.id
            $t->string('device_id', 64);
            $t->string('device_name', 120)->nullable();
            $t->string('platform', 10);            // android | ios
            $t->string('app_version', 20)->nullable();
            $t->string('push_token', 255)->nullable();
            $t->string('password_stamp', 16); // a password change or reset ends the session (compared on every request)
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->string('ended_reason', 30)->nullable(); // logout | revoked | password_changed | expired
            $t->timestamps();
            $t->index(['user_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_device_sessions');
    }
};
