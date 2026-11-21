@php
    $showDiscreetPackaging = \Illuminate\Support\Facades\Schema::hasTable('ea_catalog_migration_items')
        && \Illuminate\Support\Facades\DB::table('ea_catalog_migration_items')
            ->where('product_id', $product->id)
            ->where('discreet_packaging', true)
            ->where('state', 'imported')
            ->exists();
@endphp

@if ($showDiscreetPackaging)
    <aside class="mt-5 rounded-lg border border-zinc-200 bg-zinc-50 px-4 py-3" aria-label="Discreet packaging information">
        <p class="text-sm font-semibold text-zinc-900">Discreet Packaging</p>
        <p class="mt-1 text-sm text-zinc-700">The supplier indicates this item is dispatched in unmarked packaging.</p>
    </aside>
@endif
