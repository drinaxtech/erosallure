<?php

use App\ErosAllure\GoogleShopping\Feed;
use App\ErosAllure\GoogleShopping\Gtin;
use App\ErosAllure\GoogleShopping\ProductDataRepository;
use App\ErosAllure\GoogleShopping\SettingsRepository;
use App\ErosAllure\GoogleShopping\UpcAllocator;
use App\ErosAllure\Import\Payload;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Repositories\ProductAttributeValueRepository;

it('keeps a supplier UPC despite an empty GTIN column on both products and variants', function () {
    $payload = app(Payload::class)->normalize([
        'source_url' => 'https://www.aliexpress.com/item/1005007654321011.html',
        'gtin' => '', 'upc' => '036000291452', 'options' => ['Color'],
        'variants' => [['gtin' => '', 'ean' => '4006381333931', 'attributes' => ['Color' => 'Rose'], 'cost' => 10, 'quantity' => 2]],
    ]);
    expect($payload['gtin'])->toBe('036000291452')->and($payload['variants'][0]['gtin'])->toBe('4006381333931');
});

it('requires an eligible licensed UPC prefix and a reference block that fits', function ($prefix, $first, $last) {
    expect(fn () => app(UpcAllocator::class)->validateRange([
        'upc_enabled' => true, 'upc_prefix' => $prefix, 'upc_first' => $first, 'upc_last' => $last,
    ]))->toThrow(ValidationException::class);
})->with([['12345', 0, 9], ['ABC000', 0, 9], ['200001', 0, 8], ['0360000000', 0, 10], ['036000', 12, 11]]);

it('issues separate UPCs per confirmed variant within the range and permanently skips used numbers', function () {
    $settings = app(SettingsRepository::class);
    $data = app(ProductDataRepository::class);
    $settings->saveSettings(['upc_enabled' => true, 'upc_prefix' => '036000', 'upc_first' => 29145, 'upc_last' => 29148]);
    $supplier = $this->createSimpleProduct();
    $data->save($supplier->id, ['gtin' => '0036000291452', 'brand' => 'Supplier']);
    $family = $this->createConfigurableProduct([20, 40]);
    $data->save($family->id, ['private_label' => true]);
    $data->saved($family);
    $children = $family->variants->pluck('id')->all();
    $records = $data->records($children);
    $upcs = collect($children)->map(fn ($id) => $records->get($id)['gtin'])->all();
    expect($upcs)->toBe([Gtin::upc('03600029146'), Gtin::upc('03600029147')])
        ->and(Gtin::merchantEligible($upcs[0]))->toBeTrue()
        ->and($records->first()['brand'])->toBe('ErosAllure')
        ->and($data->records([$family->id])->get($family->id)['gtin'])->toBeFalsy();
    $data->saved($family->fresh());
    expect(DB::table('ea_upc_assignments')->count())->toBe(2);
    $family->variants->first()->delete();
    expect(DB::table('ea_upc_assignments')->where('gtin', $upcs[0])->value('product_id'))->toBeNull();
    $next = $this->createSimpleProduct();
    $data->save($next->id, ['private_label' => true]);
    expect(Artisan::call('erosallure:assign-upcs'))->toBe(0)
        ->and($data->records([$next->id])->get($next->id)['gtin'])->toBe(Gtin::upc('03600029148'));
    $extra = $this->createSimpleProduct();
    $data->save($extra->id, ['private_label' => true]);
    expect(Artisan::call('erosallure:assign-upcs'))->toBe(1)
        ->and($data->records([$extra->id])->get($extra->id)['gtin'])->toBeFalsy()
        ->and(app(UpcAllocator::class)->remainingReferences($settings->settings()))->toBe(0);
});

it('preserves supplier identifiers and limits assignment to owned merchandise', function () {
    $data = app(ProductDataRepository::class);
    $settings = app(SettingsRepository::class);
    $settings->saveSettings(['upc_enabled' => false]);
    $product = $this->createSimpleProduct();
    $data->save($product->id, ['private_label' => true]);
    $data->saved($product);
    expect($data->records([$product->id])->get($product->id)['gtin'])->toBeFalsy();
    $settings->saveSettings(['upc_enabled' => true, 'upc_prefix' => '036000', 'upc_first' => 41, 'upc_last' => 48]);
    $resale = $this->createSimpleProduct();
    $data->saved($resale);
    $resaleData = array_replace($data->defaults(), $data->records([$resale->id])->get($resale->id, []));
    expect($resaleData['gtin'])->toBeFalsy()->and($resaleData['brand'])->toBeFalsy()
        ->and((bool) $resaleData['excluded'])->toBeFalse()->and($resaleData['identifier_status'])->toBe('unknown');
    $data->saved($product);
    expect($data->records([$product->id])->get($product->id)['gtin'])->toBe(Gtin::upc('03600000041'));
    $barcode = Attribute::factory()->create(['code' => 'upc', 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0]);
    app(ProductAttributeValueRepository::class)->saveValues(['upc' => '036000291452'], $product, collect([$barcode]));
    $data->saved($product->fresh());
    expect($data->records([$product->id])->get($product->id)['gtin'])->toBe('036000291452');
    $data->save($product->id, ['gtin' => '4006381333931']);
    $data->saved($product->fresh());
    expect($data->records([$product->id])->get($product->id)['gtin'])->toBe('4006381333931');
});

it('exports the issued UPC and own brand and protects variants of a named third-party brand', function () {
    $settings = app(SettingsRepository::class);
    $settings->saveSettings(['upc_enabled' => true, 'upc_prefix' => '036000', 'upc_first' => 191, 'upc_last' => 195]);
    $data = app(ProductDataRepository::class);
    $family = $this->createConfigurableProduct([20, 40]);
    $data->save($family->id, ['private_label' => true, 'brand' => 'Independent Manufacturer']);
    $data->saved($family->fresh());
    foreach ($data->records($family->variants->pluck('id')->all()) as $row) {
        expect($row['gtin'])->toBeFalsy()->and($row['brand'])->toBe('Independent Manufacturer');
    }
    expect(DB::table('ea_upc_assignments')->count())->toBe(0);
    $product = $this->createSimpleProduct(['price' => ['float_value' => 35]]);
    $this->setProductStock($product, 4);
    $product->images()->create(['path' => 'products/'.$product->id.'/barcode-test.png', 'position' => 1]);
    $data->save($product->id, ['private_label' => true]);
    $data->saved($product);
    $report = app(Feed::class)->build(array_replace($settings->settings(), [
        'base_url' => 'https://example.test', 'locale' => 'en', 'default_category' => '778',
    ]));
    try {
        $xml = simplexml_load_file($report['path']);
        $xml->registerXPathNamespace('g', 'http://base.google.com/ns/1.0');
        $item = $xml->xpath('//item[g:id="ea-'.$product->id.'"]')[0]->children('g', true);
        expect((string) $item->brand)->toBe('ErosAllure')->and((string) $item->gtin)->toBe(Gtin::upc('03600000191'));
    } finally {
        unlink($report['path']);
    }
});

it('saves a chosen leaf and issues a UPC from the product editor only after ownership is confirmed', function () {
    $product = $this->storeAndUpdateSimpleProduct();
    $data = app(ProductDataRepository::class);
    app(SettingsRepository::class)->saveSettings(['upc_enabled' => true, 'upc_prefix' => '036000', 'upc_first' => 321, 'upc_last' => 325]);
    $nodes = DB::table('ea_catalog_nodes')->pluck('category_id', 'code');
    $form = [
        'sku' => $product->sku, 'url_key' => $product->url_key, 'name' => $product->name,
        'description' => $product->description, 'short_description' => $product->short_description,
        'price' => $product->price, 'weight' => $product->weight, 'channel' => core()->getDefaultChannelCode(), 'locale' => 'en',
        'google_products' => [$product->id => array_replace($data->defaults(), ['brand' => 'ErosAllure'])],
        'categories' => [$nodes['vibrators']],
    ];
    $route = route('admin.catalog.products.update', $product->id);
    $this->putJson($route, $form)->assertUnprocessable()->assertJsonValidationErrors('categories');
    $form['categories'] = [$nodes['wand-massagers']];
    $this->putJson($route, $form)->assertRedirect();
    $row = $data->records([$product->id])->get($product->id);
    expect($row['brand'])->toBeFalsy()->and($row['gtin'])->toBeFalsy()
        ->and($product->fresh()->categories->pluck('id')->all())->toBe($form['categories']);
    $form['google_products'][$product->id]['private_label'] = true;
    $this->putJson($route, $form)->assertRedirect();
    $row = $data->records([$product->id])->get($product->id);
    expect($row['brand'])->toBe('ErosAllure')->and($row['gtin'])->toBe(Gtin::upc('03600000321'));
});

it('displays the native supplier brand on an older product before its first metadata save', function () {
    $product = $this->createSimpleProduct();
    $manufacturer = Attribute::factory()->create(['code' => 'ea_supplier_brand', 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0]);
    app(ProductAttributeValueRepository::class)->saveValues([$manufacturer->code => 'Original Maker'], $product, collect([$manufacturer]));
    $settings = app(SettingsRepository::class);
    $settings->saveSettings(['attribute_map' => array_replace($settings->mappings(), ['brand' => $manufacturer->code])]);
    $repo = app(ProductDataRepository::class);
    expect($repo->brandSuggestions(collect([$product->fresh()]), $repo->records([$product->id])))->toBe([$product->id => 'Original Maker']);
});
