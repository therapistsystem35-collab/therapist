{{-- Read-only preview for Notes / Discharge / Referral / Activities (Alpine-only). --}}
<div
    class="tm-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="case-text-preview-title"
    x-bind:class="{ 'is-open': caseTextPreviewOpen }"
    x-cloak
    x-on:click.self="closeCaseTextPreview()"
    x-on:keydown.escape.window="caseTextPreviewOpen && closeCaseTextPreview()"
>
    <div class="tm-modal pcd-case-text-preview-modal" wire:click.stop x-on:click.stop>
        <div class="tm-modal__header">
            <div>
                <h2 id="case-text-preview-title" class="tm-modal__title" x-text="caseTextPreviewTitle"></h2>
            </div>
            <button
                type="button"
                class="tm-modal__close"
                x-on:click="closeCaseTextPreview()"
                aria-label="Close"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="tm-modal__body">
            <p
                class="pcd-case-text-preview__body"
                x-text="caseTextPreviewBody"
                x-bind:class="{ 'is-empty': ! caseTextPreviewBody || caseTextPreviewBody === '—' || caseTextPreviewBody === 'No notes' || caseTextPreviewBody === 'No referral details' }"
            ></p>
        </div>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeCaseTextPreview()"
            >Close</button>
        </div>
    </div>
</div>
