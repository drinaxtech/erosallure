<?php

namespace App\ErosAllure\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Webkul\Category\Repositories\CategoryRepository;

class CategoryChoices
{
    private array $trees = [];

    /**
     * Build the visible, localized tree once per channel per request, including existing categories.
     */
    public function tree(?int $rootId): array
    {
        $key = $rootId.'|'.app()->getLocale();

        if (isset($this->trees[$key])) {
            return $this->trees[$key];
        }

        $departments = $rootId && Schema::hasTable('ea_catalog_nodes') ? DB::table('ea_catalog_nodes')
            ->where('root_id', $rootId)->where('department', true)->pluck('category_id')->flip()->all() : [];

        $locales = [app()->getLocale(), core()->getDefaultLocaleCodeFromDefaultChannel()];
        $walk = function ($items, string $path = '', bool $managed = false) use (&$walk, $departments, $locales) {
            $nodes = [];

            foreach ($items as $category) {
                $inDepartment = $managed || isset($departments[$category->id]);
                $translations = $category->translations->filter(fn ($row) => filled($row->name) && filled($row->slug))->keyBy('locale');
                $translation = $translations->get($locales[0]) ?? $translations->get($locales[1]) ?? $translations->first();
                if (! $translation) {
                    $nodes = array_merge($nodes, $walk($category->children, $path, $inDepartment));

                    continue;
                }

                $name = $translation->name;
                $label = $path === '' ? $name : $path.' › '.$name;
                $nodes[] = [
                    'id' => $category->id, 'name' => $name, 'path' => $label, 'url' => url($translation->slug),
                    'managed' => $inDepartment, 'selectable' => ! $inDepartment || $category->isLeaf(),
                    'children' => $walk($category->children, $label, $inDepartment),
                ];
            }

            return $nodes;
        };

        return $this->trees[$key] = $walk(app(CategoryRepository::class)->getVisibleCategoryTree($rootId));
    }

    /** Index the visible tree by category ID, preserving its merchandising order. */
    public function flatten(array $nodes): array
    {
        $rows = [];

        foreach ($nodes as $node) {
            $rows[$node['id']] = $node;
            $rows += $this->flatten($node['children']);
        }

        return $rows;
    }

    /** Return the parent itself and its visible descendants for a department listing. */
    public function listingIds(mixed $id): array
    {
        if (! is_scalar($id) || ! ctype_digit((string) $id) || ! ($root = core()->getCurrentChannel()?->root_category_id)) {
            return [];
        }

        $node = $this->flatten($this->tree($root))[(int) $id] ?? null;

        return $node && $node['managed'] && $node['children'] ? array_keys($this->flatten([$node])) : [];
    }

    /** Accept leaves, keep legacy direct assignments editable and protect other channel trees. */
    public function validateSelection(array $ids, ?int $rootId, array $existing = [], bool $channelOnly = false): void
    {
        $rows = $this->flatten($this->tree($rootId));

        $managedRoot = collect($rows)->contains('managed', true);
        foreach ($ids as $id) {
            if (in_array((int) $id, $existing, true)) {
                continue;
            }
            $node = $rows[(int) $id] ?? null;

            if ((! $node && $channelOnly && (int) $id !== $rootId) || ($managedRoot && (int) $id === $rootId)
                || ($node && ! $node['selectable'])) {
                throw ValidationException::withMessages(['categories' => trans('erosallure-catalog.choose-leaf')]);
            }
        }
    }
}
