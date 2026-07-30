@props([
    'id',
    'model',
    'value' => '',
    'class' => '',
    'placeholder' => '81 234 567',
    'blur' => false,
])

@php
    $split = \App\Domains\Patients\Support\PhoneCountryHelper::split($value);
    $options = \App\Domains\Patients\Support\PhoneCountryHelper::options();
@endphp

<div
    class="phone-country-input"
    x-data="phoneCountryInput({
        options: @js($options),
        selectedIso: @js($split['iso']),
        local: @js($split['local']),
        wireModel: @js($model),
        blurSync: @js((bool) $blur),
    })"
    @flag-searchable-selected="selectCountry($event.detail.option)"
>
    <x-flag-searchable-select :options="$options" :selected-iso="$split['iso']" render-dial="true" />
    <div class="phone-country-input__local">
        <input
            id="{{ $id }}-local"
            type="tel"
            class="{{ $class }}"
            :class="{ 'is-invalid': localError }"
            placeholder="{{ $placeholder }}"
            inputmode="numeric"
            autocomplete="tel-national"
            x-model="local"
            :maxlength="localMaxLength"
            @input="onLocalInput()"
            @blur="onLocalBlur()"
        >
        <p class="phone-country-input__error" x-show="localError" x-text="localError" x-cloak></p>
    </div>
    <input
        id="{{ $id }}"
        type="hidden"
        x-ref="hidden"
        value="{{ $value }}"
        :value="e164"
        data-wire-model="{{ $model }}"
        @if($blur) data-wire-model-blur @endif
    >
</div>
