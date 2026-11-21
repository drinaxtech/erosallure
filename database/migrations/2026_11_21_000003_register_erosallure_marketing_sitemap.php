<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Webkul\Sitemap\Repositories\SitemapRepository;
use Webkul\Sitemap\Jobs\ProcessSitemap;

return new class extends Migration
{
    /** Register a native, editable Bagisto sitemap under Marketing → Search & SEO → Sitemaps. */
    public function up(): void
    {
        $channelIds = DB::table('channels')->pluck('id')->all();

        if (! $channelIds) {
            throw new \RuntimeException('Sitemap requires an installed Bagisto channel.');
        }

        foreach (['catalog.rich_snippets.products.enable', 'general.sitemap.settings.enabled'] as $code) {
            if (! DB::table('core_config')->where('code', $code)->exists()) {
                DB::table('core_config')->insert([
                    'code' => $code, 'value' => '1', 'channel_code' => null, 'locale_code' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $repository = app(SitemapRepository::class);
        $sitemap = $repository->findOneByField('file_name', 'sitemap.xml');

        if (! $sitemap) {
            $sitemap = $repository->create([
                'file_name' => 'sitemap.xml', 'path' => '/', 'channels' => $channelIds,
            ]);
        }

        if (core()->getConfigData('general.sitemap.settings.enabled')) {
            ProcessSitemap::dispatchSync($sitemap);
        }
    }

    /** Preserve any merchant-managed sitemap definitions during rollback. */
    public function down(): void
    {
    }
};
