{{-- Read-only preview for session notes (Alpine-only). --}}
<template x-teleport="body">
    <div
        class="tm-overlay tl-modal-overlay"
        role="dialog"
        aria-modal="true"
        aria-labelledby="session-text-preview-title"
        x-bind:class="{ 'is-open': sessionTextPreviewOpen }"
        x-cloak
        x-on:click.self="closeSessionTextPreview()"
        x-on:keydown.escape.window="sessionTextPreviewOpen && closeSessionTextPreview()"
    >
        <div class="tm-modal psd-session-text-preview-modal" wire:click.stop x-on:click.stop>
            <div class="tm-modal__header">
                <div>
                    <h2 id="session-text-preview-title" class="tm-modal__title" x-text="sessionTextPreviewTitle"></h2>
                </div>
                <button
                    type="button"
                    class="tm-modal__close"
                    x-on:click="closeSessionTextPreview()"
                    aria-label="Close"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="tm-modal__body">
                <p
                    class="psd-session-text-preview__body"
                    x-text="sessionTextPreviewBody"
                    x-bind:class="{ 'is-empty': ! sessionTextPreviewBody || sessionTextPreviewBody === '—' || sessionTextPreviewBody === 'No notes for this session.' }"
                ></p>
            </div>

            <div class="tm-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-on:click="closeSessionTextPreview()"
                >Close</button>
            </div>
        </div>
    </div>
</template>
