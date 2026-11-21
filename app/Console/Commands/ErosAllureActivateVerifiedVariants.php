<?php

namespace App\Console\Commands;

use App\ErosAllure\Catalog\CatalogMigrationImporter;
use App\ErosAllure\Catalog\CatalogVariantRepair;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Webkul\Product\Repositories\ProductRepository;

class ErosAllureActivateVerifiedVariants extends Command
{
    /** Approval is explicit: reading a spreadsheet never silently activates unpriced products. */
    protected $signature = 'erosallure:activate-verified-variants
        {--file= : Reviewed CSV path on this server, with per-option cost and shipping in USD}
        {--apply : Commit validated changes; otherwise only report candidates}';

    /** Recalculate the unchanged ErosAllure pricing formula for independently verified options. */
    protected $description = 'Activate previously disabled variants only when individual supplier costs and shipping are supplied.';

    /** Reject missing data, misidentified products, unknown source choices and ambiguous matching. */
    public function handle(CatalogVariantRepair $variants, CatalogMigrationImporter $catalog): int
    {
        $file = (string) $this->option('file');
        if ($file === '' || ! is_file($file) || ! is_readable($file)) {
            $this->error('Use --file=/absolute/path/to/reviewed-variant-pricing.csv');
            return self::FAILURE;
        }

        $handle = fopen($file, 'rb');
        $head = fgetcsv($handle, 0, ',', '"', '') ?: [];
        $head[0] = ltrim($head[0] ?? '', "\xEF\xBB\xBF");
        $required = ['source_id', 'source_sku_code', 'supplier_cost_usd', 'shipping_cost_usd'];

        if (array_diff($required, $head)) {
            fclose($handle);
            $this->error('Missing CSV columns: '.implode(', ', array_diff($required, $head)));
            return self::FAILURE;
        }

        $manifest = $variants->manifest();
        $repository = app(ProductRepository::class);
        $changes = [];
        $rejected = [];
        $seen = [];
        $skippedAtLimit = 0;
        $activeByParent = [];
        $pendingByParent = [];

        while (($raw = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if (count($raw) !== count($head)) {
                $rejected[] = 'Incorrect CSV column count';
                continue;
            }

            $line = array_combine($head, $raw);
            $source = trim($line['source_id']);
            $optionCode = trim($line['source_sku_code']);
            $costText = trim($line['supplier_cost_usd']);
            $shippingText = trim($line['shipping_cost_usd']);

            if ($costText === '' && $shippingText === '') {
                continue;
            }

            if (! is_numeric($costText) || ! is_numeric($shippingText) || (float) $costText <= 0 || (float) $shippingText < 0) {
                $rejected[] = $source.' / '.$optionCode.': Invalid supplier cost or shipping amount';
                continue;
            }

            $record = $manifest[$source] ?? null;
            if (! $record || $record['state'] !== 'single_group') {
                $rejected[] = $source.' / '.$optionCode.': No verified single-group option evidence';
                continue;
            }

            $choices = array_values(array_filter($record['groups'][0]['options'], fn ($o) => $o['source_option_code'] === $optionCode));
            if (count($choices) !== 1 || $choices[0]['selected']) {
                continue;
            }

            $choice = $choices[0];
            $unique = $source.'|'.$choice['key'];
            if (isset($seen[$unique])) {
                $rejected[] = $unique.': Duplicate option row';
                continue;
            }
            $seen[$unique] = true;

            $parentId = DB::table('ea_catalog_migration_items')->where('source_id', $source)
                ->where('state', 'imported')->value('product_id');
            $parent = $parentId ? $repository->find($parentId) : null;
            $suffix = substr(hash('sha256', $source.'|'.$record['groups'][0]['code'].'|'.$choice['key']), 0, 16);
            $child = $repository->findOneByField('sku', $record['sku'].'-V-'.$suffix);

            if (! $parent || $parent->type !== 'configurable' || ! $child || $child->parent_id !== $parent->id || $child->type !== 'simple') {
                $rejected[] = $unique.': Imported parent or child does not match expected relationship';
                continue;
            }

            if ((int) $child->status === 1) {
                continue;
            }

            // This legacy reviewed-price command must not bypass the catalog's
            // seven-choice cap when run after the parent-price migration.
            $pid = (int) $parent->id;
            if (! isset($activeByParent[$pid])) {
                $activeByParent[$pid] = $parent->variants()->get()
                    ->filter(fn ($variant) => (int) $variant->status === 1)
                    ->count();
            }
            if ($activeByParent[$pid] + ($pendingByParent[$pid] ?? 0) >= 7) {
                $skippedAtLimit++;
                continue;
            }
            $pendingByParent[$pid] = ($pendingByParent[$pid] ?? 0) + 1;

            $changes[] = [
                'child' => $child, 'cost' => (float) $costText,
                'shipping' => (float) $shippingText,
                'price' => $catalog->sellingPrice((float) $costText, (float) $shippingText),
            ];
        }

        fclose($handle);
        $this->info(count($changes).' disabled variants have independently supplied pricing and are ready for activation.');
        $this->info($skippedAtLimit.' rows skipped to preserve the seven-active-choices-per-attribute limit.');

        if ($rejected) {
            foreach (array_slice($rejected, 0, 20) as $error) {
                $this->error($error);
            }
            $this->error(count($rejected).' invalid rows. No changes applied.');
            return self::FAILURE;
        }

        if (! $this->option('apply')) {
            $this->warn('DRY RUN — no changes made. Run again with --apply after checking the CSV.');
            return self::SUCCESS;
        }

        $ids = [];
        foreach ($changes as $change) {
            $child = $change['child'];
            $sourceId = DB::table('product_inventories')->where('product_id', $child->id)->value('inventory_source_id');
            if (! $sourceId) {
                throw new RuntimeException('Missing inventory source for '.$child->sku);
            }
            $parent = $repository->findOrFail($child->parent_id);
            $repository->update([
                'channel' => config('erosallure-catalog-import.import_channel'),
                'locale' => config('erosallure-catalog-import.import_locale'),
                'channels' => $child->channels()->pluck('channels.id')->all(),
                'categories' => $child->categories()->pluck('categories.id')->all(),
                'price' => $change['price'],
                'cost' => $change['cost'],
                'status' => 1,
                'inventories' => [$sourceId => 2000],
            ], $child->id);
            $ids[] = $child->id;
            $ids[] = $parent->id;
        }

        foreach (array_chunk(array_unique($ids), 100) as $batch) {
            foreach ($batch as $id) {
                if ($product = $repository->find($id)) {
                    app(\Webkul\Product\Helpers\Indexers\Flat::class)->refresh($product);
                }
            }
            (new \Webkul\Product\Jobs\UpdateCreateInventoryIndex($batch))->handle();
            (new \Webkul\Product\Jobs\UpdateCreatePriceIndex($batch))->handle();
        }

        $this->info('Activated '.count($changes).' independently priced variants; original formula and 2.5x floor retained.');
        return self::SUCCESS;
    }
}
