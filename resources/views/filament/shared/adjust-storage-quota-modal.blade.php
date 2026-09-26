@php
    $showProperty = $showProperty ?? 'showQuotaModal';
    $inputProperty = $inputProperty ?? 'quotaInput';
    $errorProperty = $errorProperty ?? 'quotaError';
    $closeMethod = $closeMethod ?? 'closeQuotaModal';
    $saveMethod = $saveMethod ?? 'saveQuota';
    $currentMb = (int) ($currentMb ?? 0);
    $therapistName = $therapistName ?? null;
    $saveLabel = $saveLabel ?? 'Save';
    $alpineStoreName = $alpineStoreName ?? null;
    $inputValue = ${$inputProperty} ?? '';
    $quotaErrorMessage = ${$errorProperty} ?? '';
    $useTeleportWire = $alpineStoreName !== null;
    $livewireId = $this->getId();
    $currentLabel = $currentMb >= 1024
        ? round($currentMb / 1024, 1).' GB'
        : $currentMb.' MB';
    $alpineShow = $useTeleportWire
        ? '$store.'.$alpineStoreName.'.open'
        : '$wire.'.$showProperty;
    $alpineClose = $useTeleportWire
        ? '$store.'.$alpineStoreName.'.hide(), $wire.'.$closeMethod.'()'
        : '$wire.'.$closeMethod.'()';
@endphp

{{-- Pattern A shell. Nested x-data owns Case 1 submitting (page scope has no quotaSubmitting). --}}
<x-form-modal
    title="Adjust storage quota"
    :subtitle="$therapistName !== null ? 'Therapist: '.$therapistName : 'Set the storage limit for this account.'"
    :alpine-show="$alpineShow"
    :alpine-close-method="$alpineClose"
    dialog-id="adjust-storage-quota"
    modal-class="tm-modal--narrow"
    teleport
>
    <div
        @if ($useTeleportWire)
            x-data="{
                quotaSubmitting: false,
                quotaInput: @js($inputValue !== '' ? $inputValue : (string) $currentMb),
                quotaError: @js($quotaErrorMessage),
                wire() {
                    return Livewire.find(@js($livewireId));
                },
                init() {
                    this.syncFromLivewire();
                    this.$watch(() => Alpine.store(@js($alpineStoreName)).open, (open) => {
                        if (open) {
                            this.syncFromLivewire();
                        }
                    });
                },
                syncFromLivewire() {
                    const lw = this.wire();
                    if (! lw) {
                        return;
                    }
                    const value = lw.get(@js($inputProperty));
                    this.quotaInput = value !== undefined && value !== ''
                        ? String(value)
                        : String({{ $currentMb }});
                    this.quotaError = lw.get(@js($errorProperty)) || '';
                },
                syncInput(value) {
                    const lw = this.wire();
                    if (lw) {
                        lw.set(@js($inputProperty), value);
                    }
                },
                async setPreset(mb) {
                    const lw = this.wire();
                    if (! lw) {
                        return;
                    }
                    this.quotaInput = String(mb);
                    await lw.set(@js($inputProperty), String(mb));
                },
                async addToQuota(mb) {
                    const lw = this.wire();
                    if (! lw) {
                        return;
                    }
                    const current = parseInt(this.quotaInput, 10) || {{ $currentMb }};
                    const next = String(current + mb);
                    this.quotaInput = next;
                    await lw.set(@js($inputProperty), next);
                },
                async saveQuota() {
                    if (this.quotaSubmitting) {
                        return;
                    }
                    const lw = this.wire();
                    if (! lw) {
                        return;
                    }
                    this.quotaSubmitting = true;
                    try {
                        await lw.{{ $saveMethod }}(this.quotaInput);
                        this.quotaError = lw.get(@js($errorProperty)) || '';
                        if (! lw.get(@js($showProperty))) {
                            $store.{{ $alpineStoreName }}.hide();
                        }
                    } finally {
                        this.quotaSubmitting = false;
                    }
                },
            }"
        @else
            x-data="{
                quotaSubmitting: false,
                addToQuota(mb) {
                    const current = parseInt($wire.{{ $inputProperty }}, 10) || {{ $currentMb }};
                    $wire.set(@js($inputProperty), String(current + mb));
                },
                async saveQuota() {
                    if (this.quotaSubmitting) {
                        return;
                    }
                    this.quotaSubmitting = true;
                    try {
                        await $wire.{{ $saveMethod }}();
                    } finally {
                        this.quotaSubmitting = false;
                    }
                },
            }"
        @endif
    >
        <fieldset class="tm-form-body" x-bind:disabled="quotaSubmitting">
            <p class="tm-hint tm-hint--section">
                Current quota: <strong>{{ $currentLabel }}</strong>
            </p>

            <section class="tm-section">
                <p class="tm-section__title">Set to</p>
                <div class="tm-chip-row">
                    @foreach ([[1024, '1 GB'], [2048, '2 GB'], [5120, '5 GB'], [10240, '10 GB'], [20480, '20 GB']] as [$mb, $label])
                        <button
                            type="button"
                            @class(['tm-chip', 'tm-chip--active' => $currentMb === $mb])
                            @if ($useTeleportWire)
                                x-on:click="setPreset({{ $mb }})"
                            @else
                                wire:click="$set('{{ $inputProperty }}', '{{ $mb }}')"
                            @endif
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="tm-section">
                <p class="tm-section__title">Add to current</p>
                <div class="tm-chip-row">
                    <button type="button" class="tm-chip tm-chip--success" x-on:click="addToQuota(1024)">+1 GB</button>
                    <button type="button" class="tm-chip tm-chip--success" x-on:click="addToQuota(2048)">+2 GB</button>
                    <button type="button" class="tm-chip tm-chip--success" x-on:click="addToQuota(5120)">+5 GB</button>
                </div>
            </section>

            <div class="tm-field tm-field--full">
                <label for="adjust-storage-quota-mb" class="tm-label">Custom value (MB)</label>
                @if ($useTeleportWire)
                    <input
                        id="adjust-storage-quota-mb"
                        type="number"
                        class="tm-input"
                        x-model="quotaInput"
                        x-on:input="syncInput($event.target.value)"
                        min="1024"
                        max="102400"
                        step="1024"
                        placeholder="e.g. 5120"
                    />
                    <span class="tm-error" x-show="quotaError" x-text="quotaError" x-cloak></span>
                @else
                    <input
                        id="adjust-storage-quota-mb"
                        type="number"
                        class="tm-input @if ($quotaErrorMessage !== '') is-invalid @endif"
                        wire:model="{{ $inputProperty }}"
                        min="1024"
                        max="102400"
                        step="1024"
                        placeholder="e.g. 5120"
                    />
                    @if ($quotaErrorMessage !== '')
                        <span class="tm-error">{{ $quotaErrorMessage }}</span>
                    @endif
                @endif
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="quotaSubmitting"
                x-on:click="{{ $alpineClose }}"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="quotaSubmitting"
                x-on:click="saveQuota()"
            >
                <x-loading.busy-button
                    alpine-busy="quotaSubmitting"
                    idle-label="{{ $saveLabel }}"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </div>
</x-form-modal>
