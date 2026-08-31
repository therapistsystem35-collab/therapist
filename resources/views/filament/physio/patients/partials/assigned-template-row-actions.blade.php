<div class="pcd-row-actions at-row-actions">
    <button
        type="button"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit pcd-btn--compact"
        wire:click="openViewTemplateModal({{ $entry->id }})"
    >
        <span class="pcd-btn__label">View</span>
    </button>

    @unless ($isCaseClosed)
        <button
            type="button"
            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit pcd-btn--compact"
            wire:click="confirmRemoveAssignedTemplate({{ $entry->id }})"
        >
            <span class="pcd-btn__label">Delete</span>
        </button>
    @endunless
</div>
