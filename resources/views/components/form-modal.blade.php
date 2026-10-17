@props([
    'title',
    'subtitle' => null,
    /** Optional tap-to-reveal help copy shown beside the title (not hover-only). */
    'titleHelp' => null,
    'dialogId' => 'form-modal',
    'alpineShow' => null,
    'wireResetMethod' => 'resetCreateForm',
    'lockWhen' => null,
    'alpineCloseMethod' => null,
    'alpineTitle' => null,
    'alpineSubtitle' => null,
    'overlayClass' => '',
    'modalClass' => '',
    /** Teleport to body + tl-modal-overlay for viewport-centered fixed positioning. */
    'teleport' => false,
    /** Optional key enabling Physio's shared dirty-modal guard. */
    'dirtyKey' => null,
])

@php
    $lockGuard = $lockWhen !== null ? "!({$lockWhen})" : 'true';

    if ($alpineCloseMethod !== null) {
        $closeCore = str_contains($alpineCloseMethod, '(')
            ? "{$lockGuard} && ({$alpineCloseMethod})"
            : "{$lockGuard} && {$alpineCloseMethod}()";
    } elseif ($alpineShow !== null) {
        $closeCore = "{$lockGuard} && ({$alpineShow} = false, \$wire.{$wireResetMethod}())";
    } else {
        $closeCore = "{$lockGuard} && \$wire.{$wireResetMethod}()";
    }

    // Alpine attributes must be single expressions (no `if` / block statements).
    $guardedCloseCore = $dirtyKey !== null
        ? "\$store.unsavedChanges.requestClose(".\Illuminate\Support\Js::from($dirtyKey).", () => { {$closeCore} })"
        : $closeCore;
    $closeAction = $guardedCloseCore;
    $escapeAction = $alpineShow !== null
        ? "{$alpineShow} && {$guardedCloseCore}"
        : $guardedCloseCore;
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
    @if ($dirtyKey !== null)
        data-unsaved-key="{{ $dirtyKey }}"
    @endif
    @if ($alpineShow !== null)
        x-bind:class="{ 'is-open': {{ $alpineShow }}, 'tm-overlay--locked': {{ $lockWhen ?? 'false' }} }"
        x-trap.noscroll="{{ $alpineShow }}"
        x-cloak
    @else
        x-trap.noscroll="true"
    @endif
    x-on:click.self="{{ $escapeAction }}"
    x-on:keydown.escape.window="{{ $escapeAction }}"
>
    {{-- Alpine stopPropagation only — empty Livewire wire:click with .stop evaluates to broken "$wire." --}}
    <div @class(array_filter(['tm-modal', $modalClass])) x-on:click.stop>
        <div class="tm-modal__header">
            <div
                @class(['tm-modal__heading', 'tm-modal__heading--with-help' => filled($titleHelp)])
                @if (filled($titleHelp))
                    x-data="{ helpOpen: false }"
                    x-on:click.outside="helpOpen = false"
                    x-on:keydown.escape.stop="helpOpen = false"
                @endif
            >
                <div class="tm-modal__title-row">
                    <h2
                        id="{{ $dialogId }}-title"
                        class="tm-modal__title"
                        @if ($alpineTitle)
                            x-text="{{ $alpineTitle }}"
                        @endif
                    >{{ $title }}</h2>
                    @if (filled($titleHelp))
                        <button
                            type="button"
                            class="tm-modal__help-btn"
                            x-on:click="helpOpen = !helpOpen"
                            x-bind:aria-expanded="helpOpen.toString()"
                            aria-controls="{{ $dialogId }}-help"
                            aria-label="About this form"
                        >
                            <span class="tm-modal__help-btn-glyph" aria-hidden="true">?</span>
                        </button>
                    @endif
                </div>
                @if (filled($titleHelp))
                    <div
                        id="{{ $dialogId }}-help"
                        class="tm-modal__help-panel"
                        x-show="helpOpen"
                        x-cloak
                        role="region"
                        aria-label="Form guidance"
                    >
                        <p class="tm-modal__help-text">{{ $titleHelp }}</p>
                    </div>
                @elseif ($subtitle || $alpineSubtitle)
                    <p
                        class="tm-modal__subtitle"
                        @if ($alpineSubtitle)
                            x-text="{{ $alpineSubtitle }}"
                            x-show="{{ $alpineSubtitle }}"
                        @endif
                    >{{ $subtitle }}</p>
                @endif
            </div>
            <div class="tm-modal__header-trailing">
                {{ $headerTrailing ?? '' }}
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
        </div>

        <div class="tm-modal__body">
            {{ $slot }}
        </div>
    </div>
</div>

@if ($teleport)
</template>
@endif
