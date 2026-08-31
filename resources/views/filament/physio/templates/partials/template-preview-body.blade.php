{{-- Native form preview (submit disabled). Expects $this on TemplateDetails. --}}
@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    $fields = $this->previewFields();
    $showBackToBuilder = $this->isDraftPreview();
    $questionCount = $fields->filter(
        static fn ($field): bool => TemplateFieldType::tryFrom((string) ($field->type ?? ''))?->isAnswerable() ?? false,
    )->count();
    $sectionCount = $fields->count() - $questionCount;
@endphp

<section class="physio-section-card template-preview-card" aria-labelledby="template-preview-form-heading">
    <header class="template-preview-heading physio-section-card__head">
        <div class="template-preview-heading__inner">
            <div class="template-preview-heading__top">
                <p class="template-preview-heading__kicker">Form preview</p>
                @if ($fields->isNotEmpty())
                    <div class="template-preview-heading__meta" aria-label="Form summary">
                        <span class="template-preview-chip">
                            {{ $questionCount }} {{ $questionCount === 1 ? 'question' : 'questions' }}
                        </span>
                        @if ($sectionCount > 0)
                            <span class="template-preview-chip template-preview-chip--muted">
                                {{ $sectionCount }} {{ $sectionCount === 1 ? 'section' : 'sections' }}
                            </span>
                        @endif
                    </div>
                @endif
            </div>
            <h2 id="template-preview-form-heading" class="template-preview-heading__title" title="{{ $this->templateName() }}">{{ $this->templateName() }}</h2>
            @if ($this->templateDescription() !== 'No description provided yet.')
                <p class="template-preview-heading__desc">{{ $this->templateDescription() }}</p>
            @endif
        </div>
    </header>

    <div class="template-preview">
        @if ($fields->isEmpty())
            <div class="template-details-empty">
                <div class="template-details-empty__icon" aria-hidden="true">
                    <x-heroicon-o-document-text class="size-7" />
                </div>
                <p class="template-details-empty-title">No questions yet</p>
                <p class="template-details-empty-copy">
                    @if ($showBackToBuilder)
                        Add at least one question in the builder to preview this template.
                    @else
                        This template has no questions. Open the editor to start building the form.
                    @endif
                </p>
                @if ($showBackToBuilder)
                    <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                @elseif ($this->canEdit())
                    <a href="{{ $this->editUrl() }}" class="template-details-edit-btn" wire:navigate="false">Edit template</a>
                @endif
            </div>
        @else
            <div class="tpl-fillout-body template-preview-fields" aria-label="Template preview form">
                @foreach ($fields as $index => $field)
                    @php
                        $fieldTypeValue = (string) ($field->type ?? '');
                        $fieldType = TemplateFieldType::tryFrom($fieldTypeValue);
                        $isSection = $fieldType === TemplateFieldType::Section;
                        $needsOptions = in_array($fieldTypeValue, ['select', 'multiselect'], true);
                        $fieldId = isset($field->id) ? (int) $field->id : (int) $index;
                        $fieldKey = 'preview-'.$index;
                    @endphp
                    <article
                        @class([
                            'template-preview-q',
                            'template-preview-q--section' => $isSection,
                            'template-preview-q--required' => ! $isSection && (bool) ($field->required ?? false),
                        ])
                        wire:key="preview-q-{{ $fieldKey }}"
                    >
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
                            'wrapperClass' => 'template-preview-q__body',
                            'typeBadge' => $isSection ? '' : ($fieldType?->label() ?? ''),
                        ])
                    </article>
                @endforeach
            </div>
        @endif

        <div class="template-preview-footer">
            <p class="template-preview-note">
                Read-only preview — answers are not collected here.
            </p>
            <div class="template-preview-footer-actions">
                @if ($showBackToBuilder)
                    <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                @endif
                <button type="button" class="template-preview-submit" disabled>Submit form</button>
            </div>
        </div>
    </div>
</section>
