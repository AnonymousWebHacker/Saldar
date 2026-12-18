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
        Schema::table('customer_payments', function (Blueprint $table) {
            $table->string('payment_source', 16)->nullable();
            $table->string('payment_processor', 40)->nullable();
            $table->string('payment_method_code', 80)->nullable();
            $table->string('payment_method_type', 80)->nullable();
            $table->string('payment_method_label', 120)->nullable();
            $table->string('provider_transaction_id', 120)->nullable();
            $table->unique(['company_id', 'payment_processor', 'provider_transaction_id'], 'customer_payments_gateway_transaction_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            $table->dropUnique('customer_payments_gateway_transaction_unique');
            $table->dropColumn(['payment_source', 'payment_processor', 'payment_method_code', 'payment_method_type', 'payment_method_label', 'provider_transaction_id']);
        });
    }
};
