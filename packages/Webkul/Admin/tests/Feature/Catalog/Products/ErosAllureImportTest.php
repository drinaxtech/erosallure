<?php

use App\ErosAllure\Import\Content;
use App\ErosAllure\Import\DescriptionWriter;
use App\ErosAllure\Import\ImageFetcher;
use App\ErosAllure\Import\ImportRepository;
use App\ErosAllure\Import\Payload;
use App\ErosAllure\Import\PriceFormula;
use App\ErosAllure\Import\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Product\Helpers\ConfigurableOption;
use Webkul\Product\Helpers\Indexers\Flat;
use Webkul\Product\Repositories\ProductRepository;

// ==== Portable Import Fixtures ====

function aliExpressFixture(array $overrides = []): array
{
    return app(Payload::class)->normalize(array_replace([
        'source_url' => 'https://www.aliexpress.com/item/1005001234567890.html', 'name' => 'Wellness fixture', 'sku' => 'EA-IMPORT-FIXTURE',
        'currency' => 'USD', 'cost' => 10, 'quantity' => 12, 'weight' => 0.2, 'shipping_cost' => 2,
        'description' => '<p>Verified details.</p>', 'short_description' => '<p>Wellness fixture.</p>',
        'inventory_source_id' => 1, 'attribute_family_id' => 1, 'reviewed' => true,
    ], $overrides));
}

// ==== Price And Content Safety ====

it('evaluates formula precedence and applies upward price endings', function () {
    $calculator = app(PriceFormula::class);
    expect($calculator->calculate('(cost + shipping) * rate * 2 + 1', ['cost' => 10, 'shipping' => 2, 'rate' => 1.1]))->toBe(27.4)
        ->and($calculator->calculate('cost', ['cost' => 12.99], '99'))->toBe(12.99)
        ->and($calculator->calculate('cost', ['cost' => 13], '99'))->toBe(13.99);
});

it('rejects executable expressions and zero division', function (string $formula) {
    app(PriceFormula::class)->calculate($formula, ['cost' => 10, 'shipping' => 0, 'rate' => 1]);
})->with(['system(1)', 'cost / 0', 'cost +', 'cost ** 2', 'cost;phpinfo()', '-cost', '1e999'])->throws(ValidationException::class);

it('removes active markup and rejects private image destinations', function () {
    $html = app(Content::class)->sanitize('<script>alert(1)</script><svg onload="alert(1)"></svg><p onclick="alert(1)">Detail <b>bold</b></p><img src="http://127.0.0.1/a"><img src="https://ae01.alicdn.com/kf/image.jpg" onerror="alert(1)">');
    expect($html)->toContain('<b>bold</b>')->not->toContain('script', 'onerror', 'onclick', '127.0.0.1', '<svg');
});

it('rejects duplicate and impossible option combinations', function () {
    aliExpressFixture(['options' => ['Color', 'Size'], 'variants' => [
        ['sku' => 'EA-A', 'attributes' => ['Color' => 'Rose'], 'cost' => 10, 'quantity' => 2],
    ]]);
})->throws(ValidationException::class);

// ==== Catalog Creation And Idempotency ====

it('imports a simple product with stock source attribution and approved reviews exactly once', function () {
    $imports = app(ImportRepository::class);
    $row = $imports->stage([aliExpressFixture(['reviews' => [['name' => 'AliExpress buyer', 'rating' => 4, 'comment' => 'Arrived as described.']]])], null)[0];
    $result = $imports->step($row['id'], $row['revision']);
    $product = app(ProductRepository::class)->find($result['product_id']);

    expect($product->type)->toBe('simple')->and($product->name)->toBe('Wellness fixture')
        ->and((float) $product->price)->toBe(24.0)->and($product->supplier_url)->toBe('https://www.aliexpress.com/item/1005001234567890.html')
        ->and((int) $product->inventories->first()->qty)->toBe(12)->and((int) $product->status)->toBe(0)
        ->and($product->reviews->first()->status)->toBe('approved')->and($product->reviews->first()->comment)->toContain('Source: AliExpress');
    expect($imports->step($row['id'], $row['revision'])['product_id'])->toBe($result['product_id'])
        ->and($imports->stage([aliExpressFixture(['name' => 'Should not overwrite'])], null)[0]['payload']['name'])->toBe('Wellness fixture');
});

it('creates only supplied configurable combinations with independent stock and prices', function () {
    $data = aliExpressFixture(['options' => ['Color', 'Size'], 'publish' => true, 'variants' => [
        ['sku' => 'EA-IMPORT-ROSE-S', 'source_id' => '1001', 'attributes' => ['Color' => 'Rose', 'Size' => 'Small'], 'cost' => 9, 'quantity' => 7],
        ['sku' => 'EA-IMPORT-BLACK-L', 'source_id' => '1002', 'attributes' => ['Color' => 'Black', 'Size' => 'Large'], 'cost' => 14, 'quantity' => 0],
    ]]);
    $imports = app(ImportRepository::class);
    $row = $imports->stage([$data], null)[0];
    $result = $imports->step($row['id'], 1);
    $product = app(ProductRepository::class)->find($result['product_id']);
    expect($product->type)->toBe('configurable')->and($product->variants)->toHaveCount(2)->and($product->super_attributes)->toHaveCount(2);
    $rose = $product->variants->firstWhere('sku', 'EA-IMPORT-ROSE-S');
    expect((float) $rose->price)->toBe(22.0)->and((int) $rose->inventories->first()->qty)->toBe(7)
        ->and($rose->supplier_url)->toContain('sku_id=1001')->and((int) $rose->visible_individually)->toBe(0);
    $configuration = app(ConfigurableOption::class)->getConfigurationConfig($product);
    expect($configuration['attributes'])->toHaveCount(2)->and($configuration['index'])->toHaveKey($rose->id);
});

it('does not create a catalog product until costs stock and review are confirmed', function () {
    $imports = app(ImportRepository::class);
    $row = $imports->stage([aliExpressFixture(['cost' => null, 'quantity' => null, 'reviewed' => false])], null)[0];
    try {
        $imports->step($row['id'], 1);
        test()->fail('Incomplete capture was imported.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys(['cost', 'quantity', 'reviewed']);
    }
    expect($imports->draft($row['id'])['product_id'])->toBeNull();
});

it('rejects stale edits without replacing a newer draft', function () {
    $imports = app(ImportRepository::class);
    $row = $imports->stage([aliExpressFixture()], null)[0];
    $imports->saveDraft($row['id'], 1, aliExpressFixture(['name' => 'Newer title']));
    $this->loginAsAdmin();
    $this->putJson(route('admin.catalog.aliexpress.save', $row['id']), ['revision' => 1, 'payload' => aliExpressFixture()])->assertConflict();
    expect($imports->draft($row['id'])['payload']['name'])->toBe('Newer title');
});

// ==== Dashboard And Integration Boundaries ====

it('protects the import workspace and supports admin templates and listing', function () {
    $this->get(route('admin.catalog.aliexpress.index'))->assertRedirect();
    $this->loginAsAdmin();
    $this->get(route('admin.catalog.aliexpress.index'))->assertOk()->assertSee('ea-aliexpress-template', false);
    $this->getJson(route('admin.catalog.aliexpress.listing'))->assertOk();
    $this->get(route('admin.catalog.aliexpress.sample'))->assertOk();
});

it('encrypts provider credentials and never returns their values', function () {
    $settings = app(SettingsRepository::class);
    $settings->saveSettings(['groq_key' => 'test-secret-value']);
    expect(DB::table('ea_import_settings')->where('key', 'aliexpress')->value('value'))->not->toContain('test-secret-value');
    expect($settings->publicSettings())->not->toHaveKey('groq_key')->and($settings->settings()['groq_key'])->toBe('test-secret-value');
});

// ==== Import Failure Recovery And Media Ownership ====

it('resumes prepared images and gives each variant an independent gallery file', function () {
    Storage::fake();
    $fetcher = Mockery::mock(ImageFetcher::class);
    $fetcher->shouldReceive('fetch')->once()->andReturnUsing(function ($url, $id) {
        $path = 'aliexpress-imports/'.$id.'/fixture.webp';
        Storage::disk('local')->put($path, 'test-image-bytes');

        return $path;
    });
    app()->instance(ImageFetcher::class, $fetcher);
    $url = 'https://ae01.alicdn.com/kf/test.jpg';
    $data = aliExpressFixture(['images' => [$url], 'description' => '<p><img src="'.$url.'"></p>', 'options' => ['Color'], 'variants' => [
        ['sku' => 'EA-IMAGE-VARIANT', 'attributes' => ['Color' => 'Rose'], 'cost' => 12, 'quantity' => 8, 'image' => $url],
    ]]);
    $imports = app(ImportRepository::class);
    $draft = $imports->stage([$data], null)[0];
    $prepared = $imports->step($draft['id'], 1);
    expect($prepared['product_id'])->toBeNull()->and($prepared['media'])->toHaveCount(1);
    $result = $imports->step($draft['id'], 1);
    $product = app(ProductRepository::class)->find($result['product_id']);
    $parentImage = $product->images->first()->path;
    $variantImage = $product->variants->first()->images->first()->path;
    expect($parentImage)->not->toBe($variantImage)
        ->and($product->description)->not->toContain('alicdn.com')->and($product->description)->toContain('aliexpress-');
    Storage::assertExists([$parentImage, $variantImage]);
    app(ProductRepository::class)->delete($product->variants->first()->id);
    Storage::assertExists($parentImage);
});

it('fails safely on image errors and retries without creating partial products', function () {
    $fetcher = Mockery::mock(ImageFetcher::class);
    $fetcher->shouldReceive('fetch')->once()->andThrow(new RuntimeException('Image unavailable.'));
    app()->instance(ImageFetcher::class, $fetcher);
    $imports = app(ImportRepository::class);
    $draft = $imports->stage([aliExpressFixture(['images' => ['https://ae01.alicdn.com/kf/failure.jpg']])], null)[0];
    try {
        $imports->step($draft['id'], 1);
        test()->fail('Image failure did not stop import.');
    } catch (ValidationException) {
        expect($imports->draft($draft['id'])['state'])->toBe('failed')->and($imports->draft($draft['id'])['product_id'])->toBeNull();
    }
    $edited = $imports->saveDraft($draft['id'], 1, aliExpressFixture());
    expect($imports->step($draft['id'], $edited['revision'])['state'])->toBe('imported');
});

it('rejects existing SKUs without changing the existing product', function () {
    $existing = $this->createSimpleProduct();
    $imports = app(ImportRepository::class);
    $draft = $imports->stage([aliExpressFixture(['sku' => $existing->sku])], null)[0];
    try {
        $imports->step($draft['id'], 1);
        test()->fail('Existing SKU overwritten.');
    } catch (ValidationException) {
        expect($imports->draft($draft['id'])['product_id'])->toBeNull();
    }
    expect($existing->fresh()->supplier_url)->toBeNull();
});

// ==== Portable Files And AI Failover ====

it('round trips quoted CSV including exact variant objects', function () {
    $path = tempnam(sys_get_temp_dir(), 'ea-csv-');
    $handle = fopen($path, 'w');
    $row = aliExpressFixture(['name' => 'Quoted, name "example"']);
    fputcsv($handle, array_keys($row), ',', '"', '');
    fputcsv($handle, array_map(fn ($value) => is_array($value) ? json_encode($value) : $value, $row), ',', '"', '');
    fclose($handle);
    try {
        $rows = app(Payload::class)->file($path, 'csv');
        expect($rows[0]['name'])->toBe($row['name'])->and($rows[0]['reviewed'])->toBeFalse()->and($rows[0]['publish'])->toBeFalse();
    } finally {
        unlink($path);
    }
});

it('falls back to Groq after a Cloudflare rate limit and validates structured output', function () {
    app(SettingsRepository::class)->saveSettings(['cloudflare_account' => str_repeat('a', 32), 'cloudflare_key' => 'cf-test-key', 'groq_key' => 'groq-test-key']);
    $content = ['overview' => 'A wellness accessory.', 'features' => ['A supplied feature.'], 'specifications' => [], 'care' => [], 'included' => [], 'meta_title' => 'Wellness accessory', 'meta_description' => 'Verified product details.'];
    Http::preventStrayRequests();
    Http::fake([
        'api.cloudflare.com/*' => Http::response(['error' => 'Rate limited'], 429),
        'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode($content)]]]]),
    ]);
    $result = app(DescriptionWriter::class)->write(aliExpressFixture(), 'auto');
    expect($result['provider'])->toBe('groq')->and($result['description'])->toContain('<h3>Features</h3>', 'A supplied feature.');
    Http::assertSentCount(2);
});

it('keeps AI failures separate from saved product content', function () {
    app(SettingsRepository::class)->saveSettings(['groq_key' => 'test-key']);
    Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => '<script>alert(1)</script>']]]])]);
    $imports = app(ImportRepository::class);
    $draft = $imports->stage([aliExpressFixture()], null)[0];
    $this->loginAsAdmin();
    $this->postJson(route('admin.catalog.aliexpress.rewrite'), ['provider' => 'groq', 'payload' => $draft['payload']])->assertUnprocessable();
    expect($imports->draft($draft['id'])['payload']['description'])->toBe($draft['payload']['description']);
});

// ==== Permission Isolation ====

it('allows import operators but reserves credentials for settings permission', function () {
    $this->loginAsAdminWithPermissions(['catalog.aliexpress']);
    $this->getJson(route('admin.catalog.aliexpress.listing'))->assertOk();
    $this->putJson(route('admin.catalog.aliexpress.settings'), [])->assertUnauthorized();
});

it('denies catalog readers access to import actions', function () {
    $this->loginAsAdminWithPermissions(['catalog.products']);
    $this->getJson(route('admin.catalog.aliexpress.listing'))->assertUnauthorized();
    $this->postJson(route('admin.catalog.aliexpress.step', 1), ['revision' => 1])->assertUnauthorized();
});

// ==== Real Image Decoding And Public Boundaries ====

it('downloads and reencodes an actual raster image into temporary local storage', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake(['ae01.alicdn.com/*' => Http::response(file_get_contents(public_path('erosallure/brand/icon-192.png')), 200, ['Content-Type' => 'image/png'])]);
    $fetcher = new class extends ImageFetcher
    {
        /**
         * Resolve a fixture address without network DNS.
         */
        protected function publicAddress(string $host): string
        {
            return '8.8.8.8';
        }
    };
    $path = $fetcher->fetch('https://ae01.alicdn.com/kf/real-image.png', 1);
    $bytes = Storage::disk('local')->get($path);
    expect(getimagesizefromstring($bytes)['mime'])->toBe('image/webp');
    Http::assertSent(fn ($request) => $request->url() === 'https://ae01.alicdn.com/kf/real-image.png');
});

it('rejects redirect responses and non-image payloads', function (int $status, string $body) {
    Http::preventStrayRequests();
    Http::fake(['ae01.alicdn.com/*' => Http::response($body, $status, ['Location' => 'http://127.0.0.1/private', 'Content-Type' => 'image/png'])]);
    $fetcher = new class extends ImageFetcher
    {
        /**
         * Resolve a fixture address without network DNS.
         */
        protected function publicAddress(string $host): string
        {
            return '8.8.8.8';
        }
    };
    $fetcher->fetch('https://ae01.alicdn.com/kf/unsafe.png', 1);
})->with([[302, 'redirect'], [200, '<svg onload="alert(1)"></svg>']])->throws(RuntimeException::class);

it('does not fetch private or credential-bearing image URLs', function (string $url) {
    expect(ImageFetcher::url($url))->toBeNull();
})->with(['https://127.0.0.1/image.png', 'https://alicdn.com.evil.example/a.png', 'https://user:pass@ae01.alicdn.com/a.png', 'https://ae01.alicdn.com:8080/a.png', 'data:image/png;base64,AAAA', 'http://ae01.alicdn.com/a.png']);

it('keeps the imported configurable product compatible with the native cart', function () {
    $this->setConfig(['sales.checkout.shopping_cart.allow_guest_checkout' => '1']);
    $data = aliExpressFixture(['options' => ['Color'], 'publish' => true, 'variants' => [
        ['sku' => 'EA-CART-ROSE', 'attributes' => ['Color' => 'Rose'], 'cost' => 12, 'quantity' => 8],
        ['sku' => 'EA-CART-BLACK', 'attributes' => ['Color' => 'Black'], 'cost' => 14, 'quantity' => 0],
    ]]);
    $imports = app(ImportRepository::class);
    $draft = $imports->stage([$data], null)[0];
    $result = $imports->step($draft['id'], 1);
    $product = app(ProductRepository::class)->find($result['product_id']);
    $child = $product->variants->firstWhere('sku', 'EA-CART-ROSE');
    $this->postJson(route('shop.api.checkout.cart.store'), ['product_id' => $product->id, 'quantity' => 2, 'selected_configurable_option' => $child->id])->assertOk();
    $cart = Cart::getCart();
    expect($cart->items->first()->additional['selected_configurable_option'])->toEqual($child->id)
        ->and((float) $cart->items->first()->price)->toBe(28.0);
});

// ==== Rollback And Deleted Product Recovery ====

it('rolls back the complete catalog creation when indexing fails', function () {
    $indexer = Mockery::mock(Flat::class);
    $indexer->shouldReceive('refresh')->once()->andThrow(new RuntimeException('Fixture indexing failure.'));
    app()->instance(Flat::class, $indexer);
    $imports = app(ImportRepository::class);
    $draft = $imports->stage([aliExpressFixture(['sku' => 'EA-ROLLBACK-TEST'])], null)[0];
    try {
        $imports->step($draft['id'], 1);
        test()->fail('Failed indexing left a product behind.');
    } catch (ValidationException) {
        expect(DB::table('products')->where('sku', 'EA-ROLLBACK-TEST')->exists())->toBeFalse()
            ->and($imports->draft($draft['id'])['product_id'])->toBeNull();
    }
});

it('can stage the source again after the imported catalog product is deleted', function () {
    $imports = app(ImportRepository::class);
    $data = aliExpressFixture();
    $draft = $imports->stage([$data], null)[0];
    $result = $imports->step($draft['id'], 1);
    app(ProductRepository::class)->delete($result['product_id']);
    expect($imports->draft($draft['id'])['product_missing'])->toBeTrue()
        ->and($imports->draft($draft['id'])['edit_url'])->toBeNull();
    $reopened = $imports->stage([$data], null)[0];
    expect($reopened['state'])->toBe('draft')->and($reopened['product_id'])->toBeNull()
        ->and($reopened['revision'])->toBe(2)->and($reopened['payload']['reviewed'])->toBeFalse();
});

// ==== Installation And Capture Export Compatibility ====

it('serves an installable extension archive with all referenced files', function () {
    $this->loginAsAdmin();
    $response = $this->get(route('admin.catalog.aliexpress.extension'))->assertOk()->assertDownload('ErosAllure-AliExpress-Capture.zip');
    $path = $response->baseResponse->getFile()->getPathname();
    $archive = new ZipArchive;
    expect($archive->open($path))->toBeTrue();
    $manifest = json_decode($archive->getFromName('manifest.json'), true);
    expect($manifest['manifest_version'])->toBe(3);
    foreach (['background.js', 'extract.js', 'panel.js', 'panel.css', 'popup.html', 'popup.js'] as $name) {
        expect($archive->locateName($name))->not->toBeFalse();
    }
    $archive->close();
    unlink($path);
});

it('normalizes protocol-relative variant images for the downloader', function () {
    $data = aliExpressFixture(['options' => ['Color'], 'variants' => [
        ['attributes' => ['Color' => 'Rose'], 'cost' => 12, 'quantity' => 2, 'image' => '//ae01.alicdn.com/kf/image.jpg'],
    ]]);
    expect($data['variants'][0]['image'])->toBe('https://ae01.alicdn.com/kf/image.jpg');
});
