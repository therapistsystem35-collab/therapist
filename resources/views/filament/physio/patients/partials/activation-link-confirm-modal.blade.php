@php
    $patientName = $patient?->fullName() ?? 'This patient';
    $activationPhone = trim((string) ($this->portalActivationContext?->phone ?? ''));
    $recipientLabel = strtolower((string) ($this->portalActivationContext?->recipientLabel ?? 'patient'));
@endphp

<x-confirm-modal
    title="Portal activation link"
    subtitle="A WhatsApp message will be sent to the {{ $recipientLabel }} phone number on file."
    alpine-show="activationConfirmModalOpen"
    lock-when="activationConfirmSubmitting"
    dialog-id="activation-link-confirm-modal"
>
    <p class="tm-confirm-text" x-show="! activationConfirmIsResend">
        <strong class="tm-confirm-name">{{ $patientName }}</strong>
        will receive a one-time link to set their portal password. The link expires in 48 hours.
    </p>
    <p class="tm-confirm-text" x-show="activationConfirmIsResend" x-cloak>
        <strong class="tm-confirm-name">{{ $patientName }}</strong>
        will receive another WhatsApp message with their portal activation link. The previous link remains valid until it expires.
    </p>
    @if ($activationPhone !== '')
        <p class="tm-confirm-hint">
            Destination: {{ $activationPhone }}
        </p>
    @endif

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="activationConfirmSubmitting"
            x-on:click="closeActivationConfirmModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="activationConfirmSubmitting"
            x-on:click="confirmSendActivationLink()"
        >
            <span x-show="! activationConfirmSubmitting && ! activationConfirmIsResend">Send link</span>
            <span x-show="! activationConfirmSubmitting && activationConfirmIsResend" x-cloak>Resend link</span>
            <span x-show="activationConfirmSubmitting" x-cloak>Sending…</span>
        </button>
    </x-slot>
</x-confirm-modal>
