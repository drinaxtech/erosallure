@if (core()->getConfigData('general.design.categories.category_view') === 'sidebar')
    <x-shop::drawer position="left" width="440px">
        <x-slot:toggle>
            <button type="button" class="ea-browse-trigger"><span class="icon-hamburger" aria-hidden="true"></span>@lang('erosallure-catalog.shop-categories')</button>
        </x-slot>
        <x-slot:header><h2 class="text-xl font-semibold">@lang('erosallure-catalog.shop-categories')</h2></x-slot>
        <x-slot:content>
            <nav v-pre class="ea-browse-mobile" aria-label="@lang('erosallure-catalog.shop-categories')">
                @include('erosallure.storefront.category-links', ['nodes' => $departments])
            </nav>
        </x-slot>
    </x-shop::drawer>
@else
    <details v-pre class="ea-browse-menu" data-ea-category-menu>
        <summary class="ea-browse-trigger"><span class="icon-hamburger" aria-hidden="true"></span>@lang('erosallure-catalog.shop-categories')</summary>
        <nav class="ea-browse-panel" aria-label="@lang('erosallure-catalog.shop-categories')">
            @foreach ($departments as $department)
                <section>
                    <a class="ea-department-title" href="{{ $department['url'] }}">{{ $department['name'] }}</a>
                    @if ($department['children'])
                        @include('erosallure.storefront.category-links', ['nodes' => $department['children']])
                    @endif
                </section>
            @endforeach
        </nav>
    </details>
@endif
