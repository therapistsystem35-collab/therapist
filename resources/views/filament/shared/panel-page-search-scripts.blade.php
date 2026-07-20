<script nonce="{{ $cspNonce }}" data-navigate-once>
    (() => {
        const register = () => {
            Alpine.data('panelPageSearch', ({ pages }) => ({
                pages,
                query: '',
                open: false,
                activeIndex: 0,
                mobileCollapsed: window.matchMedia('(max-width: 1023px)').matches,
                mobileExpanded: false,

                init() {
                    const media = window.matchMedia('(max-width: 1023px)');

                    const syncMobile = () => {
                        this.mobileCollapsed = media.matches;
                        this.mobileExpanded = false;

                        if (media.matches) {
                            this.close();
                        }
                    };

                    media.addEventListener('change', syncMobile);
                },

                get filteredPages() {
                    const needle = this.query.trim().toLowerCase();

                    if (needle === '') {
                        return this.pages.slice(0, 8);
                    }

                    return this.pages
                        .filter((page) => {
                            const label = (page.label ?? '').toLowerCase();
                            const group = (page.group ?? '').toLowerCase();

                            return label.includes(needle) || group.includes(needle);
                        })
                        .slice(0, 8);
                },

                openDropdown() {
                    if (this.mobileCollapsed) {
                        return;
                    }

                    this.open = true;
                    this.activeIndex = 0;
                },

                clearQuery() {
                    this.query = '';
                    this.activeIndex = 0;
                    this.open = false;
                    this.$nextTick(() => {
                        this.$refs.input?.focus();
                    });
                },

                close() {
                    this.open = false;
                    this.query = '';
                    this.activeIndex = 0;
                    this.mobileExpanded = false;
                },

                moveActive(step) {
                    if (this.mobileCollapsed) {
                        return;
                    }

                    if (! this.open) {
                        this.openDropdown();
                    }

                    const total = this.filteredPages.length;

                    if (total === 0) {
                        return;
                    }

                    this.activeIndex = (this.activeIndex + step + total) % total;
                },

                navigateActive() {
                    if (this.mobileCollapsed) {
                        return;
                    }

                    const page = this.filteredPages[this.activeIndex];

                    if (! page?.url) {
                        return;
                    }

                    this.close();

                    if (window.Livewire?.navigate) {
                        window.Livewire.navigate(page.url);

                        return;
                    }

                    window.location.href = page.url;
                },

                handleGlobalShortcut(event) {
                    if (! (event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'k') {
                        return;
                    }

                    if (this.mobileCollapsed) {
                        return;
                    }

                    const tag = event.target?.tagName?.toLowerCase();

                    if (tag === 'input' || tag === 'textarea' || event.target?.isContentEditable) {
                        return;
                    }

                    event.preventDefault();
                    this.openDropdown();
                    this.$refs.input?.focus();
                },
            }));
        };

        if (window.Alpine) {
            register();
        } else {
            document.addEventListener('alpine:init', register);
        }
    })();
</script>
