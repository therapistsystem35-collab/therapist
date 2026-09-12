@props([
    'id',
    'model',
    'value' => '',
    'name' => null,
    'class' => '',
    'placeholder' => '81 234 567',
    'blur' => false,
    'errorWireKey' => null,
])

@php
    $split = \App\Domains\Patients\Support\PhoneCountryHelper::split($value);
    $options = \App\Domains\Patients\Support\PhoneCountryHelper::options();
    $inputName = $name ?? \Illuminate\Support\Str::afterLast($model, '.');
    $a11yHtml = $errorWireKey
        ? \App\Core\Support\FormFieldA11y::toHtml($errorWireKey, $errors ?? null)
        : '';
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
            :maxlength="localDisplayMaxLength"
            @input="onLocalInput()"
            @blur="onLocalBlur()"
            {!! $a11yHtml !!}
        >
        <p class="phone-country-input__error" x-show="localError" x-text="localError" x-cloak></p>
    </div>
    <input
        id="{{ $id }}"
        name="{{ $inputName }}"
        type="hidden"
        x-ref="hidden"
        value="{{ $value }}"
        :value="e164"
        wire:model.live="{{ $model }}"
        data-wire-model="{{ $model }}"
        @if($blur) data-wire-model-blur @endif
    >
</div>
