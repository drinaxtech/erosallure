<!-- SEO Meta Content -->
@push('meta')
    <meta name="title" content="{{ $page->meta_title }}" />

    <meta name="description" content="{{ $page->meta_description }}" />

    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $page->meta_title }}">
    <meta property="og:description" content="{{ $page->meta_description }}">
    <meta property="og:url" content="{{ route('shop.cms.page', $page->url_key) }}">
    <meta property="og:image" content="{{ asset('erosallure/brand/social-card.png') }}">
    <meta name="twitter:card" content="summary_large_image">
@endPush

<!-- Page Layout -->
<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{ $page->meta_title }}
    </x-slot>

    <!-- Page Content -->
    <div class="container mt-8 px-15 max-lg:px-8">
        {!! $page->html_content !!}
    </div>
</x-shop::layouts>