@php
    $guideKey = $intro['guide'] ?? null;
    $guide = trans('erosallure-guides.cards')[$guideKey] ?? null;
@endphp

@pushOnce('styles')
    <link
        rel="stylesheet"
        href="{{ asset('erosallure/category-guide.css').'?v='.filemtime(public_path('erosallure/category-guide.css')) }}"
    >
@endPushOnce

<div class="container ea-category-intro" v-pre>
    <div>
        <p>{{ $intro['lead'] }}</p>

        <details>
            <summary>{{ $intro['question'] }}</summary>
            <p>{{ $intro['detail'] }}</p>
        </details>
    </div>

    @if ($guide)
        @include('erosallure.storefront.buying-guide-card', [
            'guide'             => $guide,
            'guideKey'          => $guideKey,
            'visibleCategories' => $visibleCategories ?? [],
        ])
    @endif
</div>
