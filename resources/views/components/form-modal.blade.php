@props([
    'title',
    'subtitle' => null,
    'dialogId' => 'form-modal',
    'alpineShow' => null,
    'wireResetMethod' => 'resetCreateForm',
    'lockWhen' => null,
    'alpineCloseMethod' => null,
    'overlayClass' => '',
    'modalClass' => '',
])

@php
    $lockGuard = $lockWhen !== null ? "!{$lockWhen}" : 'true';

    if ($alpineCloseMethod !== null) {
        $closeCore = "{$lockGuard} && {$alpineCloseMethod}()";
    } elseif ($alpineShow !== null) {
        $closeCore = "{$lockGuard} && ({$alpineShow} = false, \$wire.{$wireResetMethod}())";
    } else {
        $closeCore = "{$lockGuard} && \$wire.{$wireResetMethod}()";
    }

    // Alpine attributes must be single expressions (no `if` / block statements).
    $closeAction = $closeCore;
    $escapeAction = $alpineShow !== null
        ? "{$alpineShow} && {$closeCore}"
        : $closeCore;
@endphp

<div
    @class(array_filter(['tm-overlay', 'is-open' => $alpineShow === null, $overlayClass]))
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $dialogId }}-title"
    @if ($alpineShow !== null)
        x-bind:class="{ 'is-open': {{ $alpineShow }}, 'tm-overlay--locked': {{ $lockWhen ?? 'false' }} }"
        x-cloak
    @endif
    x-on:click.self="{{ $escapeAction }}"
    x-on:keydown.escape.window="{{ $escapeAction }}"
>
    <div @class(array_filter(['tm-modal', $modalClass])) wire:click.stop x-on:click.stop>
        <div class="tm-modal__header">
            <div>
                <h2 id="{{ $dialogId }}-title" class="tm-modal__title">{{ $title }}</h2>
                @if ($subtitle)
                    <p class="tm-modal__subtitle">{{ $subtitle }}</p>
                @endif
            </div>
            <button
                type="button"
                class="tm-modal__close"
                x-on:click="{{ $closeAction }}"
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

        <div class="tm-modal__body">
            {{ $slot }}
        </div>
    </div>
</div>
