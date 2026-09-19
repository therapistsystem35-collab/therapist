{{--
    Session payment quick-entry (Phase 18 Slice B).
    Nested under CaseSessionPanel — same pattern as session assign-template:
    capture `_paymentWire` from this root's wire:id; never teleport; never bare $wire.
--}}
@php
    $sessionPaymentSessionId = (int) $this->sessionId;
@endphp
<div
    wire:key="session-payment-modal-{{ $sessionPaymentSessionId }}"
    x-data="window.physioSessionPaymentModalPage
        ? physioSessionPaymentModalPage(@js($sessionPaymentSessionId))
        : {
            paymentModalOpen: false,
            paymentSubmitting: false,
            paymentAmount: '',
            paymentDate: '',
            _paymentWire: null,
            init() {
                const wireId = this.$el?.getAttribute?.('wire:id');
                this._paymentWire = wireId && window.Livewire
                    ? window.Livewire.find(wireId)
                    : null;
            },
            openPaymentModal() {
                this.paymentSubmitting = false;
                this.paymentModalOpen = true;
                this.paymentAmount = '';
                this.paymentDate = this._paymentWire?.paymentForm?.transactionDate || '';
            },
            submitPayment() {
                if (this.paymentSubmitting || ! this._paymentWire) return;
                if (! String(this.paymentAmount || '').trim() || ! String(this.paymentDate || '').trim()) return;
                this.paymentSubmitting = true;
                this._paymentWire.saveSessionPayment(String(this.paymentAmount), String(this.paymentDate))
                    .catch(() => {})
                    .finally(() => { this.paymentSubmitting = false; });
            },
        }"
    x-on:session-payment-modal-opened.window="if (($event.detail.sessionId ?? null) === @js($sessionPaymentSessionId)) { openPaymentModal() }"
    x-on:close-session-payment-modal.window="paymentModalOpen = false; paymentSubmitting = false; typeof addPaymentDraftHandleSaved === 'function' && addPaymentDraftHandleSaved(_paymentWire)"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-payment-modal-{{ $sessionPaymentSessionId }}', paymentModalOpen)"
>
@script
<script>
(() => {
    const sessionId = @js($sessionPaymentSessionId);

    window.physioSessionPaymentModalPage = (boundSessionId = sessionId) => ({
        paymentModalOpen: false,
        paymentSubmitting: false,
        paymentAmount: '',
        paymentDate: '',
        _paymentWire: null,
        init() {
            const wireId = this.$el?.getAttribute?.('wire:id');
            this._paymentWire = wireId && window.Livewire
                ? window.Livewire.find(wireId)
                : null;

            document.querySelectorAll('body > .tl-modal-overlay, body > .tm-overlay').forEach((overlay) => {
                if (overlay.querySelector('#session-payment-amount, [aria-labelledby="session-add-payment-title"]')) {
                    overlay.remove();
                }
            });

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
        openPaymentModal() {
            this.paymentSubmitting = false;
            this.paymentModalOpen = true;

            if (! this._paymentWire) {
                const wireId = this.$el?.getAttribute?.('wire:id');
                this._paymentWire = wireId && window.Livewire
                    ? window.Livewire.find(wireId)
                    : null;
            }

            if (! this._paymentWire) {
                return;
            }

            if (typeof this.addPaymentDraftPrepareOpen === 'function') {
                this.addPaymentDraftPrepareOpen(this._paymentWire, async (hasDraft) => {
                    if (hasDraft) {
                        return;
                    }

                    await this._paymentWire.resetPaymentForm();
                    this.paymentAmount = '';
                    this.paymentDate = this._paymentWire.paymentForm?.transactionDate || '';
                });

                return;
            }

            this._paymentWire.resetPaymentForm().then(() => {
                this.paymentAmount = '';
                this.paymentDate = this._paymentWire.paymentForm?.transactionDate || '';
            });
        },
        submitPayment() {
            if (this.paymentSubmitting || ! this._paymentWire) {
                return;
            }

            if (! String(this.paymentAmount || '').trim() || ! String(this.paymentDate || '').trim()) {
                return;
            }

            this.paymentSubmitting = true;

            return this._paymentWire
                .saveSessionPayment(String(this.paymentAmount), String(this.paymentDate))
                .catch(() => {})
                .finally(() => {
                    this.paymentSubmitting = false;
                });
        },
    });
})();
</script>
@endscript

    @include('filament.physio.patients.sessions.partials.add-session-payment-modal')
</div>
