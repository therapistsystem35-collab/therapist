<x-confirm-modal
    title="Update discount status"
    subtitle="Confirm before changing this discount's availability."
    alpine-show="discountToggleOpen"
    lock-when="discountToggling"
    dialog-id="toggle-discount-status"
>
    <p class="tm-confirm-text" x-show="toggleBlocked" x-cloak>
        This discount cannot be activated
        <strong class="tm-confirm-name"><span x-text="pendingDiscount?.type_label"></span> · <span x-text="pendingDiscount?.value"></span></strong>.
    </p>
    <p class="tm-confirm-text" x-show="! toggleBlocked && pendingDiscount && ! pendingDiscount.is_active">
        Activate the discount
        <strong class="tm-confirm-name"><span x-text="pendingDiscount?.type_label"></span> · <span x-text="pendingDiscount?.value"></span></strong>?
    </p>
    <p class="tm-confirm-text" x-show="! toggleBlocked && pendingDiscount && pendingDiscount.is_active" x-cloak>
        Deactivate the discount
        <strong class="tm-confirm-name"><span x-text="pendingDiscount?.type_label"></span> · <span x-text="pendingDiscount?.value"></span></strong>?
    </p>
    <p class="tm-confirm-hint">
        <span x-show="toggleBlocked" x-cloak x-text="toggleBlockReason"></span>
        <span x-show="! toggleBlocked && pendingDiscount && ! pendingDiscount.is_active">It will become available to subscribers immediately.</span>
        <span x-show="! toggleBlocked && pendingDiscount && pendingDiscount.is_active" x-cloak>Subscribers will no longer be able to use it.</span>
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="discountToggling"
            x-on:click="if (! discountToggling) { discountToggleOpen = false; pendingDiscount = null; toggleBlocked = false; toggleBlockReason = ''; }"
        >
            <span x-show="toggleBlocked" x-cloak>Close</span>
            <span x-show="! toggleBlocked">Cancel</span>
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-show="! toggleBlocked"
            x-bind:disabled="discountToggling"
            x-on:click="confirmToggleDiscount()"
        >
            <span x-show="! discountToggling">
                <span x-show="pendingDiscount && ! pendingDiscount.is_active">Activate</span>
                <span x-show="pendingDiscount && pendingDiscount.is_active" x-cloak>Deactivate</span>
            </span>
            <span x-show="discountToggling" x-cloak>Saving…</span>
        </button>
    </x-slot>
</x-confirm-modal>
