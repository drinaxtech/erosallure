<x-shop::layouts>
    <x-slot:title>{{ trans('erosallure-home.find-fit') }} | ErosAllure</x-slot:title>
    <section class="ea-home-section ea-fit-guide" aria-labelledby="ea-fit-title">
        <h1 id="ea-fit-title">@lang('erosallure-home.find-fit')</h1>
        <p>@lang('erosallure-home.guide-intro')</p>
        <a class="ea-text-link" href="{{ route('shop.home.contact_us') }}">@lang('erosallure-home.guide-help')</a>
    </section>
    @include('shop::home.sections.categories', ['homeCategories' => app(\App\ErosAllure\Catalog\HomeCollectionRepository::class)->categories()])
</x-shop::layouts>
