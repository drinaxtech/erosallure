<?php

use App\ErosAllure\ProductOfferPolicy;
use App\ErosAllure\ProductSEO;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\CMS\Models\Page;
use Webkul\Product\Models\ProductReview;
use Webkul\Product\Repositories\ProductAttributeValueRepository;

use function Pest\Laravel\get;

// ============================================================================
// Category Introductions and Buying Guides
// ============================================================================

it('renders six distinct category introductions and keeps the related collection available before publication', function () {
    $articles = trans('erosallure-guides.categories');
    $cards = trans('erosallure-guides.cards');
    $visible = collect($cards)->map(fn ($card) => ['url' => url($card['category'])])->values()->all();

    expect($articles)->toHaveCount(6)
        ->and(array_unique(array_column($articles, 'lead')))->toHaveCount(6)
        ->and($cards)->toHaveCount(4);

    foreach ($articles as $slug => $intro) {
        $content = get(route('shop.product_or_category.index', $slug))->assertOk()->getContent();
        $page = HTMLDocument::createFromString($content, LIBXML_NOERROR, 'UTF-8');
        $section = $page->querySelector('.ea-category-intro');
        $words = preg_split('/\s+/u', $intro['lead'].' '.$intro['detail']);

        expect(count($words))->toBeBetween(100, 150)
            ->and($section->textContent)->toContain($intro['lead'], $intro['detail'])
            ->and($page->querySelectorAll('h1')->length)->toBe(1)
            ->and($section->querySelector('.ea-buying-guide > a')->getAttribute('href'))->toBe(url($cards[$intro['guide']]['category']));
    }

    $intro = $articles['vibrators'];
    $intro['guide'] = 'guide-'.fake()->uuid();
    $cards[$intro['guide']] = $cards['how-to-choose-a-vibrator'];
    app('translator')->addLines(['erosallure-guides.cards.'.$intro['guide'] => $cards[$intro['guide']]], app()->getLocale());

    $render = fn () => view('erosallure.storefront.category-intro', [
        'intro' => $intro, 'visibleCategories' => $visible,
    ])->render();
    $url = route('shop.cms.page', $intro['guide']);
    $guide = Page::factory()->create();
    $guide->translations()->create([
        'locale' => app()->getLocale(), 'url_key' => $intro['guide'], 'page_title' => 'Guide', 'html_content' => '<p>Published guide</p>',
    ]);

    expect($render())->not->toContain($url);
    $guide->channels()->sync([core()->getCurrentChannel()->id]);
    expect($render())->toContain($url);
    get(route('shop.product_or_category.index', ['vibrators', 'page' => 2]))->assertDontSee('class="container ea-category-intro"', false);
});

// ============================================================================
// Product Structured Data
// ============================================================================

it('renders one script with the reviewed product, current offer, adult designation and approved ratings', function () {
    Storage::fake();
    $this->setConfig([
        'catalog.rich_snippets.products.enable' => 1,
        'catalog.rich_snippets.products.show_sku' => 1,
        'catalog.rich_snippets.products.show_images' => 1,
        'catalog.rich_snippets.products.show_ratings' => 1,
        'catalog.rich_snippets.products.show_offers' => 1,
        'sales.carriers.free.active' => 1,
    ]);
    $product = $this->createSimpleProduct(['price' => ['float_value' => 37.25]]);
    $this->setProductStock($product, 3);
    $path = 'products/'.$product->id.'/photo.png';
    Storage::put($path, file_get_contents(public_path('erosallure/brand/social-card.png')));
    $product->images()->create(['type' => 'images', 'position' => 1, 'path' => $path]);
    ProductReview::factory()->create(['product_id' => $product->id, 'status' => 'approved', 'rating' => 4]);
    ProductReview::factory()->create(['product_id' => $product->id, 'status' => 'pending', 'rating' => 1]);

    $copy = [
        'url_key' => $product->url_key, 'name' => 'Travel mask & case', 'description' => 'Details </script><script>test</script>',
    ];
    config([
        'erosallure-product-seo.products' => [$product->sku => $copy],
        'erosallure-product-seo.terms' => ['handling_min' => '0', 'handling_max' => '1', 'transit_min' => '3', 'transit_max' => '7', 'return_days' => '14'],
    ]);

    $url = route('shop.product_or_category.index', $product->url_key);
    $html = get($url)->assertOk()->getContent();
    $page = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    $scripts = $page->querySelectorAll('script[type="application/ld+json"]');

    expect($scripts->length)->toBe(1)
        ->and($html)->not->toContain('<script>test</script>')
        ->and($page->querySelector('meta[name="description"]')->getAttribute('content'))->toBe($copy['description']);

    $schema = json_decode($scripts->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR);
    $offer = $schema['offers'];

    expect($schema['@context'])->toBe('https://schema.org')
        ->and($schema['@type'])->toBe('Product')
        ->and($schema['name'])->toBe($copy['name'])
        ->and($schema['description'])->toBe($copy['description'])
        ->and($schema['sku'])->toBe($product->sku)
        ->and($schema['image'][0])->toContain($path)
        ->and($schema['aggregateRating']['reviewCount'])->toBe(1)
        ->and($schema['aggregateRating']['ratingValue'])->toEqual(4)
        ->and($schema['hasAdultConsideration'])->toBe('https://schema.org/SexualContentConsideration')
        ->and($schema['audience']['requiredMinAge'])->toBe(18)
        ->and($offer['@type'])->toBe('Offer')
        ->and($offer['url'])->toBe($url)
        ->and($offer['availability'])->toBe('https://schema.org/InStock')
        ->and($offer['price'])->toEqual(37.25)
        ->and($offer['priceCurrency'])->toBe('USD')
        ->and($offer['shippingDetails']['@type'])->toBe('OfferShippingDetails')
        ->and($offer['shippingDetails']['shippingRate']['value'])->toEqual(0)
        ->and($offer['shippingDetails']['deliveryTime']['handlingTime']['minValue'])->toBe(0)
        ->and($offer['hasMerchantReturnPolicy']['@type'])->toBe('MerchantReturnPolicy')
        ->and($offer['hasMerchantReturnPolicy']['merchantReturnDays'])->toBe(14);

    foreach ([['url_key' => 'different'], ['name' => ''], ['description' => null]] as $invalid) {
        config(['erosallure-product-seo.products' => [$product->sku => array_replace($copy, $invalid)]]);
        expect(app(ProductSEO::class)->reviewedCopy($product))->toBeNull();
    }
});

it('omits incomplete or unverified shipping and return assertions while keeping the real policy link', function () {
    $policy = app(ProductOfferPolicy::class);
    $offer = ['@type' => 'Offer', 'priceCurrency' => 'USD'];
    $terms = ['handling_min' => 0, 'handling_max' => 1, 'transit_min' => 2, 'transit_max' => 4];

    foreach ([[], ['handling_min' => ''], ['handling_min' => -1], ['handling_min' => true], ['handling_max' => 'YOUR_VALUE'], ['transit_max' => 1]] as $invalid) {
        $result = $policy->apply($offer, $invalid ? $invalid + $terms + ['return_days' => '0'] : []);

        expect($result)->not->toHaveKey('shippingDetails')
            ->and($result)->not->toHaveKey('hasMerchantReturnPolicy')
            ->and($result['seller']['hasMerchantReturnPolicy']['merchantReturnLink'])->toBe(route('shop.cms.page', 'return-policy'));
    }

    $this->setConfig('sales.carriers.free.active', 0);
    expect($policy->apply($offer, $terms))->not->toHaveKey('shippingDetails');
});

it('matches the initial option price and honors only variants of the current product', function () {
    $this->setConfig(['catalog.rich_snippets.products.show_offers' => 1, 'catalog.rich_snippets.products.show_sku' => 1]);
    $parent = $this->createConfigurableProduct([29, 55]);
    $fields = ['url_key' => 'reviewed-'.$parent->id, 'name' => 'Reviewed model', 'description' => 'Available options.'];
    $attributes = app(AttributeRepository::class)->findWhereIn('code', array_keys($fields));
    app(ProductAttributeValueRepository::class)->saveValues($fields, $parent, $attributes);
    [$first, $second] = $parent->variants;
    $this->setProductStock($first, 0);
    $this->setProductStock($second, 3);
    $parent = $parent->fresh();
    $copy = ['name' => 'Reviewed model', 'description' => 'Available options.', 'url_key' => $parent->url_key];
    config(['erosallure-product-seo.products' => [$parent->sku => $copy]]);
    $configuration = [
        'requested_variant' => null,
        'index' => [$first->id => [], $second->id => []],
        'attributes' => [
            ['options' => [['products' => [$second->id, $first->id]]]],
            ['options' => [['products' => [$second->id]], ['products' => [$first->id]]]],
        ],
    ];
    $render = fn ($config) => json_decode(app(ProductSEO::class)->getProductJsonLd($parent, $config), true, flags: JSON_THROW_ON_ERROR);
    $initial = $render($configuration);
    expect($initial['offers']['price'])->toEqual(55)
        ->and($initial['url'])->toContain('variant='.$second->id)
        ->and($initial['sku'])->toBe($second->sku)
        ->and($initial)->not->toHaveKey('aggregateRating');

    $linked = $render(['requested_variant' => $first->id] + $configuration);
    expect($linked['offers']['price'])->toEqual(29)
        ->and($linked['offers']['availability'])->toBe('https://schema.org/OutOfStock')
        ->and($linked['offers']['url'])->toBe($linked['url']);

    $unrelated = $this->createSimpleProduct();
    expect($render(['requested_variant' => $unrelated->id] + $configuration)['url'])->not->toContain('variant='.$unrelated->id);
});
