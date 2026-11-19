<v-product-gallery ref="gallery">
    <x-shop::shimmer.products.gallery />
</v-product-gallery>

@pushOnce('scripts')
    <script type="text/x-template" id="v-product-gallery-template">
        <div class="ea-product-gallery">
            <div class="ea-gallery-stage" :aria-busy="isMediaLoading" @keydown.left="navigateWithKeyboard" @keydown.right="navigateWithKeyboard">
                <div v-if="isMediaLoading" class="ea-gallery-loading" aria-hidden="true"></div>
                <button v-if="baseFile.type !== 'video'" type="button" class="ea-gallery-image" :aria-label="@js(trans('erosallure-product.zoom'))" @click="openZoom" @touchstart.passive="startSwipe" @touchend.passive="endSwipe">
                    <img :src="baseFile.path || placeholderUrl" :alt="baseFile.alt" width="720" height="720" fetchpriority="high" @load="onMediaLoad" v-on:error="onMediaError">
                </button>
                <video v-else :key="baseFile.path" class="ea-gallery-video" controls playsinline preload="metadata" :aria-label="baseFile.alt" @loadeddata="onMediaLoad" v-on:error="onMediaLoad">
                    <source :src="baseFile.path">
                </video>
                <button v-if="attachments.length" type="button" class="ea-gallery-zoom" @click="openZoom" :aria-label="@js(trans('erosallure-product.zoom'))">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5M3 3l6 6m12-6-6 6M3 21l6-6m12 6-6-6"/></svg>
                </button>
                <template v-if="allMedia.length > 1">
                    <button type="button" class="ea-gallery-previous" :disabled="activeIndex === 0" @click="move(-1)" aria-label="@lang('shop::app.components.products.carousel.previous')"><span aria-hidden="true">‹</span></button>
                    <button type="button" class="ea-gallery-next" :disabled="activeIndex === allMedia.length - 1" @click="move(1)" aria-label="@lang('shop::app.components.products.carousel.next')"><span aria-hidden="true">›</span></button>
                    <span class="ea-gallery-count" aria-live="polite">@{{ activeIndex + 1 }} / @{{ allMedia.length }}</span>
                </template>
            </div>

            <div v-if="allMedia.length > 1" class="ea-gallery-thumbnails" ref="swiperContainer" role="group" aria-label="@lang('erosallure-product.gallery')">
                <button v-for="(item, index) in allMedia" :key="index + ':' + (item.original_image_url || item.video_url)" type="button" class="ea-gallery-thumbnail" :class="{'is-active': isActiveMedia(index)}" :aria-label="mediaLabel(item, index)" :aria-pressed="isActiveMedia(index)" @click="change(item, index)">
                    <template v-if="item.type === 'videos'"><video :src="item.video_url" muted playsinline preload="metadata" tabindex="-1" aria-hidden="true"></video><span class="ea-gallery-play" aria-hidden="true">▶</span></template>
                    <img v-else :src="item.small_image_url" :alt="item.alt || productName" width="80" height="80" loading="lazy" v-on:error="onThumbnailError">
                </button>
            </div>
            <p class="ea-gallery-hint">@lang('erosallure-product.gallery-hint')</p>

            <teleport to="body">
                <x-shop::image-zoomer class="ea-product-lightbox" ::attachments="attachments" ::is-image-zooming="isImageZooming" ::initial-index="`media_${activeIndex}`" />
            </teleport>
        </div>
    </script>

    <script type="module">
        app.component('v-product-gallery', {
            template: '#v-product-gallery-template',

            /**
             * Retain the native gallery state and attachment contract for variant updates and zoom.
             */
            data() {
                return {
                    isImageZooming: false,
                    isMediaLoading: true,
                    placeholderUrl: @js(product_image()->getPlaceholderUrl('large')),
                    productName: @js($product->name),
                    media: {
                        images: @json(product_image()->getGalleryImages($product)),
                        videos: @json(product_video()->getVideos($product)),
                    },
                    baseFile: {type: 'image', path: '', alt: @js($product->name)},
                    activeIndex: 0,
                    swipeStart: null,
                    suppressZoomUntil: 0,
                };
            },

            computed: {
                /**
                 * Keep all media while collapsing repeated fallback images from parent products.
                 */
                allMedia() {
                    const seen = new Set();
                    return [...this.media.images, ...this.media.videos].filter(item => {
                        const key = item.type === 'videos' ? item.video_url : item.original_image_url || item.large_image_url;
                        if (seen.has(key)) {
                            return false;
                        }
                        seen.add(key);
                        return true;
                    });
                },

                /**
                 * Supply original media to Bagisto's existing image and video zoomer.
                 */
                attachments() {
                    return this.allMedia.map(item => ({
                        url: item.type === 'videos' ? item.video_url : item.original_image_url,
                        type: item.type === 'videos' ? 'video' : 'image',
                        alt: item.alt || this.productName,
                    }));
                },
            },

            watch: {
                'media.images': {
                    deep: true,
                    /**
                     * Show the newly selected variant's first medium with its correct media type.
                     */
                    handler() {
                        this.change(this.allMedia[0], 0);
                    },
                },
            },

            /**
             * Display the first real medium or the existing product placeholder.
             */
            mounted() {
                this.change(this.allMedia[0], 0);
            },

            methods: {
                /**
                 * Identify the selected thumbnail.
                 */
                isActiveMedia(index) {
                    return index === this.activeIndex;
                },

                /**
                 * Describe each thumbnail without relying on its color or image alone.
                 */
                mediaLabel(item, index) {
                    return @js(trans('erosallure-product.view-media')) + ' ' + (index + 1) + ': ' + (item.alt || this.productName);
                },

                /**
                 * Remove the loading overlay when media is ready.
                 */
                onMediaLoad() {
                    this.isMediaLoading = false;
                },

                /**
                 * Recover a broken product image using the configured placeholder only once.
                 */
                onMediaError(event) {
                    this.isMediaLoading = false;
                    this.onThumbnailError(event);
                },

                /**
                 * Avoid repeated requests when a thumbnail and its placeholder are unavailable.
                 */
                onThumbnailError(event) {
                    if (event?.target && event.target.getAttribute('src') !== this.placeholderUrl) {
                        event.target.src = this.placeholderUrl;
                    }
                },

                /**
                 * Change images or videos while preserving the native zoom selection.
                 */
                change(item, index) {
                    const path = item?.type === 'videos' ? item.video_url : item?.original_image_url || item?.large_image_url || this.placeholderUrl;
                    this.isMediaLoading = path !== this.baseFile.path;
                    this.baseFile = {type: item?.type === 'videos' ? 'video' : 'image', path, alt: item?.alt || this.productName};
                    this.activeIndex = Math.max(0, index);
                    this.$nextTick(() => {
                        const container = this.$refs.swiperContainer;
                        const thumbnail = container?.children[this.activeIndex];
                        if (thumbnail) {
                            const target = thumbnail.offsetLeft - container.offsetLeft - (container.clientWidth - thumbnail.clientWidth) / 2;
                            container.scrollTo({left: target, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
                        }
                    });
                },

                /**
                 * Navigate without wrapping past the first or last medium.
                 */
                move(direction) {
                    const index = this.activeIndex + direction;
                    if (index >= 0 && index < this.allMedia.length) {
                        this.change(this.allMedia[index], index);
                    }
                },

                /**
                 * Navigate gallery buttons without taking arrow keys away from video controls.
                 */
                navigateWithKeyboard(event) {
                    if (event.target.closest?.('video')) {
                        return;
                    }
                    event.preventDefault();
                    this.move(event.key === 'ArrowLeft' ? -1 : 1);
                },

                /**
                 * Open the original image or video in the existing zoom dialog.
                 */
                openZoom() {
                    if (this.attachments.length && Date.now() > this.suppressZoomUntil) {
                        this.isImageZooming = !this.isImageZooming;
                    }
                },

                /**
                 * Track touch origin without blocking vertical page scrolling.
                 */
                startSwipe(event) {
                    this.swipeStart = {x: event.touches[0].clientX, y: event.touches[0].clientY};
                },

                /**
                 * Treat a clear horizontal swipe as gallery navigation rather than a zoom tap.
                 */
                endSwipe(event) {
                    if (!this.swipeStart || !event.changedTouches.length) {
                        return;
                    }
                    const dx = event.changedTouches[0].clientX - this.swipeStart.x;
                    const dy = event.changedTouches[0].clientY - this.swipeStart.y;
                    this.swipeStart = null;
                    if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.3) {
                        this.suppressZoomUntil = Date.now() + 600;
                        this.move(dx < 0 ? 1 : -1);
                    }
                },
            },
        });
    </script>
@endPushOnce
