@php
    $menuId = $menuId ?? 'tl-nav-locale-menu';
    $variant = $variant ?? 'bar';
    $localeOptions = [
        'en' => [
            'label' => __('public/nav.locale_en'),
            'code' => 'EN',
        ],
        'ar' => [
            'label' => __('public/nav.locale_ar'),
            'code' => 'AR',
        ],
    ];
    $triggerId = $menuId.'-trigger';
@endphp

<div class="tl-nav__locale tl-nav__locale--{{ $variant }}" data-locale-switcher>
    <button
        type="button"
        class="tl-nav__locale-trigger"
        id="{{ $triggerId }}"
        aria-expanded="false"
        aria-haspopup="listbox"
        aria-controls="{{ $menuId }}"
        aria-label="{{ __('public/nav.locale_menu_aria_label') }}"
        data-locale-trigger
    >
        <x-heroicon-o-globe-alt class="tl-nav__locale-trigger-icon" aria-hidden="true" />
        <span class="tl-nav__locale-trigger-code">{{ strtoupper($currentLocale) }}</span>
        <x-heroicon-o-chevron-down class="tl-nav__locale-trigger-chevron" aria-hidden="true" />
    </button>

    <div
        id="{{ $menuId }}"
        class="tl-nav__locale-menu"
        role="listbox"
        aria-labelledby="{{ $triggerId }}"
        hidden
        data-locale-menu
    >
        @foreach ($localeOptions as $code => $option)
            @php
                $isActive = $currentLocale === $code;
            @endphp
            <a
                href="{{ $localeUrls[$code] ?? '#' }}"
                class="tl-nav__locale-option{{ $isActive ? ' is-active' : '' }}"
                role="option"
                hreflang="{{ $code }}"
                lang="{{ $code }}"
                @if ($isActive) aria-current="true" @endif
                data-locale-option
            >
                <span class="tl-nav__locale-option-indicator" aria-hidden="true">
                    @if ($isActive)
                        <x-heroicon-o-check class="tl-nav__locale-option-check" />
                    @endif
                </span>
                <span class="tl-nav__locale-option-label">{{ $option['label'] }}</span>
                <span class="tl-nav__locale-option-code">{{ $option['code'] }}</span>
            </a>
        @endforeach
    </div>
</div>
