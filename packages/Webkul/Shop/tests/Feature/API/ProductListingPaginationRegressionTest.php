<?php

use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryTranslation;
use Webkul\Product\Models\Product;
use Webkul\Shop\Helpers\CatalogApiCache;

use function Pest\Laravel\getJson;

it('keeps tied products unique and preserves the category and sort across pages', function () {
    $category = Category::factory()->has(CategoryTranslation::factory(), 'translations')->create();
    $limit = product_toolbar()->getDefaultLimit();
    $ids = [];

    for ($i = 0; $i < $limit + 2; $i++) {
        $product = $this->createSimpleProduct();
        $product->categories()->sync([$category->id]);
        $ids[] = $product->id;
    }

    Product::query()->whereIn('id', $ids)->update(['created_at' => now()]);
    app(CatalogApiCache::class)->flush();

    $params = ['category_id' => $category->id, 'sort' => 'created_at-desc', 'limit' => $limit];
    $first = getJson(route('shop.api.products.index', $params))->assertOk()->json();

    expect($first['meta']['total'])->toBe(count($ids))
        ->and(count($first['data']))->toBe($limit);

    parse_str(parse_url($first['links']['next'], PHP_URL_QUERY), $nextParams);
    expect((int) $nextParams['category_id'])->toBe($category->id)
        ->and($nextParams['sort'])->toBe('created_at-desc')
        ->and((int) $nextParams['limit'])->toBe($limit)
        ->and((int) $nextParams['page'])->toBe(2);

    $second = getJson($first['links']['next'])->assertOk()->json();
    $actual = collect(array_merge($first['data'], $second['data']))->pluck('id')->all();
    rsort($ids, SORT_NUMERIC);

    expect($actual)->toBe($ids)
        ->and(count(array_unique($actual)))->toBe(count($actual))
        ->and($second['links']['next'])->toBeNull();
});

it('returns one product when multiple matching category associations join the same ID', function () {
    $categories = Category::factory()->count(2)->has(CategoryTranslation::factory(), 'translations')->create();
    $product = $this->createSimpleProduct();
    $product->categories()->sync($categories->pluck('id')->all());
    app(CatalogApiCache::class)->flush();

    getJson(route('shop.api.products.index', [
        'category_id' => $categories->pluck('id')->implode(','),
        'sort' => 'created_at-desc',
    ]))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $product->id)
        ->assertJsonPath('meta.total', 1);
});
