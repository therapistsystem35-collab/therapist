@php
    $templatesUrl = $templatesUrl ?? '#';
    $assignedTemplates = $this->assignedTemplates;
@endphp

<div class="pcd-case-block">
    <div class="pcd-case-block__head">
        <p class="pcd-case-block__label">Assessment templates</p>
        <div class="pcd-case-block__actions">
            <a
                href="{{ $templatesUrl }}"
                class="pcd-assess-col__view-all"
                aria-label="View all assessment templates"
            >
                View all
            </a>
        </div>
    </div>

    @if ($assignedTemplates->isEmpty())
        <p class="pcd-case-block__body is-empty">No templates assigned yet.</p>
    @else
        <div class="pcd-case-block__body pcd-assess-col__list">
            @foreach ($assignedTemplates as $entry)
                <a
                    href="{{ $templatesUrl }}"
                    class="pcd-assess-col__row"
                    wire:key="case-assessment-status-{{ $entry->id }}"
                >
                    <span class="pcd-assess-col__title">{{ $this->entryDisplayName($entry) }}</span>
                    <span class="pcd-assess-col__meta">{{ $this->entryStatusLabel($entry) }}</span>
                    @if ($entry->filled_at === null)
                        <span class="at-badge at-badge--pending">Not yet filled</span>
                    @else
                        <span class="at-badge at-badge--filled">Filled</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</div>
