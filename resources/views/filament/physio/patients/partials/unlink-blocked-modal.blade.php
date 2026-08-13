<x-confirm-modal
    title="Cannot remove patient"
    subtitle="This patient stays on your list"
    alpine-show="unlinkBlockedModalOpen"
    dialog-id="unlink-blocked-modal"
>
    <div class="tm-confirm-notice tm-confirm-notice--warn">
        <span class="tm-confirm-notice__icon" aria-hidden="true">
            <x-heroicon-o-exclamation-triangle class="size-5" />
        </span>
        <div class="tm-confirm-notice__body">
            <p class="tm-confirm-text">This patient cannot be removed because:</p>
            @if ($unlinkBlockedReasons !== [])
                <ul class="tm-confirm-notice__list">
                    @foreach ($unlinkBlockedReasons as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
            @else
                <p class="tm-confirm-text">
                    {{ $unlinkBlockedMessage !== '' ? $unlinkBlockedMessage : 'This patient has clinical records linked to your practice and cannot be removed.' }}
                </p>
            @endif
        </div>
    </div>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="unlinkBlockedModalOpen = false; $wire.closeUnlinkBlockedModal()"
        >
            Close
        </button>
    </x-slot>
</x-confirm-modal>
