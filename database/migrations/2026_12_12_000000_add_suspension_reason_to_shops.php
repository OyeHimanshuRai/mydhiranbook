<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $t) {
            $t->text('suspension_reason')->nullable()->after('previous_review_note');
            $t->timestamp('suspended_at')->nullable()->after('suspension_reason');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $t) {
            $t->dropColumn(['suspension_reason', 'suspended_at']);
        });
    }
};
