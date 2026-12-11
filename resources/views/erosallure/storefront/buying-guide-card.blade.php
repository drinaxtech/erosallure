@php
    $page = app(\Webkul\CMS\Repositories\PageRepository::class)
        ->whereHas('channels', fn ($query) => $query->whereKey(core()->getCurrentChannel()->id))
        ->whereTranslation('url_key', $guideKey, app()->getLocale())
        ->first();
    $published = $page && filled(trim(strip_tags((string) $page->html_content)));
    $related = collect($visibleCategories ?? [])->firstWhere('url', url($guide['category']));
@endphp

<aside class="ea-buying-guide" aria-labelledby="ea-guide-{{ $guideKey }}">
    <h2 id="ea-guide-{{ $guideKey }}">
        @if ($published)
            <a href="{{ route('shop.cms.page', $guideKey) }}">{{ $guide['title'] }}</a>
        @else
            {{ $guide['title'] }}
        @endif
    </h2>

    <p>{{ $guide['tip'] }}</p>

    @if ($related)
        <a href="{{ $related['url'] }}">{{ $guide['link'] }}</a>
    @endif
</aside>
