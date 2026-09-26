@php
    $entryId = (int) $entry->id;
@endphp
<div class="pcd-row-actions at-row-actions">
    <button
        type="button"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit pcd-btn--compact"
        x-on:click="
            const host = $el.closest('[data-session-assigned-templates]');
            const wire = host?.__tlAssignWire
                ?? (host && window.Livewire ? window.Livewire.find(host.getAttribute('wire:id')) : null)
                ?? $wire;
            wire.call('openViewTemplateModal', {{ $entryId }}).then(() => {
                if (host) {
                    window.Alpine?.store('fillTemplateModal')?.openFor('session');
                }
            });
        "
    >
        <span class="pcd-btn__label">View</span>
    </button>

    @unless ($isCaseClosed)
        <button
            type="button"
            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit pcd-btn--compact"
            x-on:click="
                const host = $el.closest('[data-session-assigned-templates]');
                const wire = host?.__tlAssignWire
                    ?? (host && window.Livewire ? window.Livewire.find(host.getAttribute('wire:id')) : null)
                    ?? $wire;
                wire.call('confirmRemoveAssignedTemplate', {{ $entryId }});
            "
        >
            <span class="pcd-btn__label">Delete</span>
        </button>
    @endunless
</div>
