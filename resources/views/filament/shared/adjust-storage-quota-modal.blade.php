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
@endphp

<style>
    .strg-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
        background: rgba(0, 0, 0, 0.45);
    }
    .strg-modal-backdrop--open {
        display: flex;
    }
    .strg-modal-panel {
        position: relative;
        width: 100%;
        max-width: 440px;
        background: #ffffff;
        border-radius: 12px;
        padding: 28px;
        z-index: 10000;
        margin: 16px;
    }
    .strg-quota-input {
        width: 100%; padding: 8px 12px; border: 1px solid #d1d5db;
        border-radius: 8px; font-size: 14px; outline: none; box-sizing: border-box;
    }
    .strg-quota-input:focus {
        border-color: #1a7abf; box-shadow: 0 0 0 3px rgba(26,122,191,0.12);
    }
</style>

<template x-teleport="body">
    <div
        @if ($useTeleportWire)
            class="strg-modal-backdrop"
            x-bind:class="{ 'strg-modal-backdrop--open': $store.{{ $alpineStoreName }}.open }"
            x-on:keydown.escape.window="
                $store.{{ $alpineStoreName }}.open &&
                ($store.{{ $alpineStoreName }}.hide(), Livewire.find(@js($livewireId)).{{ $closeMethod }}())
            "
            x-on:click.self="
                $store.{{ $alpineStoreName }}.hide();
                Livewire.find(@js($livewireId)).{{ $closeMethod }}();
            "
        @else
            class="strg-modal-backdrop"
            x-bind:class="{ 'strg-modal-backdrop--open': $wire.{{ $showProperty }} }"
            x-on:keydown.escape.window="$wire.{{ $showProperty }} && $wire.{{ $closeMethod }}()"
            x-on:click.self="$wire.{{ $closeMethod }}()"
        @endif
        x-transition.opacity
        x-cloak
    >
        <div
            class="strg-modal-panel"
            @click.stop
            @if ($useTeleportWire)
                x-data="{
                    quotaInput: @js($inputValue !== '' ? $inputValue : (string) $currentMb),
                    quotaError: @js($quotaErrorMessage),
                    wire() {
                        return Livewire.find(@js($livewireId));
                    },
                    init() {
                        this.syncFromLivewire();
                        this.$watch(() => Alpine.store('{{ $alpineStoreName }}').open, (open) => {
                            if (open) {
                                this.syncFromLivewire();
                            }
                        });
                    },
                    syncFromLivewire() {
                        const lw = this.wire();
                        if (!lw) {
                            return;
                        }
                        const value = lw.get('{{ $inputProperty }}');
                        this.quotaInput = value !== undefined && value !== ''
                            ? String(value)
                            : String({{ $currentMb }});
                        this.quotaError = lw.get('{{ $errorProperty }}') || '';
                    },
                    syncInput(value) {
                        const lw = this.wire();
                        if (!lw) {
                            return;
                        }
                        lw.set('{{ $inputProperty }}', value);
                    },
                    async setPreset(mb) {
                        const lw = this.wire();
                        if (!lw) {
                            return;
                        }
                        this.quotaInput = String(mb);
                        await lw.set('{{ $inputProperty }}', String(mb));
                    },
                    async addToQuota(mb) {
                        const lw = this.wire();
                        if (!lw) {
                            return;
                        }
                        const current = parseInt(this.quotaInput) || {{ $currentMb }};
                        const next = String(current + mb);
                        this.quotaInput = next;
                        await lw.set('{{ $inputProperty }}', next);
                    },
                    async closeModal() {
                        $store.{{ $alpineStoreName }}.hide();
                        const lw = this.wire();
                        if (!lw) {
                            return;
                        }
                        await lw.{{ $closeMethod }}();
                    },
                    async saveQuota() {
                        const lw = this.wire();
                        if (!lw) {
                            return;
                        }
                        // One round-trip: assign input + persist (avoid set-then-save).
                        await lw.{{ $saveMethod }}(this.quotaInput);
                        this.quotaError = lw.get('{{ $errorProperty }}') || '';
                        if (!lw.get('{{ $showProperty }}')) {
                            $store.{{ $alpineStoreName }}.hide();
                        }
                    },
                }"
            @else
                x-data="{
                    addToQuota(mb) {
                        const current = parseInt($wire.{{ $inputProperty }}) || {{ $currentMb }};
                        $wire.set('{{ $inputProperty }}', String(current + mb));
                    }
                }"
            @endif
        >
            <h3 style="font-size:16px; font-weight:700; color:#111827; margin:0 0 4px;">
                Adjust Storage Quota
            </h3>
            <p style="font-size:13px; color:#6b7280; margin:0 0 20px;">
                @if ($therapistName)
                    Therapist: <strong>{{ $therapistName }}</strong><br>
                @endif
                Current quota:
                <strong>
                    {{ $currentMb >= 1024
                        ? round($currentMb / 1024, 1) . ' GB'
                        : $currentMb . ' MB' }}
                </strong>
            </p>

            <p style="font-size:11px; font-weight:600; text-transform:uppercase;
                      letter-spacing:0.06em; color:#9ca3af; margin:0 0 8px;">
                SET TO
            </p>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
                @foreach([[1024,'1 GB'],[2048,'2 GB'],[5120,'5 GB'],
                           [10240,'10 GB'],[20480,'20 GB']] as [$mb, $label])
                    <button type="button"
                            @if ($useTeleportWire)
                                x-on:click="setPreset({{ $mb }})"
                            @else
                                wire:click="$set('{{ $inputProperty }}', '{{ $mb }}')"
                            @endif
                            style="font-size:12px; padding:4px 12px; border-radius:6px;
                                   cursor:pointer; font-weight:500;
                                   border:1px solid {{ $currentMb === $mb ? '#1a7abf' : '#e5e7eb' }};
                                   background:{{ $currentMb === $mb ? '#eff6ff' : '#f9fafb' }};
                                   color:{{ $currentMb === $mb ? '#1a7abf' : '#374151' }};">
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            <p style="font-size:11px; font-weight:600; text-transform:uppercase;
                      letter-spacing:0.06em; color:#9ca3af; margin:0 0 8px;">
                ADD TO CURRENT
            </p>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
                <button type="button"
                        x-on:click="addToQuota(1024)"
                        style="font-size:12px; padding:4px 12px; border-radius:6px;
                               border:1px solid #d1fae5; background:#f0fdf4;
                               color:#16a34a; cursor:pointer; font-weight:500;">
                    +1 GB
                </button>
                <button type="button"
                        x-on:click="addToQuota(2048)"
                        style="font-size:12px; padding:4px 12px; border-radius:6px;
                               border:1px solid #d1fae5; background:#f0fdf4;
                               color:#16a34a; cursor:pointer; font-weight:500;">
                    +2 GB
                </button>
                <button type="button"
                        x-on:click="addToQuota(5120)"
                        style="font-size:12px; padding:4px 12px; border-radius:6px;
                               border:1px solid #d1fae5; background:#f0fdf4;
                               color:#16a34a; cursor:pointer; font-weight:500;">
                    +5 GB
                </button>
            </div>

            <div style="margin-bottom:16px;">
                <label style="font-size:12px; font-weight:600; color:#374151;
                              display:block; margin-bottom:6px;">
                    Custom value (MB)
                </label>
                @if ($useTeleportWire)
                    <input type="number"
                           x-model="quotaInput"
                           x-on:input="syncInput($event.target.value)"
                           min="1024" max="102400" step="1024"
                           class="strg-quota-input"
                           placeholder="e.g. 5120" />
                    <p x-show="quotaError"
                       x-text="quotaError"
                       style="font-size:12px; color:#dc2626; margin:6px 0 0;"></p>
                @else
                    <input type="number"
                           wire:model="{{ $inputProperty }}"
                           wire:key="strg-quota-input-{{ $inputValue }}"
                           min="1024" max="102400" step="1024"
                           class="strg-quota-input"
                           placeholder="e.g. 5120" />
                    @if ($quotaErrorMessage !== '')
                        <p style="font-size:12px; color:#dc2626; margin:6px 0 0;">
                            {{ $quotaErrorMessage }}
                        </p>
                    @endif
                @endif
            </div>

            <div style="display:flex; gap:10px; justify-content:flex-end;">
                @if ($useTeleportWire)
                    <button type="button"
                            x-on:click="closeModal()"
                            style="font-size:13px; padding:8px 18px; border-radius:8px;
                                   border:1px solid #e5e7eb; background:#fff;
                                   color:#374151; cursor:pointer;">
                        Cancel
                    </button>
                    <button type="button"
                            x-on:click="saveQuota()"
                            style="font-size:13px; padding:8px 18px; border-radius:8px;
                                   border:none; background:#1a7abf; color:#fff;
                                   font-weight:600; cursor:pointer;">
                        {{ $saveLabel }}
                    </button>
                @else
                    <button type="button"
                            wire:click="{{ $closeMethod }}"
                            style="font-size:13px; padding:8px 18px; border-radius:8px;
                                   border:1px solid #e5e7eb; background:#fff;
                                   color:#374151; cursor:pointer;">
                        Cancel
                    </button>
                    <button type="button"
                            wire:click="{{ $saveMethod }}"
                            wire:loading.attr="disabled"
                            wire:target="{{ $saveMethod }}"
                            style="font-size:13px; padding:8px 18px; border-radius:8px;
                                   border:none; background:#1a7abf; color:#fff;
                                   font-weight:600; cursor:pointer;">
                        <span wire:loading.remove wire:target="{{ $saveMethod }}">{{ $saveLabel }}</span>
                        <span wire:loading wire:target="{{ $saveMethod }}">Saving...</span>
                    </button>
                @endif
            </div>
        </div>
    </div>
</template>
