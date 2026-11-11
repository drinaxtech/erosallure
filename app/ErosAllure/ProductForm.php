<?php

namespace App\ErosAllure;

class ProductForm extends \Webkul\Admin\Http\Requests\ProductForm
{
    /**
     * Keep Bagisto validation and validate private supplier fields for products and variants.
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'supplier_url' => ['nullable', 'string', 'max:2048', new SupplierUrl],
            'supplier_variants' => ['sometimes', 'array'],
            'supplier_variants.*' => ['nullable', 'string', 'max:2048', new SupplierUrl],
        ]);
    }
}
