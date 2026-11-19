<div class="mt-4 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-900">
    <h2 class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('erosallure.supplier-heading')</h2>
    <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">@lang('erosallure.supplier-help')</p>

    <x-admin::form.control-group>
        <x-admin::form.control-group.label for="supplier_url">@lang('erosallure.supplier-url')</x-admin::form.control-group.label>
        <x-admin::form.control-group.control
            type="text"
            id="supplier_url"
            name="supplier_url"
            :value="old('supplier_url', $product->supplier_url)"
            :label="trans('erosallure.supplier-url')"
            placeholder="https://supplier.example/product"
            maxlength="2048"
            inputmode="url"
            autocomplete="off"
        />
        <x-admin::form.control-group.error control-name="supplier_url" />
    </x-admin::form.control-group>

    @if ($product->type === 'configurable')
        <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">@lang('erosallure.variant-help')</p>
        @foreach ($product->variants as $variant)
            <x-admin::form.control-group>
                <x-admin::form.control-group.label :for="'supplier_variant_'.$variant->id">{{ $variant->sku }}</x-admin::form.control-group.label>
                <x-admin::form.control-group.control
                    type="text"
                    :id="'supplier_variant_'.$variant->id"
                    :name="'supplier_variants['.$variant->id.']'"
                    :value="old('supplier_variants.'.$variant->id, $variant->supplier_url)"
                    :label="$variant->sku"
                    maxlength="2048"
                    inputmode="url"
                    autocomplete="off"
                    placeholder="https://supplier.example/product-variant"
                />
                <x-admin::form.control-group.error :control-name="'supplier_variants.'.$variant->id" />
            </x-admin::form.control-group>
        @endforeach
    @endif
</div>
