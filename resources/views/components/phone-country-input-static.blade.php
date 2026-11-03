@props([
    'id',
    'name' => 'phone',
    'value' => '',
    'class' => '',
    'placeholder' => __('marketing.waitlist.phone_default_placeholder'),
    'describedby' => null,
    'invalid' => false,
    'e164Max' => 30,
])

@php
    $split = \App\Domains\Patients\Support\PhoneCountryHelper::split($value);
    $options = \App\Domains\Patients\Support\PhoneCountryHelper::options();
    $selected = collect($options)->firstWhere('iso', $split['iso']) ?? $options[0] ?? null;
@endphp

<div
    class="phone-country-input phone-country-input--static"
    x-data="phoneCountryInputStatic()"
    data-phone-country-static
    data-selected-iso="{{ $split['iso'] }}"
    data-local="{{ $split['local'] }}"
>
    <div class="flag-select" data-static-flag-select>
        <button
            type="button"
            class="flag-select__trigger"
            data-static-flag-trigger
            aria-haspopup="listbox"
            aria-expanded="false"
        >
            <span class="flag-select__trigger-inner">
                @if ($selected)
                    <img
                        class="flag-select__flag"
                        src="{{ $selected['flag'] }}"
                        alt="{{ $selected['name'] }}"
                        loading="lazy"
                        decoding="async"
                        data-static-flag
                    >
                    <span class="flag-select__dial" data-static-dial dir="ltr">+{{ $selected['dial'] }}</span>
                @else
                    <span class="flag-select__placeholder">{{ __('marketing.waitlist.country_select_placeholder') }}</span>
                @endif
            </span>
        </button>

        <div class="flag-select__panel" data-static-flag-panel hidden>
            <input type="search" class="flag-select__search" data-static-flag-search placeholder="{{ __('marketing.waitlist.country_search_placeholder') }}">
            <div class="flag-select__options" role="listbox">
                @foreach ($options as $option)
                    <button
                        type="button"
                        class="flag-select__option"
                        data-static-flag-option
                        data-iso="{{ $option['iso'] }}"
                        data-name="{{ $option['name'] }}"
                        data-dial="{{ $option['dial'] }}"
                        data-label="{{ $option['label'] }}"
                        data-flag="{{ $option['flag'] }}"
                        role="option"
                        aria-selected="{{ $option['iso'] === $split['iso'] ? 'true' : 'false' }}"
                    >
                        <img
                            class="flag-select__flag"
                            src="{{ $option['flag'] }}"
                            alt="{{ $option['name'] }}"
                            loading="lazy"
                            decoding="async"
                            data-static-flag
                        >
                        <span class="flag-select__option-main">{{ $option['name'] }}</span>
                        <span class="flag-select__option-meta" dir="ltr">+{{ $option['dial'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <div class="phone-country-input__local">
        <input
            id="{{ $id }}"
            type="tel"
            class="{{ $class }}"
            placeholder="{{ $placeholder }}"
            inputmode="numeric"
            autocomplete="tel-national"
            maxlength="{{ $split['iso'] === 'LB' ? 10 : 19 }}"
            value="{{ $split['local'] }}"
            data-static-local
            @if($describedby) aria-describedby="{{ $describedby }}" @endif
            @if($invalid) aria-invalid="true" @endif
        >
        <p class="phone-country-input__error" data-static-local-error hidden></p>
    </div>

    <input
        id="{{ $id }}-e164"
        name="{{ $name }}"
        type="hidden"
        value="{{ $value }}"
        maxlength="{{ $e164Max }}"
        data-static-hidden
        @if($invalid) aria-invalid="true" @endif
    >
</div>
