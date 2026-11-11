<?php

namespace App\ErosAllure;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\CMS\Repositories\PageRepository;

class DiscoveryRepository extends PageRepository
{
    /**
     * Read the current channel's published CMS paths.
     */
    public function pagePaths($channel): Collection
    {
        return DB::table('cms_page_translations')
            ->join('cms_page_channels', 'cms_page_channels.cms_page_id', '=', 'cms_page_translations.cms_page_id')
            ->where('channel_id', $channel->id)->where('locale', core()->getCurrentLocale()->code)
            ->where('url_key', '!=', '')->pluck('url_key')->unique();
    }

    /**
     * Restrict catalog discovery to published products in this channel and locale.
     */
    public function products($channel): Builder
    {
        return DB::table('product_flat')->where('channel', $channel->code)
            ->where('locale', core()->getCurrentLocale()->code)->where('status', 1)
            ->where('visible_individually', 1)->whereNotNull('url_key')->where('url_key', '!=', '');
    }

    /**
     * Discover visible categories inside this channel's category tree.
     */
    public function categoryPaths($channel): Collection
    {
        $root = app(CategoryRepository::class)->find($channel->root_category_id);

        return $root ? $root->descendants()->where('status', 1)->with('translations')->get()
            ->map(fn ($category) => $category->translate(core()->getCurrentLocale()->code)?->slug)->filter()->unique() : collect();
    }
}
