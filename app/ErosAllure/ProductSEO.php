<?php

namespace App\ErosAllure;

use Webkul\Product\Helpers\SEO;

class ProductSEO extends SEO
{
    /**
     * Preserve live product data and explicitly describe the adult product audience.
     */
    public function getProductJsonLd($product)
    {
        $data = json_decode(parent::getProductJsonLd($product), true, 512, JSON_THROW_ON_ERROR);
        $data['hasAdultConsideration'] = 'https://schema.org/SexualContentConsideration';
        $data['audience'] = ['@type' => 'PeopleAudience', 'requiredMinAge' => 18];
        $data['description'] = trim(strip_tags((string) $product->description));

        if (empty($data['aggregateRating']['reviewCount'])) {
            unset($data['aggregateRating']);
        }

        if (empty($data['review'])) {
            unset($data['review']);
        }

        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Advertise the actual purchase URL and current stock state instead of a fixed in-stock claim.
     */
    public function getProductOffers($product)
    {
        return array_merge(parent::getProductOffers($product), [
            'url' => route('shop.product_or_category.index', $product->url_key),
            'availability' => $product->isSaleable() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        ]);
    }

    /**
     * Describe the current category instead of repeating the website's home URL.
     */
    public function getCategoryJsonLd($category)
    {
        return json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $category->name,
            'description' => trim(strip_tags((string) $category->description)),
            'url' => route('shop.product_or_category.index', $category->slug),
            'isPartOf' => ['@type' => 'WebSite', 'name' => 'ErosAllure', 'url' => route('shop.home.index')],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    }
}
