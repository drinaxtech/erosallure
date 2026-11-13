<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create isolated import drafts and encrypted integration settings.
     */
    public function up(): void
    {
        Schema::create('ea_aliexpress_imports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('source_id', 32)->unique();
            $table->json('payload');
            $table->json('media');
            $table->string('state', 20)->default('draft')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('product_id')->nullable();
            $table->unsignedInteger('admin_id')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->string('lock_token', 36)->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('ea_import_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value');
        });

        DB::table('ea_import_settings')->insert(['key' => 'catalog_lock', 'value' => '']);
    }

    /**
     * Remove importer records while retaining imported catalog products.
     */
    public function down(): void
    {
        Schema::dropIfExists('ea_aliexpress_imports');
        Schema::dropIfExists('ea_import_settings');
    }
};
