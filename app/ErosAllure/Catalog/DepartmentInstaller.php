<?php

namespace App\ErosAllure\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Webkul\Category\Models\Category;
use Webkul\Shop\Helpers\CatalogApiCache;

class DepartmentInstaller
{
    /**
     * Seed only the default storefront's root, using Bagisto's nested-set model.
     */
    public function install(): void
    {
        if (! Schema::hasTable('ea_catalog_nodes')) {
            return;
        }

        $channel = DB::table('channels')->where('code', 'default')->first() ?? DB::table('channels')->orderBy('id')->first();

        if (! $channel?->root_category_id) {
            return;
        }

        $locales = DB::table('locales')->join('channel_locales', 'locales.id', '=', 'channel_locales.locale_id')
            ->where('channel_locales.channel_id', $channel->id)->pluck('locales.id', 'locales.code')->all();

        if (! $locales) {
            return;
        }

        DB::transaction(function () use ($channel, $locales) {
            $root = Category::lockForUpdate()->findOrFail($channel->root_category_id);
            $filterable = DB::table('attributes')->where('is_filterable', true)
                ->whereIn('code', ['price', 'color', 'size', 'material'])->pluck('id', 'code');
            $position = 0;

            foreach (require database_path('data/erosallure-categories.php') as $name => $group) {
                $filters = $name === 'Lubricants & Care' ? $filterable->only(['price']) : $filterable;
                $department = $this->node($root, $root->id, $name, ++$position, $group['intro'], $locales, $filters->values()->all(), true);
                $childPosition = 0;

                foreach ($group['children'] as $label => $intro) {
                    $this->node($department, $root->id, $label, ++$childPosition, $intro, $locales, $filters->values()->all(), false);
                }
            }
        });

        app(CatalogApiCache::class)->flush();
    }

    /**
     * Adopt matching siblings and choose an unused public slug for newly created categories.
     */
    private function node(Category $parent, int $rootId, string $name, int $position, string $intro, array $locales, array $filters, bool $department): Category
    {
        $code = Str::slug($name);
        $known = DB::table('ea_catalog_nodes')->where(['root_id' => $rootId, 'code' => $code])->first();

        if ($known && $category = Category::find($known->category_id)) {
            return $category;
        }

        $category = Category::where('parent_id', $parent->id)->whereHas('translations', fn ($q) => $q->whereIn('locale', array_keys($locales))
            ->where(fn ($q) => $q->where('name', $name)->orWhere('slug', $code)))->first();
        $created = ! $category;

        if ($created) {
            $slug = $code;
            $suffix = 0;

            while (DB::table('category_translations')->where('slug', $slug)->exists()
                || DB::table('product_flat')->where('url_key', $slug)->exists()
                || DB::table('url_rewrites')->where('request_path', $slug)->exists()
                || DB::table('product_attribute_values')->join('attributes', 'attributes.id', '=', 'product_attribute_values.attribute_id')
                    ->where('attributes.code', 'url_key')->where('text_value', $slug)->exists()) {
                $slug = 'ea-'.$code.($suffix ? '-'.$suffix : '');
                $suffix++;
            }

            $category = new Category(['position' => $position, 'status' => true, 'display_mode' => 'products_only']);
            $category->appendToNode($parent->fresh())->save();
            $category->filterableAttributes()->sync($filters);

            foreach ($locales as $locale => $localeId) {
                $translation = $category->translations()->make([
                    'locale_id' => $localeId, 'name' => $name, 'slug' => $slug,
                    'description' => $intro, 'meta_title' => $name.' | ErosAllure', 'meta_description' => $intro,
                ]);
                $translation->locale = $locale;
                $translation->save();
            }
        }

        DB::table('ea_catalog_nodes')->updateOrInsert(['root_id' => $rootId, 'code' => $code], [
            'category_id' => $category->id, 'department' => $department, 'created_hash' => $created ? $this->fingerprint($category->fresh()) : null,
        ]);

        return $category;
    }

    /**
     * Remove only untouched, empty categories created here, starting with the leaves.
     */
    public function rollback(): void
    {
        DB::transaction(function () {
            $protected = DB::table('channels')->whereNotNull('root_category_id')->pluck('root_category_id')->flip()->all();
            $profile = json_decode(DB::table('ea_google_settings')->where('key', 'profile')->value('value') ?? '{}', true);
            $protected += array_filter($profile['category_map'] ?? []);
            foreach (DB::table('ea_aliexpress_imports')->select('id', 'payload')->lazyById(50) as $draft) {
                $categories = json_decode($draft->payload, true)['categories'] ?? [];
                $protected += array_flip($categories);
            }

            $nodes = DB::table('ea_catalog_nodes')->join('categories', 'categories.id', '=', 'ea_catalog_nodes.category_id')
                ->whereNotNull('created_hash')->orderByDesc('categories._lft')->get(['category_id', 'created_hash']);

            foreach ($nodes as $node) {
                $category = Category::lockForUpdate()->find($node->category_id);

                if ($category && ! isset($protected[$category->id]) && $category->isLeaf() && ! $category->products()->exists()
                    && $this->fingerprint($category) === $node->created_hash) {
                    $category->delete();
                }
            }
        });

        app(CatalogApiCache::class)->flush();
    }

    /**
     * Exclude nested-set coordinates, which legitimately change as siblings are inserted.
     */
    private function fingerprint(Category $category): string
    {
        return hash('sha256', json_encode([
            DB::table('category_filterable_attributes')->where('category_id', $category->id)->orderBy('attribute_id')->pluck('attribute_id'),
            $category->only(['parent_id', 'position', 'status', 'display_mode', 'logo_path', 'banner_path', 'additional']),
            $category->translations->sortBy('locale')->values()->map(fn ($row) => $row->only(array_merge(['locale'], $category->translatedAttributes))),
        ], JSON_THROW_ON_ERROR));
    }
}
