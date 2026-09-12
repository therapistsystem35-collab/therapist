{{-- Alpine-only attachment preview (images inline; other files open via link). Pattern A. --}}
<x-form-modal
    title="Attachment"
    alpine-show="attachmentPreviewOpen"
    alpine-title="attachmentPreviewName || 'Attachment'"
    alpine-subtitle="attachmentPreviewMeta || ''"
    alpine-close-method="closeAttachmentPreview"
    dialog-id="exercise-attachment-preview"
    modal-class="exercise-attachment-preview-modal"
>
    <div class="exercise-attachment-preview-modal__body">
        <template x-if="attachmentPreviewOpen && attachmentPreviewIsImage && attachmentPreviewUrl">
            <div
                class="tl-loading-img exercise-attachment-preview-modal__image-wrap"
                x-data="{ loaded: false }"
                x-effect="attachmentPreviewUrl; loaded = false"
            >
                <div
                    class="tl-loading-img__skeleton"
                    x-show="!loaded"
                    aria-hidden="true"
                ></div>
                <img
                    class="tl-loading-img__media exercise-attachment-preview-modal__image"
                    x-bind:class="{ 'is-loaded': loaded }"
                    x-bind:src="attachmentPreviewUrl"
                    x-bind:alt="attachmentPreviewName || 'Attachment preview'"
                    decoding="async"
                    x-on:load="loaded = true"
                    x-on:error="loaded = true"
                    x-init="if ($el.complete && $el.naturalWidth > 0) { loaded = true }"
                />
            </div>
        </template>
        <template x-if="attachmentPreviewOpen && !attachmentPreviewIsImage">
            <div class="exercise-attachment-preview-modal__file">
                <div class="exercise-attachment-preview-modal__file-icon" aria-hidden="true">
                    <x-heroicon-o-document class="size-10 text-gray-400" />
                </div>
                <p class="exercise-attachment-preview-modal__file-name" x-text="attachmentPreviewName"></p>
                <a
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    x-bind:href="attachmentPreviewUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Open file</span>
                </a>
            </div>
        </template>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="closeAttachmentPreview()"
        >Close</button>
    </div>
</x-form-modal>
