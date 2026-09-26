@props([
    'title',
    'subtitle' => null,
    'dialogId' => 'confirm-modal',
    'alpineShow' => 'confirmModalOpen',
    'lockWhen' => null,
    'variant' => 'confirm',
    'alpineCloseMethod' => null,
    'overlayClass' => '',
    /** Teleport to body + tl-modal-overlay for viewport-centered fixed positioning. */
    'teleport' => false,
])

@php
    $lockGuard = $lockWhen !== null ? "!({$lockWhen})" : 'true';
    // Alpine attributes must be single expressions (no `if` / block statements).
    if ($alpineCloseMethod !== null) {
        $closeCore = str_contains($alpineCloseMethod, '(')
            ? "{$lockGuard} && ({$alpineCloseMethod})"
            : "{$lockGuard} && {$alpineCloseMethod}()";
    } elseif ($alpineShow !== null) {
        $closeCore = "{$lockGuard} && ({$alpineShow} = false)";
    } else {
        $closeCore = $lockGuard;
    }

    $closeAction = $closeCore;
    $escapeAction = $alpineShow !== null
        ? "{$alpineShow} && {$closeCore}"
        : $closeCore;
    $isAlert = $variant === 'alert';
    $isCelebration = $variant === 'celebration';
    $hasHeaderIcon = $isAlert || $isCelebration;
@endphp

@if ($teleport)
<template x-teleport="body">
@endif

<div
    @class(array_filter([
        'tm-overlay',
        $teleport ? 'tl-modal-overlay' : null,
        'is-open' => $alpineShow === null,
        $overlayClass,
    ]))
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $dialogId }}-title"
    @if ($alpineShow !== null)
        x-bind:class="{ 'is-open': {{ $alpineShow }} }"
        x-trap.noscroll="{{ $alpineShow }}"
        x-cloak
    @else
        x-trap.noscroll="true"
    @endif
    x-on:click.self="{{ $escapeAction }}"
    x-on:keydown.escape.window="{{ $escapeAction }}"
>
    <div
        {{-- Alpine stopPropagation only — empty Livewire wire:click with .stop evaluates to broken "$wire." --}}
        @class([
            'tm-modal tm-modal--confirm',
            'tm-modal--alert' => $isAlert,
            'tm-modal--celebration' => $isCelebration,
        ])
        x-on:click.stop
    >
        <div class="tm-modal__header">
            <div @class(['tm-modal__header-main' => $hasHeaderIcon])>
                @if ($isAlert)
                    <span class="tm-modal__alert-icon" aria-hidden="true">
                        <x-heroicon-o-no-symbol class="size-5" />
                    </span>
                @elseif ($isCelebration)
                    <span class="tm-modal__celebration-icon" aria-hidden="true">🎉</span>
                @endif
                <div>
                    <h2 id="{{ $dialogId }}-title" class="tm-modal__title">{{ $title }}</h2>
                    @if ($subtitle)
                        <p class="tm-modal__subtitle">{{ $subtitle }}</p>
                    @endif
                </div>
            </div>
            <button
                type="button"
                class="tm-modal__close"
                x-on:click.stop="{{ $closeAction }}"
                @if ($lockWhen !== null)
                    x-bind:disabled="{{ $lockWhen }}"
                @endif
                aria-label="Close"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        @if (trim((string) $slot) !== '')
            <div class="tm-confirm-body">
                {{ $slot }}
            </div>
        @endif

        @isset($footer)
            <div class="tm-footer tm-footer--confirm">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>

@if ($teleport)
</template>
@endif
