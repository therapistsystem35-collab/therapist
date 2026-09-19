{{--
    Session payment quick-entry.
    Nested under CaseSessionPanel — do not use Alpine $wire / wire:id
    (those resolve to the parent panel). Alpine owns amount/date; save goes through
    Livewire.dispatch → SessionPaymentModal. Do not Alpine-teleport (morph flash).
--}}
@php
    $sessionPaymentSessionId = (int) $this->sessionId;
    $sessionPaymentDefaultDate = $this->session?->session_date?->format('Y-m-d') ?? '';
@endphp
<div
    data-tl-session-payment="{{ $sessionPaymentSessionId }}"
    wire:key="session-payment-modal-{{ $sessionPaymentSessionId }}"
    x-data="(window.tlSessionPaymentModal || function (sessionId, defaultDate) {
        return {
            paymentModalOpen: false,
            paymentSubmitting: false,
            paymentAmount: '',
            paymentDate: defaultDate,
            defaultPaymentDate: defaultDate,
            openPaymentModal() {
                this.paymentSubmitting = false;
                this.paymentModalOpen = true;
                this.paymentAmount = '';
                this.paymentDate = this.defaultPaymentDate;
            },
            submitPayment() {
                if (this.paymentSubmitting) return;
                const amount = String(this.paymentAmount || '').trim();
                const transactionDate = String(this.paymentDate || '').trim();
                if (! amount || ! transactionDate) return;
                this.paymentSubmitting = true;
                window.Livewire.dispatch('save-session-payment', {
                    sessionId: sessionId,
                    amount: amount,
                    transactionDate: transactionDate,
                });
            },
        };
    })(@js($sessionPaymentSessionId), @js($sessionPaymentDefaultDate))"
    x-on:session-payment-modal-opened.window="if (($event.detail.sessionId ?? null) === @js($sessionPaymentSessionId)) { openPaymentModal() }"
    x-on:close-session-payment-modal.window="paymentModalOpen = false; paymentSubmitting = false; typeof addPaymentDraftHandleSaved === 'function' && addPaymentDraftHandleSaved(null)"
    x-on:session-payment-save-finished.window="if (($event.detail.sessionId ?? null) === @js($sessionPaymentSessionId)) { paymentSubmitting = false }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-payment-modal-{{ $sessionPaymentSessionId }}', paymentModalOpen)"
>
@script
<script>
(() => {
    const sessionId = @js($sessionPaymentSessionId);
    const defaultDate = @js($sessionPaymentDefaultDate);

    window.tlSessionPaymentModal = (boundSessionId = sessionId, boundDefaultDate = defaultDate) => ({
        paymentModalOpen: false,
        paymentSubmitting: false,
        paymentAmount: '',
        paymentDate: boundDefaultDate,
        defaultPaymentDate: boundDefaultDate,
        init() {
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

            const hasDraft = typeof this.addPaymentDraftHasStored === 'function'
                && this.addPaymentDraftHasStored(null);

            if (hasDraft && typeof this.addPaymentDraftRestore === 'function') {
                this.addPaymentDraftRestore(null);
                return;
            }

            this.paymentAmount = '';
            this.paymentDate = this.defaultPaymentDate;
        },
        submitPayment() {
            if (this.paymentSubmitting) {
                return;
            }

            const amount = String(this.paymentAmount || '').trim();
            const transactionDate = String(this.paymentDate || '').trim();

            if (! amount || ! transactionDate) {
                return;
            }

            this.paymentSubmitting = true;

            window.Livewire.dispatch('save-session-payment', {
                sessionId: boundSessionId,
                amount: amount,
                transactionDate: transactionDate,
            });
        },
    });
})();
</script>
@endscript

    @include('filament.physio.patients.sessions.partials.add-session-payment-modal')
</div>
