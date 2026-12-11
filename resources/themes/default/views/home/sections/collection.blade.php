@if ($collection['cards'])
    <section class="ea-home-section ea-home-products" aria-labelledby="ea-home-products">
        <div class="ea-home-section-heading">
            <h2 id="ea-home-products">{{ $collection['title'] }}</h2>
            <a class="ea-text-link" href="{{ route('shop.search.index', $filters) }}">@lang('shop::app.components.products.carousel.view-all')</a>
        </div>
        <ul class="ea-home-product-grid">
            @foreach ($collection['cards'] as $card)
                <li>
                    <v-ea-home-card :product='@json($card)'>
                        <a class="ea-home-product" href="{{ route('shop.product_or_category.index', $card['url_key']) }}">
                            <img src="{{ $card['base_image']['medium_image_url'] }}" alt="{{ $card['base_image']['alt'] }}"
                                width="300" height="300" loading="lazy" decoding="async">
                            <span>{{ $card['name'] }}</span>
                            <div class="ea-home-price">{!! $card['price_html'] !!}</div>
                            @if ($card['reviews']['total'] > 0 && $card['ratings']['average'] > 0)
                                <small>{{ trans_choice('erosallure-home.reviews', $card['reviews']['total'], ['rating' => $card['ratings']['average'], 'count' => $card['reviews']['total']]) }}</small>
                            @endif
                        </a>
                    </v-ea-home-card>
                </li>
            @endforeach
        </ul>
    </section>
    @pushOnce('scripts')
        <script type="text/x-template" id="ea-home-card-template">
            <x-shop::products.card />
        </script>
        <script type="module">
            app.component('v-ea-home-card', {
                template: '#ea-home-card-template',
                props: { product: { type: Object, required: true } },
            });
        </script>
    @endPushOnce
@else
    <div class="ea-home-section">
        <a class="ea-text-link" href="{{ route('shop.search.index', $filters) }}">@lang('erosallure-home.browse-collection')</a>
    </div>
@endif
