<?php

use App\ErosAllure\Catalog\HomeCollectionRepository;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Storage;
use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryTranslation;
use Webkul\Product\Models\ProductImage;
use Webkul\Product\Models\ProductReview;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\InvoiceItem;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderItem;
use Webkul\Shop\Helpers\CatalogApiCache;

use function Pest\Laravel\get;

it('publishes the category and product links before hydration using actual prices and approved reviews', function () {
    Storage::fake();
    $product = $this->createSimpleProduct(['price' => ['float_value' => 37]]);
    $path = 'products/'.$product->id.'/front.webp';
    Storage::put($path, file_get_contents(public_path('storage/themes/default/sections/1/erosallure-intimacy.svg')));
    ProductImage::create(['product_id' => $product->id, 'type' => 'images', 'position' => 1, 'path' => $path]);
    config(['erosallure-homepage.products' => [$product->sku => ['Reviewed catalog item', 'front.webp']]]);

    $html = get(route('shop.home.index'))->assertOk()->getContent();
    $page = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    $card = $page->querySelector('.ea-home-product');

    expect($page->querySelectorAll('.ea-home-categories a')->length)->toBe(6)
        ->and($page->querySelectorAll('.ea-footer-categories a')->length)->toBe(6)
        ->and($page->querySelectorAll('h1')->length)->toBe(1)
        ->and($page->querySelectorAll('.ea-faq details')->length)->toBe(4)
        ->and($page->querySelector('#ea-home-products')->textContent)->toBe('Featured products')
        ->and($card->getAttribute('href'))->toBe(route('shop.product_or_category.index', $product->url_key))
        ->and($card->querySelector('img')->getAttribute('alt'))->toBe('Reviewed catalog item product photo')
        ->and($card->textContent)->toContain('Reviewed catalog item', '37.00')
        ->and($card->querySelector('small'))->toBeNull();

    ProductReview::factory()->create(['product_id' => $product->id, 'status' => 'approved', 'rating' => 4]);
    ProductReview::factory()->create(['product_id' => $product->id, 'status' => 'pending', 'rating' => 1]);
    app(CatalogApiCache::class)->flush();
    $section = app(HomeCollectionRepository::class)->section(['sort' => 'created_at-desc']);
    $rendered = view('shop::home.sections.collection', ['collection' => $section, 'filters' => []])->render();
    expect($rendered)->toContain('4.0 out of 5 · 1 review');

    $category = Category::factory()->has(CategoryTranslation::factory(), 'translations')->create();
    $product->categories()->sync([$category->id]);
    $repository = app(HomeCollectionRepository::class);
    expect(array_column($repository->section(['category_id' => $category->id])['cards'], 'id'))->toBe([$product->id]);
    $otherCategory = Category::factory()->has(CategoryTranslation::factory(), 'translations')->create();
    expect($repository->section(['category_id' => $otherCategory->id])['cards'])->toBeEmpty();

    config(['erosallure-homepage.products' => [$product->sku => ['Reviewed catalog item', 'old-photo.webp']]]);
    expect(app(HomeCollectionRepository::class)->section([])['cards'])->toBeEmpty();

    $guide = HTMLDocument::createFromString(get(route('shop.erosallure.find_your_fit'))->assertOk()->getContent(), LIBXML_NOERROR, 'UTF-8');
    expect($guide->querySelector('meta[name="robots"]')->getAttribute('content'))->toBe('noindex,follow');
});

it('counts only eligible paid units once after the verified sales cutoff', function () {
    Storage::fake();
    Storage::put('products/front.webp', file_get_contents(public_path('storage/themes/default/sections/1/erosallure-intimacy.svg')));
    $product = $this->createSimpleProduct();
    ProductImage::create(['product_id' => $product->id, 'type' => 'images', 'position' => 1, 'path' => 'products/front.webp']);
    config(['erosallure-homepage.products' => [$product->sku => ['Reviewed catalog item', 'front.webp']]]);

    $order = Order::factory()->create(['channel_id' => core()->getCurrentChannel()->id, 'status' => Order::STATUS_PROCESSING, 'created_at' => now()->subDays(2)]);
    $line = OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty_ordered' => 4, 'qty_refunded' => 1]);
    $invoice = Invoice::factory()->create(['order_id' => $order->id, 'state' => Invoice::STATUS_PENDING]);
    InvoiceItem::factory()->create(['invoice_id' => $invoice->id, 'order_item_id' => $line->id, 'qty' => 2]);

    $repository = app(HomeCollectionRepository::class);
    $collection = function () use ($repository) {
        app(CatalogApiCache::class)->flush();

        return $repository->section([]);
    };

    expect($collection()['title'])->toBe('Featured products');
    config(['erosallure-homepage.verified_sales_from' => now()->subDays(4)->format('Y-m-d')]);
    expect($collection()['title'])->toBe('Featured products');
    $invoice->forceFill(['state' => Invoice::STATUS_PAID])->save();
    expect($collection()['title'])->toBe('Bestsellers in this collection');
    config(['erosallure-homepage.verified_sales_from' => now()->format('Y-m-d')]);
    expect($collection()['title'])->toBe('Featured products');
    config(['erosallure-homepage.verified_sales_from' => now()->subDays(4)->format('Y-m-d')]);
    $line->forceFill(['qty_refunded' => 2])->save();
    expect($collection()['title'])->toBe('Featured products');
});
