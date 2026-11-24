<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Sitemap\Repositories\SitemapRepository;
use Webkul\Sitemap\Jobs\ProcessSitemap;

return new class extends Migration {
    public $withinTransaction = false;

    public function up(): void
    {
        if (!core()->getConfigData('general.sitemap.settings.enabled')) {
            throw new \RuntimeException('Enable Sitemap in Bagisto configuration, then rerun this migration.');
        }
        if ((int)core()->getConfigData('general.sitemap.file_limits.max_url_per_file') <= 0) {
            throw new \RuntimeException('Configure a positive maximum URLs per sitemap before running.');
        }
        $channel = app(ChannelRepository::class)->findOneByField('code',config('erosallure-catalog-import.import_channel','default'));
        if (!$channel) throw new \RuntimeException('Catalog import channel missing.');
        $repo = app(SitemapRepository::class);
        $existing = $repo->scopeQuery(fn($q)=>$q->whereHas('channels',fn($sub)=>$sub->where('channel_id',$channel->id)))->all();
        if ($existing->isEmpty()) $existing = collect([$repo->create(['file_name'=>'sitemap.xml','path'=>'/','channels'=>[$channel->id]])]);
        foreach ($existing as $sitemap) ProcessSitemap::dispatchSync($sitemap);
    }

    public function down(): void
    {
        // Preserve the existing sitemap configuration and public files.
    }
};
