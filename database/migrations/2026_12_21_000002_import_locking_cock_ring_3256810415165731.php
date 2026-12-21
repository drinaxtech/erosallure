<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Repositories\ProductImageRepository;
use Webkul\Product\Repositories\ProductRepository;

return new class extends Migration
{
    public $withinTransaction = false;

    private const SKU = 'AE-3256810415165731';
    private const URL = 'https://www.aliexpress.com/item/3256810415165731.html';
    private const SLUG = 'adjustable-locking-cock-ring-3256810415165731';
    private const AXIS = 'ea_cv_style_3256810415165731';
    private const NAME = 'Adjustable Locking Cock Ring';
    private const PRICE = 33.50;
    private const MEDIA = 'data/ae-3256810415165731';

    private const STOCK = 2000;

    // Supplier option ID and matched original variant image, in numbered order.
    private const VARIANTS = [
        1 => ['14-200572146', 'style-1.avif'],
        2 => ['14-350853', 'style-2.avif'],
        3 => ['14-200572147', 'style-3.avif'],
        4 => ['14-618', 'style-4.avif'],
        5 => ['14-200006156', 'style-5.avif'],
        6 => ['14-365016', 'style-6.avif'],
        7 => ['14-10', 'style-7.avif'],
    ];

    private const GALLERY = [
        'gallery-1.avif',
        'gallery-2.avif',
        'gallery-3.avif',
        'gallery-4.avif',
    ];

    public function up(): void
    {
        if (DB::getTablePrefix() !== 'tbl_') {
            throw new RuntimeException('Expected ErosAllure tbl_ database prefix.');
        }
        if (config('filesystems.default') !== 'public') {
            throw new RuntimeException('Expected the Bagisto public storage disk.');
        }

        $locale = (string) config('erosallure-catalog-import.import_locale', 'en');
        $channel = app(ChannelRepository::class)->findOneByField(
            'code', config('erosallure-catalog-import.import_channel', 'default')
        );
        if (!$channel || $channel->base_currency?->code !== 'USD'
            || !$channel->locales()->where('code', $locale)->exists()) {
            throw new RuntimeException('Expected a USD catalog channel with the configured locale.');
        }

        $sourceQuery = $channel->inventory_sources()->where('status', 1);
        if ($sourceCode = config('erosallure-catalog-import.import_inventory_source')) {
            $sourceQuery->where('code', $sourceCode);
        }
        $source = $sourceQuery->first();
        if (!$source) {
            throw new RuntimeException('No active inventory source for the catalog channel.');
        }

        $stock = self::STOCK;

        $family = DB::table('attribute_families')->where('code', 'ea_catalog_20261124')->first();
        if (!$family) {
            throw new RuntimeException('The existing ErosAllure catalog attribute family is required.');
        }

        $root = DB::table('categories')->where('id', $channel->root_category_id)->first();
        if (!$root) {
            throw new RuntimeException('Channel root category is missing.');
        }
        $categoryId = DB::table('categories as c')
            ->join('category_translations as ct', 'ct.category_id', '=', 'c.id')
            ->where('ct.locale', $locale)
            ->where('ct.slug', 'penis-rings')
            ->where('c.status', 1)
            ->where('c._lft', '>', $root->_lft)
            ->where('c._rgt', '<', $root->_rgt)
            ->value('c.id');

        if (!$categoryId) {
            throw new RuntimeException('Active Penis Rings category is missing from the channel.');
        }

        $disk = Storage::disk('public');
        $images = $this->readImages();
        $written = [];

        try {
            DB::transaction(function () use (
                $channel, $locale, $source, $stock, $family, $categoryId, $disk, $images, &$written
            ) {
                $group = DB::table('attribute_groups')
                    ->where('attribute_family_id', $family->id)
                    ->where('code', 'ea_batch_options')->lockForUpdate()->first();

                if (!$group) {
                    throw new RuntimeException('The ErosAllure catalog options group is missing.');
                }

                // Stop before changing anything if this source product has already been imported.
                if (DB::table('products')->where('sku', self::SKU)
                    ->orWhere('sku', 'like', self::SKU.'-V-%')
                    ->orWhere('supplier_url', 'like', '%/3256810415165731.html%')->exists()
                    || DB::table('product_flat')->where('url_key', 'like', self::SLUG.'%')->exists()
                    || DB::table('attributes')->where('code', self::AXIS)->exists()) {
                    throw new RuntimeException('Product, variant, URL or attribute already exists for source 3256810415165731.');
                }

                // Product-specific styles are ordered 1 through 7 without changing any shared options.
                $axis = app(AttributeRepository::class)->create([
                    'code' => self::AXIS,
                    'admin_name' => 'Style',
                    'type' => 'select',
                    'swatch_type' => 'text',
                    'is_configurable' => 1,
                    'is_required' => 0,
                    'is_user_defined' => 1,
                    'is_visible_on_front' => 1,
                    'is_filterable' => 0,
                    'value_per_locale' => 0,
                    'value_per_channel' => 0,
                    'position' => 20,
                    $locale => ['name' => 'Style'],
                ]);

                DB::table('attribute_group_mappings')->insert([
                    'attribute_group_id' => $group->id,
                    'attribute_id' => $axis->id,
                    'position' => (int) DB::table('attribute_group_mappings')
                        ->where('attribute_group_id', $group->id)->max('position') + 1,
                ]);

                $repo = app(ProductRepository::class);
                $optionRepo = app(AttributeOptionRepository::class);
                $optionIds = [];
                foreach (array_keys(self::VARIANTS) as $index => $style) {
                    $option = $optionRepo->create([
                        'attribute_id' => $axis->id,
                        'admin_name' => 'Style '.$style,
                        'sort_order' => $index + 1,
                        $locale => ['label' => 'Style '.$style],
                    ]);
                    $optionIds[$style] = $option->id;
                }

                $common = [
                    'channel' => $channel->code,
                    'locale' => $locale,
                    'channels' => [$channel->id],
                    'categories' => [(int) $categoryId],
                    'price' => self::PRICE,
                    'status' => 1,
                    'manage_stock' => 1,
                    'guest_checkout' => 1,
                    'weight' => 0,
                    'meta_keywords' => 'adjustable cock ring, locking ring, adult accessory',
                ];

                // Configure the parent before creating children: the Bagisto configurable
                // update method removes previously created variants omitted from its payload.
                $parent = $repo->create([
                    'type' => 'configurable',
                    'sku' => self::SKU,
                    'attribute_family_id' => $family->id,
                    'supplier_url' => self::URL,
                ]);

                $parent = $repo->update($common + [
                    'sku' => self::SKU,
                    'name' => self::NAME,
                    'url_key' => self::SLUG,
                    'visible_individually' => 1,
                    'short_description' => 'Adjustable cock ring with a locking design. Choose from seven numbered styles, each pictured separately. One unit per order.',
                    'description' => $this->description(),
                    'meta_title' => self::NAME.' | ErosAllure',
                    'meta_description' => 'Adjustable locking cock ring available in seven numbered styles. Compare the individual product photos to select your preferred style. Adults 18+.',
                ], $parent->id);

                $parent->super_attributes()->syncWithoutDetaching([$axis->id]);

                foreach (self::GALLERY as $i => $file) {
                    $this->attach($parent->id, $file, $i + 1, self::NAME.' - product image '.($i + 1), $locale, $images, $disk, $written);
                }

                foreach (self::VARIANTS as $style => [$sourceOption, $file]) {
                    $sku = self::SKU.'-V-'.$style;
                    $name = self::NAME.' - Style '.$style;
                    $child = $repo->create([
                        'type' => 'simple',
                        'sku' => $sku,
                        'parent_id' => $parent->id,
                        'attribute_family_id' => $family->id,
                        'supplier_url' => self::URL.'#source-option='.$sourceOption,
                    ]);

                    $child = $repo->update($common + [
                        'sku' => $sku,
                        'name' => $name,
                        'url_key' => self::SLUG.'-style-'.$style,
                        'visible_individually' => 0,
                        self::AXIS => $optionIds[$style],
                        'inventories' => [$source->id => $stock],
                        'short_description' => 'Style '.$style.' of the adjustable locking cock ring. One unit. See this option’s product photo.',
                        'description' => $this->description((int) $style),
                        'meta_title' => $name.' | ErosAllure',
                        'meta_description' => 'Style '.$style.' of the adjustable locking cock ring. One unit per order. See the individual variant image. Adults 18+.',
                    ], $child->id);

                    $this->attach($child->id, $file, 1, $name, $locale, $images, $disk, $written);
                }

                $this->verify($parent->id, $axis->id, $optionIds, $stock, $source->id);
            });
        } catch (Throwable $e) {
            // Database writes roll back together; remove only files created by this run.
            if ($written) {
                $disk->delete($written);
            }
            throw $e;
        }
    }

    private function description(?int $selected = null): string
    {
        $html = '<p>Adjustable cock ring with a locking design for adults aged 18 and over.</p>';
        $html .= $selected === null
            ? '<p>Available in seven numbered styles (1 through 7). Each option has its own supplier image.</p>'
            : '<p>Selected option: Style '.$selected.'. See the corresponding product photograph.</p>';
        return $html.'<p>Package quantity: one unit. Supplier does not specify reliable dimensions for each style.</p>';
    }

    private function readImages(): array
    {
        $files = array_merge(self::GALLERY, array_column(self::VARIANTS, 1));
        $images = [];
        foreach ($files as $file) {
            $path = database_path(self::MEDIA.'/'.$file);
            $info = is_file($path) ? @getimagesize($path) : false;
            if (!$info || $info['mime'] !== 'image/avif' || $info[0] !== 1200 || $info[1] !== 1200) {
                throw new RuntimeException('Missing or invalid catalog image: '.$path);
            }
            $bytes = file_get_contents($path);
            if ($bytes === false || strlen($bytes) > 12 * 1024 * 1024) {
                throw new RuntimeException('Cannot read catalog image: '.$path);
            }
            $images[$file] = $bytes;
        }
        return $images;
    }

    private function attach(int $productId, string $file, int $position, string $alt, string $locale, array $images, $disk, array &$written): void
    {
        $path = 'products/'.$productId.'/ae-3256810415165731/'.$file;
        if ($disk->exists($path)) {
            throw new RuntimeException('Image already exists: '.$path);
        }
        $written[] = $path;
        if (!$disk->put($path, $images[$file]) || $disk->size($path) !== strlen($images[$file])) {
            throw new RuntimeException('Could not store catalog image: '.$path);
        }
        app(ProductImageRepository::class)->create([
            'product_id' => $productId,
            'type' => 'images',
            'position' => $position,
            'path' => $path,
            $locale => ['alt_text' => $alt],
        ]);
    }

    private function verify(int $parentId, int $axisId, array $optionIds, int $stock, int $sourceId): void
    {
        $children = DB::table('products')->where('parent_id', $parentId)->get();
        if ($children->count() !== count(self::VARIANTS)) {
            throw new RuntimeException('Expected exactly seven variants.');
        }

        $priceId = DB::table('attributes')->where('code', 'price')->value('id');
        $statusId = DB::table('attributes')->where('code', 'status')->value('id');
        if (!$priceId || !$statusId) {
            throw new RuntimeException('Price or status attribute missing.');
        }
        foreach ([$parentId, ...$children->pluck('id')->all()] as $productId) {
            if (!DB::table('product_attribute_values')->where('product_id', $productId)
                ->where('attribute_id', $statusId)->where('boolean_value', 1)->exists()) {
                throw new RuntimeException('Product must be active: '.$productId);
            }
        }
        foreach ($children as $child) {
            $style = substr($child->sku, -1);
            if (!isset($optionIds[$style]) || $child->sku !== self::SKU.'-V-'.$style
                || !DB::table('product_attribute_values')->where('product_id', $child->id)
                    ->where('attribute_id', $axisId)->where('integer_value', $optionIds[$style])->exists()
                || !DB::table('product_attribute_values')->where('product_id', $child->id)
                    ->where('attribute_id', $priceId)->where('float_value', self::PRICE)->exists()
                || !DB::table('product_inventories')->where('product_id', $child->id)
                    ->where('inventory_source_id', $sourceId)->where('qty', $stock)->exists()
                || !DB::table('product_images')->where('product_id', $child->id)
                    ->where('path', 'products/'.$child->id.'/ae-3256810415165731/'.self::VARIANTS[$style][1])->exists()
                || DB::table('product_images')->where('product_id', $child->id)->count() !== 1) {
                throw new RuntimeException('Variant verification failed: '.$child->sku);
            }
        }

        if (DB::table('product_images')->where('product_id', $parentId)->count() !== count(self::GALLERY)) {
            throw new RuntimeException('Parent image count mismatch.');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only catalog import. Restore a verified pre-import backup if reversal is required.');
    }
};

