<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add private product sources and permanent per-item order snapshots.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('supplier_url')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->text('supplier_url')->nullable();
        });
    }

    /**
     * Remove the private fields when this feature is deliberately rolled back.
     */
    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('supplier_url'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('supplier_url'));
    }
};
