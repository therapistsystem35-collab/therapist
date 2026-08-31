{{-- Interactive form preview (submit disabled). Expects $this on TemplateDetails. --}}
@php
    $fields = $this->previewFields();
    $showBackToBuilder = $this->isDraftPreview();
@endphp

<section class="physio-section-card template-preview-card" aria-labelledby="template-preview-form-heading">
    <header class="template-preview-heading physio-section-card__head">
        <div class="template-preview-heading__inner">
            <p class="template-preview-heading__kicker">Form preview</p>
            <h2 id="template-preview-form-heading" class="template-preview-heading__title" title="{{ $this->templateName() }}">{{ $this->templateName() }}</h2>
            @if ($this->templateDescription() !== 'No description provided yet.')
                <p class="template-preview-heading__desc">{{ $this->templateDescription() }}</p>
            @endif
        </div>
    </header>

    <div class="template-preview">
        @if ($fields->isEmpty())
            <div class="template-details-empty">
                <p class="template-details-empty-title">No questions to preview yet</p>
                <p class="template-details-empty-copy">Add at least one question in the builder to preview this template.</p>
            </div>
        @else
            <script type="application/json" id="template-survey-details-schema">@json($this->previewSurveySchema())</script>
            <div wire:ignore>
                <div
                    id="template-survey-details-host"
                    class="tpl-survey-preview tpl-survey-details-host"
                    aria-label="Template preview form"
                ></div>
            </div>
        @endif

        <div class="template-preview-footer">
            <p class="template-preview-note">Submit is disabled in preview mode.</p>
            <div class="template-preview-footer-actions">
                @if ($showBackToBuilder)
                    <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                @endif
                <button type="button" class="template-preview-submit" disabled>Submit form</button>
            </div>
        </div>
    </div>
</section>
