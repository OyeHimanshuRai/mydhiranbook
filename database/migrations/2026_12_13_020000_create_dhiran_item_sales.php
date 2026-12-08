<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dhiran_item_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('shops')->restrictOnDelete();
            $t->foreignId('dhiran_loan_id')->constrained('dhiran_loans')->restrictOnDelete();
            $t->foreignId('dhiran_loan_item_id')->unique()->constrained('dhiran_loan_items')->restrictOnDelete(); // sold once
            $t->date('sale_date');
            $t->decimal('sale_value', 14, 2);
            $t->decimal('dues_recovered', 14, 2);
            $t->decimal('surplus', 14, 2);          // owed to the borrower
            $t->decimal('shortfall_after', 14, 2);  // dues still not recovered after this sale
            $t->timestamp('surplus_paid_at')->nullable();
            $t->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dhiran_item_sales');
    }
};
