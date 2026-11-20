<?php

use App\ErosAllure\Catalog\CategoryChoices;
use App\ErosAllure\Catalog\DepartmentElasticSearch;
use App\ErosAllure\Catalog\DepartmentInstaller;
use App\ErosAllure\GoogleShopping\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Category\Models\Category;
use Webkul\Product\Enums\SearchContextEnum;
use Webkul\Product\Repositories\ProductRepository;

it('installs the same eight departments and forty localized leaves on repeated runs', function () {
    $installer = app(DepartmentInstaller::class);
    $installer->install();
    $original = DB::table('ea_catalog_nodes')->orderBy('code')->pluck('category_id', 'code');
    $installer->install();

    expect(DB::table('ea_catalog_nodes')->where('department', true)->count())->toBe(8)
        ->and(DB::table('ea_catalog_nodes')->where('department', false)->count())->toBe(40)
        ->and(DB::table('ea_catalog_nodes')->orderBy('code')->pluck('category_id', 'code')->all())->toBe($original->all());

    $category = Category::findOrFail($original['wand-massagers']);
    expect($category->parent_id)->toBe($original['vibrators'])
        ->and($category->translate('en')->meta_description)->not->toBeEmpty();
});

it('lists cross-listed merchandise once for the whole department and keeps the price filter consistent', function () {
    $nodes = DB::table('ea_catalog_nodes')->pluck('category_id', 'code');
    $product = $this->createSimpleProduct(['price' => ['float_value' => 67], 'status' => ['boolean_value' => true], 'visible_individually' => ['boolean_value' => true]]);
    $product->categories()->sync([$nodes['wand-massagers'], $nodes['rabbit-vibrators']]);
    $legacy = $this->createSimpleProduct(['price' => ['float_value' => 24], 'status' => ['boolean_value' => true], 'visible_individually' => ['boolean_value' => true]]);
    $legacy->categories()->sync([$nodes['vibrators']]);

    $response = $this->getJson(route('shop.api.products.index', ['category_id' => $nodes['vibrators']]))->assertOk();
    $ids = collect($response->json('data'))->pluck('id');
    expect($ids->filter(fn ($id) => $id === $product->id))->toHaveCount(1)
        ->and($ids)->toContain($legacy->id)
        ->and(app(ProductRepository::class)->setSearchContext(SearchContextEnum::STOREFRONT)->getMaxPrice(['category_id' => $nodes['vibrators']]))->toEqual(67);
    $single = $this->getJson(route('shop.api.products.index', ['category_id' => $nodes['wand-massagers']]))->assertOk();
    expect(collect($single->json('data'))->pluck('id'))->toContain($product->id)->not->toContain($legacy->id);

    $engine = app('product.search.engine.elastic');
    expect($engine)->toBeInstanceOf(DepartmentElasticSearch::class);
    $branches = app(CategoryChoices::class)->listingIds($nodes['vibrators']);
    expect($engine->getFilters(['ea_department_ids' => $branches])['filter'])->toContain(['terms' => ['category_ids' => $branches]]);
});

it('accepts specific leaves or an existing direct assignment and rejects new branch assignments', function () {
    $nodes = DB::table('ea_catalog_nodes')->pluck('category_id', 'code');
    $root = core()->getDefaultChannel()->root_category_id;
    $choices = app(CategoryChoices::class);
    $choices->validateSelection([$nodes['wand-massagers'], $nodes['app-controlled-toys']], $root, [], true);
    $choices->validateSelection([$nodes['vibrators']], $root, [$nodes['vibrators']]);
    foreach ([$root, $nodes['vibrators'], 999999999] as $invalid) {
        expect(fn () => $choices->validateSelection([$invalid], $root, [], true))->toThrow(ValidationException::class);
    }
});

it('keeps assigned and edited categories on rollback and adopts their existing IDs on reinstall', function () {
    $nodes = DB::table('ea_catalog_nodes')->pluck('category_id', 'code');
    $used = Category::findOrFail($nodes['wand-massagers']);
    $used->products()->attach($this->createSimpleProduct()->id);
    $edited = Category::findOrFail($nodes['rabbit-vibrators']);
    $edited->translate('en')->update(['meta_description' => 'A merchant edit']);
    $mapped = $nodes['prostate-massagers'];
    $draftCategory = $nodes['automatic-masturbators'];
    app(SettingsRepository::class)->saveSettings(['category_map' => [$mapped => '778']]);
    DB::table('ea_aliexpress_imports')->insert(['source_id' => '1077100000001', 'payload' => json_encode(['categories' => [$draftCategory]]), 'media' => '[]']);
    $unused = $nodes['thrusting-vibrators'];

    $installer = app(DepartmentInstaller::class);
    $installer->rollback();
    expect(Category::find($unused))->toBeNull()
        ->and(Category::find($mapped))->not->toBeNull()->and(Category::find($draftCategory))->not->toBeNull()
        ->and($used->fresh()->products()->count())->toBe(1)
        ->and($edited->fresh()->translate('en')->meta_description)->toBe('A merchant edit');
    DB::table('ea_catalog_nodes')->delete();
    $installer->install();
    expect(DB::table('ea_catalog_nodes')->where('code', 'wand-massagers')->value('category_id'))->toBe($used->id)
        ->and(DB::table('ea_catalog_nodes')->where('code', 'rabbit-vibrators')->value('created_hash'))->toBeNull();

    $recreated = Category::findOrFail(DB::table('ea_catalog_nodes')->where('code', 'thrusting-vibrators')->value('category_id'));
    expect($recreated->translate('en')->slug)->toBe('thrusting-vibrators')->and($recreated->url)->toBe(url('thrusting-vibrators'));
});

it('links the configure screen to the existing credential editor for an authorized administrator', function () {
    $this->loginAsAdmin();
    $this->get(route('admin.configuration.index', ['slug' => 'catalog', 'slug2' => 'products']))
        ->assertOk()->assertSee('Manage Cloudflare Workers AI and Groq credentials')
        ->assertSee(route('admin.catalog.aliexpress.index', ['settings' => 'ai']).'#ea-content-settings', false);
});
