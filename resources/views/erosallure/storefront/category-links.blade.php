<ul class="ea-category-links">
    @foreach ($nodes as $node)
        <li>
            @if ($node['children'])
                <details class="ea-category-branch">
                    <summary>{{ $node['name'] }}</summary>
                    <a class="ea-category-all" href="{{ $node['url'] }}">@lang('erosallure-catalog.shop-all', ['name' => $node['name']])</a>
                    @include('erosallure.storefront.category-links', ['nodes' => $node['children']])
                </details>
            @else
                <a href="{{ $node['url'] }}">{{ $node['name'] }}</a>
            @endif
        </li>
    @endforeach
</ul>
