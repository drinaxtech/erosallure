<?php

namespace App\ErosAllure;

use Webkul\Shipping\Carriers\Free;

class ProductOfferPolicy
{
    /** Attach only the policy details supported by the store and the reviewed physical item. */
    public function apply(array $offer, array $terms): array
    {
        $offer['seller'] = [
            '@type' => 'Organization',
            '@id' => route('shop.home.index').'#organization',
            'name' => 'ErosAllure',
            'hasMerchantReturnPolicy' => [
                '@type' => 'MerchantReturnPolicy',
                'merchantReturnLink' => route('shop.cms.page', 'return-policy'),
            ],
        ];

        $days = $this->days($terms['return_days'] ?? null);

        if ($days > 0) {
            $offer['hasMerchantReturnPolicy'] = [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => 'US',
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                'merchantReturnDays' => $days,
                'itemCondition' => 'https://schema.org/NewCondition',
                'merchantReturnLink' => route('shop.cms.page', 'return-policy'),
            ];
        }

        $handling = $this->range($terms, 'handling');
        $transit = $this->range($terms, 'transit');

        if ($handling
            && $transit
            && $offer['priceCurrency'] === 'USD'
            && ($rate = app(Free::class)->calculate())
        ) {
            $offer['shippingDetails'] = [
                '@type' => 'OfferShippingDetails',
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'US'],
                'shippingRate' => ['@type' => 'MonetaryAmount', 'currency' => 'USD', 'value' => $rate->price],
                'deliveryTime' => [
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => $handling,
                    'transitTime' => $transit,
                ],
            ];
        }

        return $offer;
    }

    /** Require both endpoints for a handling or transit range in whole business days. */
    private function range(array $terms, string $key): ?array
    {
        $min = $this->days($terms[$key.'_min'] ?? null);
        $max = $this->days($terms[$key.'_max'] ?? null);

        if ($min === null
            || $max === null
            || $min > $max
        ) {
            return null;
        }

        return ['@type' => 'QuantitativeValue', 'minValue' => $min, 'maxValue' => $max, 'unitCode' => 'DAY'];
    }

    /** Preserve a verified same-day value and reject blank fields, booleans and example text. */
    private function days(mixed $value): ?int
    {
        if (! is_string($value)
            && ! is_int($value)
        ) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_INT, [
            'flags' => FILTER_NULL_ON_FAILURE,
            'options' => ['min_range' => 0],
        ]);
    }
}
