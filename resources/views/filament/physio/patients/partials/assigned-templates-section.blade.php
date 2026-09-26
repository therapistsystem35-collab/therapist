@php
    $pageMode = $pageMode ?? false;
    $skipModals = $skipModals ?? false;
    $sectionThemeClass = $sectionThemeClass ?? null;
    $anchorId = $anchorId ?? null;
    $scrollEvent = $scrollEvent ?? null;
    // Nested section x-data — host listens for $dispatch('…'); Livewire Alpine has no $parent.
    $assignOpenExpression = $assignOpenExpression ?? 'openAssignTemplateModal()';
    $assignedTemplates = $this->assignedTemplates;
    $isCaseClosed = ($case->status ?? null) === 'closed';
@endphp

<section
    @class([
        'at-section',
        'pcd-section-card' => ! $pageMode,
        'at-section--page' => $pageMode,
        $sectionThemeClass => filled($sectionThemeClass),
    ])
    wire:key="assigned-templates-section"
    @if (filled($anchorId))
        id="{{ $anchorId }}"
    @endif
    aria-labelledby="pcd-templates-heading"
    @unless ($pageMode)
        x-data="{
            templatesOpen: true,
            init() {
                const prefs = window.theralinkPhysioUiPrefs;
                if (! prefs) {
                    return;
                }
                this.templatesOpen = prefs.getBool(prefs.KEYS.caseDetailTemplatesOpen, true);
                this.$watch('templatesOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailTemplatesOpen, value));
            },
            scrollIntoView() {
                this.templatesOpen = true;
                this.$nextTick(() => {
                    document.getElementById(@js($anchorId))?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            },
        }"
        @if (filled($scrollEvent))
            x-on:{{ $scrollEvent }}.window="scrollIntoView()"
        @endif
    @endunless
>
    @unless ($pageMode)
        <div class="at-section__toolbar pcd-section__head pcd-section__toolbar-row">
            <button
                type="button"
                class="pcd-section__toggle pcd-section__toggle--inline"
                x-on:click="templatesOpen = !templatesOpen"
                :aria-expanded="templatesOpen.toString()"
                aria-controls="pcd-templates-body"
            >
                <div class="pcd-section__titles">
                    <p id="pcd-templates-heading" class="pcd-section-label">Assigned Templates</p>
                    <p class="pcd-section__sub" x-text="templatesOpen ? 'Re-assessment for this session' : 'Tap to expand'"></p>
                </div>
            </button>
            <div class="pcd-section__actions">
                @unless ($isCaseClosed)
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                        x-on:click="templatesOpen = true; {{ $assignOpenExpression }}"
                    >
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Assign Template</span>
                    </button>
                @endunless
            </div>
            <button
                type="button"
                class="pcd-section__chevron"
                :class="{ 'pcd-section__chevron--open': templatesOpen }"
                x-on:click="templatesOpen = !templatesOpen"
                :aria-expanded="templatesOpen.toString()"
                aria-controls="pcd-templates-body"
                aria-label="Toggle Assigned Templates"
            >
                <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
            </button>
        </div>

        <div
            id="pcd-templates-body"
            class="pcd-section-collapse"
            :class="{ 'pcd-section-collapse--open': templatesOpen }"
            x-bind:inert="!templatesOpen"
            role="region"
            aria-labelledby="pcd-templates-heading"
        >
            <div class="pcd-section-collapse__inner">
    @else
        <h2 id="pcd-templates-heading" class="sr-only">Assigned Templates</h2>
        <div class="at-section__page-body">
    @endunless

            @if ($assignedTemplates->isEmpty())
                <x-ui.empty-state
                    title="No templates assigned yet"
                    description="Assign a form template when this patient needs one."
                    icon="document-duplicate"
                />
            @else
                <div class="at-table-shell">
                    <table class="patient-mobile-table pcd-table at-table">
                        <thead>
                            <tr>
                                <th class="pcd-table__th at-table__th--name">Template</th>
                                <th class="pcd-table__th at-table__th--status">Status</th>
                                <th class="pcd-table__th at-table__th--date">Assigned</th>
                                <th class="pcd-table__th at-table__th--date">Last filled</th>
                                <th class="pcd-table__th pcd-table__th--action">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($assignedTemplates as $entry)
                                @php
                                    $entryName = $this->entryDisplayName($entry);
                                    $isFilled = $entry->filled_at !== null;
                                @endphp
                                <tr class="pcd-table__row" wire:key="assigned-template-row-{{ $entry->id }}">
                                    <td class="pcd-table__td pcd-table__td--truncate" data-label="Template">
                                        <span class="pcd-table__truncate at-table__name" title="{{ $entryName }}">
                                            {{ $entryName }}
                                        </span>
                                    </td>
                                    <td class="pcd-table__td" data-label="Status">
                                        @if ($isFilled)
                                            <span class="at-badge at-badge--filled">Filled</span>
                                        @else
                                            <span class="at-badge at-badge--pending">Not yet filled</span>
                                        @endif
                                    </td>
                                    <td class="pcd-table__td pcd-table__td--nowrap" data-label="Assigned">
                                        {{ $entry->assigned_at?->format('M d, Y') ?? '—' }}
                                    </td>
                                    <td class="pcd-table__td pcd-table__td--nowrap" data-label="Last filled">
                                        {{ $isFilled ? $entry->filled_at->format('M d, Y') : '—' }}
                                    </td>
                                    <td class="pcd-table__td pcd-table__td--right" data-label="Actions">
                                        @include('filament.physio.patients.partials.assigned-template-row-actions', [
                                            'entry' => $entry,
                                            'isCaseClosed' => $isCaseClosed,
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

    @unless ($pageMode)
            </div>
        </div>
    @else
        </div>
    @endunless
</section>

@unless ($skipModals)
@include('filament.physio.patients.partials.assign-template-modal')
@include('filament.physio.patients.partials.remove-assigned-template-modal')
@endunless
