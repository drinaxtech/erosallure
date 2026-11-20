<?php

namespace App\ErosAllure;

use Webkul\Product\Repositories\ProductRepository;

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
            'google_products' => ['sometimes', 'array'],
            'google_products.*' => ['array:gtin,brand,mpn,identifier_status,condition,excluded,ai_description,ai_title,private_label'],
            'google_products.*.gtin' => ['nullable', 'string', 'max:30', new GoogleShopping\Gtin],
            'google_products.*.private_label' => ['sometimes', 'boolean'],
            'google_products.*.brand' => ['nullable', 'string', 'max:70'],
            'google_products.*.mpn' => ['nullable', 'string', 'max:70'],
            'google_products.*.identifier_status' => ['required', 'in:unknown,assigned,not_assigned'],
            'google_products.*.condition' => ['required', 'in:new,used,refurbished'],
            'google_products.*.excluded' => ['required', 'boolean'],
            'google_products.*.ai_description' => ['required', 'boolean'],
            'google_products.*.ai_title' => ['required', 'boolean'],
        ]);
    }

    /** Keep saved legacy branches available while requiring a leaf for new department assignments. */
    protected function passedValidation(): void
    {
        parent::passedValidation();

        if ($this->has('categories')) {
            $product = app(ProductRepository::class)->find($this->route('id'));
            app(Catalog\CategoryChoices::class)->validateSelection(
                (array) $this->input('categories'), core()->getRequestedChannel()->root_category_id,
                $product ? $product->categories()->pluck('categories.id')->all() : [],
            );
        }
    }
}
