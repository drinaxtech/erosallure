@php
    $assigned = array_map('intval', (array) old('categories', $product->categories->pluck('id')->all()));
@endphp
<div data-ea-leaf-picker>
    <label for="ea-category-search" class="sr-only">@lang('admin::app.catalog.products.edit.categories.search')</label>
    <input type="search" id="ea-category-search" class="mb-2 w-full rounded border p-2 dark:bg-gray-900" placeholder="@lang('admin::app.catalog.products.edit.categories.search')">
    <p class="mb-2">@lang('erosallure-catalog.choose-leaf')</p>
    <div class="max-h-96 overflow-y-auto">
        @foreach ($departments as $department)
            <fieldset v-pre class="mb-3" data-ea-category-group>
                <legend class="font-semibold">{{ $department['name'] }}</legend>
                @foreach ($choices->flatten([$department]) as $node)
                    @if ($node['selectable'] || in_array($node['id'], $assigned, true))
                        <label class="flex cursor-pointer items-start gap-2 py-1" data-ea-option="{{ $node['path'] }}">
                            <input type="checkbox" name="categories[]" value="{{ $node['id'] }}" @checked(in_array($node['id'], $assigned, true))>
                            <span>{{ $node['id'] === $department['id'] ? $node['name'] : substr($node['path'], strlen($department['name'].' › ')) }}</span>
                        </label>
                    @endif
                @endforeach
            </fieldset>
        @endforeach
    </div>
    <p hidden data-ea-empty role="status">@lang('shop::app.categories.filters.search.no-options-available')</p>
    <x-admin::form.control-group.error control-name="categories" />
</div>
@pushOnce('scripts')
    <script type="module">
        document.addEventListener('input', event => {
            if (event.target.id !== 'ea-category-search') return;
            const picker = event.target.closest('[data-ea-leaf-picker]');
            const query = event.target.value.trim().toLocaleLowerCase();
            let matches = 0;
            for (const group of picker.querySelectorAll('[data-ea-category-group]')) {
                let visible = false;
                for (const option of group.querySelectorAll('[data-ea-option]')) {
                    const match = option.dataset.eaOption.toLocaleLowerCase().includes(query);
                    option.style.display = match ? '' : 'none';
                    visible ||= match;
                    if (match) matches++;
                }
                group.hidden = !visible;
            }
            picker.querySelector('[data-ea-empty]').hidden = matches > 0;
        });
    </script>
@endPushOnce
