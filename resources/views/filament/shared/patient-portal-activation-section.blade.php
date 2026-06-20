@php
    /** @var \App\Domains\PatientPortal\DTO\PatientPortalActivationContextData|null $portalActivation */
    $lastSentHuman = null;
    if ($portalActivation?->lastSentAtIso !== null) {
        $lastSentHuman = \Illuminate\Support\Carbon::parse($portalActivation->lastSentAtIso)->diffForHumans();
    }
@endphp

@if ($portalActivation?->showSection)
    <article
        class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm
               dark:border-white/10 dark:bg-gray-900
               {{ $wrapperClass ?? '' }}"
        id="patient-portal-activation"
    >
        <header class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-gray-400">
                    Patient portal
                </p>
                <h2 class="mt-1 text-base font-semibold tracking-tight text-gray-900 dark:text-white">
                    Activate patient portal access
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Confirm the {{ strtolower($portalActivation->recipientLabel) }} phone number, then send a one-time activation link by SMS.
                </p>
            </div>
        </header>

        <div class="mt-5 space-y-4">
            <div>
                <label for="activation-send-phone" class="text-xs font-semibold uppercase tracking-widest text-gray-400">
                    {{ $portalActivation->recipientLabel }} phone
                </label>
                <input
                    id="activation-send-phone"
                    type="tel"
                    wire:model="activationSendPhone"
                    placeholder="+961..."
                    class="mt-2 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm text-gray-900
                           focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20
                           dark:border-white/10 dark:bg-gray-950 dark:text-white
                           @error('activationSendPhone') border-red-500 @enderror"
                />
                @error('activationSendPhone')
                    <p class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                @if ($portalActivation->usesGuardianPhone)
                    <p class="mt-1.5 text-xs text-gray-500">
                        This patient has no phone on file — the link will go to their guardian.
                    </p>
                @endif
            </div>

            @if ($lastSentHuman !== null)
                <p class="text-xs text-gray-500">
                    Last sent {{ $lastSentHuman }}.
                </p>
            @endif

            @if ($this->portalActivationRateLimitError !== '')
                <p class="text-xs text-red-600 dark:text-red-400">
                    {{ $this->portalActivationRateLimitError }}
                </p>
            @endif

            <button
                type="button"
                wire:click="sendActivationLink"
                wire:loading.attr="disabled"
                wire:target="sendActivationLink"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-4 py-2.5
                       text-sm font-semibold text-white transition hover:bg-primary-700
                       disabled:cursor-not-allowed disabled:opacity-60
                       sm:w-auto"
            >
                <x-loading.busy-button wire-target="sendActivationLink" idle-label="Send activation link" busy-label="Sending…" />
            </button>
        </div>
    </article>
@endif
