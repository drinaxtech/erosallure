<?php

use App\Support\ErosAllureCatalog20261124;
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
    private const SKU = 'AE-3256813611079439';
    private const URL = 'https://www.aliexpress.com/item/3256813611079439.html';
    private const SLUG = 'mivm-three-opening-sex-doll-3256813611079439';
    private const AXIS = 'ea_mivm_doll_option';
    private const NAME = 'MIVM Three-Opening Sex Doll (18+)';
    // Supplier option, label, cost in USD, primary gallery image.
    private const OPTIONS = [
        '141' => ['14-350853', '141 cm', 686.19, 1],
        '150' => ['14-200572147', '150 cm', 894.29, 1],
        '160' => ['14-618', '160 cm', 1025.39, 1],
        '165' => ['14-200006156', '165 cm', 1148.69, 1],
        '170' => ['14-365016', '170 cm', 1233.49, 1],
        '165-SIL' => ['14-10', '165 cm Silicone', 1541.79, 1],
        'HEAD' => ['14-200572146', 'Head only (no body)', 169.59, 4],
    ];
    private const PHOTOS = [
        1 => 'MIVM doll in a black top and denim skirt',
        2 => 'Close-up of the hand and wrist',
        3 => 'Face and neckline detail',
        4 => 'Head with brown hair and articulated jaw',
        5 => 'Seated poses and joint details',
        6 => 'Full-length front view',
    ];

    public function up(): void
    {
        $channel = app(ChannelRepository::class)->findOneByField('code', config('erosallure-catalog-import.import_channel', 'default'));
        $locale = config('erosallure-catalog-import.import_locale', 'en');
        if (!$channel || $channel->base_currency?->code !== 'USD' || !$channel->locales()->where('code', $locale)->exists()) {
            throw new RuntimeException('Check the USD import channel and locale.');
        }
        $source = $channel->inventory_sources()->where('status', 1)
            ->when(config('erosallure-catalog-import.import_inventory_source'), fn ($q, $code) => $q->where('code', $code))->firstOrFail();
        $family = DB::table('attribute_families')->where('code', 'ea_catalog_20261124')->firstOrFail();
        $category = DB::table('category_translations')->where('locale', $locale)
            ->whereIn('slug', ['sex-dolls', 'strokers-rings'])->orderBy('slug')->firstOrFail();
        $disk = Storage::disk('public');
        $images = [];
        foreach (self::PHOTOS as $n => $alt) {
            $path = database_path("data/ae-3256813611079439/$n.avif");
            $size = is_file($path) ? getimagesize($path) : false;
            if (!$size || $size['mime'] !== 'image/avif' || $size[0] !== 1024 || $size[1] !== 1024) {
                throw new RuntimeException("Missing or damaged product image $path");
            }
            $images[$n] = file_get_contents($path);
        }

        $written = [];
        try {
            DB::transaction(function () use ($family, $channel, $locale, $category, $source, $images, $disk, &$written) {
                $group = DB::table('attribute_groups')->where('attribute_family_id', $family->id)
                    ->where('code', 'ea_batch_options')->lockForUpdate()->firstOrFail();
                if (DB::table('products')->where('sku', 'like', self::SKU.'%')
                    ->orWhere('supplier_url', 'like', '%/3256813611079439.html%')->exists()
                    || DB::table('product_flat')->where('url_key', self::SLUG)->exists()
                    || DB::table('attributes')->where('code', self::AXIS)->exists()) {
                    throw new RuntimeException('MIVM product, URL or option attribute already exists. No changes made.');
                }
                $axis = app(AttributeRepository::class)->create([
                    'code' => self::AXIS, 'admin_name' => 'Doll option', 'type' => 'select',
                    'is_configurable' => 1, 'is_required' => 0, 'is_user_defined' => 1,
                    'is_visible_on_front' => 1, 'is_filterable' => 0, 'swatch_type' => 'dropdown',
                    'value_per_locale' => 0, 'value_per_channel' => 0, 'position' => 20,
                    $locale => ['name' => 'Doll option'],
                ]);
                DB::table('attribute_group_mappings')->insert([
                    'attribute_group_id' => $group->id, 'attribute_id' => $axis->id,
                    'position' => 1 + (int) DB::table('attribute_group_mappings')->where('attribute_group_id', $group->id)->max('position'),
                ]);

                $repo = app(ProductRepository::class);
                $common = [
                    'channel' => $channel->code, 'locale' => $locale, 'channels' => [$channel->id],
                    'categories' => [$category->category_id], 'manage_stock' => 1,
                    'weight' => 0, 'guest_checkout' => 1,
                    'short_description' => 'Choose a full doll from 141 to 170 cm or the head alone. The head-only option does not include a body.',
                    'description' => '<p>The full MIVM doll has oral, vaginal and anal openings. The gallery shows the face, joint details and sitting and standing poses.</p>'
                        .'<p>Select 141, 150, 160, 165 or 170 cm for a full doll. The 165 cm Silicone edition is a separate choice. Gallery photos are shared across heights.</p>'
                        .'<p><strong>Head only</strong> includes no body. For adults aged 18 and over.</p>',
                    'meta_title' => self::NAME,
                    'meta_description' => 'Explore the MIVM three-opening adult doll in five heights from 141 to 170 cm, with a separate 165 cm silicone edition and head-only option.',
                ];
                $parent = $repo->create([
                    'type' => 'configurable', 'sku' => self::SKU, 'attribute_family_id' => $family->id,
                    'supplier_url' => self::URL,
                ]);
                // Stage until supplier freight, retail prices and available quantities are verified.
                $parent = $repo->update($common + [
                    'sku' => self::SKU, 'name' => self::NAME, 'url_key' => self::SLUG,
                    'status' => 0, 'visible_individually' => 1,
                ], $parent->id);
                $parent->super_attributes()->syncWithoutDetaching([$axis->id]);
                $attach = function ($product, int $n, int $position) use ($images, $disk, &$written, $locale) {
                    $path = "products/{$product->id}/mivm-3256813611079439/$n.avif";
                    if ($disk->exists($path)) {
                        throw new RuntimeException("Existing image at $path");
                    }
                    $written[] = $path;
                    if (!$disk->put($path, $images[$n]) || $disk->size($path) !== strlen($images[$n])) {
                        throw new RuntimeException("Unable to store $path");
                    }
                    app(ProductImageRepository::class)->create([
                        'product_id' => $product->id, 'type' => 'images', 'position' => $position,
                        'path' => $path, $locale => ['alt_text' => self::PHOTOS[$n]],
                    ]);
                };
                foreach (self::PHOTOS as $n => $alt) {
                    $attach($parent, $n, $n);
                }
                $order = 0;
                foreach (self::OPTIONS as $key => [$id, $label, $cost, $photo]) {
                    $option = app(AttributeOptionRepository::class)->create([
                        'attribute_id' => $axis->id, 'admin_name' => $label,
                        'sort_order' => ++$order, $locale => ['label' => $label],
                    ]);
                    $sku = self::SKU.'-V-'.$key;
                    $child = $repo->create([
                        'type' => 'simple', 'sku' => $sku, 'parent_id' => $parent->id,
                        'attribute_family_id' => $family->id, 'supplier_url' => self::URL.'#source-option='.$id,
                    ]);
                    $price = ErosAllureCatalog20261124::price($cost, 0, (float) config('erosallure-catalog-import.desired_net_profit_usd', 5));
                    $child = $repo->update([
                        'sku' => $sku, 'name' => self::NAME.' - '.$label,
                        'url_key' => self::SLUG.'-'.strtolower((string) $key),
                        'price' => $price, 'cost' => $cost, self::AXIS => $option->id,
                        'status' => 1, 'visible_individually' => 0, 'inventories' => [$source->id => 0],
                    ] + $common, $child->id);
                    $attach($child, $photo, 1);
                }
                if (DB::table('products')->where('parent_id', $parent->id)->count() !== count(self::OPTIONS)) {
                    throw new RuntimeException('Incomplete MIVM variant set.');
                }
            });
        } catch (Throwable $e) {
            if ($written) {
                $disk->delete($written);
            }
            throw $e;
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Catalog import is forward-only. Restore the pre-import database and media backup to reverse it.');
    }
};
