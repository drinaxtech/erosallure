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
        $subject = $this->selectedProduct($product);
        $identifiers = app(GoogleShopping\ProductDataRepository::class)->records([$subject->id])->get($subject->id, []);

        if ($subject->id !== $product->id) {
            $data['name'] = $subject->name;
            $data['sku'] = $subject->sku;
            $data['url'] = route('shop.product_or_category.index', [$product->url_key, 'variant' => $subject->id]);
            $images = $this->getProductImages($subject);

            if ($images) {
                $data['image'] = $images;
            }
        }

        if (GoogleShopping\Gtin::valid($identifiers['gtin'] ?? '')) {
            $data['gtin'.strlen($identifiers['gtin'])] = $identifiers['gtin'];
        }

        if (! empty($identifiers['brand'])) {
            $data['brand'] = ['@type' => 'Brand', 'name' => $identifiers['brand']];
        }

        if (! empty($identifiers['mpn'])) {
            $data['mpn'] = $identifiers['mpn'];
        }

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
        $subject = $this->selectedProduct($product);

        return array_merge(parent::getProductOffers($subject), [
            'url' => route('shop.product_or_category.index', array_filter([$product->url_key, 'variant' => $subject->id !== $product->id ? $subject->id : null])),
            'price' => core()->convertPrice($subject->getTypeInstance()->getMinimalPrice()),
            'availability' => $subject->isSaleable() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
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

    /**
     * Select only an enabled child of this product for variant-specific structured data.
     */
    protected function selectedProduct($product)
    {
        if ($product->type === 'configurable' && request()->integer('variant')) {
            $variant = $product->variants->firstWhere('id', request()->integer('variant'));

            if ($variant?->status) {
                return $variant;
            }
        }

        return $product;
    }
}
