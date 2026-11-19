<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Http\Request;
use Webkul\FPC\CacheProfiles\FullPageCacheProfile;

class CacheProfile extends FullPageCacheProfile
{
    /**
     * Render variant deep links freshly instead of sharing the default product page cache.
     */
    public function enabled(Request $request): bool
    {
        if ($request->routeIs('shop.product_or_category.index') && $request->query->has('variant')) {
            return false;
        }

        return parent::enabled($request);
    }
}
