<?php

namespace App\ErosAllure\GoogleShopping;

use Generator;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Contracts\Product;

class CatalogRepository extends Repository
{
    /**
     * Resolve the native product contract.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Load channel products and exact variants in bounded batches.
     */
    public function batches(int $channelId): Generator
    {
        $last = 0;
        $relations = ['attribute_values', 'price_indices', 'inventory_indices', 'images', 'customizable_options', 'categories', 'super_attributes.translations', 'super_attributes.options.translations'];

        do {
            $products = $this->model->whereNull('parent_id')->where('id', '>', $last)
                ->whereHas('channels', fn ($query) => $query->where('channels.id', $channelId))
                ->with(array_merge($relations, array_map(fn ($relation) => 'variants.'.$relation, $relations)))
                ->orderBy('id')->limit(100)->get();

            if ($products->isEmpty()) {
                break;
            }

            $last = $products->last()->id;
            yield $products;
        } while ($products->count() === 100);
    }

    /**
     * Resolve anonymous visitor prices independently of the admin or customer session.
     */
    public function guestGroupId(): int
    {
        return (int) DB::table('customer_groups')->where('code', 'guest')->value('id');
    }
}
