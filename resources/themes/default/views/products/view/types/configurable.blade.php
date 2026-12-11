@if (Webkul\Product\Helpers\ProductType::hasVariants($product->type))
    {!! view_render_event('bagisto.shop.products.view.configurable-options.before', ['product' => $product]) !!}

    <v-product-configurable-options :errors="errors"></v-product-configurable-options>

    {!! view_render_event('bagisto.shop.products.view.configurable-options.after', ['product' => $product]) !!}

    @push('scripts')
        <script
            type="text/x-template"
            id="v-product-configurable-options-template"
        >
            <div class="ea-product-options">
                <input type="hidden" name="selected_configurable_option" id="selected_configurable_option" :value="selectedOptionVariant" ref="selected_configurable_option">

                <fieldset v-for="attribute in childAttributes" :key="attribute.id" class="ea-option-group" :disabled="attribute.disabled" :data-attribute-code="attribute.code">
                    <legend class="ea-option-label">
                        <span>@{{ attribute.label }}:</span>
                        <span class="ea-option-selection" aria-live="polite">@{{ selectedLabel(attribute) }}</span>
                    </legend>

                    <div class="ea-option-list" :class="{'ea-option-list-colors': attribute.display_type === 'color'}">
                        <template v-for="option in attribute.options" :key="option.id">
                            <label v-if="option.id" class="ea-option" :class="{'ea-option-color': attribute.display_type === 'color', 'ea-option-chip': attribute.display_type !== 'color', 'is-selected': option.id == attribute.selectedValue}" :title="option.label">
                                <v-field type="radio" :keep-value="true" :name="'super_attribute[' + attribute.id + ']'" :value="option.id" v-model="attribute.selectedValue" v-slot="{ field }" rules="required" :label="attribute.label">
                                    <input type="radio" v-bind="field" :name="'super_attribute[' + attribute.id + ']'" :value="option.id" :id="'attribute_' + attribute.id + '_' + option.id" :aria-label="option.label" :aria-describedby="errors['super_attribute[' + attribute.id + ']'] ? 'attribute_error_' + attribute.id : null" :disabled="attribute.disabled" @change="configure(attribute, $event.target.value)">
                                </v-field>
                                <span v-if="attribute.display_type === 'color'" class="ea-color-dot" :class="{'ea-color-unknown': !option.display_color && attribute.swatch_type !== 'image'}" :style="{'background-color': option.display_color || null}">
                                    <img v-if="attribute.swatch_type === 'image' && option.swatch_value" :src="option.swatch_value" :alt="option.swatch_alt || option.label" loading="lazy">
                                    <span v-else-if="!option.display_color" aria-hidden="true">@{{ option.label.slice(0, 2) }}</span>
                                </span>
                                <span v-else class="ea-option-chip-content">
                                    <img v-if="attribute.swatch_type === 'image' && option.swatch_value" :src="option.swatch_value" :alt="option.swatch_alt || option.label" loading="lazy">
                                    @{{ option.label }}
                                </span>
                            </label>
                        </template>
                        <p v-if="!attribute.options.some(option => option.id)" class="ea-option-empty">
                            <span v-if="attribute.disabled">@lang('shop::app.products.view.type.configurable.select-above-options')</span>
                            <span v-else>@lang('erosallure-product.no-options')</span>
                        </p>
                    </div>

                    <v-error-message :name="'super_attribute[' + attribute.id + ']'" v-slot="{ message }">
                        <p class="ea-option-error" :id="'attribute_error_' + attribute.id">@{{ message }}</p>
                    </v-error-message>
                </fieldset>
            </div>
        </script>

        <script type="module">
            let galleryImages = @json(product_image()->getGalleryImages($product));

            app.component('v-product-configurable-options', {
                template: '#v-product-configurable-options-template',

                props: ['errors'],

                /**
                 * Initialize native variant configuration and the original gallery.
                 */
                data() {
                    return {
                        config: @json($variantConfig ?? app(\App\ErosAllure\ProductOptions::class)->configuration($product)),

                        childAttributes: [],

                        possibleOptionVariant: null,

                        selectedOptionVariant: '',

                        requestedVariant: null,

                        galleryImages: galleryImages.slice(),
                    }
                },

                /**
                 * Build dependent attributes before selecting the first valid combination.
                 */
                mounted() {
                    let attributes = JSON.parse(JSON.stringify(this.config)).attributes.slice();

                    let index = attributes.length;

                    while (index--) {
                        let attribute = attributes[index];

                        attribute.options = [];

                        if (index) {
                            attribute.disabled = true;
                        } else {
                            this.fillAttributeOptions(attribute);
                        }

                        attribute = Object.assign(attribute, {
                            childAttributes: this.childAttributes.slice(),
                            prevAttribute: attributes[index - 1],
                            nextAttribute: attributes[index + 1]
                        });

                        this.childAttributes.unshift(attribute);
                    }

                    this.$nextTick(() => {
                        this.requestedVariant = this.config.requested_variant;
                        this.selectFirstOption(this.childAttributes[0]);
                        this.requestedVariant = null;
                    });
                },

                methods: {
                    /**
                     * Expose the selected option name beside every attribute label.
                     */
                    selectedLabel(attribute) {
                        return attribute.options.find(option => option.id && option.id == attribute.selectedValue)?.label || '';
                    },

                    /**
                     * Select the first available option in the current attribute order.
                     */
                    selectFirstOption(attribute) {
                        const requested = this.config.index[this.requestedVariant]?.[attribute?.id];
                        const option = attribute?.options.find(option => option.id == requested && option.allowedProducts?.length)
                            || attribute?.options.find(option => option.id && option.allowedProducts?.length);

                        if (! option) {
                            return false;
                        }

                        this.configure(attribute, option.id);

                        return true;
                    },

                    /**
                     * Apply an option and refresh dependent options, price and media.
                     */
                    configure(attribute, optionId) {
                        optionId = attribute.options.find(option => option.id == optionId)?.id ?? '';

                        this.possibleOptionVariant = this.getPossibleOptionVariant(attribute, optionId);

                        if (optionId) {
                            attribute.selectedValue = optionId;
                            
                            if (attribute.nextAttribute) {
                                attribute.nextAttribute.disabled = false;

                                this.clearAttributeSelection(attribute.nextAttribute);

                                this.fillAttributeOptions(attribute.nextAttribute);

                                this.resetChildAttributes(attribute.nextAttribute);

                                if (this.selectFirstOption(attribute.nextAttribute)) {
                                    return;
                                }
                            } else {
                                this.selectedOptionVariant = this.possibleOptionVariant;
                            }
                        } else {
                            this.clearAttributeSelection(attribute);

                            this.clearAttributeSelection(attribute.nextAttribute);

                            this.resetChildAttributes(attribute);
                        }

                        this.reloadPrice();
                        
                        this.reloadImages();
                    },

                    /**
                     * Find the first native variant allowed by the selected option.
                     */
                    getPossibleOptionVariant(attribute, optionId) {
                        let matchedOptions = attribute.options.filter(option => option.id == optionId);

                        if (matchedOptions[0]?.allowedProducts) {
                            return matchedOptions[0].allowedProducts[0];
                        }

                        return undefined;
                    },

                    /**
                     * Retain only combinations allowed by preceding selections.
                     */
                    fillAttributeOptions(attribute) {
                        let options = this.config.attributes.find(tempAttribute => tempAttribute.id === attribute.id)?.options;

                        attribute.options = [{
                            'id': '',
                            'label': "@lang('shop::app.products.view.type.configurable.select-options')",
                            'products': []
                        }];

                        if (! options) {
                            return;
                        }

                        let prevAttributeSelectedOption = attribute.prevAttribute?.options.find(option => option.id == attribute.prevAttribute.selectedValue);

                        let index = 1;

                        for (let i = 0; i < options.length; i++) {
                            let allowedProducts = [];

                            if (prevAttributeSelectedOption) {
                                for (let j = 0; j < options[i].products.length; j++) {
                                    if (prevAttributeSelectedOption.allowedProducts && prevAttributeSelectedOption.allowedProducts.includes(options[i].products[j])) {
                                        allowedProducts.push(options[i].products[j]);
                                    }
                                }
                            } else {
                                allowedProducts = options[i].products.slice(0);
                            }

                            if (allowedProducts.length > 0) {
                                options[i].allowedProducts = allowedProducts;

                                attribute.options[index++] = options[i];
                            }
                        }
                    },

                    /**
                     * Reset dependent attributes when a parent selection changes.
                     */
                    resetChildAttributes(attribute) {
                        if (! attribute.childAttributes) {
                            return;
                        }

                        attribute.childAttributes.forEach(function (set) {
                            set.selectedValue = null;

                            set.disabled = true;
                        });
                    },

                    /**
                     * Clear the native variant identifier when the selection is incomplete.
                     */
                    clearAttributeSelection(attribute) {
                        if (! attribute) {
                            return;
                        }

                        attribute.selectedValue = null;

                        this.selectedOptionVariant = null;
                    },

                    /**
                     * Refresh native regular and discounted prices and announce the selected variant.
                     */
                    reloadPrice() {
                        let selectedOptionCount = this.childAttributes.filter(attribute => attribute.selectedValue).length;

                        let finalPrice = document.querySelector('.final-price');

                        let regularPrice = document.querySelector('.regular-price');

                        let configVariant = this.config.variant_prices[this.possibleOptionVariant];

                        if (this.childAttributes.length == selectedOptionCount) {
                            document.querySelector('.price-label').style.display = 'none';

                            if (parseFloat(configVariant.regular.price) > parseFloat(configVariant.final.price)) {
                                regularPrice.style.display = 'block';

                                finalPrice.innerHTML = configVariant.final.formatted_price;

                                regularPrice.innerHTML = configVariant.regular.formatted_price;
                            } else {
                                finalPrice.innerHTML = configVariant.regular.formatted_price;

                                regularPrice.style.display = 'none';

                                regularPrice.innerHTML = '';
                            }

                            this.$emitter.emit('configurable-variant-selected-event',this.possibleOptionVariant);
                            this.$emitter.emit('ea-variant-saleable', this.config.variant_saleable[this.possibleOptionVariant] !== false);
                        } else {
                            document.querySelector('.price-label').style.display = 'inline-block';

                            const baseRegular = parseFloat(this.config.regular?.price ?? 0);

                            const baseFinal = parseFloat(this.config.final?.price ?? baseRegular);

                            if (baseFinal < baseRegular) {
                                regularPrice.style.display = 'block';

                                regularPrice.innerHTML = this.config.regular.formatted_price;

                                finalPrice.innerHTML = this.config.final.formatted_price;
                            } else {
                                regularPrice.style.display = 'none';

                                regularPrice.innerHTML = '';

                                finalPrice.innerHTML = this.config.regular.formatted_price;
                            }

                            this.$emitter.emit('configurable-variant-selected-event', 0);
                            this.$emitter.emit('ea-variant-saleable', false);
                        }
                    },

                    /**
                     * Refresh the gallery with selected variant images and videos.
                     */
                    reloadImages() {
                        galleryImages.splice(0, galleryImages.length)

                        if (this.possibleOptionVariant) {
                            (this.config.variant_images[this.possibleOptionVariant] ?? []).forEach(function(image) {
                                galleryImages.push(image);
                            });

                            (this.config.variant_videos[this.possibleOptionVariant] ?? []).forEach(function(video) {
                                galleryImages.push(video);
                            });
                        }

                        this.galleryImages.forEach(function(image) {
                            galleryImages.push(image);
                        });

                        this.$parent.$parent.$refs.gallery.media.images = [...galleryImages];

                        this.$emitter.emit('configurable-variant-update-images-event', galleryImages);
                    },
                }
            });

        </script>
    @endpush

@endif
