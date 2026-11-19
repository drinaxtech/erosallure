<v-erosallure-continue-checkout></v-erosallure-continue-checkout>

@pushOnce('scripts')
    <script type="text/x-template" id="v-erosallure-continue-checkout-template">
        <a
            v-if="hasItems"
            href="{{ route('shop.checkout.onepage.index') }}"
            class="primary-button ea-continue-checkout"
            data-testid="continue-to-checkout"
        >
            @lang('erosallure.continue-checkout')
            <span class="icon-arrow-right" aria-hidden="true"></span>
        </a>
    </script>

    <script type="module">
        app.component('v-erosallure-continue-checkout', {
            template: '#v-erosallure-continue-checkout-template',

            /**
             * Start hidden until the current visitor's cart has been confirmed.
             */
            data() {
                return { hasItems: false, revision: 0, disposed: false };
            },

            /**
             * Follow live cart changes and refresh when returning to this page.
             */
            mounted() {
                this.$emitter.on('update-mini-cart', this.receiveCart);
                window.addEventListener('pageshow', this.restoreCart);
                window.addEventListener('focus', this.refreshCart);
                this.refreshCart();
            },

            /**
             * Remove listeners and ignore pending requests after navigation.
             */
            beforeUnmount() {
                this.disposed = true;
                this.$emitter.off('update-mini-cart', this.receiveCart);
                window.removeEventListener('pageshow', this.restoreCart);
                window.removeEventListener('focus', this.refreshCart);
            },

            methods: {
                /**
                 * Apply a confirmed cart response, including an empty or deleted cart.
                 */
                receiveCart(cart) {
                    this.revision++;
                    this.hasItems = Number(cart?.items_qty ?? 0) > 0;
                },

                /**
                 * Prevent a slow initial response from overwriting a later cart change.
                 */
                refreshCart() {
                    const revision = ++this.revision;

                    this.$axios.get(@json(route('shop.api.checkout.cart.index')))
                        .then(({ data }) => {
                            if (! this.disposed && revision === this.revision) {
                                this.receiveCart(data.data);
                            }
                        })
                        .catch(() => {});
                },

                /**
                 * Recheck carts when the browser restores a page from its back-forward cache.
                 */
                restoreCart(event) {
                    if (event.persisted) {
                        this.refreshCart();
                    }
                },
            },
        });
    </script>
@endPushOnce
