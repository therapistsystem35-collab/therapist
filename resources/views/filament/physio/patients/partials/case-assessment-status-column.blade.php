@php
    $assignedTemplates = $this->assignedTemplates;
    $isCaseClosed = $isCaseClosed ?? (($case->status ?? null) === 'closed');
@endphp

<div class="pcd-case-block pcd-case-block--accent-assessment">
    <div class="pcd-case-block__head">
        <p class="pcd-case-block__label">Assessment templates</p>
        <div class="pcd-case-block__actions">
            @unless ($isCaseClosed)
                <button
                    type="button"
                    class="pcd-assess-col__assign"
                    x-on:click="openAssignTemplateModal()"
                >
                    Assign template
                </button>
            @endunless
        </div>
    </div>

    @if ($assignedTemplates->isEmpty())
        <p class="pcd-case-block__body is-empty">No templates assigned yet.</p>
    @else
        <div class="pcd-case-block__body pcd-assess-col__list">
            @foreach ($assignedTemplates as $entry)
                <div class="pcd-assess-col__row" wire:key="case-assessment-status-{{ $entry->id }}">
                    <span class="pcd-assess-col__title">{{ $this->entryDisplayName($entry) }}</span>
                    <span class="pcd-assess-col__meta">{{ $this->entryStatusLabel($entry) }}</span>
                    @if ($entry->filled_at === null)
                        <span class="at-badge at-badge--pending">Not yet filled</span>
                        @unless ($isCaseClosed)
                            <div class="pcd-assess-col__actions">
                                <button
                                    type="button"
                                    class="pcd-assess-col__action"
                                    wire:click="openFillTemplateModal({{ $entry->id }})"
                                >
                                    Fill
                                </button>
                            </div>
                        @endunless
                    @else
                        <span class="at-badge at-badge--filled">Filled</span>
                        <div class="pcd-assess-col__actions">
                            <button
                                type="button"
                                class="pcd-assess-col__action"
                                wire:click="openViewTemplateModal({{ $entry->id }})"
                            >
                                View
                            </button>
                            @unless ($isCaseClosed)
                                <button
                                    type="button"
                                    class="pcd-assess-col__action"
                                    wire:click="openFillTemplateModal({{ $entry->id }})"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="pcd-assess-col__action pcd-assess-col__action--danger"
                                    wire:click="confirmRemoveAssignedTemplate({{ $entry->id }})"
                                >
                                    Delete
                                </button>
                            @endunless
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
