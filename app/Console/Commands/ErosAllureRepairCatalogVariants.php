<?php

namespace App\Console\Commands;

use App\ErosAllure\Catalog\CatalogVariantRepair;
use Illuminate\Console\Command;

class ErosAllureRepairCatalogVariants extends Command
{
    /** Resume after a skipped item is resolved without rolling back live catalog migrations. */
    protected $signature = 'erosallure:repair-catalog-variants';

    /** Apply the conservative source-verified variation repair idempotently. */
    protected $description = 'Resume staged configurable variant imports without deleting or rewriting merchant products.';

    /** Execute the same guarded routine as the additive database migration. */
    public function handle(CatalogVariantRepair $repair): int
    {
        $repair->run();
        return self::SUCCESS;
    }
}
