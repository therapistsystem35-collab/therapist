{{--
    Session payment quick-entry modal (Phase 18 Slice B).
    Owns Alpine open/close + draft mixin; panel only dispatches open-session-payment-modal.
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
            openPaymentModal() {
                this.paymentSubmitting = false;
                this.paymentModalOpen = true;
                if (typeof this.addPaymentDraftPrepareOpen === 'function') {
                    this.addPaymentDraftPrepareOpen(this.$wire, async (hasDraft) => {
                        if (! hasDraft) {
                            await this.$wire.resetPaymentForm();
                        }
                    });
                } else {
                    this.$wire.resetPaymentForm();
                }
            },
        }"
    x-on:session-payment-modal-opened.window="if (($event.detail.sessionId ?? null) === @js($sessionPaymentSessionId)) { openPaymentModal() }"
    x-on:close-session-payment-modal.window="paymentModalOpen = false; typeof addPaymentDraftHandleSaved === 'function' && addPaymentDraftHandleSaved($wire)"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-payment-modal-{{ $sessionPaymentSessionId }}', paymentModalOpen)"
>
    @script
    <script>
    (() => {
        const sessionId = @js($sessionPaymentSessionId);

        window.physioSessionPaymentModalPage = (boundSessionId = sessionId) => ({
            paymentModalOpen: false,
            paymentSubmitting: false,
            init() {
                Object.assign(this, window.theralinkModalDraftMixin({
                    prefix: 'addPayment',
                    key: `modal-add-session-payment:${boundSessionId}`,
                    fields: ['paymentForm.amount', 'paymentForm.transactionDate'],
                    alpineShow: 'paymentModalOpen',
                    wireResetMethod: 'resetPaymentForm',
                    isSubmitting: (c) => c.paymentSubmitting,
                }));
            },
            openPaymentModal() {
                this.paymentSubmitting = false;
                this.paymentModalOpen = true;
                this.addPaymentDraftPrepareOpen($wire, async (hasDraft) => {
                    if (! hasDraft) {
                        await $wire.resetPaymentForm();
                    }
                });
            },
        });
    })();
    </script>
    @endscript

    @include('filament.physio.patients.sessions.partials.add-session-payment-modal')
</div>
