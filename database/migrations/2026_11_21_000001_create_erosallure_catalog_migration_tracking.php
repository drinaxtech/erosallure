<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Track this import without modifying existing product tables or deleting prior content. */
    public function up(): void
    {
        if (! Schema::hasTable('ea_catalog_migration_items')) {
            Schema::create('ea_catalog_migration_items', function (Blueprint $table) {
                $table->string('source_id', 32)->primary();
                $table->string('sku', 180)->index();
                $table->unsignedInteger('product_id')->nullable()->unique();
                $table->string('state', 32)->index();
                $table->boolean('discreet_packaging')->default(false);
                $table->unsignedSmallInteger('delivery_days')->default(30);
                $table->decimal('supplier_cost_usd', 12, 2)->nullable();
                $table->decimal('shipping_cost_usd', 12, 2)->nullable();
                $table->decimal('sale_price_usd', 12, 2)->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
                $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            });
        }
    }

    /** Never destroy imported products, supplier evidence, or migration history during rollback. */
    public function down(): void
    {
    }
};
