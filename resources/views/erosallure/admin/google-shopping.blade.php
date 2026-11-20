<x-admin::layouts>
    <x-slot:title>@lang('erosallure-google.title')</x-slot>

    <section class="ea-google">
        <header class="ea-google-head">
            <div><span class="ea-google-eyebrow">EROSALLURE / GOOGLE MERCHANT CENTER</span><h1>@lang('erosallure-google.title')</h1><p>@lang('erosallure-google.subtitle')</p></div>
            @if (bouncer()->hasPermission('marketing.google_shopping.export'))
                <a class="ea-google-button" href="{{ route('admin.marketing.google_shopping.download') }}">@lang('erosallure-google.download')</a>
            @endif
        </header>

        @if ($errors->any())
            <div class="ea-google-alert" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <div class="ea-google-card ea-google-setup">
            <h2>@lang('erosallure-google.setup')</h2>
            <ol><li>@lang('erosallure-google.setup-one')</li><li>@lang('erosallure-google.setup-two')</li><li>@lang('erosallure-google.setup-three')</li></ol>
            <p>@lang('erosallure-google.gtin-help')</p>
            <a href="https://support.google.com/merchants/answer/6324508?hl=en" target="_blank" rel="noopener noreferrer">@lang('erosallure-google.policy-link')</a>
            @if ($feedUrl)
                <label for="ea-google-url">@lang('erosallure-google.feed-url')</label>
                <div class="ea-google-url"><input id="ea-google-url" value="{{ $feedUrl }}" readonly spellcheck="false"><button type="button" data-ea-copy>@lang('erosallure-google.copy')</button></div>
                <p>{{ $settings['enabled'] ? trans('erosallure-google.feed-enabled') : trans('erosallure-google.feed-disabled') }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.marketing.google_shopping.save') }}">
            @csrf
            @method('PUT')
            <fieldset @disabled(! bouncer()->hasPermission('marketing.google_shopping.save'))>
                <div class="ea-google-card">
                    <h2>@lang('erosallure-google.settings')</h2>
                    <div class="ea-google-grid">
                        <label>@lang('erosallure-google.enabled')<select name="enabled"><option value="0" @selected(! old('enabled', $settings['enabled']))>@lang('erosallure-google.disabled')</option><option value="1" @selected(old('enabled', $settings['enabled']))>@lang('erosallure-google.enabled')</option></select></label>
                        <label>@lang('erosallure-google.channel')<select name="channel_id">@foreach ($channels as $channel)<option value="{{ $channel->id }}" @selected(old('channel_id', $settings['channel_id']) == $channel->id)>{{ $channel->name }} ({{ $channel->base_currency->code }})</option>@endforeach</select></label>
                        <label>@lang('erosallure-google.locale')<select name="locale">@foreach ($channels->flatMap->locales->unique('code') as $locale)<option value="{{ $locale->code }}" @selected(old('locale', $settings['locale']) === $locale->code)>{{ $locale->name }}</option>@endforeach</select></label>
                        <label>@lang('erosallure-google.base-url')<input type="url" name="base_url" value="{{ old('base_url', $settings['base_url']) }}" maxlength="2000" required></label>
                        <label>@lang('erosallure-google.default-category')<input list="ea-google-taxonomy" name="default_category" value="{{ old('default_category', $settings['default_category']) }}" placeholder="{{ trans('erosallure-google.category-placeholder') }}" autocomplete="off"></label>
                        <label>@lang('erosallure-google.rotate')<select name="rotate_token"><option value="0">@lang('erosallure-google.keep-token')</option><option value="1">@lang('erosallure-google.rotate-token')</option></select></label>
                    </div>
                    <p>@lang('erosallure-google.price-help')</p>
                </div>

                <section class="ea-google-card">
                    <h2>@lang('erosallure-catalog.licensed-upc')</h2>
                    <p>@lang('erosallure-catalog.range-help')</p>
                    @if ($remainingReferences !== null)
                        <p role="status">{{ $remainingReferences ? trans('erosallure-catalog.range-remaining', ['count' => $remainingReferences]) : trans('erosallure-catalog.range-exhausted') }}</p>
                    @endif
                    <input type="hidden" name="upc_enabled" value="0">
                    <label><input type="checkbox" name="upc_enabled" value="1" @checked(old('upc_enabled', $settings['upc_enabled']))> @lang('erosallure-catalog.enable-upc')</label>
                    <div class="ea-google-grid">
                        <label>@lang('erosallure-catalog.prefix')<input type="text" inputmode="numeric" name="upc_prefix" maxlength="10" value="{{ old('upc_prefix', $settings['upc_prefix']) }}"></label>
                        <label>@lang('erosallure-catalog.first')<input type="number" name="upc_first" min="0" value="{{ old('upc_first', $settings['upc_first']) }}"></label>
                        <label>@lang('erosallure-catalog.last')<input type="number" name="upc_last" min="0" value="{{ old('upc_last', $settings['upc_last']) }}"></label>
                    </div>
                    @error('upc_prefix')<p role="alert">{{ $message }}</p>@enderror
                </section>

                <div class="ea-google-card">
                    <h2>@lang('erosallure-google.categories')</h2><p>@lang('erosallure-google.category-help')</p>
                    <datalist id="ea-google-taxonomy">@foreach ($taxonomy as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</datalist>
                    <div class="ea-google-grid">
                        @forelse ($categories as $category)
                            <label>{{ $category->name }} (#{{ $category->id }})<input list="ea-google-taxonomy" name="category_map[{{ $category->id }}]" value="{{ old('category_map.'.$category->id, $settings['category_map'][$category->id] ?? '') }}" placeholder="{{ trans('erosallure-google.category-placeholder') }}" autocomplete="off"></label>
                        @empty
                            <p>@lang('erosallure-google.no-categories')</p><input type="hidden" name="category_map[]" value="">
                        @endforelse
                    </div>
                </div>

                <div class="ea-google-card">
                    <h2>@lang('erosallure-google.attributes')</h2><p>@lang('erosallure-google.attribute-help')</p>
                    <div class="ea-google-grid">
                        @foreach (app(\App\ErosAllure\GoogleShopping\SettingsRepository::class)->mappings() as $field => $default)
                            <label>{{ $field }}<select name="attribute_map[{{ $field }}]" @required(in_array($field, ['title', 'description']))>
                                <option value="">@lang('erosallure-google.product-fields')</option>
                                @foreach ($attributes as $attribute)<option value="{{ $attribute->code }}" @selected(old('attribute_map.'.$field, $settings['attribute_map'][$field] ?? $default) === $attribute->code)>{{ $attribute->admin_name }} ({{ $attribute->code }})</option>@endforeach
                            </select></label>
                        @endforeach
                    </div>
                </div>

                @if (bouncer()->hasPermission('marketing.google_shopping.save'))<button class="ea-google-button" type="submit">@lang('erosallure-google.save')</button>@endif
            </fieldset>
        </form>

        @if (bouncer()->hasPermission('marketing.google_shopping.export'))
            <section class="ea-google-card" aria-labelledby="ea-google-check-title">
                <div class="ea-google-head"><div><h2 id="ea-google-check-title">@lang('erosallure-google.diagnostics')</h2><p>@lang('erosallure-google.diagnostics-help')</p></div><button type="button" class="ea-google-button" data-ea-validate>@lang('erosallure-google.check')</button></div>
                <p data-ea-status role="status" aria-live="polite"></p>
                <div data-ea-results></div>
            </section>
        @endif
    </section>
    @pushOnce('styles')
        <link rel="stylesheet" href="{{ asset('erosallure/admin-google.css') }}?v={{ filemtime(public_path('erosallure/admin-google.css')) }}">
    @endPushOnce
    @pushOnce('scripts')
        <script>window.eaGoogleBoot = {{ Illuminate\Support\Js::from(['csrf' => csrf_token(), 'validate' => route('admin.marketing.google_shopping.validate'), 'edit' => route('admin.catalog.products.edit', '__ID__'), 'text' => trans('erosallure-google')]) }};</script>
        <script type="module" src="{{ asset('erosallure/admin-google.js') }}?v={{ filemtime(public_path('erosallure/admin-google.js')) }}"></script>
    @endPushOnce
</x-admin::layouts>
