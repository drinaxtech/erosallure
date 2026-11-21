<?php

use App\ErosAllure\Catalog\CatalogMigrationImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Import only source-verified catalog records, with local media and resumable item tracking. */
    public function up(): void
    {
        app(CatalogMigrationImporter::class)->run();
    }

    /** Product deletions in a rollback would destroy real storefront orders and admin edits. */
    public function down(): void
    {
    }
};
