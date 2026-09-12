{{-- Read-only preview for session notes (Pattern A). --}}
<x-form-modal
    title="Preview"
    alpine-show="sessionTextPreviewOpen"
    alpine-title="sessionTextPreviewTitle"
    alpine-close-method="closeSessionTextPreview"
    dialog-id="session-text-preview"
    modal-class="psd-session-text-preview-modal"
    teleport
>
    <p
        class="psd-session-text-preview__body"
        x-text="sessionTextPreviewBody"
        x-bind:class="{ 'is-empty': ! sessionTextPreviewBody || sessionTextPreviewBody === '—' || sessionTextPreviewBody === 'No notes for this session.' }"
    ></p>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="closeSessionTextPreview()"
        >Close</button>
    </div>
</x-form-modal>
