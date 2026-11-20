@if (bouncer()->hasPermission('catalog.aliexpress') && bouncer()->hasPermission('catalog.aliexpress.settings'))
    <a class="text-blue-600 underline" href="{{ route('admin.catalog.aliexpress.index', ['settings' => 'ai']) }}#ea-content-settings">
        @lang('erosallure-catalog.ai-open')
    </a>
@else
    <p>@lang('erosallure-catalog.ai-permission')</p>
@endif
