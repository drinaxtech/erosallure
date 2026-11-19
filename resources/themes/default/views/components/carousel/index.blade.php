@props(['options'])
@php
    $slides = collect($options['images'] ?? [])->map(function ($slide) {
        $slide['url'] = bagisto_theme_storage()->url($slide['image'] ?? null);
        $slide['link'] = filled($slide['link'] ?? null) ? url($slide['link']) : null;

        return $slide;
    })->filter(fn ($slide) => filled($slide['url']))->values()->all();
    $first = $slides[0] ?? null;
@endphp
@if ($first)
    @push('meta')
        <link rel="preload" as="image" href="{{ $first['url'] }}" fetchpriority="high">
    @endpush
    <v-erosallure-carousel :slides='@json($slides)' {{ $attributes }}>
        <section class="ea-hero" aria-label="Featured ErosAllure collection">
            <div class="ea-hero-copy">
                <p class="ea-eyebrow">{{ $first['eyebrow'] ?? 'EROSALLURE' }}</p>
                <h1>{{ $first['title'] ?? 'Intimacy, on your terms.' }}</h1>
                <p class="ea-hero-description">{{ $first['description'] ?? '' }}</p>
                @if ($first['link'])
                    <a class="ea-button" href="{{ $first['link'] }}">{{ $first['button'] ?? 'Explore the collection' }} <span aria-hidden="true">→</span></a>
                @endif
                <p class="ea-hero-note">DISCREET PACKAGING <span aria-hidden="true">·</span> US DELIVERY <span aria-hidden="true">·</span> 18+</p>
            </div>
            <div class="ea-hero-art"><img src="{{ $first['url'] }}" alt="{{ $first['alt'] ?? $first['title'] ?? 'ErosAllure intimate wellness collection' }}" width="900" height="780" fetchpriority="high" decoding="async"></div>
        </section>
    </v-erosallure-carousel>
    @pushOnce('scripts')
        <script type="text/x-template" id="v-erosallure-carousel-template">
            <section class="ea-carousel" aria-label="Featured ErosAllure collections" aria-roledescription="carousel" @mouseenter="hovered = true" @mouseleave="hovered = false" @focusin="focused = true" @focusout="focused = $el.contains($event.relatedTarget)" @keydown.left.prevent="go(active - 1)" @keydown.right.prevent="go(active + 1)" @touchstart.passive="touchX = $event.changedTouches[0].clientX" @touchend.passive="swipe($event)">
                <div v-for="(slide, index) in slides" :key="index" v-show="active === index" :aria-hidden="active !== index" class="ea-hero" role="group" aria-roledescription="slide" :aria-label="`${index + 1} of ${slides.length}`">
                    <div class="ea-hero-copy">
                        <p class="ea-eyebrow">@{{ slide.eyebrow || 'EROSALLURE' }}</p>
                        <component :is="index === 0 ? 'h1' : 'h2'">@{{ slide.title }}</component>
                        <p class="ea-hero-description">@{{ slide.description }}</p>
                        <a v-if="slide.link" class="ea-button" :href="slide.link">@{{ slide.button || 'Explore the collection' }} <span aria-hidden="true">→</span></a>
                        <p class="ea-hero-note">DISCREET PACKAGING <span aria-hidden="true">·</span> US DELIVERY <span aria-hidden="true">·</span> 18+</p>
                    </div>
                    <div class="ea-hero-art"><img :src="slide.url" :alt="slide.alt || slide.title || 'ErosAllure intimate wellness collection'" width="900" height="780" :loading="index === 0 ? 'eager' : 'lazy'" :fetchpriority="index === 0 ? 'high' : 'low'" decoding="async"></div>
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
                props: { slides: { type: Array, required: true } },
                data() {
                    return { active: 0, playing: false, hovered: false, focused: false, touchX: 0, timer: null };
                },
                mounted() {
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
