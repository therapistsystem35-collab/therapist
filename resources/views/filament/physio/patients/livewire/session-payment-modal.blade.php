{{--
    Session payment quick-entry (Phase 18 Slice B).
    Nested under CaseSessionPanel: resolve the child `$wire` only (never bare Alpine
    $wire — that walks up to the parent panel). Do not teleport. Alpine owns amount/date
    and passes them into saveSessionPayment() — no wire.set (avoids parent bind bugs).
--}}
@php
    $sessionPaymentSessionId = (int) $this->sessionId;
@endphp
<div
    wire:key="session-payment-modal-{{ $sessionPaymentSessionId }}"
    x-data="window.physioSessionPaymentModalPage?.v === 6
        ? physioSessionPaymentModalPage(@js($sessionPaymentSessionId))
        : {
            paymentModalOpen: false,
            paymentSubmitting: false,
            paymentAmount: '',
            paymentDate: '',
            _paymentWire: null,
            _boundSessionId: @js($sessionPaymentSessionId),
            isPaymentModalWire(wire) {
                const form = wire?.paymentForm;
                return form !== null && typeof form === 'object';
            },
            resolvePaymentWire() {
                if (this.isPaymentModalWire(this._paymentWire)) {
                    return this._paymentWire;
                }
                const el = this.$el;
                let wire = el?.__livewire?.$wire ?? null;
                if (! this.isPaymentModalWire(wire)) {
                    const wireId = el?.getAttribute?.('wire:id');
                    wire = wireId && window.Livewire?.find ? window.Livewire.find(wireId) : null;
                }
                if (! this.isPaymentModalWire(wire)) {
                    for (const component of (window.Livewire?.all?.() ?? [])) {
                        const candidate = component?.$wire;
                        if (
                            this.isPaymentModalWire(candidate)
                            && Number(candidate.sessionId) === Number(this._boundSessionId)
                        ) {
                            wire = candidate;
                            break;
                        }
                    }
                }
                if (this.isPaymentModalWire(wire)) {
                    this._paymentWire = wire;
                    return wire;
                }
                return null;
            },
            async openPaymentModal() {
                this.paymentSubmitting = false;
                this.paymentModalOpen = true;
                const wire = this.resolvePaymentWire();
                if (! wire) return;
                await wire.resetPaymentForm();
                this.paymentAmount = '';
                this.paymentDate = wire.paymentForm?.transactionDate || '';
            },
            submitPayment() {
                if (this.paymentSubmitting) return;
                const wire = this.resolvePaymentWire();
                if (! wire) return;
                if (! String(this.paymentAmount || '').trim() || ! String(this.paymentDate || '').trim()) return;
                this.paymentSubmitting = true;
                Promise.resolve(wire.saveSessionPayment(String(this.paymentAmount), String(this.paymentDate)))
                    .catch(() => {})
                    .finally(() => { this.paymentSubmitting = false; });
            },
        }"
    x-on:session-payment-modal-opened.window="if (($event.detail.sessionId ?? null) === @js($sessionPaymentSessionId)) { openPaymentModal() }"
    x-on:close-session-payment-modal.window="paymentModalOpen = false; paymentSubmitting = false; typeof addPaymentDraftHandleSaved === 'function' && addPaymentDraftHandleSaved(resolvePaymentWire())"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-payment-modal-{{ $sessionPaymentSessionId }}', paymentModalOpen)"
>
    @script
    <script>
    (() => {
        const sessionId = @js($sessionPaymentSessionId);

        // Livewire $wire proxies return a *function* for missing props — never use
        // `!== undefined` to detect paymentForm (that matches CaseSessionPanel too).
        const isPaymentModalWire = (wire) => {
            const form = wire?.paymentForm;

            return form !== null && typeof form === 'object';
        };

        const factory = (boundSessionId = sessionId) => ({
            paymentModalOpen: false,
            paymentSubmitting: false,
            paymentAmount: '',
            paymentDate: '',
            _paymentWire: null,
            _boundSessionId: boundSessionId,
            isPaymentModalWire,
            init() {
                document.querySelectorAll('body > .tl-modal-overlay, body > .tm-overlay').forEach((overlay) => {
                    if (overlay.querySelector('#session-payment-amount, [aria-labelledby="session-add-payment-title"]')) {
                        overlay.remove();
                    }
                });

                this.resolvePaymentWire();

                if (typeof window.theralinkModalDraftMixin === 'function') {
                    Object.assign(this, window.theralinkModalDraftMixin({
                        prefix: 'addPayment',
                        key: `modal-add-session-payment:${boundSessionId}`,
                        fields: [],
                        alpineShow: 'paymentModalOpen',
                        wireResetMethod: 'resetPaymentForm',
                        isSubmitting: (c) => c.paymentSubmitting,
                        snapshotExtra: (_wire, component) => ({
                            paymentAmount: component.paymentAmount,
                            paymentDate: component.paymentDate,
                        }),
                        applyExtra: (_wire, draft, component) => {
                            if (Object.prototype.hasOwnProperty.call(draft, 'paymentAmount')) {
                                component.paymentAmount = draft.paymentAmount ?? '';
                            }
                            if (Object.prototype.hasOwnProperty.call(draft, 'paymentDate')) {
                                component.paymentDate = draft.paymentDate ?? '';
                            }
                        },
                    }));
                }
            },
            resolvePaymentWire() {
                if (isPaymentModalWire(this._paymentWire)) {
                    return this._paymentWire;
                }

                const el = this.$el;
                let wire = el?.__livewire?.$wire ?? null;

                if (! isPaymentModalWire(wire)) {
                    const wireId = el?.getAttribute?.('wire:id');
                    wire = wireId && window.Livewire?.find
                        ? window.Livewire.find(wireId)
                        : null;
                }

                if (! isPaymentModalWire(wire)) {
                    for (const component of (window.Livewire?.all?.() ?? [])) {
                        const candidate = component?.$wire;
                        if (
                            isPaymentModalWire(candidate)
                            && Number(candidate.sessionId) === Number(this._boundSessionId)
                        ) {
                            wire = candidate;
                            break;
                        }
                    }
                }

                if (isPaymentModalWire(wire)) {
                    this._paymentWire = wire;
                    return wire;
                }

                return null;
            },
            async openPaymentModal() {
                this.paymentSubmitting = false;
                this.paymentModalOpen = true;

                if (! this.resolvePaymentWire()) {
                    await new Promise((resolve) => requestAnimationFrame(resolve));
                }

                const wire = this.resolvePaymentWire();
                if (! wire) {
                    console.error('SessionPaymentModal: Livewire host not found');
                    return;
                }

                if (typeof this.addPaymentDraftPrepareOpen === 'function') {
                    await this.addPaymentDraftPrepareOpen(wire, async (hasDraft) => {
                        if (hasDraft) {
                            return;
                        }

                        await wire.resetPaymentForm();
                        this.paymentAmount = '';
                        this.paymentDate = wire.paymentForm?.transactionDate || '';
                    });

                    return;
                }

                await wire.resetPaymentForm();
                this.paymentAmount = '';
                this.paymentDate = wire.paymentForm?.transactionDate || '';
            },
            submitPayment() {
                if (this.paymentSubmitting) {
                    return;
                }

                const wire = this.resolvePaymentWire();
                if (! wire) {
                    console.error('SessionPaymentModal: Livewire host not found');
                    return;
                }

                if (! String(this.paymentAmount || '').trim() || ! String(this.paymentDate || '').trim()) {
                    return;
                }

                this.paymentSubmitting = true;

                // Pass Alpine fields as method args — never wire.set (nested $wire
                // identity bugs were writing paymentForm onto CaseSessionPanel).
                Promise.resolve(wire.saveSessionPayment(String(this.paymentAmount), String(this.paymentDate)))
                    .catch(() => {})
                    .finally(() => {
                        this.paymentSubmitting = false;
                    });
            },
        });

        factory.v = 6;
        window.physioSessionPaymentModalPage = factory;
    })();
    </script>
    @endscript

    @include('filament.physio.patients.sessions.partials.add-session-payment-modal')
</div>
