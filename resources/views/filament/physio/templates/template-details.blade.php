@php
    /** @var array<string, mixed> $template */
    $template = $this->template;
    $questions = is_array($template['questions'] ?? null) ? $template['questions'] : [];
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
    @endpush

    <div class="templates-page template-details-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">{{ $template['name'] ?? 'Template details' }}</h1>
                <p class="templates-page__subtitle">View template structure, questions, and usage.</p>
            </div>
            <div class="templates-page__header-actions">
                <a href="{{ $this->editUrl() }}" class="template-details-edit-btn" wire:navigate="false">Edit</a>
                <a href="{{ $this->previewUrl() }}" class="template-details-secondary-btn" wire:navigate="false">Preview</a>
                <button type="button" class="template-details-delete-btn">Delete</button>
            </div>
        </header>

        <section class="physio-section-card" aria-labelledby="template-details-overview-heading">
            <div class="physio-section-card__head">
                <h2 id="template-details-overview-heading" class="physio-section-card__title">Overview</h2>
                <p class="physio-section-card__subtitle">Summary and usage for this reusable form.</p>
            </div>

            <p class="template-details-description">{{ $template['description'] ?? '' }}</p>

            <dl class="template-details-meta">
                <div class="template-details-meta-row">
                    <dt>Questions</dt>
                    <dd>{{ (int) ($template['question_count'] ?? count($questions)) }}</dd>
                </div>
                <div class="template-details-meta-row">
                    <dt>Responses</dt>
                    <dd>{{ (int) ($template['response_count'] ?? 0) }}</dd>
                </div>
                <div class="template-details-meta-row">
                    <dt>Last updated</dt>
                    <dd>{{ $template['updated_label'] ?? '—' }}</dd>
                </div>
            </dl>
        </section>

        <section class="physio-section-card" aria-labelledby="template-details-questions-heading">
            <div class="physio-section-card__head">
                <h2 id="template-details-questions-heading" class="physio-section-card__title">Questions</h2>
                <p class="physio-section-card__subtitle">{{ count($questions) }} questions shown below (dummy preview).</p>
            </div>

            @if ($questions === [])
                <div class="template-details-empty">
                    <p class="template-details-empty-title">No questions yet</p>
                    <p class="template-details-empty-copy">This dummy template does not have preview questions configured.</p>
                </div>
            @else
                <ol class="template-details-questions-list">
                    @foreach ($questions as $question)
                        <li class="template-details-question">
                            <div class="template-details-question-head">
                                <span class="template-details-question-order">Q{{ (int) ($question['order'] ?? $loop->iteration) }}</span>
                                <div class="template-details-question-copy">
                                    <p class="template-details-question-title">{{ $question['title'] ?? 'Untitled question' }}</p>
                                    @php
                                        $typeClass = (string) ($question['type_class'] ?? '');
                                        $badgeClass = 'template-details-type-badge';

                                        if ($typeClass === 'text') {
                                            $badgeClass .= ' template-details-type-badge--text';
                                        } elseif ($typeClass === 'special') {
                                            $badgeClass .= ' template-details-type-badge--special';
                                        }
                                    @endphp
                                    <span class="{{ $badgeClass }}">{{ $question['type'] ?? 'Question' }}</span>
                                </div>
                            </div>

                            @php
                                $options = is_array($question['options'] ?? null) ? $question['options'] : [];
                            @endphp

                            @if ($options !== [])
                                <ul class="template-details-options" aria-label="Answer options for {{ $question['title'] ?? 'question' }}">
                                    @foreach ($options as $option)
                                        <li>{{ $option }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</x-filament::page>
