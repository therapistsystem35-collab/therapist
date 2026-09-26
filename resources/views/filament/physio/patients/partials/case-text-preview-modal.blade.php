{{-- Read-only preview for Notes / Discharge / Referral / Activities (Pattern A). --}}
<x-form-modal
    title="Preview"
    alpine-show="caseTextPreviewOpen"
    alpine-title="caseTextPreviewTitle"
    alpine-close-method="closeCaseTextPreview"
    dialog-id="case-text-preview"
    modal-class="pcd-case-text-preview-modal"
>
    <p
        class="pcd-case-text-preview__body"
        x-text="caseTextPreviewBody"
        x-bind:class="{ 'is-empty': ! caseTextPreviewBody || caseTextPreviewBody === '—' || caseTextPreviewBody === 'No notes' || caseTextPreviewBody === 'No referral details' }"
    ></p>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="closeCaseTextPreview()"
        >Close</button>
    </div>
</x-form-modal>
