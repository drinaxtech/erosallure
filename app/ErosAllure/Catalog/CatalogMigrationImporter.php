<?php

namespace App\ErosAllure\Catalog;

use App\ErosAllure\GoogleShopping\ProductDataRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Contracts\Product;
use Webkul\Product\Repositories\ProductImageRepository;
use Webkul\Product\Repositories\ProductRepository;

class CatalogMigrationImporter
{
    /** Keep one import family isolated from all merchant-controlled attribute families. */
    private const FAMILY_CODE = 'ea_catalog_20261121';

    /** CSV IDs are logical identifiers; installed Bagisto IDs are resolved by matching verified leaf names. */
    private array $categoryIds = [];

    /** Load the audited and deduplicated snapshot from version-controlled project data. */
    public function catalog(): array
    {
        $file = database_path('data/erosallure-import/catalog.json');

        if (! is_file($file)) {
            throw new RuntimeException('Catalog data is missing: '.$file);
        }

        $document = json_decode(file_get_contents($file), true, 100, JSON_THROW_ON_ERROR);

        if (empty($document['products']) || count($document['products']) < 100) {
            throw new RuntimeException('Catalog snapshot is missing or unexpectedly small.');
        }

        return $document['products'];
    }

    /** Validate all required media and IDs before modifying any catalog records. */
    public function preflight(): array
    {
        $products = $this->catalog();
        $config = config('erosallure-catalog-import');

        if (($config['media_disk'] ?? '') !== 'public' || config('filesystems.default') !== 'public') {
            throw new RuntimeException('Import requires FILESYSTEM_DISK=public so Bagisto gallery URLs resolve locally.');
        }

        $channel = app(ChannelRepository::class)->with(['locales', 'inventory_sources'])
            ->findOneByField('code', $config['import_channel']);

        if (! $channel || ! $channel->locales->contains('code', $config['import_locale'])) {
            throw new RuntimeException('The configured channel and locale must already exist in Bagisto.');
        }

        $inventory = $config['import_inventory_source']
            ? $channel->inventory_sources->firstWhere('code', $config['import_inventory_source'])
            : $channel->inventory_sources->firstWhere('status', 1);

        if (! $inventory || ! $inventory->status) {
            throw new RuntimeException('No enabled channel inventory source is available.');
        }

        $csv = database_path('data/erosallure-import/categories.csv');
        $reader = fopen($csv, 'rb');
        $headers = fgetcsv($reader, 0, ',', '"', '');
        $headers[0] = ltrim($headers[0] ?? '', "\xEF\xBB\xBF");
        $mapping = [];

        while (($row = fgetcsv($reader, 0, ',', '"', '')) !== false) {
            if (count($row) === count($headers)) {
                $item = array_combine($headers, $row);
                $mapping[(int) $item['ID']] = $item['Name'];
            }
        }

        fclose($reader);
        $ids = array_unique(array_column($products, 'category_id'));
        $tree = app(CategoryChoices::class)->flatten(app(CategoryChoices::class)->tree($channel->root_category_id));

        foreach ($products as $record) {
            $categoryId = (int) $record['category_id'];

            if (($mapping[$categoryId] ?? null) !== $record['category_name']) {
                throw new RuntimeException('Catalog category ID '.$categoryId.' does not match the uploaded CSV.');
            }

            $matches = array_filter($tree, fn ($node) => $node['name'] === $record['category_name'] && $node['selectable']);

            if (count($matches) !== 1) {
                throw new RuntimeException('Expected one selectable Bagisto category named '.$record['category_name'].'; found '.count($matches).'.');
            }

            $this->categoryIds[$categoryId] = (int) array_values($matches)[0]['id'];
        }

        $missing = [];

        foreach ($products as $record) {
            if (DB::table('ea_catalog_migration_items')->where('source_id', $record['source_id'])->where('state', 'imported')->exists()) {
                continue;
            }

            if (DB::table('products')->where('sku', $record['sku'])->exists()) {
                continue;
            }

            if (! Storage::disk('public')->exists($this->sourceImagePath($record['source_id'], 1))) {
                $missing[] = $record['sku'];
            }
        }

        if ($missing && $config['media_required']) {
            throw new RuntimeException('Missing LOCAL hero images for '.count($missing).' products (e.g. '.implode(', ', array_slice($missing, 0, 6)).'). Run erosallure:fetch-catalog-images before migrating.');
        }

        return [$products, $channel, $inventory];
    }

    /** Insert in short transactions; a retried migration never mutates unrelated existing products. */
    public function run(): void
    {
        [$products, $channel, $inventory] = $this->preflight();
        $family = $this->family();
        $repository = app(ProductRepository::class);
        $created = [];

        foreach ($products as $record) {
            $source = $record['source_id'];
            $existing = DB::table('ea_catalog_migration_items')->where('source_id', $source)->first();

            if ($existing?->state === 'imported' && $existing->product_id && $repository->find($existing->product_id)) {
                continue;
            }

            $this->importOne($record, $channel, $inventory, $family, $repository);
            $productId = DB::table('ea_catalog_migration_items')->where('source_id', $source)->value('product_id');

            if ($productId) {
                $created[] = (int) $productId;
            }
        }

        $this->relatedProducts($products, $repository);
        $allImportedIds = DB::table('ea_catalog_migration_items')->where('state', 'imported')
            ->whereNotNull('product_id')->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $this->refreshIndexes($allImportedIds, $repository);
    }

    /** Import one independently committed product and its verified local images. */
    protected function importOne(array $record, $channel, $inventory, $family, ProductRepository $repository): void
    {
        $sku = $record['sku'];
        $source = $record['source_id'];

        if ($repository->findOneByField('sku', $sku)) {
            DB::table('ea_catalog_migration_items')->updateOrInsert(['source_id' => $source], [
                'sku' => $sku, 'state' => 'skipped_existing', 'note' => 'Existing SKU was not modified.',
                'discreet_packaging' => false, 'delivery_days' => (int) $record['delivery_days'],
                'supplier_cost_usd' => $record['supplier_cost_usd'], 'shipping_cost_usd' => $record['shipping_cost_usd'],
                'updated_at' => now(), 'created_at' => now(),
            ]);

            return;
        }

        $id = null;

        try {
            DB::transaction(function () use ($record, $channel, $inventory, $family, $repository, &$id) {
                Event::dispatch('catalog.product.create.before');
                $product = $repository->create([
                    'type' => 'simple', 'sku' => $record['sku'],
                    'attribute_family_id' => $family->id, 'supplier_url' => $record['source_url'],
                ]);
                $id = $product->id;
                $price = $this->sellingPrice((float) $record['supplier_cost_usd'], (float) $record['shipping_cost_usd']);
                $values = [
                    'sku' => $record['sku'], 'channel' => $channel->code, 'locale' => config('erosallure-catalog-import.import_locale'),
                    'channels' => [$channel->id], 'categories' => [$this->categoryIds[(int) $record['category_id']]],
                    'name' => $record['name'], 'url_key' => $record['url_key'],
                    'description' => $record['description_html'], 'short_description' => $record['short_description'],
                    'meta_title' => $record['meta_title'], 'meta_description' => $record['meta_description'],
                    'meta_keywords' => $record['meta_keywords'],
                    'price' => $price, 'cost' => (float) $record['supplier_cost_usd'],
                    'status' => 1, 'visible_individually' => 1, 'manage_stock' => 1, 'guest_checkout' => 1,
                    'weight' => 0, 'inventories' => [$inventory->id => 2000],
                    'ea_import_color' => $record['color'] ?: null,
                    'ea_import_size' => $record['size'] ?: null,
                    'ea_import_material' => $record['material'] ?: null,
                    'ea_import_brand' => $record['brand'] ?: null,
                    'ea_import_model' => $record['model'] ?: null,
                    'ea_import_power' => $record['power_source'] ?: null,
                ];
                $product = $repository->update($values, $id);
                $this->attachImages($record, $product);
                app(ProductDataRepository::class)->save($id, [
                    'brand' => mb_substr($record['brand'] ?: '', 0, 70), 'identifier_status' => 'unknown',
                    'condition' => 'new', 'excluded' => false, 'ai_description' => false, 'ai_title' => false,
                ]);
                DB::table('ea_catalog_migration_items')->updateOrInsert(['source_id' => $record['source_id']], [
                    'sku' => $record['sku'], 'product_id' => $id, 'state' => 'imported',
                    'discreet_packaging' => $record['discreet_packaging'],
                    'delivery_days' => (int) $record['delivery_days'],
                    'supplier_cost_usd' => (float) $record['supplier_cost_usd'],
                    'shipping_cost_usd' => (float) $record['shipping_cost_usd'],
                    'sale_price_usd' => $price, 'note' => $record['shipping_assumption'].'; CSV category ID '.$record['category_id'].' mapped to Bagisto ID '.$this->categoryIds[(int) $record['category_id']],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::afterCommit(function () use ($id, $repository) {
                    $product = $repository->find($id);

                    try {
                        Event::dispatch('catalog.product.create.after', $product);
                        Event::dispatch('catalog.product.update.after', $product);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });
            });
        } catch (\Throwable $exception) {
            if ($id) {
                Storage::disk('public')->deleteDirectory('products/'.$id);
            }

            throw new RuntimeException('Catalog migration failed on '.$sku.': '.$exception->getMessage(), 0, $exception);
        }
    }

    /** Store images as Bagisto relative product paths; never expose supplier media URLs. */
    protected function attachImages(array $record, Product $product): void
    {
        foreach ($record['images'] as $offset => $url) {
            $source = $this->sourceImagePath($record['source_id'], $offset + 1);

            if (! Storage::disk('public')->exists($source)) {
                continue;
            }

            $destination = 'products/'.$product->id.'/erosallure-'.$record['source_id'].'-'.($offset + 1).'.webp';
            $bytes = Storage::disk('public')->get($source);

            if (! Storage::disk('public')->put($destination, $bytes)) {
                throw new RuntimeException('Could not write local media: '.$destination);
            }

            app(ProductImageRepository::class)->create([
                'product_id' => $product->id, 'type' => 'images', 'position' => $offset + 1,
                'path' => $destination,
                config('erosallure-catalog-import.import_locale') => ['alt_text' => $record['name']],
            ]);
        }

        if ($product->images()->count() === 0) {
            throw new RuntimeException('A local product hero image is required for '.$record['sku']);
        }
    }

    /** Price all products with N=4 and a strict 2.5x supplier-plus-shipping floor. */
    public function sellingPrice(float $cost, float $shipping): float
    {
        $options = config('erosallure-catalog-import');
        $n = 4;
        $formula = ($cost + $shipping + 25 / $n + (float) $options['desired_net_profit_usd'] + 0.49)
            / (1 - 0.0349) + 5;
        $minimum = 2.5 * ($cost + $shipping);

        return ceil((max($formula, $minimum) - 0.000000001) * 100) / 100;
    }

    /** Construct optional factual color, size, material and manufacturer attributes. */
    protected function family()
    {
        $families = app(AttributeFamilyRepository::class);
        $family = $families->findOneByField('code', self::FAMILY_CODE);

        if ($family) {
            return $family;
        }

        $base = $families->with(['attribute_groups.custom_attributes'])->findOneByField('code', 'default')
            ?? $families->with(['attribute_groups.custom_attributes'])->all()->first();

        if (! $base) {
            throw new RuntimeException('Bagisto must be installed and seeded with a default attribute family.');
        }

        $additions = [];

        foreach (['color' => 'Color', 'size' => 'Size', 'material' => 'Material', 'brand' => 'Brand', 'model' => 'Model', 'power' => 'Power source'] as $code => $label) {
            $fullCode = 'ea_import_'.$code;
            $attribute = app(AttributeRepository::class)->findOneByField('code', $fullCode);

            if (! $attribute) {
                $attribute = app(AttributeRepository::class)->create([
                    'code' => $fullCode, 'admin_name' => $label, 'type' => 'text',
                    'is_required' => 0, 'is_user_defined' => 1, 'is_visible_on_front' => 0,
                    'is_filterable' => 0, 'is_configurable' => 0, 'value_per_locale' => 0,
                    'value_per_channel' => 0, 'position' => count($additions) + 1,
                    config('erosallure-catalog-import.import_locale') => ['name' => $label],
                ]);
            }

            $additions[] = ['id' => $attribute->id];
        }

        $groups = $base->attribute_groups->map(fn ($group) => [
            'code' => $group->code, 'name' => $group->name,
            'position' => $group->position, 'column' => $group->column,
            'custom_attributes' => $group->custom_attributes->map(fn ($attr) => ['id' => $attr->id])->all(),
        ])->all();
        $groups[] = [
            'code' => 'ea_verified_properties', 'name' => 'Verified ErosAllure product properties',
            'position' => 99, 'column' => 1, 'custom_attributes' => $additions,
        ];

        return $families->create([
            'code' => self::FAMILY_CODE, 'name' => 'ErosAllure imported catalog',
            'attribute_groups' => $groups,
        ]);
    }

    /** Add cross-sells only to products newly owned by this import, without clearing merchant links. */
    protected function relatedProducts(array $records, ProductRepository $repository): void
    {
        $rows = DB::table('ea_catalog_migration_items')->where('state', 'imported')
            ->whereNotNull('product_id')->pluck('product_id', 'source_id')->all();
        $categoryIds = [];

        foreach ($records as $record) {
            if (isset($rows[$record['source_id']])) {
                $categoryIds[$record['category_id']][] = (int) $rows[$record['source_id']];
            }
        }

        foreach ($records as $record) {
            if (! $id = ($rows[$record['source_id']] ?? null)) {
                continue;
            }

            $others = array_values(array_filter($categoryIds[$record['category_id']] ?? [], fn ($candidate) => $candidate !== (int) $id));
            $product = $repository->find($id);

            if ($product && $others) {
                $product->related_products()->syncWithoutDetaching(array_slice($others, 0, 4));
            }
        }
    }

    /** Refresh Bagisto flat and price/quantity indexes after the catalog has been committed. */
    protected function refreshIndexes(array $ids, ProductRepository $repository): void
    {
        foreach (array_chunk(array_unique($ids), 40) as $batch) {
            foreach ($batch as $id) {
                if ($product = $repository->find($id)) {
                    app(\Webkul\Product\Helpers\Indexers\Flat::class)->refresh($product);
                }
            }

            (new \Webkul\Product\Jobs\UpdateCreateInventoryIndex($batch))->handle();
            (new \Webkul\Product\Jobs\UpdateCreatePriceIndex($batch))->handle();
        }
    }

    /** Build deterministic source-media paths for resumable downloads. */
    public function sourceImagePath(string $sourceId, int $position): string
    {
        if (! preg_match('/^\d{12,25}$/', $sourceId)) {
            throw new RuntimeException('Invalid supplier source ID.');
        }

        return 'erosallure-import/source/'.$sourceId.'/'.str_pad((string) $position, 2, '0', STR_PAD_LEFT).'.webp';
    }
}
