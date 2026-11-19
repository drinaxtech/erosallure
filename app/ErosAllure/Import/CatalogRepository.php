<?php

namespace App\ErosAllure\Import;

use App\ErosAllure\GoogleShopping\ProductDataRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Eloquent\Repository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Contracts\Product;
use Webkul\Product\Helpers\Indexers\Flat;
use Webkul\Product\Jobs\UpdateCreateInventoryIndex;
use Webkul\Product\Jobs\UpdateCreatePriceIndex;
use Webkul\Product\Repositories\ProductImageRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Repositories\ProductReviewRepository;

class CatalogRepository extends Repository
{
    /**
     * Resolve the installed catalog contract.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Create exact supplier combinations using Bagisto repositories inside the draft transaction.
     */
    public function import(array $data, array $media): int
    {
        $prices = app(Payload::class)->ready($data);
        $channel = app(ChannelRepository::class)->with(['locales', 'inventory_sources'])->findOrFail($data['channel_id']);

        if (
            ! $channel->locales->contains('code', $data['locale'])
            || ! $channel->inventory_sources->contains('id', $data['inventory_source_id'])
            || ! $channel->inventory_sources->firstWhere('id', $data['inventory_source_id'])->status
        ) {
            throw ValidationException::withMessages(['channel_id' => trans('erosallure-import.channel-mismatch')]);
        }

        $skus = array_merge([$data['sku']], array_column($data['variants'], 'sku'));

        if ($this->model->whereIn('sku', $skus)->exists()) {
            throw ValidationException::withMessages(['sku' => trans('erosallure-import.sku-conflict')]);
        }

        [$family, $attributes, $optionIds] = $this->family($data);
        $repository = app(ProductRepository::class);
        $values = [
            'channel' => $channel->code, 'locale' => $data['locale'], 'channels' => [$channel->id],
            'categories' => $data['categories'], 'name' => $data['name'], 'description' => $data['description'],
            'short_description' => $data['short_description'], 'meta_title' => $data['meta_title'] ?: $data['name'],
            'meta_keywords' => $data['meta_keywords'], 'meta_description' => $data['meta_description'] ?: mb_substr(strip_tags($data['short_description']), 0, 160),
            'status' => (int) $data['publish'], 'visible_individually' => 1, 'guest_checkout' => 1, 'manage_stock' => 1,
            'weight' => $data['weight'], 'price' => $prices[0], 'cost' => ($data['cost'] ?? 0) * $data['rate'],
            'inventories' => [$data['inventory_source_id'] => $data['quantity'] ?? 0],
        ];

        foreach ($family->custom_attributes as $attribute) {
            if (
                $attribute->is_required
                && ! in_array($attribute->code, ['sku', 'url_key'], true)
                && ! array_key_exists($attribute->code, $values)
            ) {
                throw ValidationException::withMessages(['attribute_family_id' => trans('erosallure-import.family-required', ['attribute' => $attribute->admin_name])]);
            }
        }

        Event::dispatch('catalog.product.create.before');
        $product = $repository->create([
            'type' => $data['options'] ? 'configurable' : 'simple', 'sku' => $data['sku'],
            'attribute_family_id' => $family->id, 'supplier_url' => $data['source_url'],
        ]);
        $directories = ['products/'.$product->id];

        try {
            $localUrls = [];
            $descriptionImages = array_merge(app(Content::class)->images($data['description']), app(Content::class)->images($data['short_description']));

            foreach ($media as $url => $item) {
                $bytes = Storage::disk('local')->get($item['path']);

                if (in_array($url, $data['images'], true)) {
                    $path = 'products/'.$product->id.'/aliexpress-'.hash('sha256', $url).'.webp';

                    if (! Storage::put($path, $bytes)) {
                        throw new \RuntimeException(trans('erosallure-import.image-failed'));
                    }
                }

                if (in_array($url, $descriptionImages, true)) {
                    $path = 'products/'.$product->id.'/aliexpress-content/'.hash('sha256', $url).'.webp';

                    if (! Storage::put($path, $bytes)) {
                        throw new \RuntimeException(trans('erosallure-import.image-failed'));
                    }

                    $localUrls[$url] = Storage::url($path);
                }
            }

            $values['description'] = app(Content::class)->localize($data['description'], $localUrls);
            $values['short_description'] = app(Content::class)->localize($data['short_description'], $localUrls);
            $values['sku'] = $data['sku'];
            $values['url_key'] = Str::slug(mb_substr($data['name'], 0, 100)).'-ae-'.$data['source_id'].'-'.$product->id;
            $product = $repository->update($values, $product->id);
            app(ProductDataRepository::class)->save($product->id, array_intersect_key($data, array_flip(['gtin', 'brand', 'mpn', 'ai_description', 'ai_title'])));
            $product->super_attributes()->sync(array_values($attributes));
            $this->images($product, $data['images'], $media, $data, $product->id);
            $ids = [];

            foreach ($data['variants'] as $index => $variant) {
                $source = $data['source_url'].($variant['source_id'] ? '?sku_id='.rawurlencode($variant['source_id']) : '');
                $child = $repository->create([
                    'type' => 'simple', 'sku' => $variant['sku'], 'parent_id' => $product->id,
                    'attribute_family_id' => $family->id, 'supplier_url' => $source,
                ]);
                $directories[] = 'products/'.$child->id;
                $childValues = array_replace($values, [
                    'sku' => $variant['sku'], 'url_key' => $values['url_key'].'-'.($index + 1),
                    'name' => mb_substr($data['name'].' / '.implode(' / ', $variant['attributes']), 0, 255),
                    'visible_individually' => 0, 'price' => $prices[$index], 'cost' => $variant['cost'] * $data['rate'],
                    'weight' => $variant['weight'], 'inventories' => [$data['inventory_source_id'] => $variant['quantity']],
                ]);

                foreach ($variant['attributes'] as $name => $value) {
                    $childValues['ea_ae_'.substr(hash('sha256', $name), 0, 20)] = $optionIds[$name][$value];
                }

                $child = $repository->update($childValues, $child->id);
                app(ProductDataRepository::class)->save($child->id, [
                    'gtin' => $variant['gtin'] ?? '', 'brand' => $variant['brand'] ?? $data['brand'] ?? '', 'mpn' => $variant['mpn'] ?? '',
                    'ai_description' => $data['ai_description'] ?? false, 'ai_title' => $data['ai_title'] ?? false,
                ]);
                $this->images($child, empty($variant['image']) ? [] : [$variant['image']], $media, $data, $product->id);
                $ids[] = $child->id;
            }

            foreach ($data['reviews'] as $review) {
                app(ProductReviewRepository::class)->create([
                    'product_id' => $product->id, 'customer_id' => null, 'status' => 'approved',
                    'name' => strip_tags($review['name']), 'rating' => $review['rating'],
                    'title' => 'AliExpress: '.mb_substr(strip_tags($review['title'] ?? 'Imported review'), 0, 160),
                    'comment' => strip_tags($review['comment'])."\n\nSource: AliExpress. Imported supplier review; not an ErosAllure purchase.",
                ]);
            }

            $ids[] = $product->id;

            foreach ($ids as $id) {
                app(Flat::class)->refresh($repository->find($id));
            }

            (new UpdateCreateInventoryIndex($ids))->handle();
            (new UpdateCreatePriceIndex($ids))->handle();
            DB::afterCommit(function () use ($ids, $repository) {
                foreach ($ids as $id) {
                    $product = $repository->find($id);
                    try {
                        Event::dispatch('catalog.product.create.after', $product);
                        Event::dispatch('catalog.product.update.after', $product);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            });
        } catch (\Throwable $exception) {
            foreach ($directories as $directory) {
                Storage::deleteDirectory($directory);
            }

            throw $exception;
        }

        return $product->id;
    }

    /**
     * Resolve reusable import attributes and an isolated family without altering existing product families.
     */
    protected function family(array $data): array
    {
        $families = app(AttributeFamilyRepository::class);
        $base = $families->with(['attribute_groups.custom_attributes'])->findOrFail($data['attribute_family_id']);
        $names = $data['options'];
        sort($names);
        $code = 'ea_ae_'.$base->id.'_'.substr(hash('sha256', json_encode($names)), 0, 16);
        $family = $families->findOneByField('code', $code);
        $attributes = [];
        $options = [];

        foreach ($data['options'] as $name) {
            $attributeCode = 'ea_ae_'.substr(hash('sha256', $name), 0, 20);
            $attribute = app(AttributeRepository::class)->findOneByField('code', $attributeCode);

            if (! $attribute) {
                $attribute = app(AttributeRepository::class)->create([
                    'code' => $attributeCode, 'admin_name' => $name, 'type' => 'select', 'is_configurable' => 1,
                    'is_required' => 0, 'is_user_defined' => 1, 'is_visible_on_front' => 0, 'position' => count($attributes) + 1,
                    'swatch_type' => 'dropdown', 'value_per_locale' => 0, 'value_per_channel' => 0,
                    $data['locale'] => ['name' => $name],
                ]);
            }

            $attributes[$name] = $attribute->id;
            $existing = $attribute->options()->get()->keyBy('admin_name');

            foreach ($data['variants'] as $variant) {
                $label = $variant['attributes'][$name];

                if (isset($options[$name][$label])) {
                    continue;
                }

                $option = $existing->get($label) ?? app(AttributeOptionRepository::class)->create([
                    'attribute_id' => $attribute->id, 'admin_name' => $label, 'sort_order' => count($options[$name] ?? []),
                    $data['locale'] => ['label' => $label],
                ]);
                $options[$name][$label] = $option->id;
            }
        }

        if (! $family) {
            $groups = $base->attribute_groups->map(fn ($group) => [
                'code' => $group->code, 'name' => $group->name, 'position' => $group->position, 'column' => $group->column,
                'custom_attributes' => $group->custom_attributes->map(fn ($attribute) => ['id' => $attribute->id])->all(),
            ])->all();
            $groups[] = [
                'code' => 'ea_import_options', 'name' => 'AliExpress options', 'position' => 99, 'column' => 1,
                'custom_attributes' => array_map(fn ($id) => ['id' => $id], array_values($attributes)),
            ];
            $family = $families->create(['code' => $code, 'name' => 'AliExpress / '.($names ? implode(', ', $names) : 'Simple'), 'attribute_groups' => $groups]);
        }

        return [$family->fresh(), $attributes, $options];
    }

    /**
     * Attach local images with meaningful localized alt text.
     */
    protected function images($product, array $urls, array $media, array $data, int $parentId): void
    {
        foreach ($urls as $position => $url) {
            if (! isset($media[$url])) {
                continue;
            }

            $path = 'products/'.$parentId.'/aliexpress-'.hash('sha256', $url).'.webp';
            if ($product->id !== $parentId) {
                $path = 'products/'.$product->id.'/aliexpress-'.hash('sha256', $url).'.webp';
                if (! Storage::put($path, Storage::disk('local')->get($media[$url]['path']))) {
                    throw new \RuntimeException(trans('erosallure-import.image-failed'));
                }
            }

            app(ProductImageRepository::class)->create([
                'type' => 'images', 'path' => $path, 'product_id' => $product->id, 'position' => $position + 1,
                $data['locale'] => ['alt_text' => $data['name']],
            ]);
        }
    }
}
