@php
    /** @var \App\Domains\PatientPortal\DTO\PatientPortalActivationContextData|null $portalActivation */
    $lastSentHuman = null;
    if ($portalActivation?->lastSentAtIso !== null) {
        $lastSentHuman = \Illuminate\Support\Carbon::parse($portalActivation->lastSentAtIso)->diffForHumans();
    }
@endphp

@if ($portalActivation?->showSection)
    <section
        class="portal-activation {{ $portalActivation->usesGuardianPhone ? 'portal-activation--guardian' : '' }} {{ $wrapperClass ?? '' }}"
        id="patient-portal-activation"
    >
        <header class="portal-activation__head">
            <div class="portal-activation__head-text">
                <p class="portal-activation__eyebrow">Patient portal</p>
                <h3 class="portal-activation__title">
                    @if ($portalActivation->usesGuardianPhone)
                        Activate guardian portal access
                    @elseif ($portalActivation->hasPriorSend)
                        Portal activation pending
                    @else
                        Send portal activation link
                    @endif
                </h3>
            </div>
            <p class="portal-activation__desc">
                    @if ($portalActivation->usesGuardianPhone)
                        Confirm the guardian phone number, then send a one-time activation link by WhatsApp.
                    @elseif ($portalActivation->hasPriorSend)
                        Confirm the patient phone number, then send another activation link by WhatsApp.
                    @else
                        Confirm the patient phone number, then send their first activation link by WhatsApp.
                    @endif
            </p>
        </header>

        @if ($portalActivation->guardianName)
            <div class="portal-activation__guardian-card">
                <span class="portal-activation__guardian-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                </span>
                <div class="portal-activation__guardian-meta">
                    <p class="portal-activation__guardian-label">Linked guardian</p>
                    <p class="portal-activation__guardian-name">
                        {{ $portalActivation->guardianName }}
                        @if ($portalActivation->guardianRelationship)
                            <span class="portal-activation__guardian-relationship">{{ ucfirst($portalActivation->guardianRelationship) }}</span>
                        @endif
                    </p>
                    @if ($portalActivation->guardianPhone)
                        <p class="portal-activation__guardian-phone">@phoneDisplay($portalActivation->guardianPhone)</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="portal-activation__body">
            <div class="portal-activation__row">
                <div class="portal-activation__field">
                    <label for="activation-send-phone" class="portal-activation__field-label">
                        {{ $portalActivation->recipientLabel }} phone
                    </label>
                    <x-phone-country-input id="activation-send-phone" model="activationSendPhone" :value="$activationSendPhone ?? ''" class="portal-activation__input @error('activationSendPhone') is-invalid @enderror" />
                    @error('activationSendPhone')
                        <p class="portal-activation__field-error">{{ $message }}</p>
                    @enderror
                </div>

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

            @if ($portalActivation->usesGuardianPhone || $lastSentHuman !== null || $this->portalActivationRateLimitError !== '')
                <div class="portal-activation__footer">
                    @if ($portalActivation->usesGuardianPhone)
                        <p class="portal-activation__field-note">
                            This patient has no phone on file — the activation link is sent to their guardian.
                        </p>
                    @endif

                    @if ($lastSentHuman !== null)
                        <p class="portal-activation__meta">Last sent {{ $lastSentHuman }}.</p>
                    @endif

                    @if ($this->portalActivationRateLimitError !== '')
                        <p class="portal-activation__field-error">{{ $this->portalActivationRateLimitError }}</p>
                    @endif
                </div>
            @endif
        </div>
    </section>
@endif
