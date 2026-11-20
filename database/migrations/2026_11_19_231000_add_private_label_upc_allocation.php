<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Maintain a durable high-water mark and a permanent issue record for each licensed UPC. */
    public function up(): void
    {
        if (! Schema::hasColumn('ea_google_products', 'private_label')) {
            Schema::table('ea_google_products', fn (Blueprint $table) => $table->boolean('private_label')->default(false));
        }
        if (! Schema::hasTable('ea_upc_sequences')) {
            Schema::create('ea_upc_sequences', function (Blueprint $table) {
                $table->string('prefix', 10)->primary();
                $table->unsignedInteger('next_reference');
            });
        }
        if (! Schema::hasTable('ea_upc_assignments')) {
            Schema::create('ea_upc_assignments', function (Blueprint $table) {
                $table->char('gtin', 12)->primary();
                $table->unsignedInteger('product_id')->nullable()->unique();
                $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
                $table->string('sku');
                $table->timestamp('created_at');
            });
        }
    }

    /** Preserve issued numbers and ownership history across rollbacks and reinstalls. */
    public function down(): void
    {
        if (DB::table('ea_upc_assignments')->exists()) {
            return;
        }

        Schema::dropIfExists('ea_upc_assignments');
        Schema::dropIfExists('ea_upc_sequences');
        Schema::table('ea_google_products', fn (Blueprint $table) => $table->dropColumn('private_label'));
    }
};
