@php
    $routeName = request()->route()?->getName() ?? '';
    $noindex = request()->routeIs('shop.search.*', 'shop.checkout.*', 'shop.customer.*', 'shop.compare.*', 'shop.appearance.*', 'shop.erosallure.find_your_fit', 'shop.subscription.*', 'shop.eu_withdrawal.*');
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
    @php
        $homeUrl = route('shop.home.index');
        $instagram = trim((string) config('erosallure-storefront.instagram_url'));
        $email = trim((string) config('erosallure-storefront.support_email'));
        $organization = [
            '@type' => 'Organization',
            '@id' => $homeUrl.'#organization',
            'name' => 'ErosAllure',
            'url' => $homeUrl,
            'logo' => asset('erosallure/brand/logo.png'),
            'slogan' => 'Where Passion Meets Desire',
            'areaServed' => ['@type' => 'Country', 'name' => 'United States'],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'areaServed' => 'US',
                'url' => route('shop.home.contact_us'),
            ],
        ];

        if (preg_match('~^https://(?:www\.)?instagram\.com/(?!YOUR_(?:HANDLE|INSTAGRAM_URL)/?$)[a-z0-9._]{1,30}/?$~iD', $instagram)) {
            $organization['sameAs'] = [$instagram];
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $organization['contactPoint']['email'] = $email;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                $organization,
                [
                    '@type' => 'WebSite',
                    '@id' => $homeUrl.'#website',
                    'name' => 'ErosAllure',
                    'url' => $homeUrl,
                    'inLanguage' => 'en-US',
                    'publisher' => ['@id' => $organization['@id']],
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
@endif
