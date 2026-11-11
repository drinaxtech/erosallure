<?php

namespace App\ErosAllure;

use Illuminate\Http\Response;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapIndex;

class SitemapController extends \Webkul\Shop\Http\Controllers\SitemapController
{
    /**
     * Catalog URLs per sitemap, keeping large stores below sitemap protocol limits.
     */
    public const PAGE_SIZE = 2000;

    /**
     * Add live discovery files while retaining existing generated sitemaps.
     */
    public function index(): Response
    {
        $existing = parent::index();
        $document = simplexml_load_string($existing->getContent());
        $index = SitemapIndex::create();

        foreach ($document->sitemap ?? [] as $sitemap) {
            $index->add((string) $sitemap->loc);
        }

        $index->add(route('shop.erosallure.sitemap_pages'));
        $count = app(DiscoveryRepository::class)->products(core()->getCurrentChannel())->count();

        for ($page = 1; $page <= (int) ceil($count / self::PAGE_SIZE); $page++) {
            $index->add(route('shop.erosallure.sitemap_products', ['page' => $page]));
        }

        return response($index->render(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Include crawlable home, help and category URLs immediately after migration.
     */
    public function pages(): Response
    {
        $repository = app(DiscoveryRepository::class);
        $channel = core()->getCurrentChannel();
        $sitemap = Sitemap::create()->add(route('shop.home.index'))->add(route('shop.home.contact_us'));

        foreach ($repository->pagePaths($channel) as $slug) {
            $sitemap->add(route('shop.cms.page', $slug));
        }

        foreach ($repository->categoryPaths($channel) as $slug) {
            $sitemap->add(route('shop.product_or_category.index', $slug));
        }

        return response($sitemap->render(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Publish a bounded page of current product URLs without exposing supplier links.
     */
    public function products(int $page): Response
    {
        abort_if($page < 1, 404);
        $paths = app(DiscoveryRepository::class)->products(core()->getCurrentChannel())
            ->orderBy('product_id')->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE)->pluck('url_key');
        abort_if($paths->isEmpty(), 404);
        $sitemap = Sitemap::create();

        foreach ($paths as $slug) {
            $sitemap->add(route('shop.product_or_category.index', $slug));
        }

        return response($sitemap->render(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Keep private areas out of crawling while allowing noindex directives on search results.
     */
    public function robots(): Response
    {
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        $lines = ['User-agent: *'];

        foreach ([config('app.admin_url', 'admin'), 'customer', 'checkout', 'appearance-preview'] as $path) {
            $lines[] = 'Disallow: '.$base.'/'.trim($path, '/');
        }

        $lines[] = 'Sitemap: '.route('shop.sitemap.index');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
