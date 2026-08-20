@php
    $pageMode = $pageMode ?? false;
    $skipModals = $skipModals ?? false;
    $sectionThemeClass = $sectionThemeClass ?? null;
    $anchorId = $anchorId ?? null;
    $scrollEvent = $scrollEvent ?? null;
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
                    <p class="pcd-section__sub" x-text="templatesOpen ? 'Assessments linked to this case' : 'Tap to expand'"></p>
                </div>
            </button>
            <div class="pcd-section__actions">
                @unless ($isCaseClosed)
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                        x-on:click="templatesOpen = true; openAssignTemplateModal()"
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
                <p class="at-empty">No templates assigned yet.</p>
            @else
                <div class="at-list">
                    @foreach ($assignedTemplates as $entry)
                        <div class="at-row" wire:key="assigned-template-{{ $entry->id }}">
                            <div class="at-row__main">
                                <p class="at-row__title">{{ $this->entryDisplayName($entry) }}</p>
                                <p class="at-row__meta">{{ $this->entryStatusLabel($entry) }}</p>
                                @if ($entry->filled_at === null)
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

                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                                        wire:click="openFillTemplateModal({{ $entry->id }})"
                                    >
                                        <span class="pcd-btn__label">{{ $entry->filled_at === null ? 'Fill' : 'Edit' }}</span>
                                    </button>
                                @endunless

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
