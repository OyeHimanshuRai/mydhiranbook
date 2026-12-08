<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dhiran_payments', function (Blueprint $t) {
            $t->foreignId('reverses_payment_id')->nullable()->unique()->constrained('dhiran_payments'); // a payment is reversed once
        });
        Schema::table('dhiran_loans', function (Blueprint $t) {
            $t->timestamp('items_handed_over_at')->nullable();
            $t->foreignId('items_handed_over_by')->nullable()->constrained('users')->nullOnDelete();
        });
        // Loans closed before this existed are taken as handed over: nobody is asked about old closures.
        DB::table('dhiran_loans')->where('status', 'closed')->update(['items_handed_over_at' => DB::raw('closed_at')]);
    }

    public function down(): void
    {
        Schema::table('dhiran_payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('reverses_payment_id'));
        Schema::table('dhiran_loans', function (Blueprint $t) {
            $t->dropConstrainedForeignId('items_handed_over_by');
            $t->dropColumn('items_handed_over_at');
        });
    }
};
