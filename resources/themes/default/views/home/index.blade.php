@php
    $channel = core()->getCurrentChannel();
    $homeCopy = config('erosallure-storefront.home');
    $metaTitle = trim((string) ($channel->home_seo['meta_title'] ?? '')) ?: $homeCopy['title'];
    $metaDescription = trim((string) ($channel->home_seo['meta_description'] ?? '')) ?: $homeCopy['description'];
    $socialImage = asset('erosallure/brand/social-card.png');
    $hero = $sections->first(fn ($section) => $section->type === \Webkul\Theme\Enums\SectionTypeEnum::IMAGE_CAROUSEL->value
        && collect($section->options['images'] ?? [])->contains(fn ($image) => filled($image['image'] ?? null)));
@endphp

@push('meta')
    <meta name="title" content="{{ $metaTitle }}">
    <meta name="description" content="{{ $metaDescription }}">
    @if (filled($channel->home_seo['meta_keywords'] ?? null))
        <meta name="keywords" content="{{ $channel->home_seo['meta_keywords'] }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ route('shop.home.index') }}">
    <meta property="og:image" content="{{ $socialImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $socialImage }}">
@endpush

@push ('scripts')
    @if (! empty($categories))
        <script>
            localStorage.setItem('categories:{{ $channel->code }}:{{ app()->getLocale() }}', JSON.stringify(@json($categories)));
        </script>
    @endif
@endPush

<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{ $metaTitle }}
    </x-slot>

    @unless ($hero)
        <header class="ea-section">
            <h1>{{ $homeCopy['heading'] }}</h1>
            <p>{{ $homeCopy['subline'] }}</p>
        </header>
    @endunless

    <!-- Storefront Sections -->
    @foreach ($sections as $section)
        @php
            $data = $section->options;

            $marks = ($preview ?? false)
                && ! $section->getTypeInstance()?->rendersInLayout();
        @endphp

        @if ($marks)
            <div
                data-section-id="{{ $section->id }}"
                data-section-name="{{ $section->name }}"
            >
        @endif

        <!-- Static Content -->
        @switch ($section->type)
            @case (\Webkul\Theme\Enums\SectionTypeEnum::IMAGE_CAROUSEL->value)
                <!-- Image Carousel -->
                <x-shop::carousel
                    :options="$section->getTypeInstance()?->sanitize((array) $data) ?? $data"
                    :heading="$section === $hero ? $homeCopy['heading'] : null"
                    aria-label="{{ trans('shop::app.home.index.image-carousel') }}"
                />

                @break
            @case (\Webkul\Theme\Enums\SectionTypeEnum::STATIC_CONTENT->value)
                <!-- Push Style -->
                @if (! empty($data['css']))
                    @push ('styles')
                        <style>
                            {!! bagisto_theme_storage()->resolveMarkup($data['css']) !!}
                        </style>
                    @endpush
                @endif

                <!-- Render HTML -->
                @if (! empty($data['html']))
                    {!! bagisto_theme_storage()->resolveMarkup($data['html']) !!}
                @endif

                @break
            @case (\Webkul\Theme\Enums\SectionTypeEnum::CATEGORY_CAROUSEL->value)
                <!-- Categories Carousel -->
                <x-shop::categories.carousel
                    :title="$data['title'] ?? ''"
                    :src="route('shop.api.categories.index', array_merge((array) ($data['filters'] ?? []), $catalogQuery ?? []))"
                    :navigation-link="route('shop.home.index')"
                    aria-label="{{ trans('shop::app.home.index.categories-carousel') }}"
                />

                @break
            @case (\Webkul\Theme\Enums\SectionTypeEnum::PRODUCT_CAROUSEL->value)
                <!-- Product Carousel -->
                <x-shop::products.carousel
                    :title="$data['title'] ?? ''"
                    :src="route('shop.api.products.index', array_merge((array) ($data['filters'] ?? []), $catalogQuery ?? []))"
                    :navigation-link="route('shop.search.index', $data['filters'] ?? [])"
                    aria-label="{{ trans('shop::app.home.index.product-carousel') }}"
                />

                @break
        @endswitch

        @if ($marks)
            </div>
        @endif
    @endforeach

    @if ($preview ?? false)
        @include('shop::home.preview-bridge')
    @endif
</x-shop::layouts>
