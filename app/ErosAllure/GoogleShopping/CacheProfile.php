<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Http\Request;
use Webkul\FPC\CacheProfiles\FullPageCacheProfile;

class CacheProfile extends FullPageCacheProfile
{
    /**
     * Keep variant offers and paginated category introductions out of the base URL's cache.
     */
    public function enabled(Request $request): bool
    {
        if ($request->routeIs('shop.product_or_category.index')
            && ($request->query->has('variant') || $request->integer('page', 1) > 1)
        ) {
            return false;
        }

        return parent::enabled($request);
    }
}
