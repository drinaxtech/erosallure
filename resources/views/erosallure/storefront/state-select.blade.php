@pushOnce('scripts')
    <script type="text/x-template" id="v-erosallure-state-select-template">
        <div class="ea-state-select" @focusout="onFocusOut">
            <input ref="valueInput" type="hidden" :name="name" :value="modelValue">

            <div class="ea-state-input-wrap">
                <input
                    ref="searchInput"
                    type="text"
                    :id="id"
                    :value="query"
                    :autocomplete="autocomplete"
                    :aria-required="required"
                    :aria-invalid="invalid"
                    :aria-expanded="open"
                    :aria-controls="id + '_options'"
                    :aria-describedby="id + '_help'"
                    :aria-activedescendant="open && filteredOptions[activeIndex] ? id + '_option_' + activeIndex : undefined"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-haspopup="listbox"
                    class="ea-state-input"
                    placeholder="@lang('erosallure.search-state')"
                    autocapitalize="words"
                    spellcheck="false"
                    @focus="openList"
                    @click="openList"
                    @input="search"
                    @keydown="onKeydown"
                >
                <button
                    type="button"
                    class="ea-state-toggle"
                    tabindex="-1"
                    aria-label="@lang('erosallure.show-states')"
                    :aria-expanded="open"
                    :aria-controls="id + '_options'"
                    @mousedown.prevent
                    @click="toggle"
                >
                    <span class="icon-arrow-down" aria-hidden="true"></span>
                </button>
            </div>

            <span :id="id + '_help'" class="ea-visually-hidden">@lang('erosallure.state-search-help')</span>

            <ul v-show="open" :id="id + '_options'" class="ea-state-options" role="listbox" aria-label="@lang('shop::app.checkout.onepage.address.state')">
                <li
                    v-for="(option, index) in filteredOptions"
                    :key="option.id || option.code + '_' + index"
                    :id="id + '_option_' + index"
                    role="option"
                    :aria-selected="String(option.code) === String(modelValue)"
                    :class="{ 'is-active': index === activeIndex, 'is-selected': String(option.code) === String(modelValue) }"
                    @mousedown.prevent
                    @click="choose(option)"
                >
                    <span>@{{ option.default_name }}</span>
                    <span class="ea-state-code">@{{ option.code }}</span>
                </li>
                <li v-if="! filteredOptions.length" class="ea-state-empty" role="presentation">
                    <span role="status">@lang('erosallure.no-matching-states')</span>
                </li>
            </ul>
        </div>
    </script>

    <script type="module">
        app.component('v-erosallure-state-select', {
            template: '#v-erosallure-state-select-template',

            props: {
                id: { type: String, required: true },
                name: { type: String, required: true },
                modelValue: { type: String, default: '' },
                options: { type: Array, default: () => [] },
                invalid: { type: Boolean, default: false },
                required: { type: Boolean, default: false },
                autocomplete: { type: String, default: 'address-level1' },
            },

            emits: ['update:modelValue', 'commit', 'blur'],

            /**
             * Keep the displayed search separate from the validated state code.
             */
            data() {
                return {
                    query: '',
                    open: false,
                    editing: false,
                    filtering: false,
                    activeIndex: 0,
                    previousValue: '',
                    blurTimer: null,
                };
            },

            computed: {
                /**
                 * Resolve the current code to its readable state name.
                 */
                selectedOption() {
                    return this.options.find(option => String(option.code) === this.modelValue);
                },

                /**
                 * Match names and abbreviations, putting exact codes first.
                 */
                filteredOptions() {
                    const query = this.query.trim().toLocaleLowerCase();

                    if (! this.filtering || ! query) {
                        return this.options;
                    }

                    return this.options.filter(option =>
                        option.default_name.toLocaleLowerCase().includes(query)
                        || String(option.code).toLocaleLowerCase().includes(query)
                    ).sort((first, second) =>
                        Number(String(second.code).toLocaleLowerCase() === query)
                        - Number(String(first.code).toLocaleLowerCase() === query)
                    );
                },
            },

            watch: {
                /**
                 * Reflect saved values without erasing a search in progress.
                 */
                modelValue(value) {
                    if (value || ! this.editing) {
                        this.query = this.selectedOption?.default_name || '';
                        this.editing = false;
                    }
                },

                /**
                 * Resolve a saved value when country data arrives asynchronously.
                 */
                options() {
                    if (! this.editing) {
                        this.query = this.selectedOption?.default_name || '';
                    }
                },
            },

            /**
             * Initialize the label and allow outside clicks to close the list.
             */
            mounted() {
                this.query = this.selectedOption?.default_name || '';
                document.addEventListener('pointerdown', this.onOutside);
            },

            /**
             * Release listeners and deferred blur work when an address form closes.
             */
            beforeUnmount() {
                document.removeEventListener('pointerdown', this.onOutside);
                window.clearTimeout(this.blurTimer);
            },

            methods: {
                /**
                 * Open the complete list while retaining the current selection.
                 */
                openList() {
                    if (this.open) {
                        return;
                    }

                    this.previousValue = this.modelValue;
                    this.open = true;
                    this.filtering = false;
                    this.activeIndex = Math.max(0, this.options.findIndex(option => String(option.code) === this.modelValue));
                    this.scrollActive();
                },

                /**
                 * Show the list without requiring text entry.
                 */
                toggle() {
                    if (this.open) {
                        this.finish();
                    } else {
                        this.$refs.searchInput.focus({ preventScroll: true });
                        this.openList();
                    }
                },

                /**
                 * Clear the submitted code while the user searches for a replacement.
                 */
                search(event) {
                    this.openList();
                    this.query = event.target.value;
                    this.editing = true;
                    this.filtering = true;
                    this.activeIndex = 0;
                    this.$emit('update:modelValue', '');
                    this.scrollActive();
                },

                /**
                 * Commit only a listed option and notify the existing checkout form.
                 */
                choose(option, focus = true) {
                    this.query = option.default_name;
                    this.editing = false;
                    this.filtering = false;
                    this.$emit('update:modelValue', String(option.code));
                    this.$emit('commit', String(option.code));

                    if (focus) {
                        this.$refs.searchInput.focus({ preventScroll: true });
                    }

                    this.open = false;
                    this.$nextTick(() => {
                        this.$refs.valueInput?.dispatchEvent(new Event('input', { bubbles: true }));
                        this.$refs.valueInput?.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                },

                /**
                 * Accept exact typed names or codes on blur, leaving partial input invalid.
                 */
                finish(event) {
                    if (this.editing) {
                        const query = this.query.trim().toLocaleLowerCase();
                        const exact = this.options.find(option =>
                            option.default_name.toLocaleLowerCase() === query
                            || String(option.code).toLocaleLowerCase() === query
                        );

                        if (exact) {
                            this.choose(exact, false);
                        }
                    }

                    this.open = false;
                    this.$emit('blur', event);
                },

                /**
                 * Support keyboard navigation without submitting the checkout form.
                 */
                onKeydown(event) {
                    if (event.key === 'Tab') {
                        this.finish(event);
                    } else if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                        event.preventDefault();

                        if (! this.open) {
                            this.openList();
                        } else if (this.filteredOptions.length) {
                            const direction = event.key === 'ArrowDown' ? 1 : -1;
                            this.activeIndex = (this.activeIndex + direction + this.filteredOptions.length) % this.filteredOptions.length;
                        }

                        this.scrollActive();
                    } else if (event.key === 'Enter' && this.open) {
                        event.preventDefault();

                        if (this.filteredOptions[this.activeIndex]) {
                            this.choose(this.filteredOptions[this.activeIndex]);
                        }
                    } else if (event.key === 'Escape' && this.open) {
                        event.preventDefault();
                        event.stopPropagation();
                        const previous = this.options.find(option => String(option.code) === this.previousValue);

                        if (previous) {
                            this.choose(previous);
                        } else {
                            this.query = '';
                            this.editing = false;
                            this.open = false;
                            this.$emit('update:modelValue', '');
                        }
                    }
                },

                /**
                 * Scroll within the option list without moving the checkout page.
                 */
                scrollActive() {
                    this.$nextTick(() => {
                        const item = document.getElementById(this.id + '_option_' + this.activeIndex);
                        const list = document.getElementById(this.id + '_options');

                        if (! item || ! list) {
                            return;
                        }

                        if (item.offsetTop < list.scrollTop) {
                            list.scrollTop = item.offsetTop;
                        } else if (item.offsetTop + item.offsetHeight > list.scrollTop + list.clientHeight) {
                            list.scrollTop = item.offsetTop + item.offsetHeight - list.clientHeight;
                        }
                    });
                },

                /**
                 * Defer closing so touch selection can complete before focus moves.
                 */
                onFocusOut(event) {
                    if (this.$el.contains(event.relatedTarget)) {
                        return;
                    }

                    window.clearTimeout(this.blurTimer);
                    this.blurTimer = window.setTimeout(() => {
                        if (! this.$el.contains(document.activeElement)) {
                            this.finish(event);
                        }
                    }, 0);
                },

                /**
                 * Close and validate when clicking outside this field.
                 */
                onOutside(event) {
                    if (this.open && ! this.$el.contains(event.target)) {
                        this.finish(event);
                    }
                },
            },
        });
    </script>
@endPushOnce
