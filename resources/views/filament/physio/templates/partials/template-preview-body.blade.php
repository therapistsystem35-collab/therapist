{{-- Forms-style native form preview (submit disabled). Same canvas as EditTemplate. --}}
@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    $fields = $this->previewFields();
    $questionCount = $fields->filter(
        static fn ($field): bool => TemplateFieldType::tryFrom((string) ($field->type ?? ''))?->isAnswerable() ?? false,
    )->count();
    $sectionCount = $fields->count() - $questionCount;
    $description = $this->templateDescription();
    $hasDescription = $description !== 'No description provided yet.';
    $template = $this->loadedTemplate;
    $answerableCount = $questionCount;
@endphp

<div class="tpl-forms-stage" aria-labelledby="template-preview-form-heading">
    <div class="tpl-forms-canvas">
        <div class="tpl-forms-card tpl-forms-card--title">
            <div class="tpl-forms-card__accent" aria-hidden="true"></div>
            <div class="tpl-forms-card__body">
                @if ($fields->isNotEmpty())
                    <div class="tpl-forms-details-meta" aria-label="Form summary">
                        <span class="tpl-forms-details-chip">
                            {{ $questionCount }} {{ $questionCount === 1 ? 'question' : 'questions' }}
                        </span>
                        @if ($sectionCount > 0)
                            <span class="tpl-forms-details-chip tpl-forms-details-chip--muted">
                                {{ $sectionCount }} {{ $sectionCount === 1 ? 'section' : 'sections' }}
                            </span>
                        @endif
                    </div>
                @endif
                <h2
                    id="template-preview-form-heading"
                    class="tpl-forms-title-static"
                    title="{{ $this->templateName() }}"
                >{{ $this->templateName() }}</h2>
                @if ($hasDescription)
                    <p class="tpl-forms-desc-static">{{ $description }}</p>
                @endif

                <button
                    type="button"
                    class="tpl-forms-settings-toggle"
                    x-on:click="settingsOpen = !settingsOpen"
                    x-bind:aria-expanded="settingsOpen.toString()"
                >
                    <span>Settings</span>
                    <x-heroicon-o-chevron-down
                        class="tpl-forms-settings-toggle__icon size-4"
                        x-bind:class="{ 'tpl-forms-settings-toggle__icon--open': settingsOpen }"
                        aria-hidden="true"
                    />
                </button>
                <div
                    class="tpl-forms-settings template-details-overview-inline"
                    x-show="settingsOpen"
                    x-cloak
                    aria-label="Template information"
                >
                    <div class="template-details-overview-groups">
                        <div class="template-details-overview-group">
                            <p class="template-details-overview-group__title">Details</p>
                            <dl class="template-details-overview-dl">
                                <div class="template-details-overview-dl__row">
                                    <dt>Owner</dt>
                                    <dd>{{ $this->ownerLabel() }}</dd>
                                </div>
                                <div class="template-details-overview-dl__row">
                                    <dt>Applies to</dt>
                                    <dd>{{ $this->appliesToLabel() }}</dd>
                                </div>
                                <div class="template-details-overview-dl__row">
                                    <dt>Status</dt>
                                    <dd class="template-details-status-cell">
                                        <span class="template-details-status-badge {{ $this->isActiveForTherapist() ? 'template-details-status-badge--active' : 'template-details-status-badge--inactive' }}">
                                            {{ $this->isActiveForTherapist() ? 'Active' : 'Inactive' }}
                                        </span>
                                        @if ($this->canToggleTemplateActive())
                                            <button type="button" class="template-details-status-toggle" wire:click="toggleTemplateActive">
                                                {{ $this->isActiveForTherapist() ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div class="template-details-overview-group">
                            <p class="template-details-overview-group__title">Usage</p>
                            <dl class="template-details-overview-dl">
                                <div class="template-details-overview-dl__row">
                                    <dt>Questions</dt>
                                    <dd>{{ $answerableCount }}</dd>
                                </div>
                                <div class="template-details-overview-dl__row">
                                    <dt>Times used</dt>
                                    <dd>{{ $this->caseUsages->count() }}</dd>
                                </div>
                                <div class="template-details-overview-dl__row">
                                    <dt>Last updated</dt>
                                    <dd>{{ $template?->updated_at?->format('M j, Y') ?? '—' }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if ($fields->isEmpty())
            <div class="tpl-forms-empty">
                <x-ui.empty-state
                    title="No questions yet"
                    description="This template has no questions. Open the editor to start building the form."
                    icon="document-text"
                    size="compact"
                >
                    @if ($this->canEdit())
                        <x-slot:actions>
                            <a href="{{ $this->editUrl() }}" class="template-details-edit-btn" wire:navigate="false">Edit template</a>
                        </x-slot:actions>
                    @endif
                </x-ui.empty-state>
            </div>
        @else
            <div class="tpl-forms-questions tpl-fillout-body" aria-label="Template preview form" role="list">
                @foreach ($fields as $index => $field)
                    @php
                        $fieldTypeValue = (string) ($field->type ?? '');
                        $fieldType = TemplateFieldType::tryFrom($fieldTypeValue);
                        $isSection = $fieldType === TemplateFieldType::Section;
                        $needsOptions = in_array($fieldTypeValue, ['select', 'multiselect'], true);
                        $fieldId = isset($field->id) ? (int) $field->id : (int) $index;
                        $fieldKey = 'preview-'.$index;
                        $typeBadge = $isSection ? '' : ($fieldType?->builderMenuLabel() ?? $fieldType?->label() ?? '');
                    @endphp
                    <article
                        @class([
                            'tpl-forms-card',
                            'tpl-forms-q',
                            'tpl-forms-q--readonly',
                            'tpl-forms-q--section' => $isSection,
                            'tpl-forms-q--required' => ! $isSection && (bool) ($field->required ?? false),
                        ])
                        role="listitem"
                        wire:key="preview-q-{{ $fieldKey }}"
                    >
                        <div class="tpl-forms-q__main">
                            <div class="tpl-forms-q__body">
                                @include('filament.physio.templates.partials.template-field-render', [
                                    'field' => $field,
                                    'fieldId' => $fieldId,
                                    'fieldKey' => $fieldKey,
                                    'mode' => 'display',
                                    'disabled' => true,
                                    'fieldValue' => null,
                                    'selectedScale' => '',
                                    'options' => $needsOptions ? $this->previewOptionsForField($field) : [],
                                    'scaleConfig' => $fieldTypeValue === 'scale'
                                        ? $this->previewScaleForField($field)
                                        : ['min' => 0, 'max' => 10, 'step' => 1],
                                    'gridConfig' => $fieldTypeValue === 'grid'
                                        ? $this->previewGridForField($field)
                                        : ['rows' => [], 'columns' => [], 'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null]],
                                    'hasError' => false,
                                    'errorMessage' => null,
                                    'wireKey' => 'preview-field-'.$fieldKey,
                                    'wrapperClass' => 'tpl-forms-q__fillout',
                                    'typeBadge' => $typeBadge,
                                ])
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        <div class="tpl-forms-details-footer">
            <p class="tpl-forms-details-note">
                Read-only preview — answers are not collected here.
            </p>
            <div class="tpl-forms-details-footer-actions">
                <button type="button" class="tpl-forms-details-submit" disabled>Submit form</button>
            </div>
        </div>
    </div>
</div>
