<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dhiran_settings', function (Blueprint $table) {
            $table->boolean('receipt_customer_photo')->default(false);
            $table->boolean('receipt_item_photos')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('dhiran_settings', fn (Blueprint $table) => $table->dropColumn(['receipt_customer_photo', 'receipt_item_photos']));
    }
};
