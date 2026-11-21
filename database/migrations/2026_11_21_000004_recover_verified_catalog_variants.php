<?php

use App\ErosAllure\Catalog\CatalogVariantRepair;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Recover verified source options without manufacturing unavailable combination prices. */
    public function up(): void
    {
        if (! Schema::hasTable('ea_catalog_variant_repair')) {
            Schema::create('ea_catalog_variant_repair', function (Blueprint $table) {
                $table->string('source_id', 32)->primary();
                $table->unsignedInteger('product_id')->nullable();
                $table->string('state', 64)->index();
                $table->unsignedInteger('child_count')->default(0);
                $table->text('note')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }

        app(CatalogVariantRepair::class)->run();
    }

    /** Never delete live child SKUs, relationships or source evidence on rollback. */
    public function down(): void
    {
    }
};
