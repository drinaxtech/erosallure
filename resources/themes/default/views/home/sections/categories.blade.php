@if ($homeCategories)
    <section class="ea-home-section" aria-labelledby="ea-shop-categories">
        <h2 id="ea-shop-categories">@lang('erosallure-home.shop-categories')</h2>
        <ul class="ea-home-categories">
            @foreach ($homeCategories as $category)
                <li>
                    <a href="{{ $category['url'] }}">
                        <span class="ea-home-category-name">{{ $category['name'] }}</span>
                        <span class="ea-home-category-detail">{{ $category['detail'] }}</span>
                        <span class="ea-home-arrow" aria-hidden="true">→</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
