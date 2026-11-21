<script nonce="{{ $cspNonce }}" data-navigate-once>
    (() => {
        const register = () => {
            Alpine.data('panelPageSearch', ({ pages, recentPatientsUrl = null }) => {
                // Kept outside Alpine's reactive state: a proxied AbortController cannot abort().
                let recentRequest = null;
                let cursorMoved = false;

                return {
                    pages,
                    // Physio only: null on every other panel, which keeps the original behaviour.
                    recentPatientsUrl,
                    recentPatients: [],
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

                        // Escape closes but keeps focus, so the input's focus event won't
                        // fire again: a click on the still-focused input reopens the dropdown.
                        this.$el.addEventListener('click', (event) => {
                            if (! this.open && event.target === this.$refs.input) {
                                this.openDropdown();
                            }
                        });
                    },

                    get showRecentPatients() {
                        return this.recentPatientsUrl !== null
                            && this.query.trim() === ''
                            && this.recentPatients.length > 0;
                    },

                    // Recent rows take activeIndex -count..-1, page rows keep 0..n-1.
                    get recentPatientsCount() {
                        return this.showRecentPatients ? this.recentPatients.length : 0;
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
                        this.activeIndex = this.firstActiveIndex();
                        cursorMoved = false;

                        if (this.recentPatientsUrl !== null && this.query.trim() === '') {
                            this.loadRecentPatients();
                        }
                    },

                    firstActiveIndex() {
                        return this.recentPatientsCount > 0 ? -this.recentPatientsCount : 0;
                    },

                    async loadRecentPatients() {
                        recentRequest?.abort();

                        const controller = new AbortController();
                        recentRequest = controller;

                        try {
                            const response = await fetch(this.recentPatientsUrl, {
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                credentials: 'same-origin',
                                signal: controller.signal,
                            });

                            if (! response.ok) {
                                throw new Error(`Recent patients request failed (${response.status})`);
                            }

                            const payload = await response.json();

                            if (recentRequest !== controller) {
                                return;
                            }

                            this.recentPatients = Array.isArray(payload?.data) ? payload.data : [];

                            // Start on the first recent patient unless the user already moved.
                            if (! cursorMoved || this.activeIndex < -this.recentPatientsCount) {
                                this.activeIndex = this.firstActiveIndex();
                            }
                        } catch (error) {
                            // Aborted, failed or 403: hide the section; warn unless cancelled.
                            if (error?.name !== 'AbortError') {
                                console.warn('Recent patients could not be loaded.', error);
                            }

                            if (recentRequest === controller) {
                                this.recentPatients = [];

                                if (this.activeIndex < 0) {
                                    this.activeIndex = 0;
                                }
                            }
                        } finally {
                            if (recentRequest === controller) {
                                recentRequest = null;
                            }
                        }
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
                        recentRequest?.abort();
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

                        cursorMoved = true;

                        const offset = this.recentPatientsCount;
                        const total = offset + this.filteredPages.length;

                        if (total === 0) {
                            return;
                        }

                        this.activeIndex = ((this.activeIndex + offset + step + total) % total) - offset;
                    },

                    navigateActive() {
                        if (this.mobileCollapsed) {
                            return;
                        }

                        const page = this.activeIndex < 0
                            ? this.recentPatients[this.activeIndex + this.recentPatientsCount]
                            : this.filteredPages[this.activeIndex];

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
                };
            });
        };

        if (window.Alpine) {
            register();
        } else {
            document.addEventListener('alpine:init', register);
        }
    })();
</script>
