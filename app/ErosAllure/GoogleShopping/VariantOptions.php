<?php

namespace App\ErosAllure\GoogleShopping;

use Webkul\Product\Helpers\ConfigurableOption;

class VariantOptions extends ConfigurableOption
{
    /**
     * Include an explicitly linked enabled variant even when it is currently sold out.
     */
    public function getAllowedVariants($product)
    {
        $variants = parent::getAllowedVariants($product);
        $id = request()->integer('variant');

        if (! $id || collect($variants)->contains('id', $id)) {
            return $variants;
        }

        $variant = $product->variants->firstWhere('id', $id);

        if ($variant?->status) {
            $variants[] = $variant;
        }

        return $variants;
    }
}
