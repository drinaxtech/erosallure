@php
    $choices = app(\App\ErosAllure\Catalog\CategoryChoices::class);
    $row = $choices->flatten($choices->tree(core()->getCurrentChannel()->root_category_id))[$category->id] ?? null;
@endphp
@if ($row && $row['managed'])
    <header v-pre class="ea-category-heading container">
        <h1>{{ $category->name }}</h1>
        @if ($category->display_mode === 'products_only' && $category->description)
            <p>{{ strip_tags($category->description) }}</p>
        @endif
        @if ($row['children'])
            <nav aria-label="@lang('erosallure-catalog.subcategories')">
                @foreach ($row['children'] as $child)
                    <a href="{{ $child['url'] }}">{{ $child['name'] }}</a>
                @endforeach
            </nav>
        @endif
    </header>
@endif
