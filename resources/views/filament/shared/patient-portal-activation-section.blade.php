@php
    /** @var \App\Domains\PatientPortal\DTO\PatientPortalActivationContextData|null $portalActivation */
    $lastSentHuman = null;
    if ($portalActivation?->lastSentAtIso !== null) {
        $lastSentHuman = \Illuminate\Support\Carbon::parse($portalActivation->lastSentAtIso)->diffForHumans();
    }
@endphp

@if ($portalActivation?->showSection)
    <section
        class="portal-activation {{ $wrapperClass ?? '' }}"
        id="patient-portal-activation"
    >
        <header class="portal-activation__head">
            <p class="portal-activation__eyebrow">Patient portal</p>
            <h3 class="portal-activation__title">Activate patient portal access</h3>
            <p class="portal-activation__desc">
                Confirm the {{ strtolower($portalActivation->recipientLabel) }} phone number, then send a one-time activation link by SMS.
            </p>
        </header>

        <div class="portal-activation__body">
            <div class="portal-activation__field">
                <label for="activation-send-phone" class="portal-activation__field-label">
                    {{ $portalActivation->recipientLabel }} phone
                </label>
                <input
                    id="activation-send-phone"
                    type="tel"
                    wire:model="activationSendPhone"
                    placeholder="+961..."
                    class="portal-activation__input @error('activationSendPhone') is-invalid @enderror"
                />
                @error('activationSendPhone')
                    <p class="portal-activation__field-error">{{ $message }}</p>
                @enderror
                @if ($portalActivation->usesGuardianPhone)
                    <p class="portal-activation__field-note">
                        This patient has no phone on file — the link will go to their guardian.
                    </p>
                @endif
            </div>

            @if ($lastSentHuman !== null)
                <p class="portal-activation__meta">Last sent {{ $lastSentHuman }}.</p>
            @endif

            @if ($this->portalActivationRateLimitError !== '')
                <p class="portal-activation__field-error">{{ $this->portalActivationRateLimitError }}</p>
            @endif

            <div class="portal-activation__actions">
                <button
                    type="button"
                    wire:click="sendActivationLink"
                    wire:loading.attr="disabled"
                    wire:target="sendActivationLink"
                    class="portal-activation__submit"
                >
                    <x-loading.busy-button wire-target="sendActivationLink" idle-label="Send activation link" busy-label="Sending…" />
                </button>
            </div>
        </div>
    </section>
@endif
