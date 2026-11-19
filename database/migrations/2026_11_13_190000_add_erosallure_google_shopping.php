<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add independent feed settings and per-product manufacturer identifiers.
     */
    public function up(): void
    {
        Schema::create('ea_google_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->longText('value');
        });

        Schema::create('ea_google_products', function (Blueprint $table) {
            $table->unsignedInteger('product_id')->primary();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->string('gtin', 14)->nullable();
            $table->string('brand', 70)->nullable();
            $table->string('mpn', 70)->nullable();
            $table->string('identifier_status', 20)->default('unknown');
            $table->string('condition', 20)->default('new');
            $table->boolean('excluded')->default(false);
            $table->boolean('ai_description')->default(false);
            $table->boolean('ai_title')->default(false);
            $table->timestamps();
        });

        Schema::table('product_reviews', fn (Blueprint $table) => $table->string('status')->default('approved')->change());
    }

    /**
     * Remove feed data without changing existing review decisions.
     */
    public function down(): void
    {
        Schema::table('product_reviews', fn (Blueprint $table) => $table->string('status')->default(null)->change());
        Schema::dropIfExists('ea_google_products');
        Schema::dropIfExists('ea_google_settings');
    }
};
