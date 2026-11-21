<?php

namespace App\ErosAllure\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Repositories\ProductImageRepository;
use Webkul\Product\Repositories\ProductRepository;

class CatalogVariantRepair
{
    /** Do not replace the existing text attributes or modify another product family. */
    private const FAMILY_CODE = 'ea_catalog_20261121';

    /** At most seven visible/sellable choices for the verified single option group. */
    private const MAX_ACTIVE_OPTIONS = 7;

    /** A supplier's Color field can identify packages/models, so use dropdowns, not CSS swatches. */
    private const ATTRIBUTES = [
        'color' => ['ea_cv_color_option', 'Color / Model / Package'],
        'size' => ['ea_cv_size', 'Size'],
        'size_us' => ['ea_cv_size_us', 'US size'],
        'cup_size' => ['ea_cv_cup_size', 'Cup size'],
        'diameter' => ['ea_cv_diameter', 'Diameter'],
        'smell' => ['ea_cv_scent', 'Scent'],
    ];

    /** Read archived supplier choices; never infer a Cartesian variant matrix or a supplier price. */
    public function manifest(): array
    {
        $file = database_path('data/erosallure-import/variants.json');

        if (! is_file($file)) {
            throw new RuntimeException('Missing reviewed HTML option evidence: '.$file);
        }

        $data = json_decode(file_get_contents($file), true, 100, JSON_THROW_ON_ERROR);

        if (count($data['products'] ?? []) !== 361) {
            throw new RuntimeException('Unexpected variant evidence count. Refusing to modify existing catalog.');
        }

        return $data['products'];
    }

    /** Recover verified choices, using the original parent selling price for at most seven active options. */
    public function run(): void
    {
        $items = $this->manifest();
        $family = DB::table('attribute_families')->where('code', self::FAMILY_CODE)->first();

        if (! $family || ! Schema::hasTable('ea_catalog_migration_items')) {
            throw new RuntimeException('Run the original ErosAllure product migration before this repair.');
        }

        $channel = app(ChannelRepository::class)->findOneByField('code', config('erosallure-catalog-import.import_channel'));
        $locale = config('erosallure-catalog-import.import_locale');

        if (! $channel || ! $locale) {
            throw new RuntimeException('Configured import channel/locale does not exist.');
        }

        $repository = app(ProductRepository::class);
        $count = 0;
        $children = [];

        foreach ($items as $source => $record) {
            if ($record['state'] !== 'single_group') {
                $this->note($source, 'requires_option_matrix', 'Two independent option groups; saved HTML has no verified purchasable combination matrix.');
                continue;
            }

            $group = $record['groups'][0];
            $choices = $group['options'];
            $selected = array_values(array_filter($choices, fn ($o) => ! empty($o['selected'])));

            if (count($selected) !== 1 || count($choices) < 2 || count($choices) > 100) {
                $this->note($source, 'requires_review', 'Selected supplier option is missing or ambiguous.');
                continue;
            }

            $owned = DB::table('ea_catalog_migration_items')->where('source_id', $source)->where('state', 'imported')->first();
            if (! $owned?->product_id) {
                $this->note($source, 'not_imported', 'Original catalog record is not owned by the ErosAllure import.');
                continue;
            }

            $parent = $repository->find($owned->product_id);

            if (! $parent || $parent->sku !== $record['sku'] || $parent->attribute_family_id !== $family->id) {
                $this->note($source, 'ownership_mismatch', 'Product was changed or no longer belongs to the import family.');
                continue;
            }

            if ($parent->type === 'configurable' && $parent->variants()->exists()) {
                $this->note($source, 'already_configurable', 'Already has child variants; preserved without changes.', $parent->id, $parent->variants()->count());
                $children = array_merge($children, $parent->variants()->pluck('id')->all(), [$parent->id]);
                if (count($children) >= 100) {
                    $this->reindex($children, $repository);
                    $children = [];
                }
                continue;
            }

            if ($parent->type !== 'simple' || $parent->parent_id || $parent->variants()->exists()) {
                $this->note($source, 'merchant_modified', 'Non-simple product or existing variant relationship.', $parent->id);
                continue;
            }

            if ($this->referencedByExistingTransaction($parent->id)) {
                $this->note($source, 'existing_cart_or_order', 'Product has existing cart/order references; no type change was attempted.', $parent->id);
                continue;
            }

            $hero = $parent->images()->first();

            if (! $hero || ! Storage::disk('public')->exists($hero->path)) {
                $this->note($source, 'missing_local_gallery', 'Original product has no locally stored primary image.', $parent->id);
                continue;
            }

            $savedPrice = (float) $owned->sale_price_usd;
            $currentPrice = (float) $parent->price;

            if ($savedPrice <= 0 || $currentPrice <= 0 || abs($currentPrice - $savedPrice) > 0.011) {
                $this->note($source, 'merchant_modified_price', 'Original price differs from import evidence; preserved for manual reconciliation.', $parent->id);
                continue;
            }

            if (abs((float) $parent->cost - (float) $owned->supplier_cost_usd) > 0.011) {
                $this->note($source, 'merchant_modified_cost', 'Supplier cost was edited; no option prices were inferred.', $parent->id);
                continue;
            }

            if ((int) DB::table('product_inventories')->where('product_id', $parent->id)->sum('qty') !== 2000) {
                $this->note($source, 'merchant_modified_inventory', 'Original imported inventory changed; no forced reset to 2,000.', $parent->id);
                continue;
            }

            $attribute = $this->attribute($group['code'], $family->id, $locale);
            $optionIds = [];

            foreach ($choices as $choice) {
                $optionIds[$choice['key']] = $this->option($attribute, $choice['value'], $locale)->id;
            }

            // Keep the previously selected choice in the active seven, then use source order.
            // Remaining choices are retained in Bagisto as disabled children.
            $priority = array_values($choices);
            usort($priority, static fn ($a, $b) => ((int) ! empty($b['selected'])) <=> ((int) ! empty($a['selected'])));
            $enabledKeys = array_fill_keys(array_column(array_slice($priority, 0, self::MAX_ACTIVE_OPTIONS), 'key'), true);
            $createdIds = [];

            try {
                DB::transaction(function () use ($repository, $parent, $source, $record, $choices, $selected, $group, $attribute, $optionIds, $channel, $locale, $owned, $savedPrice, $enabledKeys, &$createdIds) {
                    $fresh = $repository->findOrFail($parent->id);

                    if ($fresh->type !== 'simple' || $fresh->variants()->exists()) {
                        throw new RuntimeException('Concurrent product change detected for '.$fresh->sku);
                    }

                    $channels = $fresh->channels()->pluck('channels.id')->all();
                    $categories = $fresh->categories()->pluck('categories.id')->all();
                    $inventorySourceId = DB::table('product_inventories')->where('product_id', $fresh->id)->value('inventory_source_id');

                    if (! $inventorySourceId) {
                        throw new RuntimeException('Missing existing inventory source on '.$fresh->sku);
                    }

                    $fresh->super_attributes()->syncWithoutDetaching([$attribute->id]);

                    foreach ($choices as $choice) {
                        $isSelected = (bool) $choice['selected'];
                        $suffix = substr(hash('sha256', $source.'|'.$group['code'].'|'.$choice['key']), 0, 16);
                        $sku = $record['sku'].'-V-'.$suffix;

                        if ($repository->findOneByField('sku', $sku)) {
                            throw new RuntimeException('Variant SKU already exists: '.$sku);
                        }

                        $child = $repository->create([
                            'type' => 'simple', 'sku' => $sku,
                            'parent_id' => $fresh->id,
                            'attribute_family_id' => $fresh->attribute_family_id,
                            'supplier_url' => $fresh->supplier_url.'#source-option='.rawurlencode($choice['source_option_code']),
                        ]);

                        $createdIds[] = $child->id;

                        $name = mb_substr($fresh->name.' — '.$choice['value'], 0, 255);
                        $values = [
                            'sku' => $sku,
                            'channel' => $channel->code,
                            'locale' => $locale,
                            'channels' => $channels,
                            'categories' => $categories,
                            'name' => $name,
                            'url_key' => $fresh->url_key.'-variant-'.$suffix,
                            'short_description' => (string) $fresh->short_description,
                            'description' => (string) $fresh->description,
                            'meta_title' => mb_substr($name, 0, 255),
                            'meta_description' => (string) $fresh->meta_description,
                            'meta_keywords' => (string) $fresh->meta_keywords,
                            'price' => $savedPrice,
                            'cost' => $isSelected ? (float) $owned->supplier_cost_usd : null,
                            'weight' => (float) ($fresh->weight ?? 0),
                            'status' => isset($enabledKeys[$choice['key']]) ? 1 : 0,
                            'visible_individually' => 0,
                            'manage_stock' => 1,
                            'guest_checkout' => 1,
                            'inventories' => [$inventorySourceId => 2000],
                            $attribute->code => $optionIds[$choice['key']],
                        ];

                        $child = $repository->update($values, $child->id);
                        $this->attachLocalImage($source, $choice, $child, $name, $locale);
                    }

                    $this->convertParentType($fresh);

                    $this->note($source, 'staged', 'Up to seven single-attribute choices enabled at the original parent selling price; other choices retained disabled. Nonselected supplier costs are unverified.', $fresh->id, count($choices));

                    DB::afterCommit(function () use ($createdIds, $repository, $fresh) {
                        foreach ($createdIds as $id) {
                            try {
                                Event::dispatch('catalog.product.create.after', $repository->find($id));
                                Event::dispatch('catalog.product.update.after', $repository->find($id));
                            } catch (\Throwable $error) {
                                report($error);
                            }
                        }

                        try {
                            Event::dispatch('catalog.product.update.after', $repository->find($fresh->id));
                        } catch (\Throwable $error) {
                            report($error);
                        }
                    });
                });
            } catch (\Throwable $exception) {
                foreach ($createdIds as $childId) {
                    Storage::disk('public')->deleteDirectory('products/'.$childId);
                }

                throw $exception;
            }

            $children = array_merge($children, $createdIds, [$parent->id]);
            $count++;

            if (count($children) >= 100) {
                $this->reindex($children, $repository);
                $children = [];
            }
        }

        if ($children) {
            $this->reindex($children, $repository);
        }

        echo 'ErosAllure repaired '.($count).' configurable parents. Up to seven options per imported attribute enabled, all priced at their parent selling price.'.PHP_EOL;
    }

    /** Change only the physical product type column; reading EAV fields dirties the Product model. */
    protected function convertParentType($product): void
    {
        $updated = DB::table('products')
            ->where('id', $product->id)
            ->where('type', 'simple')
            ->whereNull('parent_id')
            ->update(['type' => 'configurable', 'updated_at' => now()]);

        if ($updated !== 1) {
            throw new RuntimeException('Concurrent product type change detected for '.$product->sku);
        }
    }

    /** Limit direct variation attributes to the audited group types; preserve existing family groups. */
    protected function attribute(string $key, int $familyId, string $locale)
    {
        if (! isset(self::ATTRIBUTES[$key])) {
            throw new RuntimeException('Unexpected archived option group: '.$key);
        }

        [$code, $label] = self::ATTRIBUTES[$key];
        $attributes = app(AttributeRepository::class);
        $attribute = $attributes->findOneByField('code', $code);

        if ($attribute && (! $attribute->is_configurable || $attribute->type !== 'select')) {
            throw new RuntimeException('Existing conflicting configurable attribute: '.$code);
        }

        if (! $attribute) {
            $attribute = $attributes->create([
                'code' => $code, 'admin_name' => $label, 'type' => 'select',
                'is_configurable' => 1, 'is_required' => 0, 'is_user_defined' => 1,
                'is_visible_on_front' => 1, 'is_filterable' => 0,
                'swatch_type' => 'dropdown', 'value_per_locale' => 0,
                'value_per_channel' => 0, 'position' => 20,
                $locale => ['name' => $label],
            ]);
        }

        $group = DB::table('attribute_groups')->where('attribute_family_id', $familyId)
            ->where('code', 'ea_verified_variant_choices')->first();

        if (! $group) {
            $groupId = DB::table('attribute_groups')->insertGetId([
                'attribute_family_id' => $familyId,
                'code' => 'ea_verified_variant_choices',
                'name' => 'Verified supplier options', 'position' => 98, 'column' => 1,
            ]);
        } else {
            $groupId = $group->id;
        }

        if (! DB::table('attribute_group_mappings')->where('attribute_group_id', $groupId)->where('attribute_id', $attribute->id)->exists()) {
            DB::table('attribute_group_mappings')->insert([
                'attribute_group_id' => $groupId,
                'attribute_id' => $attribute->id,
                'position' => (int) DB::table('attribute_group_mappings')->where('attribute_group_id', $groupId)->max('position') + 1,
            ]);
        }

        return $attribute;
    }

    /** Retain the exact source label, including box/model qualifiers that affect price. */
    protected function option($attribute, string $value, string $locale)
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)));
        if ($value === '' || mb_strlen($value) > 120) {
            throw new RuntimeException('Invalid supplier option label.');
        }

        $option = $attribute->options()->where('admin_name', $value)->first();
        if ($option) {
            return $option;
        }

        return app(AttributeOptionRepository::class)->create([
            'attribute_id' => $attribute->id,
            'admin_name' => $value,
            'sort_order' => (int) $attribute->options()->count(),
            $locale => ['label' => $value],
        ]);
    }

    /** Copy only already downloaded, validated local option imagery. */
    protected function attachLocalImage(string $source, array $choice, $child, string $alt, string $locale): void
    {
        $path = $this->variantImagePath($source, $choice['key']);
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return;
        }

        $bytes = $disk->get($path);
        $dimensions = @getimagesizefromstring($bytes);
        if (! $dimensions || $dimensions['mime'] !== 'image/webp' || $dimensions[0] * $dimensions[1] > 20000000) {
            return;
        }

        $dest = 'products/'.$child->id.'/erosallure-variant-'.$choice['key'].'.webp';

        if (! $disk->put($dest, $bytes)) {
            throw new RuntimeException('Cannot save local variant image for '.$child->sku);
        }

        app(ProductImageRepository::class)->create([
            'product_id' => $child->id, 'type' => 'images', 'position' => 1,
            'path' => $dest, $locale => ['alt_text' => $alt],
        ]);
    }

    /** Never silently change type on a product already referenced by a live cart or order. */
    protected function referencedByExistingTransaction(int $id): bool
    {
        foreach (['order_items', 'cart_items'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('product_id', $id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Idempotent repair audit, without overwriting product edits or deleting history. */
    protected function note(string $source, string $state, string $reason, ?int $id = null, int $count = 0): void
    {
        DB::table('ea_catalog_variant_repair')->updateOrInsert(['source_id' => $source], [
            'product_id' => $id,
            'state' => $state,
            'child_count' => $count,
            'note' => $reason,
            'updated_at' => now(),
        ]);
    }

    /** The same index pipeline as the original importer; include the configurable parent. */
    protected function reindex(array $ids, ProductRepository $repository): void
    {
        $ids = array_values(array_unique($ids));

        foreach ($ids as $id) {
            if ($product = $repository->find($id)) {
                app(\Webkul\Product\Helpers\Indexers\Flat::class)->refresh($product);
            }
        }

        (new \Webkul\Product\Jobs\UpdateCreateInventoryIndex($ids))->handle();
        (new \Webkul\Product\Jobs\UpdateCreatePriceIndex($ids))->handle();
    }

    /** Deterministic destination for one source option image. */
    public function variantImagePath(string $source, string $key): string
    {
        if (! preg_match('/^\d{12,25}$/', $source) || ! preg_match('/^[a-f0-9]{16}$/', $key)) {
            throw new RuntimeException('Invalid supplier option/image identifier.');
        }

        return 'erosallure-import/variants/'.$source.'/'.$key.'.webp';
    }
}
