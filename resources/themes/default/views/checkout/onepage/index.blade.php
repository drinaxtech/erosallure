<!-- SEO Meta Content -->
@push('meta')
    <meta name="description" content="@lang('shop::app.checkout.onepage.index.checkout')"/>

    <meta name="keywords" content="@lang('shop::app.checkout.onepage.index.checkout')"/>

    @if (core()->getConfigData('sales.payment_methods.paypal_smart_button.active'))
        <link rel="preconnect" href="https://www.paypal.com">
        <link rel="preconnect" href="https://www.paypalobjects.com">
        @if (core()->getConfigData('sales.payment_methods.paypal_smart_button.sandbox'))
            <link rel="preconnect" href="https://www.sandbox.paypal.com">
        @endif
    @endif
@endPush

@push('styles')
    <link rel="stylesheet" href="{{ asset('erosallure/checkout.css').'?v='.filemtime(public_path('erosallure/checkout.css')) }}">
@endpush

<x-shop::layouts
    :has-header="false"
    :has-feature="false"
    :has-footer="false"
>
    <!-- Page Title -->
    <x-slot:title>
        @lang('shop::app.checkout.onepage.index.checkout')
    </x-slot>

    {!! view_render_event('bagisto.shop.checkout.onepage.header.before') !!}

    <!-- Page Header -->
    <div class="flex-wrap">
        <div class="flex w-full justify-between border border-b border-l-0 border-r-0 border-t-0 px-15 py-4 max-lg:px-8 max-sm:px-4">
            <div class="flex items-center gap-x-14 max-1180:gap-x-9">
                <a
                    href="{{ route('shop.home.index') }}"
                    class="flex min-h-7.5"
                    aria-label="@lang('shop::app.checkout.onepage.index.home')"
                >
                    <img
                        src="{{ core()->getCurrentChannel()->logo_url ?? bagisto_asset('images/logo.svg') }}"
                        alt="{{ core()->getCurrentChannel()->logo_alt ?: config('app.name') }}"
                        width="131"
                        height="29"
                    >
                </a>
            </div>

            @guest('customer')
                @include('shop::checkout.login')
            @endguest
        </div>
    </div>

    {!! view_render_event('bagisto.shop.checkout.onepage.header.after') !!}

    <!-- Page Content -->
    <div class="ea-checkout container px-15 wrap-anywhere max-lg:px-8 max-sm:px-4">

        {!! view_render_event('bagisto.shop.checkout.onepage.breadcrumbs.before') !!}

        <!-- Breadcrumbs -->
        @if ((core()->getConfigData('general.general.breadcrumbs.shop')))
            <x-shop::breadcrumbs name="checkout" />
        @endif

        {!! view_render_event('bagisto.shop.checkout.onepage.breadcrumbs.after') !!}

        <!-- Checkout Vue Component -->
        <v-checkout>
            <!-- Shimmer Effect -->
            <x-shop::shimmer.checkout.onepage />
        </v-checkout>
    </div>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-checkout-template">
            <template v-if="! cart">
                <div v-if="error" role="alert">
                    <p>@{{ error }}</p>
                    <button type="button" class="underline" @click="getCart">
                        @lang('shop::app.checkout.onepage.address.proceed')
                    </button>
                </div>
                <template v-else>
                    <x-shop::shimmer.checkout.onepage />
                </template>
            </template>

            <div v-else class="ea-checkout-grid grid grid-cols-[1fr_auto] gap-8 max-lg:grid-cols-[1fr] max-md:gap-5">
                <div class="ea-checkout-mobile-summary hidden max-md:block" :inert="busy || isPlacingOrder">
                    @include('shop::checkout.onepage.summary')
                </div>

                <div id="steps-container" class="ea-checkout-steps">
                    <div ref="address" :inert="busy || isPlacingOrder" :aria-busy="busy">
                        @include('shop::checkout.onepage.address')
                    </div>

                    <section v-if="shippingMethods !== null" ref="shipping" class="ea-checkout-step" tabindex="-1"
                        aria-label="@lang('shop::app.checkout.onepage.shipping.shipping-method')" :inert="busy || isPlacingOrder">
                        @include('shop::checkout.onepage.shipping')
                    </section>

                    <section v-if="paymentMethods !== null && (paymentMethods.length !== 1 || currentStep === 'payment')"
                        ref="payment" class="ea-checkout-step" tabindex="-1"
                        aria-label="@lang('shop::app.checkout.onepage.payment.payment-method')" :inert="busy || isPlacingOrder">
                        @include('shop::checkout.onepage.payment')
                    </section>

                    <p v-if="error" class="ea-checkout-error" role="alert">@{{ error }}</p>
                    <span class="sr-only" role="status" aria-live="polite">
                        <template v-if="busy">@lang('shop::app.checkout.onepage.summary.processing')</template>
                    </span>
                </div>

                <div class="ea-checkout-aside sticky top-8 block h-max w-110.5 max-w-full max-lg:w-auto max-lg:max-w-110.5 ltr:pl-8 max-lg:ltr:pl-0 rtl:pr-8 max-lg:rtl:pr-0">
                    <div class="ea-checkout-desktop-summary block max-md:hidden" :inert="busy || isPlacingOrder">
                        @include('shop::checkout.onepage.summary')
                    </div>

                    <section v-if="currentStep === 'review'" ref="review" class="ea-checkout-actions" tabindex="-1"
                        aria-label="@lang('shop::app.checkout.onepage.payment.payment-method')">
                        <h2 v-if="paymentMethods?.length === 1" class="ea-checkout-payment-title">
                            <template v-if="paymentChoice === 'paypal_smart_button'">
                                @lang('shop::app.checkout.onepage.payment.payment-method')
                            </template>
                            <template v-else>@{{ cart.payment_method_title }}</template>
                        </h2>

                        <div v-if="paymentChoice === 'paypal_smart_button'" class="ea-checkout-wallet">
                            {!! view_render_event('bagisto.shop.checkout.onepage.summary.paypal_smart_button.before') !!}
                            <v-paypal-smart-button></v-paypal-smart-button>
                            {!! view_render_event('bagisto.shop.checkout.onepage.summary.paypal_smart_button.after') !!}
                        </div>

                        <x-shop::button
                            v-else
                            type="button"
                            class="primary-button w-max rounded-2xl bg-navyBlue px-11 py-3 max-md:w-full max-md:max-w-full max-md:rounded-lg"
                            :title="trans('shop::app.checkout.onepage.summary.place-order')"
                            ::disabled="isPlacingOrder"
                            ::loading="isPlacingOrder"
                            @click="placeOrder"
                        />
                    </section>
                </div>
            </div>
        </script>

        <script type="module">
            app.component('v-checkout', {
                template: '#v-checkout-template',

                data() {
                    return {
                        cart: null,
                        currentStep: 'address',
                        shippingMethods: null,
                        paymentMethods: null,
                        shippingChoice: null,
                        paymentChoice: null,
                        busy: false,
                        isPlacingOrder: false,
                        error: '',
                        summaryRevision: 0,
                        displayTax: {
                            prices: @js(core()->getConfigData('sales.taxes.shopping_cart.display_prices')),
                            subtotal: @js(core()->getConfigData('sales.taxes.shopping_cart.display_subtotal')),
                            shipping: @js(core()->getConfigData('sales.taxes.shopping_cart.display_shipping_amount')),
                        },
                    };
                },

                created() {
                    const buyNow = new URLSearchParams(window.location.search).get('buy_now');

                    if (buyNow) {
                        this.buyNowInterceptor = this.$axios.interceptors.request.use(config => {
                            config.params = { ...(config.params || {}), buy_now: buyNow };

                            return config;
                        });
                    }
                },

                mounted() {
                    this.getCart();
                },

                beforeUnmount() {
                    if (this.buyNowInterceptor !== undefined) {
                        this.$axios.interceptors.request.eject(this.buyNowInterceptor);
                    }
                },

                methods: {
                    async getCart() {
                        const revision = ++this.summaryRevision;

                        try {
                            const { data } = await this.$axios.get(@js(route('shop.checkout.onepage.summary')));

                            if (revision === this.summaryRevision) {
                                this.cart = data.data;
                                this.error = '';
                            }
                        } catch (error) {
                            if (revision === this.summaryRevision) {
                                this.showError(error);
                            }
                        }
                    },

                    editAddress() {
                        if (this.busy || this.isPlacingOrder) {
                            return;
                        }

                        this.currentStep = 'address';
                        this.shippingMethods = null;
                        this.paymentMethods = null;
                        this.shippingChoice = null;
                        this.paymentChoice = null;
                        this.error = '';
                    },

                    submitAddress(payload, setErrors) {
                        return this.saveStep('address', @js(route('shop.erosallure.checkout.proceed')), payload, setErrors);
                    },

                    saveShipping(method) {
                        return this.saveStep('shipping', @js(route('shop.erosallure.checkout.shipping')), { shipping_method: method });
                    },

                    savePayment(payment) {
                        return this.saveStep('payment', @js(route('shop.checkout.onepage.payment_methods.store')), { payment });
                    },

                    async saveStep(from, url, payload, setErrors) {
                        if (this.busy || this.isPlacingOrder) {
                            return false;
                        }

                        this.busy = true;
                        this.error = '';
                        this.summaryRevision++;
                        this.currentStep = from;

                        if (from !== 'payment') {
                            this.paymentMethods = null;
                            this.paymentChoice = null;
                        }

                        try {
                            const { data } = await this.$axios.post(url, payload);
                            const redirect = data.redirect_url || data.data?.redirect_url;

                            if (redirect) {
                                window.location.assign(redirect);

                                return false;
                            }

                            this.summaryRevision++;
                            this.cart = data.cart;

                            if (from === 'address') {
                                this.shippingMethods = data.shipping_methods ?? null;
                                this.shippingChoice = null;
                            }

                            if (from !== 'payment') {
                                this.paymentMethods = data.payment_methods ?? null;
                            }

                            this.currentStep = from === 'payment' ? 'review' : data.step;
                            this.paymentChoice = this.currentStep === 'review' ? this.cart.payment_method : null;
                            this.$nextTick(() => this.revealStep(this.currentStep));

                            return true;
                        } catch (error) {
                            if (from === 'shipping') {
                                this.shippingChoice = null;
                            }

                            if (from === 'payment') {
                                this.paymentChoice = null;
                            }

                            const fields = error.response?.data?.errors;

                            if (setErrors && fields && Object.keys(fields).length) {
                                const displayed = setErrors(fields) || fields;
                                this.$nextTick(() => this.focusError({ errors: displayed }));
                            } else {
                                this.showError(error);
                            }

                            return false;
                        } finally {
                            this.busy = false;
                        }
                    },

                    showError(error) {
                        const data = error.response?.data;

                        if (data?.redirect_url) {
                            window.location.assign(data.redirect_url);

                            return;
                        }

                        this.error = data?.message || @js(trans('shop::app.search.images.index.something-went-wrong'));
                    },

                    focusError({ errors }) {
                        const form = this.$refs.address;
                        const names = Object.keys(errors);
                        const inputs = [...(form?.querySelectorAll('input, select, textarea') || [])];
                        const control = inputs.find(input => names.some(name => {
                            const normalized = input.name.replace(/\.?\[(\d+)\]/g, '.$1');

                            return name === input.name || name === normalized || normalized.startsWith(name + '.');
                        }));
                        const target = control?.type === 'hidden'
                            ? control.closest('.ea-state-select')?.querySelector('[role="combobox"]')
                            : control;

                        if (target) {
                            target.focus({ preventScroll: true });
                            target.scrollIntoView({ block: 'center', behavior: 'instant' });
                        }
                    },

                    revealStep(step) {
                        const target = this.$refs[step];

                        if (! target || ! window.matchMedia('(max-width: 767px), (max-width: 1023px) and (pointer: coarse)').matches) {
                            return;
                        }

                        target.focus({ preventScroll: true });

                        const viewport = window.visualViewport;
                        const top = viewport?.offsetTop || 0;
                        const height = viewport?.height || window.innerHeight;
                        const bounds = target.getBoundingClientRect();

                        if (bounds.top < top + 12 || bounds.top + Math.min(bounds.height, height * 0.6) > top + height - 88) {
                            target.scrollIntoView({ block: 'start', behavior: 'instant' });
                        }
                    },

                    async placeOrder() {
                        if (
                            this.isPlacingOrder
                            || this.currentStep !== 'review'
                            || this.paymentChoice === 'paypal_smart_button'
                        ) {
                            return;
                        }

                        this.isPlacingOrder = true;
                        this.error = '';

                        try {
                            const { data } = await this.$axios.post(@js(route('shop.checkout.onepage.orders.store')));
                            const order = data.data ?? data;

                            if (order.message && ! order.redirect_url) {
                                this.error = order.message;
                                this.isPlacingOrder = false;

                                return;
                            }

                            window.location.assign(order.redirect_url || @js(route('shop.checkout.onepage.success')));
                        } catch (error) {
                            this.isPlacingOrder = false;
                            this.showError(error);
                        }
                    },
                },
            });

            window.addEventListener('pageshow', event => {
                if (event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward') {
                    window.location.reload();
                }
            });
        </script>
    @endPushOnce
</x-shop::layouts>
