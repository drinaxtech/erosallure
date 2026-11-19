<?php

use App\ErosAllure\GoogleShopping\CacheProfile;
use App\ErosAllure\GoogleShopping\Feed;
use App\ErosAllure\GoogleShopping\Gtin;
use App\ErosAllure\GoogleShopping\ProductDataRepository;
use App\ErosAllure\GoogleShopping\SettingsRepository;
use App\ErosAllure\Import\CatalogRepository;
use App\ErosAllure\Import\Payload;
use App\ErosAllure\ProductOptions;
use App\ErosAllure\ProductSEO;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Models\Category;
use Webkul\FPC\CacheProfiles\FullPageCacheProfile;
use Webkul\Product\Repositories\ProductAttributeValueRepository;
use Webkul\Product\Repositories\ProductReviewRepository;

// ==== Merchant Fixtures ====

/**
 * Assign explicit storefront data to a native test product.
 */
function merchantProduct($product, array $overrides = [])
{
    $values = array_replace([
        'name' => 'Wellness & care', 'description' => '<p>Verified materials &amp; care.</p>',
        'short_description' => '<p>Details</p>', 'url_key' => 'merchant-test-'.$product->id,
        'status' => 1, 'visible_individually' => 1, 'manage_stock' => 1, 'guest_checkout' => 1,
    ], $overrides);
    app(ProductAttributeValueRepository::class)->saveValues($values, $product, app(AttributeRepository::class)->findWhereIn('code', array_keys($values)));
    $product->images()->create(['path' => 'products/'.$product->id.'/test.png', 'position' => 1]);
    Event::dispatch('catalog.product.update.after', $product->fresh());

    return $product->fresh();
}

/**
 * Parse one complete feed and release its temporary file.
 */
function merchantFeed(array $overrides = []): array
{
    $settings = array_replace(app(SettingsRepository::class)->settings(), ['base_url' => 'https://shop.example.test', 'locale' => 'en', 'default_category' => '778'], $overrides);
    $report = app(Feed::class)->build($settings);
    $xml = simplexml_load_file($report['path']);
    unlink($report['path']);
    expect($xml)->not->toBeFalse();
    $xml->registerXPathNamespace('g', 'http://base.google.com/ns/1.0');

    return [$report, $xml];
}

beforeEach(fn () => Storage::fake());

// ==== Genuine Identifier Handling ====

it('preserves valid manufacturer codes and rejects invalid check digits', function ($code, $valid) {
    expect(Gtin::valid($code))->toBe($valid);
})->with([
    ['036000291452', true], ['4006381333931', true], ['96385074', true], ['10012345000017', true],
    ['0 36000-291452', true], ['036000291453', false], ['000000000000', false], ['EA-ALI-1234', false], ['123', false],
]);

it('retains supplied per-variant GTINs through portable normalization', function () {
    $data = app(Payload::class)->normalize([
        'source_url' => 'https://www.aliexpress.com/item/1005001234567890.html',
        'upc' => '036000291452', 'brand' => 'Real supplier brand', 'options' => ['Color'],
        'variants' => [
            ['attributes' => ['Color' => 'Rose'], 'cost' => 10, 'quantity' => 5, 'ean' => '4006381333931'],
            ['attributes' => ['Color' => 'Black'], 'cost' => 12, 'quantity' => 3],
        ],
    ]);

    expect($data['gtin'])->toBe('036000291452')->and($data['variants'][0]['gtin'])->toBe('4006381333931')
        ->and($data['variants'][1]['gtin'])->toBe('');
});

it('rejects an invalid supplier barcode without creating a replacement', function () {
    app(Payload::class)->normalize(['source_url' => 'https://www.aliexpress.com/item/1005001234567890.html', 'gtin' => '036000291453']);
})->throws(ValidationException::class);

it('rejects malformed identifier payloads with validation errors', function () {
    app(Payload::class)->normalize(['source_url' => 'https://www.aliexpress.com/item/1005001234567890.html', 'gtin' => ['036000291452']]);
})->throws(ValidationException::class);

it('automatically captures existing manufacturer barcode attributes on save', function () {
    $product = $this->createSimpleProduct();
    $attribute = Attribute::factory()->create(['code' => 'gtin', 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0]);
    app(ProductAttributeValueRepository::class)->saveValues(['gtin' => '036000291452'], $product, collect([$attribute]));
    Event::dispatch('catalog.product.create.after', $product->fresh());
    expect(app(ProductDataRepository::class)->records([$product->id])->get($product->id)['gtin'])->toBe('036000291452');
});

it('persists distinct supplier identifiers when importing actual configurable products', function () {
    $data = app(Payload::class)->normalize([
        'source_url' => 'https://www.aliexpress.com/item/1005007654321011.html', 'name' => 'Supplier fixture',
        'currency' => 'USD', 'inventory_source_id' => 1, 'attribute_family_id' => 1, 'reviewed' => true,
        'gtin' => '96385074', 'brand' => 'Manufacturer', 'ai_description' => true,
        'options' => ['Color'], 'variants' => [
            ['attributes' => ['Color' => 'Rose'], 'cost' => 10, 'quantity' => 5, 'gtin' => '036000291452'],
            ['attributes' => ['Color' => 'Black'], 'cost' => 12, 'quantity' => 3, 'gtin' => '4006381333931'],
        ],
    ]);
    $id = app(CatalogRepository::class)->import($data, []);
    $children = DB::table('products')->where('parent_id', $id)->orderBy('id')->pluck('id')->all();
    $records = app(ProductDataRepository::class)->records($children);
    expect($records->pluck('gtin')->all())->toBe(['036000291452', '4006381333931'])
        ->and($records->pluck('brand')->unique()->all())->toBe(['Manufacturer'])
        ->and((bool) $records->first()['ai_description'])->toBeTrue();
});

// ==== Correct Feed Data ====

it('exports escaped content current guest sale prices adult flags and stable identifiers', function () {
    $product = merchantProduct($this->createSimpleProduct(['price' => ['float_value' => 100]]));
    $this->setProductStock($product, 6);
    DB::table('product_price_indices')->where('product_id', $product->id)->where('customer_group_id', 1)->update(['min_price' => 75]);
    app(ProductDataRepository::class)->save($product->id, ['gtin' => '036000291452', 'brand' => 'Manufacturer']);
    [$report, $xml] = merchantFeed();
    $item = $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true);
    expect((string) $item->title)->toBe('Wellness & care')->and((string) $item->description)->toBe('Verified materials & care.')
        ->and((string) $item->price)->toBe('100.00 USD')->and((string) $item->sale_price)->toBe('75.00 USD')
        ->and((string) $item->adult)->toBe('yes')->and((string) $item->gtin)->toBe('036000291452')
        ->and((string) $item->availability)->toBe('in_stock')->and((string) $item->google_product_category)->toBe('778');
});

it('exports unknown identifiers honestly and honors confirmed no identifiers', function () {
    $product = merchantProduct($this->createSimpleProduct());
    [$report, $xml] = merchantFeed();
    $item = $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true);
    expect((string) $item->identifier_exists)->toBe('yes')->and((string) $item->gtin)->toBe('');
    expect(collect($report['issues'])->firstWhere('id', $product->id)['warnings'])->toContain('missing-gtin');
    app(ProductDataRepository::class)->save($product->id, ['identifier_status' => 'not_assigned']);
    [, $xml] = merchantFeed();
    expect((string) $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true)->identifier_exists)->toBe('no');
    app(ProductDataRepository::class)->save($product->id, ['gtin' => '036000291452']);
    [$report, $xml] = merchantFeed();
    expect($xml->xpath('//item[g:id="ea-'.$product->id.'"]'))->toBe([])
        ->and(collect($report['issues'])->firstWhere('id', $product->id)['errors'])->toContain('identifier-conflict');
});

it('omits disabled excluded unsupported and incomplete products without altering the catalog', function () {
    $disabled = merchantProduct($this->createSimpleProduct(), ['status' => 0]);
    $excluded = merchantProduct($this->createSimpleProduct());
    $incomplete = merchantProduct($this->createSimpleProduct(), ['description' => '']);
    $unsupported = merchantProduct($this->createVirtualProduct());
    app(ProductDataRepository::class)->save($excluded->id, ['excluded' => true]);
    [$report, $xml] = merchantFeed();
    foreach ([$disabled, $excluded, $incomplete, $unsupported] as $product) {
        expect($xml->xpath('//item[g:id="ea-'.$product->id.'"]'))->toBe([]);
    }
    expect(collect($report['issues'])->firstWhere('id', $incomplete->id)['errors'])->toContain('missing-content')
        ->and(collect($report['issues'])->firstWhere('id', $unsupported->id)['errors'])->toContain('unsupported-type');
});

it('marks AI text using structured Google fields', function () {
    $product = merchantProduct($this->createSimpleProduct());
    app(ProductDataRepository::class)->save($product->id, ['ai_description' => true, 'ai_title' => true]);
    [, $xml] = merchantFeed();
    $item = $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true);
    expect((string) $item->structured_description->children('g', true)->digital_source_type)->toBe('trained_algorithmic_media')
        ->and((string) $item->structured_title->children('g', true)->content)->toBe('Wellness & care')
        ->and(isset($item->description))->toBeFalse();
});

it('applies category ancestry and maps custom attributes to Google fields', function () {
    $root = Category::factory()->create();
    $child = Category::factory()->create(['parent_id' => $root->id]);
    $product = merchantProduct($this->createSimpleProduct());
    $product->categories()->sync([$child->id]);
    $attribute = Attribute::factory()->create(['code' => 'manufacturer_barcode', 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0]);
    app(ProductAttributeValueRepository::class)->saveValues(['manufacturer_barcode' => '036000291452'], $product, collect([$attribute]));
    $map = app(SettingsRepository::class)->mappings();
    $map['gtin'] = 'manufacturer_barcode';
    [, $xml] = merchantFeed(['category_map' => [$root->id => '778'], 'default_category' => '774', 'attribute_map' => $map]);
    $item = $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true);
    expect((string) $item->google_product_category)->toBe('778')->and((string) $item->gtin)->toBe('036000291452');
    [, $xml] = merchantFeed(['category_map' => [$root->id => '778', $child->id => '774']]);
    expect((string) $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true)->google_product_category)->toBe('774');
});

it('exports separate variants and opens a linked sold-out variant without making it purchasable', function () {
    $parent = merchantProduct($this->createConfigurableProduct([20, 35]));
    $color = Attribute::factory()->create(['code' => 'ea_google_color', 'admin_name' => 'Color', 'type' => 'select', 'is_configurable' => 1, 'value_per_locale' => 0, 'value_per_channel' => 0]);
    $parent->super_attributes()->sync([$color->id]);
    foreach ($parent->variants as $index => $variant) {
        $option = $color->options()->create(['admin_name' => ['Rose', 'Black'][$index], 'sort_order' => $index]);
        app(ProductAttributeValueRepository::class)->saveValues([$color->code => $option->id], $variant, collect([$color]));
        merchantProduct($variant);
        $this->setProductStock($variant, $index ? 0 : 5);
    }
    $soldOut = $parent->variants[1]->fresh();
    app(ProductDataRepository::class)->save($parent->id, ['gtin' => '036000291452']);
    [, $xml] = merchantFeed();
    expect($xml->xpath('//item[g:id="ea-'.$parent->id.'"]'))->toBe([]);
    $item = $xml->xpath('//item[g:id="ea-'.$soldOut->id.'"]')[0]->children('g', true);
    expect((string) $item->link)->toContain('variant='.$soldOut->id)->and((string) $item->color)->toBe('Black')
        ->and((string) $item->availability)->toBe('out_of_stock')->and((string) $item->price)->toBe('35.00 USD')
        ->and((string) $item->gtin)->toBe('')->and((string) $item->item_group_id)->toBe('ea-group-'.$parent->id);
    request()->merge(['variant' => $soldOut->id]);
    $config = app(ProductOptions::class)->configuration($parent->fresh());
    expect($config['requested_variant'])->toBe($soldOut->id)->and($config['variant_saleable'][$soldOut->id])->toBeFalse();
    $json = json_decode(app(ProductSEO::class)->getProductJsonLd($parent->fresh()), true);
    expect($json['offers']['price'])->toEqual(35)->and($json['offers']['availability'])->toBe('https://schema.org/OutOfStock')
        ->and($json['url'])->toContain('variant='.$soldOut->id);
    request()->merge(['variant' => 99999999]);
    $config = app(ProductOptions::class)->configuration($parent->fresh());
    expect($config['requested_variant'])->toBeNull()->and($config['index'])->not->toHaveKey($soldOut->id);
});

it('bypasses default page caches only for variant-specific product requests', function () {
    $profile = app(FullPageCacheProfile::class);
    $request = Request::create('https://shop.example.test/product?variant=12');
    $route = new Route('GET', '{slug}', fn () => '');
    $route->name('shop.product_or_category.index');
    $request->setRouteResolver(fn () => $route);
    expect($profile)->toBeInstanceOf(CacheProfile::class)
        ->and($profile->enabled($request))->toBeFalse();
    $request->query->remove('variant');
    expect($profile->enabled($request))->toBe((new FullPageCacheProfile)->enabled($request));
});

it('rejects duplicate submitted GTINs and restricted Google barcode ranges', function () {
    $first = merchantProduct($this->createSimpleProduct());
    $second = merchantProduct($this->createSimpleProduct());
    foreach ([$first, $second] as $product) {
        app(ProductDataRepository::class)->save($product->id, ['gtin' => '036000291452']);
    }
    [$report, $xml] = merchantFeed();
    expect($xml->xpath('//item[g:gtin="036000291452"]'))->toHaveCount(1)
        ->and(collect($report['issues'])->firstWhere('id', $second->id)['errors'])->toContain('duplicate-gtin');
    expect(Gtin::merchantEligible('0200000000004'))->toBeFalse()->and(Gtin::merchantEligible('036000291452'))->toBeTrue();
});

it('saves admin identifiers and refuses edits to unrelated products', function () {
    $product = $this->storeAndUpdateSimpleProduct();
    $unrelated = $this->createSimpleProduct();
    $data = [
        'sku' => $product->sku, 'url_key' => $product->url_key, 'name' => $product->name,
        'description' => $product->description, 'short_description' => $product->short_description,
        'price' => $product->price, 'weight' => $product->weight, 'channel' => core()->getDefaultChannelCode(), 'locale' => 'en',
        'google_products' => [
            $product->id => array_replace(app(ProductDataRepository::class)->defaults(), ['gtin' => '036000291452']),
            $unrelated->id => array_replace(app(ProductDataRepository::class)->defaults(), ['gtin' => '4006381333931']),
        ],
    ];
    $this->putJson(route('admin.catalog.products.update', $product->id), $data)->assertRedirect();
    $records = app(ProductDataRepository::class)->records([$product->id, $unrelated->id]);
    expect($records->get($product->id)['gtin'])->toBe('036000291452')->and($records->has($unrelated->id))->toBeFalse();
    $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->assertSee('Google Shopping and manufacturer identifiers');
    $data['google_products'][$product->id]['gtin'] = '036000291453';
    $this->putJson(route('admin.catalog.products.update', $product->id), $data)->assertUnprocessable()->assertJsonValidationErrors('google_products.'.$product->id.'.gtin');
});

// ==== Access And Configuration ====

it('protects admin controls and refuses invalid or disabled live feed URLs', function () {
    $this->get(route('admin.marketing.google_shopping.index'))->assertRedirect();
    $this->loginAsAdminWithPermissions(['dashboard']);
    $this->get(route('admin.marketing.google_shopping.index'))->assertUnauthorized();
    $this->put(route('admin.marketing.google_shopping.save'), [])->assertUnauthorized();
    $this->get(route('admin.marketing.google_shopping.download'))->assertUnauthorized();
    $this->get(route('erosallure.google.feed', str_repeat('a', 64)))->assertNotFound();
    app(SettingsRepository::class)->saveSettings(['enabled' => false]);
    $token = app(SettingsRepository::class)->settings()['token'];
    $this->get(route('erosallure.google.feed', $token))->assertNotFound();
});

it('saves valid mappings renders the dashboard and rotates live URLs', function () {
    $this->loginAsAdmin();
    $settings = app(SettingsRepository::class)->settings();
    $settings['base_url'] = 'https://shop.example.test';
    $settings['enabled'] = true;
    $settings['default_category'] = '778';
    $this->put(route('admin.marketing.google_shopping.save'), $settings)->assertRedirect();
    $this->get(route('admin.marketing.google_shopping.index'))->assertOk()->assertSee('Google Shopping')->assertSee('Mature &gt; Erotic &gt; Sex Toys', false);
    $token = app(SettingsRepository::class)->settings()['token'];
    $this->get(route('erosallure.google.feed', $token))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $settings['rotate_token'] = true;
    $this->put(route('admin.marketing.google_shopping.save'), $settings)->assertRedirect();
    expect(app(SettingsRepository::class)->settings()['token'])->not->toBe($token);
    $this->get(route('erosallure.google.feed', $token))->assertNotFound();
    $this->postJson(route('admin.marketing.google_shopping.validate'))->assertOk()->assertJsonStructure(['exported', 'skipped', 'issues']);
});

it('rejects unknown category and attribute mappings', function () {
    $this->loginAsAdmin();
    $settings = app(SettingsRepository::class)->settings();
    $settings['default_category'] = '999999999';
    $settings['attribute_map']['gtin'] = 'supplier_url';
    $this->putJson(route('admin.marketing.google_shopping.save'), $settings)->assertUnprocessable()->assertJsonValidationErrors(['default_category', 'attribute_map.gtin']);
});

// ==== Review Approval And Moderation ====

it('approves new storefront reviews and preserves later moderation', function () {
    $product = $this->createSimpleProduct();
    $this->setConfig(['catalog.products.review.guest_review' => 1]);
    $this->postJson(route('shop.api.products.reviews.store', $product->id), [
        'name' => 'Buyer', 'title' => 'As described', 'comment' => 'Matches the description.', 'rating' => 4,
    ])->assertSuccessful();
    $review = $product->reviews()->sole();
    expect($review->status)->toBe('approved');
    app(ProductReviewRepository::class)->update(['status' => 'disapproved'], $review->id);
    expect($review->fresh()->status)->toBe('disapproved');
    $new = app(ProductReviewRepository::class)->create(['product_id' => $product->id, 'name' => 'Buyer', 'rating' => 3, 'title' => 'Title', 'comment' => 'Comment']);
    expect($new->status)->toBe('approved');
});
