<?php

use App\ErosAllure\Catalog\DepartmentInstaller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Install the hierarchy and record which categories this migration owns. */
    public function up(): void
    {
        if (! Schema::hasTable('ea_catalog_nodes')) {
            Schema::create('ea_catalog_nodes', function (Blueprint $table) {
                $table->unsignedInteger('root_id');
                $table->string('code', 100);
                $table->unsignedInteger('category_id')->unique();
                $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
                $table->boolean('department');
                $table->string('created_hash', 64)->nullable();
                $table->primary(['root_id', 'code']);
            });
        }

        app(DepartmentInstaller::class)->install();
    }

    /** Keep merchant edits, adopted categories and categories holding merchandise. */
    public function down(): void
    {
        app(DepartmentInstaller::class)->rollback();
        Schema::dropIfExists('ea_catalog_nodes');
    }
};
