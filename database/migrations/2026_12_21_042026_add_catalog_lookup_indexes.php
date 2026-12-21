<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->index(['company_id', 'created_at'], 'catalog_company_created_idx'));

        foreach (['invoice_items', 'estimate_items', 'taxes'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->index('item_id', $tableName.'_catalog_item_idx'));
        }
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropIndex('catalog_company_created_idx'));

        foreach (['invoice_items', 'estimate_items', 'taxes'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($tableName.'_catalog_item_idx'));
        }
    }
};
