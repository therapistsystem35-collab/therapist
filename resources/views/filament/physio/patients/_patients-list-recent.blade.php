{{--
  "Recent patients" under the Patients list search box. Shown when the input
  is focused and empty; typing hides it and the normal draftSearch filtering
  runs as before. Rows come from physio.api.recent-patients (the topbar search
  endpoint). Enter opens the active row, otherwise falls through to Apply.
  Markup lives next to the input in pages/patients.blade.php.
--}}
<style nonce="{{ $cspNonce ?? '' }}">
    .physio-patients-recent {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        right: 0;
        z-index: 30;
        padding: 0.35rem;
        border: 1px solid var(--color-border);
        border-radius: 0.625rem;
        background: var(--color-surface);
        box-shadow: 0 10px 24px -12px rgba(15, 23, 42, 0.28);
    }

    .physio-patients-recent__heading {
        margin: 0;
        padding: 0.35rem 0.6rem 0.25rem;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--physio-muted);
    }

    .physio-patients-recent__list {
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .physio-patients-recent__row {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        padding: 0.45rem 0.6rem;
        border-radius: 0.5rem;
        color: inherit;
        text-decoration: none;
        cursor: pointer;
    }

    .physio-patients-recent__row.is-active {
        background: var(--patients-primary-soft, #e8f2f8);
    }

    .physio-patients-recent__avatar {
        display: inline-flex;
        flex-shrink: 0;
        align-items: center;
        justify-content: center;
        width: 1.85rem;
        height: 1.85rem;
        border-radius: 9999px;
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--patients-primary, #1a6b9e);
        background: var(--patients-primary-soft, #e8f2f8);
    }

    .physio-patients-recent__row.is-active .physio-patients-recent__avatar {
        background: var(--color-surface);
    }

    .physio-patients-recent__text {
        display: flex;
        min-width: 0;
        flex-direction: column;
    }

    .physio-patients-recent__name {
        overflow: hidden;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--physio-text, #111827);
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .physio-patients-recent__file {
        font-size: 0.75rem;
        color: var(--physio-muted);
    }

    @media (max-width: 640px) {
        .physio-patients-recent__row {
            padding: 0.6rem;
        }
    }
</style>

<script nonce="{{ $cspNonce ?? '' }}">
    window.physioPatientsRecentSearch = function (url) {
        // Kept outside Alpine's reactive state: a proxied AbortController cannot abort().
        let request = null;

        return {
            recentUrl: url,
            recentPatients: [],
            recentOpen: false,
            recentActive: -1,

            get recentVisible() {
                return this.recentOpen && this.recentPatients.length > 0;
            },

            recentInputEmpty() {
                return (this.$refs.patientFilterInput?.value ?? '').trim() === '';
            },

            recentShow() {
                if (! this.recentInputEmpty()) {
                    this.recentHide();

                    return;
                }

                this.recentOpen = true;
                this.recentLoad();
            },

            recentHide() {
                request?.abort();
                this.recentOpen = false;
                this.recentActive = -1;
            },

            recentFocusOut(event) {
                if (! this.$el.contains(event.relatedTarget)) {
                    this.recentHide();
                }
            },

            async recentLoad() {
                request?.abort();

                const controller = new AbortController();
                request = controller;

                try {
                    const response = await fetch(this.recentUrl, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        signal: controller.signal,
                    });

                    if (! response.ok) {
                        throw new Error(`Recent patients request failed (${response.status})`);
                    }

                    const payload = await response.json();

                    if (request !== controller) {
                        return;
                    }

                    this.recentPatients = Array.isArray(payload?.data) ? payload.data : [];
                    this.recentActive = -1;
                } catch (error) {
                    // Failed or 403: show nothing; warn unless cancelled.
                    if (error?.name !== 'AbortError') {
                        console.warn('Recent patients could not be loaded.', error);
                    }

                    if (request === controller) {
                        this.recentPatients = [];
                        this.recentActive = -1;
                    }
                } finally {
                    if (request === controller) {
                        request = null;
                    }
                }
            },

            recentMove(step, event) {
                if (! this.recentVisible) {
                    return;
                }

                event.preventDefault();

                const total = this.recentPatients.length;
                this.recentActive = this.recentActive < 0
                    ? (step > 0 ? 0 : total - 1)
                    : (this.recentActive + step + total) % total;
            },

            // True when a row was opened, so the caller skips Apply.
            recentEnter() {
                const patient = this.recentVisible ? this.recentPatients[this.recentActive] : null;

                if (! patient?.url) {
                    return false;
                }

                this.recentOpenPatient(patient);

                return true;
            },

            recentEscape(event) {
                if (! this.recentVisible) {
                    return;
                }

                event.preventDefault();
                this.recentHide();
            },

            recentOpenPatient(patient) {
                this.recentHide();

                if (window.Livewire?.navigate) {
                    window.Livewire.navigate(patient.url);

                    return;
                }

                window.location.href = patient.url;
            },
        };
    };
</script>
