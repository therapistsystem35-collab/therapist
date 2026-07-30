<div>
    @if ($open)
        <div
            class="tm-overlay is-open"
            role="dialog"
            aria-modal="true"
            aria-labelledby="physio-referral-gift-title"
            wire:key="physio-referral-gift-open"
            wire:click.self="dismiss"
        >
            <div class="tm-modal tm-modal--confirm tm-modal--celebration" wire:click.stop x-on:click.stop>
                <div class="tm-modal__header">
                    <div class="tm-modal__header-main">
                        <span class="tm-modal__celebration-icon" aria-hidden="true">
                            <x-heroicon-o-gift class="size-5" />
                        </span>
                        <div>
                            <h2 id="physio-referral-gift-title" class="tm-modal__title">
                                You got a free month!
                            </h2>
                            <p class="tm-modal__subtitle">A gift from the TheraLink team</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="tm-modal__close"
                        wire:click="dismiss"
                        aria-label="Close"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M18 6 6 18M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="tm-confirm-body">
                    <p class="tm-confirm-text">
                        1 month extended — free, from the TheraLink team!
                    </p>
                </div>

                <div class="tm-footer tm-footer--confirm">
                    <button type="button" class="tm-btn tm-btn--primary tm-btn--full" wire:click="dismiss">
                        Awesome, thanks!
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
