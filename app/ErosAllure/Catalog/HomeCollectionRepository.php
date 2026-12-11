<?php

namespace App\ErosAllure\Catalog;

use App\ErosAllure\DiscoveryRepository;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Product\Contracts\Product;
use Webkul\Product\Enums\SearchContextEnum;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Shop\Helpers\CatalogApiCache;
use Webkul\Shop\Http\Resources\ProductCardResource;

class HomeCollectionRepository
{
    /** Resolve the six homepage links against the current channel's visible category tree. */
    public function categories(): array
    {
        $choices = app(CategoryChoices::class);
        $nodes = collect($choices->flatten($choices->tree(core()->getCurrentChannel()->root_category_id)));
        $bySlug = $nodes->keyBy(fn ($node) => basename(parse_url($node['url'], PHP_URL_PATH)));
        $byName = $nodes->keyBy(fn ($node) => Str::slug($node['name']));
        $links = [];

        foreach (trans('erosallure-home.categories') as $slug => $copy) {
            if ($node = $bySlug->get($slug) ?? $byName->get($slug)) {
                $links[$slug] = $copy + ['url' => $node['url']];
            }
        }

        return $links;
    }

    /** Build the section from Bagisto's own collection, storefront prices and approved-review counts. */
    public function section(array $filters): array
    {
        $reviewed = config('erosallure-homepage.products');
        $from = config('erosallure-homepage.verified_sales_from');

        try {
            return app(CatalogApiCache::class)->remember('erosallure-home-collection', [$filters, $reviewed, $from], function () use ($filters, $reviewed, $from) {
                $products = $this->collectionProducts($filters, $reviewed);
                $cards = $products->map(fn ($product) => $this->reviewedCard($product, $reviewed[$product->sku]))->filter();
                $sales = $this->paidUnits($cards->pluck('id'), $from);
                $ranked = $cards->filter(fn ($card) => $sales->has($card['id']))
                    ->sortByDesc(fn ($card) => $sales->get($card['id']));
                $limit = max(1, min(4, (int) ($filters['limit'] ?? 4)));

                return [
                    'title' => trans('erosallure-home.'.($ranked->isEmpty() ? 'featured' : 'bestsellers')),
                    'cards' => ($ranked->isEmpty() ? $cards : $ranked)->take($limit)->values()->all(),
                ];
            });
        } catch (\Exception $exception) {
            report($exception);

            return ['title' => trans('erosallure-home.featured'), 'cards' => []];
        }
    }

    /** Respect the editor's filters and supplement only unrestricted collections with visible reviewed SKUs. */
    private function collectionProducts(array $filters, array $reviewed): Collection
    {
        $channel = core()->getCurrentChannel();
        $repository = app(ProductRepository::class)->setSearchContext(SearchContextEnum::STOREFRONT);
        $products = $repository->getAll(array_merge($filters, [
            'channel_id' => $channel->id,
            'status' => 1,
            'visible_individually' => 1,
        ]))->getCollection()->toBase()->keyBy('sku')->only(array_keys($reviewed));

        $remaining = array_diff_key($reviewed, $products->all());

        if (! $remaining
            || array_diff_key($filters, array_flip(['limit', 'sort']))
        ) {
            return $products;
        }

        $ids = app(DiscoveryRepository::class)->products($channel)->whereIn('sku', array_keys($remaining))->pluck('product_id');

        if ($ids->isEmpty()) {
            return $products;
        }

        $extra = $repository->resetScope()->with(['images', 'attribute_values', 'reviews', 'price_indices', 'inventory_indices'])
            ->findWhereIn('products.id', $ids->all())->keyBy('sku');

        return $products->union(collect($remaining)->intersectByKeys($extra)->map(fn ($copy, $sku) => $extra->get($sku)));
    }

    /** Retain Bagisto's sellability, current price and review data with the reviewed name and matching photo. */
    private function reviewedCard(Product $product, array $copy): ?array
    {
        [$name, $filename] = $copy;
        $path = $product->images->first()?->path;

        if (! $path
            || basename($path) !== $filename
            || ! Storage::exists($path)
        ) {
            return null;
        }

        $card = (new ProductCardResource($product))->resolve();

        if (! $card['is_saleable']
            || blank($card['url_key'])
            || blank($card['base_image']['medium_image_url'] ?? null)
        ) {
            return null;
        }

        $card['name'] = $name;
        $card['home_image_alt'] = trans('erosallure-home.photo', ['name' => $name]);
        $card['base_image']['alt'] = $card['home_image_alt'];

        return $card;
    }

    /** Count paid parent-line units once, net of refunds, after the store's verified test cutoff. */
    private function paidUnits(Collection $ids, ?string $from): Collection
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $from);

        if ($ids->isEmpty()
            || ! $date
            || $date->format('Y-m-d') !== $from
        ) {
            return collect();
        }

        $paid = DB::table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->join('order_items as line', 'line.id', '=', 'ii.order_item_id')
            ->join('orders as o', 'o.id', '=', 'line.order_id')
            ->where('i.state', Invoice::STATUS_PAID)
            ->where('o.channel_id', core()->getCurrentChannel()->id)
            ->where('o.created_at', '>=', $from)
            ->whereNotIn('o.status', [Order::STATUS_CANCELED, Order::STATUS_CLOSED])
            ->whereNull('line.parent_id')
            ->whereIn('line.product_id', $ids)
            ->groupBy('line.id', 'line.product_id', 'line.qty_refunded')
            ->select('line.product_id', 'line.qty_refunded')
            ->selectRaw('SUM('.DB::getQueryGrammar()->wrap('ii.qty').') as paid_qty');

        return DB::query()->fromSub($paid, 'paid_lines')->select('product_id')
            ->selectRaw('SUM(paid_qty - COALESCE(qty_refunded, 0)) as units')
            ->whereRaw('paid_qty > COALESCE(qty_refunded, 0)')
            ->groupBy('product_id')
            ->pluck('units', 'product_id');
    }
}
