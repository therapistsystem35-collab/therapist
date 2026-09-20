{{-- Alpine-only attachment preview (images inline; other files open via link). Pattern A.
     Image attachments use the same hover-play cover as the physio exercises list. --}}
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
                class="tm-animated-cover tm-animated-cover--contain exercise-attachment-preview-modal__cover"
                x-data="tmAnimatedCover(attachmentPreviewUrl)"
                x-bind:class="{ 'is-playing': playing }"
                x-on:mouseenter="play()"
                x-on:mouseleave="pause()"
                x-on:focusin="play()"
                x-on:focusout="pause()"
                tabindex="0"
                role="img"
                x-bind:aria-label="attachmentPreviewName || 'Attachment preview'"
            >
                <div class="tm-animated-cover__fallback" aria-hidden="true"></div>
                <canvas
                    x-ref="poster"
                    class="tm-animated-cover__poster"
                    x-bind:class="{ 'is-ready': posterReady }"
                    aria-hidden="true"
                ></canvas>
                <img
                    x-ref="live"
                    class="tm-animated-cover__live"
                    alt=""
                    decoding="async"
                    draggable="false"
                />
                <p class="exercise-attachment-preview-modal__hover-hint" aria-hidden="true">Hover to play</p>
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
