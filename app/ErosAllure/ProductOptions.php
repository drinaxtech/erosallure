<?php

namespace App\ErosAllure;

use Webkul\Product\Helpers\ConfigurableOption;

class ProductOptions
{
    /**
     * Common supplier color labels used when an explicit swatch is not configured.
     */
    protected const COLORS = [
        'black' => '#252525', 'white' => '#ffffff', 'red' => '#c73745',
        'rose' => '#c43872', 'rose red' => '#c43872', 'rose gold' => '#b66e7b',
        'pink' => '#f5b4c5', 'light pink' => '#f8d0db', 'hot pink' => '#e13286',
        'dusty pink' => '#b87d8c', 'purple' => '#9745bf', 'violet' => '#8654aa',
        'lavender' => '#bba7d7', 'lilac' => '#c2abd5', 'plum' => '#71436c',
        'burgundy' => '#783047', 'wine red' => '#832c48', 'ruby' => '#ad244b',
        'blue' => '#4772ba', 'navy' => '#263c60', 'navy blue' => '#263c60',
        'light blue' => '#aed7eb', 'sky blue' => '#8bc7e5', 'teal' => '#217b80',
        'turquoise' => '#56bcb7', 'green' => '#548361', 'mint' => '#b4d9c4',
        'yellow' => '#efd163', 'orange' => '#da8a45', 'brown' => '#975b35',
        'coffee' => '#50332f', 'coffee brown' => '#50332f', 'chocolate' => '#674436',
        'beige' => '#d9c8b3', 'nude' => '#d8b39c', 'skin' => '#d8b39c',
        'skin color' => '#d8b39c', 'flesh' => '#d8b39c', 'ivory' => '#f4ede1',
        'cream' => '#f5e9cd', 'gray' => '#929497', 'grey' => '#929497',
        'silver' => '#c0c3c7', 'gold' => '#c7aa62', 'champagne' => '#d8c69f',
        'transparent' => '#f1f4f4', 'clear' => '#f1f4f4',
    ];

    /**
     * Decorate native option data without changing saleability, prices, images or variant combinations.
     */
    public function configuration($product): array
    {
        $helper = app(request()->integer('variant') ? GoogleShopping\VariantOptions::class : ConfigurableOption::class);
        $config = $helper->getConfigurationConfig($product);
        $config['requested_variant'] = isset($config['index'][request()->integer('variant')]) ? request()->integer('variant') : null;
        $config['variant_saleable'] = collect($helper->getAllowedVariants($product))->mapWithKeys(fn ($variant) => [$variant->id => (bool) $variant->isSaleable()])->all();
        $attributes = $helper->getAllowAttributes($product)->keyBy('id');

        foreach ($config['attributes'] as &$attribute) {
            $model = $attributes->get($attribute['id']);
            $attribute['display_type'] = $this->isColor($attribute, $model?->admin_name) ? 'color' : 'text';

            foreach ($attribute['options'] as &$option) {
                $option['display_color'] = $attribute['display_type'] === 'color'
                    ? $this->color($attribute['swatch_type'] === 'color' ? $option['swatch_value'] : null, $option['label'])
                    : null;
            }
            unset($option);
        }
        unset($attribute);

        return $config;
    }

    /**
     * Prefer explicit color values and leave unknown supplier names visibly unidentified.
     */
    public function color(?string $value, string $label): ?string
    {
        $value = trim($value ?? '');

        if (preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{4}|[a-f0-9]{6}|[a-f0-9]{8})$/i', $value)) {
            return $value;
        }

        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*(0(?:\.\d+)?|1(?:\.0+)?))?\s*\)$/i', $value, $channels)) {
            if (max((int) $channels[1], (int) $channels[2], (int) $channels[3]) <= 255) {
                return $value;
            }
        }

        return self::COLORS[$this->normalize($value)] ?? self::COLORS[$this->normalize($label)] ?? null;
    }

    /**
     * Recognize native and imported color attributes independently of their generated code.
     */
    protected function isColor(array $attribute, ?string $adminName): bool
    {
        return $attribute['swatch_type'] === 'color'
            || in_array($this->normalize($adminName ?? ''), ['color', 'colour'], true)
            || in_array($this->normalize($attribute['label']), ['color', 'colour'], true)
            || (bool) preg_match('/(?:^|_)(?:color|colour)$/i', $attribute['code']);
    }

    /**
     * Normalize labels without guessing a color from a partial supplier description.
     */
    protected function normalize(string $value): string
    {
        return strtolower(trim(preg_replace('/[\s_-]+/u', ' ', $value)));
    }
}
