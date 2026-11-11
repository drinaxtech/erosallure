<?php

namespace App\ErosAllure;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Eloquent\Repository;
use Webkul\Sales\Contracts\OrderItem;

class SupplierRepository extends Repository
{
    /**
     * Resolve the existing Bagisto order item contract.
     */
    public function model(): string
    {
        return OrderItem::class;
    }

    /**
     * Fetch private product links in one query for the visible admin page.
     */
    public function productLinks(array $ids): Collection
    {
        return DB::table('products')->whereIn('id', $ids)->pluck('supplier_url', 'id')
            ->map(fn ($url) => SupplierUrl::normalize($url));
    }

    /**
     * Save links only for remaining variants without interfering with variant creation or deletion.
     */
    public function saveVariantLinks($product): void
    {
        if (
            ! request()->routeIs('admin.catalog.products.update')
            || ! request()->has('supplier_variants')
        ) {
            return;
        }

        foreach ((array) request('supplier_variants', []) as $id => $url) {
            DB::table('products')->where('parent_id', $product->id)->where('id', $id)
                ->update(['supplier_url' => SupplierUrl::normalize($url)]);
        }
    }

    /**
     * Snapshot each ordered product and variant source within Bagisto's order transaction.
     */
    public function snapshot($order): void
    {
        $items = DB::table('order_items')->where('order_id', $order->id)->get();
        $products = DB::table('products')->whereIn('id', $items->pluck('product_id')->filter())->get()->keyBy('id');
        $parents = $this->productLinks($products->pluck('parent_id')->filter()->unique()->all());

        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $url = SupplierUrl::normalize($product?->supplier_url) ?? $parents->get($product?->parent_id);

            DB::table('order_items')->where('id', $item->id)->update(['supplier_url' => $url]);
        }
    }

    /**
     * Return leaf order items, retaining the original source after product deletion or edits.
     */
    public function orderSources(array $ids): Collection
    {
        $items = DB::table('order_items')->whereIn('order_id', $ids)
            ->get(['id', 'order_id', 'parent_id', 'sku', 'name', 'qty_ordered', 'supplier_url']);
        $parentIds = $items->pluck('parent_id')->filter()->all();

        return $items->reject(fn ($item) => in_array($item->id, $parentIds))
            ->map(function ($item) {
                $item->supplier_url = SupplierUrl::normalize($item->supplier_url);

                return $item;
            })->groupBy('order_id');
    }
}
