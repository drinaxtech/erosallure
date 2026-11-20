@php
    $googleProducts = collect([$product])->merge($product->type === 'configurable' ? $product->variants : []);
    $googleRepository = app(\App\ErosAllure\GoogleShopping\ProductDataRepository::class);
    $googleRecords = $googleRepository->records($googleProducts->pluck('id')->all());
    $brandSuggestions = $googleRepository->brandSuggestions($googleProducts, $googleRecords);
@endphp
<section class="mt-4 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-900">
    <h2 class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('erosallure-google.identifiers')</h2>
    <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">@lang('erosallure-google.gtin-help')</p>
    @foreach ($googleProducts as $googleProduct)
        @php($googleData = array_replace($googleRepository->defaults(), $googleRecords->get($googleProduct->id, [])))
        <details class="mb-4 rounded border p-3 dark:border-gray-800" @if ($loop->first) open @endif>
            <summary class="cursor-pointer font-semibold">{{ $googleProduct->sku }} @if ($googleProduct->type === 'configurable') (@lang('erosallure-google.parent')) @endif</summary>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach (['gtin', 'brand', 'mpn'] as $googleField)
                    <x-admin::form.control-group>
                        <x-admin::form.control-group.label :for="'google_'.$googleProduct->id.'_'.$googleField">{{ trans('erosallure-google.'.$googleField) }}</x-admin::form.control-group.label>
                        <x-admin::form.control-group.control type="text" :id="'google_'.$googleProduct->id.'_'.$googleField" :name="'google_products['.$googleProduct->id.']['.$googleField.']'" :value="old('google_products.'.$googleProduct->id.'.'.$googleField, ($googleField === 'brand' ? $brandSuggestions[$googleProduct->id] : $googleData[$googleField]))" :maxlength="$googleField === 'gtin' ? 30 : 70" :label="trans('erosallure-google.'.$googleField)" autocomplete="off" />
                        <x-admin::form.control-group.error :control-name="'google_products.'.$googleProduct->id.'.'.$googleField" />
                    </x-admin::form.control-group>
                @endforeach
                <div>
                    <input type="hidden" name="google_products[{{ $googleProduct->id }}][private_label]" value="0">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="google_products[{{ $googleProduct->id }}][private_label]" value="1"
                            @checked(old('google_products.'.$googleProduct->id.'.private_label', $googleData['private_label']))>
                        @lang('erosallure-catalog.private-label')
                    </label>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">@lang('erosallure-catalog.private-help')</p>
                </div>
                @foreach (['identifier_status' => ['unknown', 'assigned', 'not_assigned'], 'condition' => ['new', 'used', 'refurbished'], 'excluded' => [0, 1], 'ai_description' => [0, 1], 'ai_title' => [0, 1]] as $googleField => $googleOptions)
                    <x-admin::form.control-group>
                        <x-admin::form.control-group.label :for="'google_'.$googleProduct->id.'_'.$googleField">{{ trans('erosallure-google.'.str_replace('_', '-', $googleField)) }}</x-admin::form.control-group.label>
                        <x-admin::form.control-group.control type="select" :id="'google_'.$googleProduct->id.'_'.$googleField" :name="'google_products['.$googleProduct->id.']['.$googleField.']'" :value="(string) old('google_products.'.$googleProduct->id.'.'.$googleField, is_bool($googleData[$googleField]) ? (int) $googleData[$googleField] : $googleData[$googleField])" :label="trans('erosallure-google.'.str_replace('_', '-', $googleField))">
                            @foreach ($googleOptions as $googleOption)<option value="{{ $googleOption }}">{{ trans('erosallure-google.'.(is_int($googleOption) ? ($googleOption ? 'yes' : 'no') : str_replace('_', '-', $googleOption))) }}</option>@endforeach
                        </x-admin::form.control-group.control>
                        <x-admin::form.control-group.error :control-name="'google_products.'.$googleProduct->id.'.'.$googleField" />
                    </x-admin::form.control-group>
                @endforeach
            </div>
        </details>
    @endforeach
</section>
