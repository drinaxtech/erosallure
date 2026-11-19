{!! view_render_event('bagisto.shop.checkout.onepage.shipping_methods.before') !!}

<!-- Accordion Blade Component -->
<x-shop::accordion class="overflow-hidden border-b-0! max-md:rounded-lg max-md:border-none! max-md:bg-gray-100!">
    <!-- Accordion Blade Component Header -->
    <x-slot:header class="px-0 py-4 max-md:p-3 max-md:text-sm max-md:font-medium max-sm:p-2">
        <div class="flex items-center justify-between">
            <h2 class="text-2xl font-medium max-md:text-base">
                @lang('shop::app.checkout.onepage.shipping.shipping-method')
            </h2>
        </div>
    </x-slot>

    <!-- Accordion Blade Component Content -->
    <x-slot:content class="mt-8 p-0! max-md:mt-0 max-md:rounded-t-none max-md:border max-md:border-t-0 max-md:p-4!">
        <p v-if="! Object.values(shippingMethods).some(group => group.rates.length)" role="status">
            @lang('shop::app.categories.filters.search.no-options-available')
            <button type="button" class="underline" @click="editAddress">
                @lang('shop::app.checkout.onepage.address.back')
            </button>
        </p>

        <div class="flex flex-wrap gap-8 max-md:gap-4 max-sm:gap-2.5">
            <template v-for="(method, carrier) in shippingMethods" :key="carrier">
                {!! view_render_event('bagisto.shop.checkout.onepage.shipping_method.before') !!}

                <div
                    class="relative max-w-54.5 select-none max-md:max-w-full max-md:flex-auto"
                    v-for="rate in method.rates"
                    :key="rate.method"
                >
                    <input
                        type="radio"
                        name="shipping_method"
                        :id="rate.method"
                        :value="rate.method"
                        class="peer sr-only"
                        v-model="shippingChoice"
                        :disabled="busy"
                        @change="saveShipping(rate.method)"
                    >

                    <label
                        class="icon-radio-unselect peer-checked:icon-radio-select absolute top-5 cursor-pointer text-2xl text-navyBlue ltr:right-5 rtl:left-5 peer-focus-visible:ring-2 peer-focus-visible:ring-navyBlue peer-focus-visible:ring-offset-2 rounded-sm"
                        :for="rate.method"
                    >
                    </label>

                    <label
                        class="block cursor-pointer rounded-xl border border-zinc-200 p-5 max-sm:flex max-sm:gap-4 max-sm:rounded-lg max-sm:px-4 max-sm:py-2.5 peer-focus-visible:ring-2 peer-focus-visible:ring-navyBlue peer-focus-visible:border-navyBlue"
                        :for="rate.method"
                    >
                        <span class="icon-flate-rate text-6xl text-navyBlue max-sm:text-5xl"></span>

                        <div>
                            <p class="mt-1.5 text-2xl font-semibold max-md:text-base">
                                @{{ rate.base_formatted_price }}
                            </p>

                            <p class="mt-2.5 text-xs font-medium max-md:mt-1 max-sm:mt-0 max-sm:font-normal max-sm:text-zinc-500">
                                <span class="font-medium">@{{ rate.method_title }}</span> - @{{ rate.method_description }}
                            </p>
                        </div>
                    </label>
                </div>

                {!! view_render_event('bagisto.shop.checkout.onepage.shipping_method.after') !!}
            </template>
        </div>
    </x-slot>
</x-shop::accordion>

{!! view_render_event('bagisto.shop.checkout.onepage.shipping_methods.after') !!}
