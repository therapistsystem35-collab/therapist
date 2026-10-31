{{-- One plain-language dropdown row of the Booking tab.
     Needs: $field (form key), $label, $choices (list of value and label), optional $suffix, $hint, $model, $fieldId, $errorKey, $manual.
     The $hint is shown in the (i) icon next to the label, not under the field.
     With $manual (session lengths), the choices become one row of pills plus "Custom", which opens a
     minus / number / plus stepper (15 to 180 minutes, steps of 5) instead of a hidden "Enter manually" option. --}}
@php
    $model = $model ?? 'form.'.$field;
    $fieldId = $fieldId ?? 'bkset-'.$field;
    $current = (string) data_get($this, $model);
    $describedBy = trim((isset($suffix) ? $fieldId.'-suffix ' : '').(isset($hint) ? $fieldId.'-info' : ''));
    $manual = $manual ?? false;
    $presetValues = array_column($choices, 'value');
    $startsManual = $manual && ! in_array($current, $presetValues, true);
@endphp
@if ($manual)
    <div
        class="bkset__opt bkset__dur"
        x-data="{
            mode: @js($startsManual ? 'manual' : $current),
            duration: $wire.entangle(@js($model)).live,
            min: 15,
            max: 180,
            stepBy: 5,
            pick(value) {
                this.mode = value;
                if (value === 'manual') {
                    this.$nextTick(() => this.$refs.custom?.select());
                    return;
                }
                this.duration = Number(value);
            },
            fit(n) {
                if (! Number.isFinite(n)) { n = 60; }
                return Math.min(this.max, Math.max(this.min, Math.round(n / this.stepBy) * this.stepBy));
            },
            nudge(delta) {
                this.duration = this.fit(Number(this.duration) + delta);
            },
            settle() {
                this.duration = this.fit(Number(this.duration));
            },
        }"
    >
        <span class="bkset__label-row">
            <span class="bkset__label" id="{{ $fieldId }}-label">{{ $label }}</span>
            @isset($hint)
                @include('filament.physio.livewire.partials.booking-info', ['id' => $fieldId.'-info', 'label' => $label, 'text' => $hint])
            @endisset
        </span>

        <div class="bkset__pills" role="radiogroup" aria-labelledby="{{ $fieldId }}-label">
            @foreach ($choices as $choice)
                <label class="bkset__pill">
                    <input
                        type="radio"
                        class="bkset__pill-input"
                        name="{{ $fieldId }}"
                        value="{{ $choice['value'] }}"
                        @checked(! $startsManual && $current === $choice['value'])
                        x-bind:checked="mode === @js($choice['value'])"
                        x-on:change="pick(@js($choice['value']))"
                    >
                    <span class="bkset__pill-face">{{ $choice['value'] }}<span class="bkset__pill-unit"> {{ __('booking.settings.minutes_unit') }}</span></span>
                </label>
            @endforeach
            <label class="bkset__pill">
                <input
                    type="radio"
                    class="bkset__pill-input"
                    name="{{ $fieldId }}"
                    value="manual"
                    @checked($startsManual)
                    x-bind:checked="mode === 'manual'"
                    x-on:change="pick('manual')"
                >
                <span class="bkset__pill-face">
                    <x-heroicon-o-pencil-square class="bkset__pill-icon" aria-hidden="true" />
                    {{ __('booking.settings.custom') }}
                </span>
            </label>
        </div>

        <div
            class="bkset__custom"
            x-show="mode === 'manual'"
            x-transition:enter="bkset-reveal-enter"
            x-transition:enter-start="bkset-reveal-from"
            @if (! $startsManual) x-cloak @endif
        >
            <div class="bkset__stepper">
                <button type="button" class="bkset__stepper-btn" x-on:click="nudge(-stepBy)" x-bind:disabled="Number(duration) <= min" aria-label="{{ __('booking.settings.less_minutes') }}">
                    <x-heroicon-o-minus class="bkset__stepper-icon" aria-hidden="true" />
                </button>
                <input
                    id="{{ $fieldId }}-manual"
                    type="number"
                    min="15"
                    max="180"
                    step="5"
                    inputmode="numeric"
                    class="bkset__stepper-input"
                    value="{{ $current }}"
                    x-ref="custom"
                    x-model.number.debounce.300ms="duration"
                    x-on:blur="settle()"
                    x-on:keydown.enter.prevent="settle()"
                    aria-label="{{ __('booking.settings.length_input_label', ['label' => $label]) }}"
                    aria-describedby="{{ $fieldId }}-range"
                >
                <button type="button" class="bkset__stepper-btn" x-on:click="nudge(stepBy)" x-bind:disabled="Number(duration) >= max" aria-label="{{ __('booking.settings.more_minutes') }}">
                    <x-heroicon-o-plus class="bkset__stepper-icon" aria-hidden="true" />
                </button>
            </div>
            <span class="bkset__suffix">{{ __('booking.settings.minutes') }}</span>
            <span id="{{ $fieldId }}-range" class="bkset__hint">{{ __('booking.settings.length_range') }}</span>
        </div>
        @error($errorKey ?? $field)<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
    </div>
@else
    <div class="bkset__opt">
        <span class="bkset__label-row">
            <label class="bkset__label" for="{{ $fieldId }}">{{ $label }}</label>
            @isset($hint)
                @include('filament.physio.livewire.partials.booking-info', ['id' => $fieldId.'-info', 'label' => $label, 'text' => $hint])
            @endisset
        </span>
        <div class="bkset__opt-control">
            <select id="{{ $fieldId }}" class="tm-input bkset__select" wire:model.live="{{ $model }}" @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
                @foreach ($choices as $choice)
                    <option value="{{ $choice['value'] }}" @selected($current === $choice['value'])>{{ $choice['label'] }}</option>
                @endforeach
            </select>
            @isset($suffix)
                <span id="{{ $fieldId }}-suffix" class="bkset__suffix">{{ $suffix }}</span>
            @endisset
        </div>
        @error($errorKey ?? $field)<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
    </div>
@endif
