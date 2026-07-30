@php
    $assignedTemplates = $this->assignedTemplates;
    $isCaseClosed = ($case->status ?? null) === 'closed';
@endphp

<div class="at-section" wire:key="assigned-templates-section">
    <div class="at-section__toolbar">
        <p class="pcd-section-label">Assigned Templates</p>
        @unless ($isCaseClosed)
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="assignTemplateModalOpen = true; $wire.openAssignTemplateModal()"
            >
                <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Assign Template</span>
            </button>
        @endunless
    </div>

    @if ($assignedTemplates->isEmpty())
        <p class="at-empty">No templates assigned yet.</p>
    @else
        <div class="at-list">
            @foreach ($assignedTemplates as $entry)
                <div class="at-row" wire:key="assigned-template-{{ $entry->id }}">
                    <div class="at-row__main">
                        <p class="at-row__title">{{ $this->entryDisplayName($entry) }}</p>
                        <p class="at-row__meta">{{ $this->entryStatusLabel($entry) }}</p>
                        @if ($entry->filled_at !== null)
                            <p class="at-row__preview">{{ $this->entryPreviewText($entry) }}</p>
                        @else
                            <span class="at-badge at-badge--pending">Not yet filled</span>
                        @endif
                    </div>
                    <div class="at-row__actions">
                        @if ($entry->filled_at !== null)
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                                wire:click="openViewTemplateModal({{ $entry->id }})"
                            >
                                <span class="pcd-btn__label">View</span>
                            </button>
                        @endif

                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            wire:click="openFillTemplateModal({{ $entry->id }})"
                        >
                            <span class="pcd-btn__label">{{ $entry->filled_at === null ? 'Fill' : 'Edit' }}</span>
                        </button>

                        @unless ($isCaseClosed)
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                wire:click="confirmRemoveAssignedTemplate({{ $entry->id }})"
                            >
                                <span class="pcd-btn__label">Delete</span>
                            </button>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@include('filament.physio.patients.partials.assign-template-modal')
@include('filament.physio.patients.partials.remove-assigned-template-modal')
