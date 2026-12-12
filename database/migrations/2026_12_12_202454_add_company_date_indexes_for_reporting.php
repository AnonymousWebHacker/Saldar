<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'invoices' => ['company_id', 'invoice_date'],
        'invoice_items' => ['company_id', 'invoice_id'],
        'customer_payments' => ['company_id', 'payment_date', 'id'],
        'expenses' => ['company_id', 'expense_date'],
        'recurring_invoices' => ['company_id', 'status', 'next_invoice_at'],
        'supplier_payments' => ['company_id', 'status', 'payment_date'],
        'supplier_refunds' => ['company_id', 'status', 'payment_date'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($columns));
        }
    }
};
