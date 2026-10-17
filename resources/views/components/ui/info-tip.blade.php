@props([
    'label' => 'More info',
    'id' => null,
])

@php
    $tipId = $id ?: 'info-tip-'.\Illuminate\Support\Str::random(6);
@endphp

{{-- Click/tap/keyboard popover for explanatory text. Content stays in the DOM so screen readers can reach it. --}}
<span
    class="ui-info-tip"
    x-data="{ open: false }"
    x-on:keydown.escape.stop="open = false"
    x-on:click.outside="open = false"
>
    <button
        type="button"
        class="ui-info-tip__btn"
        aria-label="{{ $label }}"
        aria-controls="{{ $tipId }}"
        x-bind:aria-expanded="open ? 'true' : 'false'"
        x-on:click="open = ! open"
    >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v5"/>
            <path d="M12 8h.01"/>
        </svg>
    </button>
    <span id="{{ $tipId }}" class="ui-info-tip__pop" role="note" x-show="open" x-cloak x-transition.opacity.duration.120ms>
        {{ $slot }}
    </span>
</span>
