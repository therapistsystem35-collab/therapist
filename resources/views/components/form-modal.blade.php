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
    'overlayClass' => '',
    'modalClass' => '',
    'teleportToBody' => false,
])

@php
    $lockGuard = $lockWhen !== null ? "!{$lockWhen}" : 'true';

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
    $closeAction = $closeCore;
    $escapeAction = $alpineShow !== null
        ? "{$alpineShow} && {$closeCore}"
        : $closeCore;
@endphp

@if ($teleportToBody)
    <template x-teleport="body">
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
                    <div
                        @class(['tm-modal__heading', 'tm-modal__heading--with-help' => filled($titleHelp)])
                        @if (filled($titleHelp))
                            x-data="{ helpOpen: false }"
                            x-on:click.outside="helpOpen = false"
                            x-on:keydown.escape.stop="helpOpen = false"
                        @endif
                    >
                        <div class="tm-modal__title-row">
                            <h2 id="{{ $dialogId }}-title" class="tm-modal__title">{{ $title }}</h2>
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
                        @elseif ($subtitle)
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
    </template>
@else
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
                <div
                    @class(['tm-modal__heading', 'tm-modal__heading--with-help' => filled($titleHelp)])
                    @if (filled($titleHelp))
                        x-data="{ helpOpen: false }"
                        x-on:click.outside="helpOpen = false"
                        x-on:keydown.escape.stop="helpOpen = false"
                    @endif
                >
                    <div class="tm-modal__title-row">
                        <h2 id="{{ $dialogId }}-title" class="tm-modal__title">{{ $title }}</h2>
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
                    @elseif ($subtitle)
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
@endif
