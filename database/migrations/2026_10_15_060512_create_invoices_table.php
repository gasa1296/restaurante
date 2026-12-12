<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_identification')->nullable();
            $table->string('invoice_number')->unique();
            $table->string('payment_method')->default('cash'); // cash, credit_card, debit_card, transfer, split
            $table->string('currency', 10)->default('VES');
            $table->bigInteger('exchange_rate')->nullable();
            $table->json('payment_breakdown')->nullable();
            $table->string('operation_id')->nullable();
            $table->bigInteger('subtotal');
            $table->bigInteger('tax');
            $table->bigInteger('tip')->default(0);
            $table->bigInteger('total');
            $table->bigInteger('received_amount');
            $table->bigInteger('change_amount')->default(0);
            $table->json('fiscal_data')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
