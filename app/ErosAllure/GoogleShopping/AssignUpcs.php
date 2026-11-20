<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\Product;

class AssignUpcs extends Command
{
    protected $signature = 'erosallure:assign-upcs';

    protected $description = 'Fill missing UPCs on confirmed ErosAllure products from the licensed range.';

    /** Process each confirmed product family in its own transaction and report remaining gaps. */
    public function handle(ProductDataRepository $identifiers, SettingsRepository $profiles): int
    {
        if (empty($profiles->settings()['upc_enabled'])) {
            $this->warn('Enable a licensed UPC range in Marketing > Google Shopping first.');

            return self::FAILURE;
        }

        $count = 0;
        $remaining = 0;
        Product::query()->whereNull('parent_id')->where(function ($query) {
            $owned = DB::table('ea_google_products')->select('product_id')->where('private_label', true);
            $query->whereIn('id', $owned)->orWhereHas('variants', fn ($q) => $q->whereIn('id', $owned));
        })->chunkById(100, function ($products) use ($identifiers, &$count, &$remaining) {
            foreach ($products as $product) {
                $identifiers->saved($product);
                $units = $product->type === 'configurable' ? $product->variants : collect([$product]);
                $records = $identifiers->records($units->pluck('id')->push($product->id)->all());
                foreach ($units as $unit) {
                    $row = $records->get($unit->id, []);
                    if ($unit->type === 'simple' && ($row['brand'] ?? '') === 'ErosAllure'
                        && ($row['identifier_status'] ?? 'unknown') !== 'not_assigned'
                        && (! empty($row['private_label']) || ! empty($records->get($product->id)['private_label']))) {
                        $count++;
                        $remaining += empty($row['gtin']) ? 1 : 0;
                    }
                }
            }
        });

        $this->info("Checked {$count} private-label items. Missing UPCs: {$remaining}.");

        return $remaining ? self::FAILURE : self::SUCCESS;
    }
}
