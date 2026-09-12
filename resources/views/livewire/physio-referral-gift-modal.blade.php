<div
    x-data="{
        open: @entangle('open').live,
    }"
>
    <x-confirm-modal
        title="You got a free month!"
        subtitle="A gift from the TheraLink team"
        alpine-show="open"
        alpine-close-method="$wire.dismiss()"
        dialog-id="physio-referral-gift"
        variant="celebration"
    >
        <p class="tm-confirm-text">
            1 month extended — free, from the TheraLink team!
        </p>

        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--primary tm-btn--full" wire:click="dismiss">
                Awesome, thanks!
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
