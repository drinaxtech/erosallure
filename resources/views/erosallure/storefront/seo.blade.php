@php
    $routeName = request()->route()?->getName() ?? '';
    $noindex = request()->routeIs('shop.search.*', 'shop.checkout.*', 'shop.customer.*', 'shop.compare.*', 'shop.appearance.*', 'shop.subscription.*', 'shop.eu_withdrawal.*');
    $canonical = request()->url();

    if ((int) request('page') > 1 && ! $noindex) {
        $canonical .= '?page='.(int) request('page');
    }

    $filtered = collect(['sort', 'limit', 'price', 'color', 'size', 'query'])->contains(fn ($key) => request()->has($key));
    $noindex = $noindex || $filtered;
@endphp
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="{{ $noindex ? 'noindex,follow' : 'index,follow,max-image-preview:large' }}">
<meta property="og:site_name" content="ErosAllure">
<meta property="og:locale" content="en_US">
@if (request()->routeIs('shop.home.index'))
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => route('shop.home.index').'#organization',
                'name' => 'ErosAllure',
                'url' => route('shop.home.index'),
                'logo' => asset('erosallure/brand/logo.png'),
                'slogan' => 'Where Passion Meets Desire',
                'areaServed' => ['@type' => 'Country', 'name' => 'United States'],
            ],
            [
                '@type' => 'WebSite',
                '@id' => route('shop.home.index').'#website',
                'name' => 'ErosAllure',
                'url' => route('shop.home.index'),
                'inLanguage' => 'en-US',
                'publisher' => ['@id' => route('shop.home.index').'#organization'],
            ],
        ],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
@endif
