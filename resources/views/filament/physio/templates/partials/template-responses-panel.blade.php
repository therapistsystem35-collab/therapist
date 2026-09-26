@php
    $selectedEntry = $this->selectedResponseEntry();
    $responseEntries = $selectedEntry === null ? $this->responseEntries() : collect();
    $answers = $selectedEntry !== null ? $this->selectedResponseAnswers() : [];
@endphp

<div class="tpl-forms-stage tpl-responses-stage">
    <div class="tpl-forms-canvas tpl-responses-canvas">
        @if ($selectedEntry !== null)
            <div class="tpl-responses-detail">
                <button
                    type="button"
                    class="tpl-responses-back"
                    wire:click="closeResponseDetail"
                >
                    <x-heroicon-o-arrow-left class="size-4" aria-hidden="true" />
                    <span>Back to responses</span>
                </button>

                <header class="tpl-responses-detail__header">
                    <div>
                        <h2 class="tpl-responses-detail__title">{{ $this->responsePatientLabel($selectedEntry) }}</h2>
                        <p class="tpl-responses-detail__meta">
                            {{ $this->responseCaseLabel($selectedEntry) }}
                            · Assigned {{ $this->responseAssignedDate($selectedEntry) }}
                            · {{ $this->responseFilledLabel($selectedEntry) }}
                        </p>
                    </div>
                    <span @class([
                        'tpl-responses-chip',
                        'tpl-responses-chip--filled' => $this->responseIsFilled($selectedEntry),
                        'tpl-responses-chip--open' => ! $this->responseIsFilled($selectedEntry),
                    ])>
                        {{ $this->responseFilledChip($selectedEntry) }}
                    </span>
                </header>

                <div class="tpl-fillout-body tpl-responses-answers" aria-label="Response answers">
                    @forelse ($this->responseDisplayFields($selectedEntry) as $field)
                        @php
                            $fieldId = (int) $field->id;
                            $fieldType = (string) $field->type;
                            $liveValue = $answers[$fieldId] ?? null;
                            $needsOptions = in_array($fieldType, ['select', 'multiselect'], true);
                        @endphp
                        @include('filament.physio.templates.partials.template-field-render', [
                            'field' => $field,
                            'fieldId' => $fieldId,
                            'mode' => 'preview',
                            'disabled' => true,
                            'fieldValue' => $liveValue,
                            'selectedScale' => is_scalar($liveValue) ? (string) $liveValue : '',
                            'options' => $needsOptions ? $this->responseSelectOptions($field) : [],
                            'scaleConfig' => $fieldType === 'scale' ? $this->responseScaleConfig($field) : ['min' => 0, 'max' => 10, 'step' => 1],
                            'gridConfig' => $fieldType === 'grid' ? $this->responseGridConfig($field) : ['rows' => [], 'columns' => [], 'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null]],
                            'wireKey' => 'response-field-'.$fieldId,
                        ])
                    @empty
                        <p class="tpl-fillout-preview tpl-fillout-preview--subtle">This template has no questions yet.</p>
                    @endforelse
                </div>
            </div>
        @else
            @php
                $hasResponses = $responseEntries->isNotEmpty();
            @endphp

            @if (! $hasResponses)
                <x-ui.empty-state
                    title="No responses yet"
                    description="When this template is assigned to a case and filled, responses will show up here."
                />
            @else
                <ul class="tpl-responses-list" role="list" aria-label="Template responses">
                    @foreach ($responseEntries as $entry)
                        <li class="tpl-responses-list__item" wire:key="response-row-{{ $entry->id }}">
                            <button
                                type="button"
                                class="tpl-responses-row"
                                wire:click="openResponse({{ (int) $entry->id }})"
                            >
                                <span class="tpl-responses-row__main">
                                    <span class="tpl-responses-row__title">{{ $this->responsePatientLabel($entry) }}</span>
                                    <span class="tpl-responses-row__meta">
                                        {{ $this->responseCaseLabel($entry) }}
                                        · Assigned {{ $this->responseAssignedDate($entry) }}
                                        @if ($this->responseIsFilled($entry))
                                            · Filled {{ $this->responseFilledDate($entry) }}
                                        @endif
                                    </span>
                                </span>
                                <span @class([
                                    'tpl-responses-chip',
                                    'tpl-responses-chip--filled' => $this->responseIsFilled($entry),
                                    'tpl-responses-chip--open' => ! $this->responseIsFilled($entry),
                                ])>
                                    {{ $this->responseFilledChip($entry) }}
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
</div>
