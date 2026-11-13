<?php

use App\ErosAllure\ProductOptions;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Helpers\ConfigurableOption;
use Webkul\Product\Repositories\ProductAttributeValueRepository;

use function Pest\Laravel\get;

// ============================================================================
// Safe Color Presentation
// ============================================================================

it('uses explicit swatches before supplier color names', function ($value, $label, $expected) {
    expect(app(ProductOptions::class)->color($value, $label))->toBe($expected);
})->with([
    ['#112233', 'Rose Red', '#112233'],
    ['#abc', 'Red', '#abc'],
    ['rgb(12, 30, 40)', 'Red', 'rgb(12, 30, 40)'],
    [null, 'Rose Red', '#c43872'],
    [null, 'Rose_gold', '#b66e7b'],
    [null, 'Coffee Brown', '#50332f'],
    [null, 'Unspecified finish', null],
    ['url(https://example.test/track)', 'Unspecified finish', null],
    ['rgb(999, 0, 0)', 'Unspecified finish', null],
]);

// ============================================================================
// Native Variant Data And Product Types
// ============================================================================

it('preserves native configurable combinations, prices and media', function () {
    $product = $this->createConfigurableProduct([69, 89]);
    $color = Attribute::factory()->create([
        'code' => 'ea_color_'.fake()->unique()->numerify('########'),
        'admin_name' => 'Color',
        'type' => 'select',
        'is_configurable' => 1,
        'swatch_type' => 'dropdown',
        'value_per_channel' => 0,
        'value_per_locale' => 0,
    ]);
    $product->super_attributes()->sync([$color->id]);

    foreach ($product->variants as $index => $variant) {
        $option = $color->options()->create([
            'admin_name' => ['Rose Red', 'Black'][$index],
            'sort_order' => $index,
        ]);
        app(ProductAttributeValueRepository::class)->saveValues([$color->code => $option->id], $variant, collect([$color]));
        $this->setProductStock($variant, 40);
    }

    $product = $product->fresh();
    $native = app(ConfigurableOption::class)->getConfigurationConfig($product);
    $presented = app(ProductOptions::class)->configuration($product);

    expect($native['attributes'])->toHaveCount(1)
        ->and($native['index'])->toHaveCount(2)
        ->and($presented['attributes'][0]['display_type'])->toBe('color');

    foreach (['index', 'variant_prices', 'variant_images', 'variant_videos'] as $key) {
        expect($presented[$key])->toBe($native[$key]);
    }

    foreach ($presented['attributes'] as $index => $attribute) {
        expect($attribute['display_type'])->toBeIn(['color', 'text']);
        unset($attribute['display_type']);

        foreach ($attribute['options'] as &$option) {
            unset($option['display_color']);
        }
        unset($option);

        expect($attribute)->toBe($native['attributes'][$index]);
    }
});

it('renders every existing product type with its purchase controls', function ($method) {
    $product = $this->{$method}();
    $values = [
        'name' => 'ErosAllure product design test',
        'url_key' => 'ea-product-design-'.$product->id,
        'status' => 1,
        'visible_individually' => 1,
        'guest_checkout' => 1,
        'short_description' => '<p>Product summary.</p>',
        'description' => '<p>Product details.</p>',
    ];
    $attributes = app(AttributeRepository::class)->findWhereIn('code', array_keys($values));
    app(ProductAttributeValueRepository::class)->saveValues($values, $product, $attributes);
    Event::dispatch('catalog.product.update.after', $product->fresh());
    $product = $product->fresh();

    get(route('shop.product_or_category.index', $product->url_key))
        ->assertOk()
        ->assertSee('ea-product-summary', false)
        ->assertSee('ea-product-gallery', false)
        ->assertSee('name="product_id"', false)
        ->assertSee('ea-product-promises', false);
})->with([
    'createSimpleProduct',
    'createConfigurableProduct',
    'createVirtualProduct',
    'createDownloadableProduct',
    'createGroupedProduct',
    'createBundleProduct',
]);
