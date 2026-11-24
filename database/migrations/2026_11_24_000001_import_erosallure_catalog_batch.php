<?php

use App\Support\ErosAllureCatalog20261124;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public $withinTransaction = false;

    public function up(): void
    {
        $import = app(ErosAllureCatalog20261124::class);
        $import->preflight();
        if (!Schema::hasTable('ea_catalog_20261124_items')) {
            Schema::create('ea_catalog_20261124_items', function (Blueprint $t) {
                $t->string('source_id',32)->primary();
                $t->string('sku',80)->unique();
                $t->unsignedBigInteger('product_id')->nullable()->index();
                $t->string('state',32)->index();
                $t->unsignedInteger('child_count')->default(0);
                $t->decimal('sale_price_usd',12,2);
                $t->text('note')->nullable();
                $t->timestamp('updated_at')->nullable();
            });
        }
        $import->run();
    }

    public function down(): void
    {
        throw new \RuntimeException('Non-destructive import: rollback is deliberately blocked. Restore a tested database and media backup if necessary.');
    }
};
