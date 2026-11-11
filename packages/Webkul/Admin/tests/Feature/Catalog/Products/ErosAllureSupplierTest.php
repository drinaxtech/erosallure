<?php

use App\ErosAllure\Delivery;
use App\ErosAllure\SupplierRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Product\Models\Product;

// ==== Private Supplier Links ====

it('saves a supplier URL and exposes it only in the authenticated product list', function () {
    $url = 'https://supplier.example/items/42?color=rose&warehouse=us';
    $product = $this->storeAndUpdateSimpleProduct(['supplier_url' => $url]);

    expect($product->supplier_url)->toBe($url)
        ->and($product->toArray())->not->toHaveKey('supplier_url');

    $this->getJson(route('admin.catalog.products.index', [
        'filters' => ['product_id' => [$product->id]],
    ]), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('records.0.supplier_url', $url);

    $this->get(route('admin.catalog.products.edit', $product->id))
        ->assertOk()->assertSee('name="supplier_url"', false);
});

it('rejects a script URL before the product changes', function () {
    $product = $this->createSimpleProduct();
    $this->loginAsAdmin();

    $this->putJson(route('admin.catalog.products.update', $product->id), [
        'sku' => $product->sku,
        'url_key' => $product->url_key,
        'supplier_url' => 'javascript:alert(1)',
    ])->assertUnprocessable()->assertJsonValidationErrors('supplier_url');

    expect($product->fresh()->supplier_url)->toBeNull();
});

it('retains original supplier snapshots after product changes and deletion', function () {
    $product = $this->createSimpleProduct();
    $product->update(['supplier_url' => 'https://supplier.example/original']);
    $order = $this->createOrder(items: [['product' => $product, 'qty_ordered' => 2]]);
    $sources = app(SupplierRepository::class);
    $sources->snapshot($order);
    $item = $order->items()->first();

    expect($item->supplier_url)->toBe('https://supplier.example/original')
        ->and($item->toArray())->not->toHaveKey('supplier_url');

    $product->fresh()->update(['supplier_url' => 'https://supplier.example/replacement']);
    $product->delete();

    expect($sources->orderSources([$order->id])->get($order->id)->first()->supplier_url)
        ->toBe('https://supplier.example/original');

    $this->loginAsAdmin();
    $this->get(route('admin.sales.orders.view', $order->id))
        ->assertOk()->assertSee('https://supplier.example/original', false);

    $this->getJson(route('admin.sales.orders.index', [
        'filters' => ['increment_id' => [$order->increment_id]],
    ]), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('records.0.supplier_sources.0.supplier_url', 'https://supplier.example/original');
});

it('uses variant links and falls back to the parent without duplicating order rows', function () {
    $parent = Product::factory()->configurable()->create(['supplier_url' => 'https://supplier.example/parent']);
    $variant = Product::factory()->create(['parent_id' => $parent->id, 'supplier_url' => 'https://supplier.example/blue']);
    $other = Product::factory()->create(['parent_id' => $parent->id]);
    $order = $this->createOrder(items: [['product' => $parent]]);
    $parentItem = $order->items()->first();
    $this->createOrderItem($order, ['product' => $variant, 'parent_id' => $parentItem->id]);
    $this->createOrderItem($order, ['product' => $other, 'parent_id' => $parentItem->id]);
    $repository = app(SupplierRepository::class);
    $repository->snapshot($order);
    $sources = $repository->orderSources([$order->id])->get($order->id);

    expect($sources)->toHaveCount(2)
        ->and($sources->pluck('supplier_url')->all())->toBe(['https://supplier.example/blue', 'https://supplier.example/parent']);
});

it('keeps absent and malicious stored sources non-clickable', function () {
    $product = $this->createSimpleProduct();
    DB::table('products')->where('id', $product->id)->update(['supplier_url' => 'javascript:alert(1)']);
    $order = $this->createOrder(items: [['product' => $product]]);
    $repository = app(SupplierRepository::class);
    $repository->snapshot($order);

    expect($repository->productLinks([$product->id])->get($product->id))->toBeNull()
        ->and($repository->orderSources([$order->id])->get($order->id)->first()->supplier_url)->toBeNull();
});

// ==== United States Delivery ====

it('allows US delivery with a different billing country', function () {
    app(Delivery::class)->validate(['shipping_address' => ['country' => 'US'], 'billing_address' => ['country' => 'CA']]);
    expect(true)->toBeTrue();
});

it('rejects delivery outside the United States', function () {
    app(Delivery::class)->validate(['shipping_address' => ['country' => 'CA']]);
})->throws(ValidationException::class);
