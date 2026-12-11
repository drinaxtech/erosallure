<?php

namespace App\ErosAllure;

use Webkul\Product\Contracts\Product;
use Webkul\Product\Helpers\SEO;

class ProductSEO extends SEO
{
    /**
     * Preserve live product data and explicitly describe the adult product audience.
     */
    public function getProductJsonLd($product, ?array $configuration = null)
    {
        $data = json_decode(parent::getProductJsonLd($product), true, 512, JSON_THROW_ON_ERROR);
        $data['hasAdultConsideration'] = 'https://schema.org/SexualContentConsideration';
        $data['audience'] = ['@type' => 'PeopleAudience', 'requiredMinAge' => 18];
        $data['description'] = trim(strip_tags((string) $product->description));
        $copy = $this->reviewedCopy($product);
        $subject = $this->selectedProduct($product, $copy ? $configuration : null);
        $identifiers = app(GoogleShopping\ProductDataRepository::class)->records([$subject->id])->get($subject->id, []);

        if ($subject->id !== $product->id) {
            $data['name'] = $subject->name;
            $data['url'] = route('shop.product_or_category.index', [$product->url_key, 'variant' => $subject->id]);

            if (isset($data['sku'])) {
                $data['sku'] = $subject->sku;
            }

            if (isset($data['image'])
                && ($images = $this->getProductImages($subject))
            ) {
                $data['image'] = $images;
            }
        }

        $gtin = GoogleShopping\Gtin::normalize($identifiers['gtin'] ?? '');

        if (GoogleShopping\Gtin::merchantEligible($gtin)) {
            $data['gtin'.strlen($gtin)] = $gtin;
        }

        if (! empty($identifiers['brand'])) {
            $data['brand'] = ['@type' => 'Brand', 'name' => $identifiers['brand']];
        }

        if (! empty($identifiers['mpn'])) {
            $data['mpn'] = $identifiers['mpn'];
        }

        if ($copy) {
            $data['@context'] = 'https://schema.org';
            $data['name'] = $copy['name'];
            $data['description'] = $copy['description'];

            if (isset($data['offers'])) {
                $terms = array_replace(config('erosallure-product-seo.terms'), $copy['terms'] ?? []);
                $data['offers'] = app(ProductOfferPolicy::class)->apply($this->offerFor($product, $subject), $terms);
            }
        }

        if (isset($data['categories'])) {
            $data['category'] = $data['categories'];
            unset($data['categories']);
        }

        if (isset($data['weight'])) {
            $unit = core()->getConfigData('general.general.locale_options.weight_unit');
            $weight = $subject->weight;
            unset($data['weight']);

            if ((float) $weight > 0
                && in_array($unit, ['kgs', 'lbs'], true)
            ) {
                $data['weight'] = ['@type' => 'QuantitativeValue', 'value' => (float) $weight, 'unitCode' => $unit === 'lbs' ? 'LBR' : 'KGM'];
            }
        }

        if (empty($data['aggregateRating']['reviewCount'])) {
            unset($data['aggregateRating']);
        }

        if (empty($data['review'])) {
            unset($data['review']);
        }

        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Match editorial copy only to the reviewed English listing in the default US channel. */
    public function reviewedCopy(Product $product): ?array
    {
        $copy = config('erosallure-product-seo.products', [])[$product->sku] ?? null;

        if (! is_array($copy)
            || blank($copy['url_key'] ?? null)
            || $copy['url_key'] !== $product->url_key
            || blank($copy['name'] ?? null)
            || blank($copy['description'] ?? null)
            || core()->getCurrentChannel()->code !== 'default'
            || app()->getLocale() !== 'en'
            || ! in_array($product->type, ['simple', 'configurable'], true)
        ) {
            return null;
        }

        return $copy;
    }

    /** Preserve the native offer entry point for callers outside the storefront. */
    public function getProductOffers($product)
    {
        return $this->offerFor($product, $this->selectedProduct($product));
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
    protected function selectedProduct($product, ?array $configuration = null)
    {
        if ($product->type !== 'configurable') {
            return $product;
        }

        $id = $configuration === null ? request()->integer('variant') : $this->initialVariant($configuration);
        $variant = $id ? $product->variants->firstWhere('id', $id) : null;

        return $variant?->status ? $variant : $product;
    }

    /** Follow the same option order and compatible combinations as the storefront's initial selection. */
    private function initialVariant(array $configuration): ?int
    {
        if (! empty($configuration['requested_variant'])) {
            return $configuration['requested_variant'];
        }

        $allowed = array_keys($configuration['index']);

        foreach ($configuration['attributes'] as $attribute) {
            foreach ($attribute['options'] as $option) {
                $matches = array_intersect($option['products'], $allowed);

                if ($matches) {
                    $allowed = $matches;

                    continue 2;
                }
            }

            return null;
        }

        return $allowed ? reset($allowed) : null;
    }

    /** Use the selected sellable unit for the price, availability and exact purchase URL. */
    private function offerFor(Product $product, Product $subject): array
    {
        return array_merge(parent::getProductOffers($subject), [
            'url' => route('shop.product_or_category.index', array_filter([$product->url_key, 'variant' => $subject->id !== $product->id ? $subject->id : null])),
            'price' => core()->convertPrice($subject->getTypeInstance()->getMinimalPrice()),
            'availability' => $subject->isSaleable() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        ]);
    }
}
