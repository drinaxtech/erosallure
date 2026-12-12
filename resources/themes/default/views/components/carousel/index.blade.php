@props(['options', 'heading' => null, 'shopUrl' => null])
@php
    $stockLinks = [
        'Explore the collection' => url('search'),
        'Discover adult essentials' => url('search'),
        'Our discreet delivery promise' => route('shop.cms.page', 'shipping-policy'),
    ];
    $subline = config('erosallure-storefront.home.subline');
    $photoUrl = asset('erosallure/home/burgundy-wand.webp');
    $slides = collect($options['images'] ?? [])->map(function ($slide) {
        $slide['url'] = bagisto_theme_storage()->url($slide['image'] ?? null);

        return $slide;
    })->filter(fn ($slide) => filled($slide['url']))->values()->map(function ($slide, $index) use ($heading, $stockLinks, $photoUrl) {
        $image = basename((string) $slide['image']);
        $slide['link'] = filled($slide['link'] ?? null) ? url($slide['link']) : null;
        $slide['showLink'] = $slide['link'] && (! $heading || ($stockLinks[$slide['button'] ?? ''] ?? null) !== $slide['link']);
        $slide['alt'] = trim((string) ($slide['alt'] ?? '')) ?: match ($image) {
            'erosallure-intimacy.svg', 'intimacy.svg' => 'Personal massagers on a stone display.',
            'erosallure-together.svg', 'together.svg' => 'Couples’ massager beside an intimate-care bottle.',
            'erosallure-discreet.svg', 'discreet.svg' => 'Unbranded shipping box beside a lock symbol.',
            default => 'Featured image from the ErosAllure wellness collection.',
        };

        if ($heading && $index === 0 && in_array($image, ['intimacy.svg', 'erosallure-intimacy.svg'], true)) {
            $slide['url'] = $photoUrl;
            $slide['alt'] = trans('erosallure-home.hero-alt');
        }

        if ($heading && in_array($slide['description'] ?? '', [
            'Explore adult toys and intimate essentials with confidence. Thoughtful choices, discreet packaging, delivered across the United States.',
            'Discreet outer packaging. United States delivery. Customer care without judgment, whenever you need a little guidance.',
        ], true)) {
            $slide['description'] = trans('erosallure-home.hero-description');
        }

        $slide['catalogPhoto'] = $slide['url'] === $photoUrl || in_array($image, [
            'erosallure-hero-intimacy.avif',
            'erosallure-hero-together.avif',
            'erosallure-hero-discreet.avif',
        ], true);

        return $slide;
    })->all();
    $first = $slides[0] ?? null;
@endphp
@if ($first)
    @push('meta')
        <link rel="preload" as="image" href="{{ $first['url'] }}" fetchpriority="high">
    @endpush
    <v-erosallure-carousel :slides='@json($slides)' heading="{{ $heading }}" subline="{{ $subline }}" shop-url="{{ $shopUrl }}" {{ $attributes }}>
        <section class="ea-hero" aria-label="Featured ErosAllure collection">
            <div class="ea-hero-copy">
                <p class="ea-eyebrow">{{ $first['eyebrow'] ?? 'EROSALLURE' }}</p>
                @if ($heading)
                    <h1>{{ $heading }}</h1>
                    <p class="mb-2 font-semibold">{{ $subline }}</p>
                    @if (filled($first['title'] ?? null) && $first['title'] !== $subline)
                        <p class="mb-2 font-semibold">{{ $first['title'] }}</p>
                    @endif
                @elseif (filled($first['title'] ?? null))
                    <h2>{{ $first['title'] }}</h2>
                @endif
                <p class="ea-hero-description">{{ $first['description'] ?? '' }}</p>
                @if ($heading)
                    <div class="ea-hero-actions">
                        @if ($shopUrl)
                            <a class="ea-button" href="{{ $shopUrl }}">@lang('erosallure-home.shop-vibrators')</a>
                        @endif
                        <a class="ea-button ea-fit-button" href="{{ route('shop.erosallure.find_your_fit') }}">@lang('erosallure-home.find-fit')</a>
                    </div>
                @endif
                @if ($first['showLink'])
                    <a class="ea-button" href="{{ $first['link'] }}">{{ $first['button'] ?? 'Explore the collection' }} <span aria-hidden="true">→</span></a>
                @endif
                <p class="ea-hero-note">18+</p>
            </div>
            <div @class(['ea-hero-art', 'ea-catalog-photo' => $first['catalogPhoto']])><img src="{{ $first['url'] }}" alt="{{ $first['alt'] }}" width="{{ $first['catalogPhoto'] ? 1000 : 900 }}" height="{{ $first['catalogPhoto'] ? 1000 : 780 }}" fetchpriority="high" decoding="async"></div>
        </section>
    </v-erosallure-carousel>
    @pushOnce('scripts')
        <script type="text/x-template" id="v-erosallure-carousel-template">
            <section class="ea-carousel" aria-label="Featured ErosAllure collections" aria-roledescription="carousel" @mouseenter="hovered = true" @mouseleave="hovered = false" @focusin="focused = true" @focusout="focused = $el.contains($event.relatedTarget)" @keydown.left.prevent="go(active - 1)" @keydown.right.prevent="go(active + 1)" @touchstart.passive="touchX = $event.changedTouches[0].clientX" @touchend.passive="swipe($event)">
                <div v-for="(slide, index) in slides" :key="index" v-show="active === index" :aria-hidden="active !== index" class="ea-hero" role="group" aria-roledescription="slide" :aria-label="`${index + 1} of ${slides.length}`">
                    <div class="ea-hero-copy">
                        <p class="ea-eyebrow">@{{ slide.eyebrow || 'EROSALLURE' }}</p>
                        <template v-if="heading && active === index">
                            <h1>@{{ heading }}</h1>
                            <p class="mb-2 font-semibold">@{{ subline }}</p>
                            <p v-if="slide.title && slide.title !== subline" class="mb-2 font-semibold">@{{ slide.title }}</p>
                        </template>
                        <h2 v-if="!heading && slide.title">@{{ slide.title }}</h2>
                        <p class="ea-hero-description">@{{ slide.description }}</p>
                        <div v-if="heading" class="ea-hero-actions">
                            <a v-if="shopUrl" class="ea-button" :href="shopUrl">@lang('erosallure-home.shop-vibrators')</a>
                            <a class="ea-button ea-fit-button" href="{{ route('shop.erosallure.find_your_fit') }}">@lang('erosallure-home.find-fit')</a>
                        </div>
                        <a v-if="slide.showLink" class="ea-button" :href="slide.link">@{{ slide.button || 'Explore the collection' }} <span aria-hidden="true">→</span></a>
                        <p class="ea-hero-note">18+</p>
                    </div>
                    <div class="ea-hero-art" :class="{ 'ea-catalog-photo': slide.catalogPhoto }"><img :src="slide.url" :alt="slide.alt" :width="slide.catalogPhoto ? 1000 : 900" :height="slide.catalogPhoto ? 1000 : 780" :loading="index === 0 ? 'eager' : 'lazy'" :fetchpriority="index === 0 ? 'high' : 'low'" decoding="async"></div>
                </div>
                <div class="ea-carousel-controls" v-if="slides.length > 1">
                    <button type="button" @click="go(active - 1)" aria-label="@lang('erosallure.previous')">←</button>
                    <div class="ea-carousel-dots"><button v-for="(slide, index) in slides" :key="index" type="button" :class="{ active: active === index }" :aria-current="active === index ? 'true' : undefined" :aria-label="`Show slide ${index + 1}`" @click="go(index)"></button></div>
                    <button type="button" @click="go(active + 1)" aria-label="@lang('erosallure.next')">→</button>
                    <button type="button" @click="playing = ! playing" :aria-label="playing ? '@lang('erosallure.pause')' : '@lang('erosallure.play')'">@{{ playing ? 'Ⅱ' : '▷' }}</button>
                </div>
            </section>
        </script>
        <script type="module">
            app.component('v-erosallure-carousel', {
                template: '#v-erosallure-carousel-template',
                props: {
                    slides: { type: Array, required: true },
                    heading: String,
                    subline: String,
                    shopUrl: String,
                },
                data() {
                    return { active: 0, playing: false, hovered: false, focused: false, touchX: 0, timer: null };
                },
                mounted() {
                    if (this.slides.length < 2) return;

                    this.playing = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    this.timer = window.setInterval(() => {
                        if (this.playing && ! this.hovered && ! this.focused && ! document.hidden) {
                            this.active = (this.active + 1) % this.slides.length;
                        }
                    }, 7000);
                },
                beforeUnmount() {
                    window.clearInterval(this.timer);
                },
                methods: {
                    go(index) {
                        this.active = (index + this.slides.length) % this.slides.length;
                        this.playing = false;
                    },
                    swipe(event) {
                        const distance = event.changedTouches[0].clientX - this.touchX;
                        if (Math.abs(distance) > 60) this.go(this.active + (distance < 0 ? 1 : -1));
                    },
                },
            });
        </script>
    @endPushOnce
@endif
