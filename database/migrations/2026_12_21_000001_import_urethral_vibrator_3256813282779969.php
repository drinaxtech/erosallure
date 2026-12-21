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

    private const SKU = 'AE-3256813282779969';
    private const URL = 'https://www.aliexpress.com/item/3256813282779969.html';
    private const SLUG = '10-mode-vibrating-urethral-plug-3256813282779969';
    private const AXIS = 'ea_cv_size_3256813282779969';
    private const NAME = '10-Mode Vibrating Urethral Plug';
    private const PRICE = 48.50;
    private const MEDIA = 'data/ae-3256813282779969';

    // Supplier option ID, stated shaft length (mm), stated shaft assembly length (mm),
    // approximate overall length (cm), source image, known supplier cost.
    private const VARIANTS = [
        'S' => ['14-200572146', 150, 230, 25, 'size-s.avif', null],
        'M' => ['14-350853', 250, 325, 34.5, 'size-m.avif', 6.89],
        'L' => ['14-200572147', 360, 435, 45.5, 'size-l.avif', null],
    ];

    private const GALLERY = [
        'gallery-1.avif',
        'gallery-2.avif',
        'gallery-3.avif',
        'gallery-4.avif',
        'gallery-5.avif',
        'gallery-6.avif',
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

        $stock = (int) config('erosallure-catalog-import.inventory_quantity', 2000);
        if ($stock < 1) {
            throw new RuntimeException('Catalog inventory quantity must be positive.');
        }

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
            ->where('ct.slug', 'strokers-rings')
            ->where('c.status', 1)
            ->where('c._lft', '>', $root->_lft)
            ->where('c._rgt', '<', $root->_rgt)
            ->value('c.id');

        if (!$categoryId) {
            throw new RuntimeException('Active Strokers & Rings category is missing from the channel.');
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
                    ->orWhere('supplier_url', 'like', '%/3256813282779969.html%')->exists()
                    || DB::table('product_flat')->where('url_key', 'like', self::SLUG.'%')->exists()
                    || DB::table('attributes')->where('code', self::AXIS)->exists()) {
                    throw new RuntimeException('Product, variant, URL or attribute already exists for source 3256813282779969.');
                }

                // Product-specific sizes are ordered S/M/L without changing any shared options.
                $axis = app(AttributeRepository::class)->create([
                    'code' => self::AXIS,
                    'admin_name' => 'Size',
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
                    $locale => ['name' => 'Size'],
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
                foreach (array_keys(self::VARIANTS) as $index => $size) {
                    $option = $optionRepo->create([
                        'attribute_id' => $axis->id,
                        'admin_name' => $size,
                        'sort_order' => $index + 1,
                        $locale => ['label' => $size],
                    ]);
                    $optionIds[$size] = $option->id;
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
                    'meta_keywords' => 'vibrating urethral plug, 10 vibration modes, adult device',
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
                    'short_description' => 'Adult vibrating urethral device with 10 vibration modes and three sizes (S, M and L).',
                    'description' => $this->description(),
                    'meta_title' => self::NAME.' | ErosAllure',
                    'meta_description' => '10-mode vibrating urethral plug in S, M and L. See the supplier-stated dimensions and product photos for each size. Adults 18+.',
                ], $parent->id);

                $parent->super_attributes()->syncWithoutDetaching([$axis->id]);

                foreach (self::GALLERY as $i => $file) {
                    $this->attach($parent->id, $file, $i + 1, self::NAME.' - product image '.($i + 1), $locale, $images, $disk, $written);
                }

                foreach (self::VARIANTS as $size => [$sourceOption, $length, $assembly, $overall, $file, $cost]) {
                    $sku = self::SKU.'-V-'.$size;
                    $name = self::NAME.' - '.$size.' ('.$length.' mm)';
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
                        'url_key' => self::SLUG.'-'.strtolower($size),
                        'visible_individually' => 0,
                        self::AXIS => $optionIds[$size],
                        'cost' => $cost,
                        'inventories' => [$source->id => $stock],
                        'short_description' => 'Size '.$size.'. Supplier-stated shaft length '.$length.' mm. Ten vibration modes. Adults 18+.',
                        'description' => $this->description($size),
                        'meta_title' => $name.' | ErosAllure',
                        'meta_description' => 'Size '.$size.' of the 10-mode vibrating urethral plug. Supplier-stated shaft length '.$length.' mm. Adults 18+.',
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

    private function description(?string $selected = null): string
    {
        $html = '<p>Adult vibrating urethral device with ten vibration modes. Available in three sizes.</p>';
        $html .= '<p>Supplier-stated dimensions (approximate):</p><ul>';
        foreach (self::VARIANTS as $size => [$option, $length, $assembly, $overall]) {
            if ($selected !== null && $size !== $selected) {
                continue;
            }
            $html .= '<li>Size '.$size.': shaft length '.$length.' mm, shaft assembly '.$assembly.' mm, overall length '.$overall.' cm.</li>';
        }
        $html .= '</ul><p>Supplier images state a shaft diameter of 6 mm. Dimensions are hand-measured and may vary. For adults aged 18+.</p>';
        return $html;
    }

    private function readImages(): array
    {
        $files = array_merge(self::GALLERY, array_column(self::VARIANTS, 4));
        $images = [];
        foreach ($files as $file) {
            $path = database_path(self::MEDIA.'/'.$file);
            $info = is_file($path) ? @getimagesize($path) : false;
            if (!$info || $info['mime'] !== 'image/avif' || $info[0] !== 800 || $info[1] !== 800) {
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
        $path = 'products/'.$productId.'/ae-3256813282779969/'.$file;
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
            throw new RuntimeException('Expected exactly three variants.');
        }

        $priceId = DB::table('attributes')->where('code', 'price')->value('id');
        if (!$priceId) {
            throw new RuntimeException('Price attribute missing.');
        }
        foreach ($children as $child) {
            $size = substr($child->sku, -1);
            if (!isset($optionIds[$size]) || $child->sku !== self::SKU.'-V-'.$size
                || !DB::table('product_attribute_values')->where('product_id', $child->id)
                    ->where('attribute_id', $axisId)->where('integer_value', $optionIds[$size])->exists()
                || !DB::table('product_attribute_values')->where('product_id', $child->id)
                    ->where('attribute_id', $priceId)->where('float_value', self::PRICE)->exists()
                || !DB::table('product_inventories')->where('product_id', $child->id)
                    ->where('inventory_source_id', $sourceId)->where('qty', $stock)->exists()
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
