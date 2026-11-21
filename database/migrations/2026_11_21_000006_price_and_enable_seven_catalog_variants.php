<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LIMIT = 7;

    /**
     * Match each imported child to its current parent selling price, and expose
     * no more than seven unique options for each verified single-attribute parent.
     * No source links, pictures, categories, stock, descriptions or SKUs change.
     */
    public function up(): void
    {
        foreach (['ea_catalog_variant_repair', 'ea_catalog_migration_items',
            'products', 'attributes', 'product_attribute_values',
            'product_super_attributes', 'product_flat'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing required table '.$table.'; run the original catalog and variant repairs first.');
            }
        }

        $attributes = DB::table('attributes')->whereIn('code', ['price', 'status'])
            ->pluck('id', 'code');

        if (! isset($attributes['price'], $attributes['status'])) {
            throw new RuntimeException('Bagisto price/status EAV attributes were not found.');
        }

        $priceId = (int) $attributes['price'];
        $statusId = (int) $attributes['status'];

        $parentIds = DB::table('ea_catalog_variant_repair as repair')
            ->join('ea_catalog_migration_items as imported', 'imported.product_id', '=', 'repair.product_id')
            ->where('imported.state', 'imported')
            ->whereIn('repair.state', ['staged', 'already_configurable'])
            ->whereNotNull('repair.product_id')
            ->distinct()
            ->orderBy('repair.product_id')
            ->pluck('repair.product_id');

        if ($parentIds->isEmpty()) {
            throw new RuntimeException('No completed ErosAllure variant-repair products found. Do not run this before migration 000004.');
        }

        $updatedParents = 0;
        $enabled = 0;
        $disabled = 0;
        $skips = [];

        foreach ($parentIds as $parentId) {
            $outcome = DB::transaction(function () use ($parentId, $priceId, $statusId): array {
                $parent = DB::table('products')->where('id', $parentId)
                    ->lockForUpdate()->first(['id', 'sku', 'type', 'parent_id']);

                if (! $parent || $parent->type !== 'configurable' || $parent->parent_id !== null) {
                    return ['skip' => 'Parent is no longer an independent configurable product'];
                }

                $superIds = DB::table('product_super_attributes')->where('product_id', $parent->id)
                    ->pluck('attribute_id')->unique()->values();

                // The HTML recovery only verified one-dimensional options.
                // Never manufacture or activate an unverified two-group combination matrix.
                if ($superIds->count() !== 1) {
                    return ['skip' => 'Product has zero or multiple configurable dimensions'];
                }

                $superId = (int) $superIds[0];
                $super = DB::table('attributes')->where('id', $superId)->first(['code', 'type', 'is_configurable']);
                if (! $super || ! str_starts_with((string) $super->code, 'ea_cv_')
                    || $super->type !== 'select' || ! $super->is_configurable) {
                    return ['skip' => 'Configurable attribute is not owned by the verified variant repair'];
                }

                $parentPrices = DB::table('product_attribute_values')
                    ->where('product_id', $parent->id)->where('attribute_id', $priceId)
                    ->whereNotNull('float_value')->pluck('float_value')
                    ->map(fn ($value) => number_format((float) $value, 4, '.', ''))
                    ->unique()->values();

                if ($parentPrices->count() !== 1 || (float) $parentPrices[0] <= 0) {
                    return ['skip' => 'Current parent selling price is missing, zero, or ambiguous'];
                }

                $parentPrice = $parentPrices[0];

                $children = DB::table('products')->where('parent_id', $parent->id)
                    ->orderBy('id')->lockForUpdate()->get(['id', 'sku', 'type']);

                if ($children->isEmpty()) {
                    return ['skip' => 'Configurable parent has no children'];
                }

                // Skip the whole parent if merchant-created children share this product.
                // Never accidentally reprice unrelated or manually edited variants.
                $prefix = $parent->sku.'-V-';
                foreach ($children as $child) {
                    if ($child->type !== 'simple' || ! str_starts_with($child->sku, $prefix)) {
                        return ['skip' => 'A child SKU does not belong to the original automated repair'];
                    }
                }

                $childIds = $children->pluck('id')->all();
                $optionValues = DB::table('product_attribute_values')
                    ->whereIn('product_id', $childIds)->where('attribute_id', $superId)
                    ->whereNotNull('integer_value')->get(['product_id', 'integer_value'])
                    ->groupBy('product_id');

                $statusValues = DB::table('product_attribute_values')
                    ->whereIn('product_id', $childIds)->where('attribute_id', $statusId)
                    ->get(['product_id', 'boolean_value'])->groupBy('product_id');

                $pricedRows = DB::table('product_attribute_values')
                    ->whereIn('product_id', $childIds)->where('attribute_id', $priceId)
                    ->pluck('product_id')->flip();

                $items = [];
                foreach ($children as $child) {
                    $values = $optionValues->get($child->id, collect())
                        ->pluck('integer_value')->unique()->values();
                    if ($values->count() !== 1 || (int) $values[0] <= 0
                        || $statusValues->get($child->id, collect())->isEmpty()
                        || ! $pricedRows->has($child->id)) {
                        return ['skip' => 'One or more children have incomplete Bagisto option/status/price attributes'];
                    }

                    $items[] = [
                        'id' => (int) $child->id,
                        'option' => (int) $values[0],
                        'previously_enabled' => $statusValues->get($child->id)
                            ->contains(fn ($value) => (int) $value->boolean_value === 1),
                    ];
                }

                usort($items, static fn ($a, $b) =>
                    ($b['previously_enabled'] <=> $a['previously_enabled']) ?: ($a['id'] <=> $b['id']));

                $seenOptions = [];
                $activeCount = 0;
                $inactiveCount = 0;

                foreach ($items as $item) {
                    $firstChoice = ! isset($seenOptions[$item['option']]);
                    $seenOptions[$item['option']] = true;
                    $active = $firstChoice && $activeCount < self::LIMIT;

                    DB::table('product_attribute_values')->where('product_id', $item['id'])
                        ->where('attribute_id', $priceId)
                        ->update(['float_value' => $parentPrice]);

                    DB::table('product_attribute_values')->where('product_id', $item['id'])
                        ->where('attribute_id', $statusId)
                        ->update(['boolean_value' => $active ? 1 : 0]);

                    // Keep the admin/storefront flat data in sync until the indexer runs.
                    DB::table('product_flat')->where('product_id', $item['id'])
                        ->update(['price' => $parentPrice, 'status' => $active ? 1 : 0]);

                    $active ? $activeCount++ : $inactiveCount++;
                }

                return ['enabled' => $activeCount, 'disabled' => $inactiveCount];
            }, 3);

            if (isset($outcome['skip'])) {
                $skips[$outcome['skip']] = ($skips[$outcome['skip']] ?? 0) + 1;
                continue;
            }

            $updatedParents++;
            $enabled += $outcome['enabled'];
            $disabled += $outcome['disabled'];

            if ($updatedParents % 25 === 0) {
                echo "ErosAllure variant pricing: processed {$updatedParents} parents...".PHP_EOL;
            }
        }

        echo "ErosAllure variant pricing: {$updatedParents} parents; {$enabled} enabled children; {$disabled} disabled children (7 maximum per single attribute).".PHP_EOL;
        foreach ($skips as $reason => $total) {
            echo "Skipped {$total} parent(s): {$reason}".PHP_EOL;
        }
        echo 'Run php artisan indexer:index --mode=full and php artisan optimize:clear after this migration.'.PHP_EOL;
    }

    /**
     * Intentionally non-destructive: historical child prices and merchant-edited
     * states cannot be reconstructed after further business activity.
     */
    public function down(): void
    {
        // Restore the database backup if an actual rollback of selling prices is required.
    }
};
