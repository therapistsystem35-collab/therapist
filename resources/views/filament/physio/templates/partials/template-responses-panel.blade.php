@php
    $collecting = $this->responsesCollecting();
    $counts = $collecting ? $this->responseCounts() : ['total' => 0, 'filled' => 0];
    $selectedEntry = $collecting && $this->responseView === 'submissions' ? $this->selectedSubmission() : null;
    $cursor = $selectedEntry !== null ? $this->responseCursor() : null;
    $submissions = $collecting && $this->responseView === 'submissions' ? $this->responseSubmissions() : null;
    $overview = $collecting && $this->responseView === 'overview' ? $this->responseOverview() : null;
    $questionChoices = $collecting && $this->responseView === 'questions' ? $this->responseQuestionChoices() : [];
    $questionSummary = $collecting && $this->responseView === 'questions' ? $this->responseQuestionSummary() : null;
    $missingEntry = $collecting
        && $this->responseView === 'submissions'
        && $this->responseEntryId !== null
        && $selectedEntry === null;
@endphp

<div @class([
    'tpl-forms-stage tpl-responses-stage tl-loading-section-anchor',
    'is-detail' => $this->responseDetailOpen,
])>
    <x-loading.section-overlay
        wire:loading
        wire:target="setBuilderTab, openResponse, showResponseList, gotoResponsePage, openAdjacentResponse, setResponseQuestion, gotoQuestionPage, responseSearch"
        message="Loading responses…"
    />

    <div class="tpl-forms-canvas tpl-responses-canvas">
        <header class="tpl-responses-head">
            <h2 class="tpl-responses-head__title">Responses</h2>
            @if ($collecting)
                <p class="tpl-responses-head__meta">
                    {{ $counts['total'] }} {{ $counts['total'] === 1 ? 'response' : 'responses' }}
                    · {{ $counts['filled'] }} filled
                </p>
            @endif
        </header>

        @unless ($collecting)
            <x-ui.empty-state
                title="No responses yet"
                description="Publish this template before it can be assigned. Submissions will show up here after someone fills it."
            />
        @else
            @php
                $responseViewIndex = ['overview' => 0, 'questions' => 1, 'submissions' => 2][$this->responseView] ?? 2;
            @endphp
            <nav class="tpl-responses-views" style="--tpl-responses-index: {{ $responseViewIndex }};" aria-label="Response views">
                @foreach (['overview' => 'Overview', 'questions' => 'Questions', 'submissions' => 'Submissions'] as $view => $label)
                    <button
                        type="button"
                        class="tpl-responses-views__tab"
                        wire:click="setResponseView('{{ $view }}')"
                        @if ($this->responseView === $view) aria-current="page" @endif
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </nav>

            <div
                class="tpl-responses-pane"
                wire:key="response-pane-{{ $this->responseView }}"
                wire:loading.class="is-switching"
                wire:target="setResponseView"
            >

            @if ($this->responseView === 'overview')
                <section class="tpl-responses-metrics" aria-label="Response overview">
                    <p class="tpl-responses-metrics__item"><span>{{ $overview->total }}</span> submissions</p>
                    <p class="tpl-responses-metrics__item"><span>{{ $overview->filled }}</span> filled</p>
                </section>

                @forelse ($overview->questions as $question)
                    @include('filament.physio.templates.partials.template-response-question-card', [
                        'question' => $question,
                        'mode' => 'overview',
                    ])
                @empty
                    <x-ui.empty-state
                        title="No questions yet"
                        description="Add a question to this template and its answers will be summarized here."
                    />
                @endforelse
            @elseif ($this->responseView === 'questions')
                @if ($questionChoices === [])
                    <x-ui.empty-state
                        title="No questions yet"
                        description="Add a question to this template to see how people answered it."
                    />
                @else
                    <label class="tpl-responses-question-picker">
                        <span>Select question</span>
                        <select wire:change="setResponseQuestion($event.target.value)">
                            @foreach ($questionChoices as $choice)
                                <option
                                    value="{{ $choice['id'] }}"
                                    @selected($questionSummary !== null && $questionSummary->fieldId === $choice['id'])
                                >
                                    {{ $choice['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    @if ($questionSummary === null)
                        <x-ui.empty-state
                            title="That question is not on this form"
                            description="Choose another question to see its answers."
                        />
                    @else
                        @include('filament.physio.templates.partials.template-response-question-card', [
                            'question' => $questionSummary,
                            'mode' => 'question',
                        ])
                    @endif
                @endif
            @else
                <div class="tpl-responses-search">
                    <label class="sr-only" for="response-search">Search submissions</label>
                    <input
                        id="response-search"
                        type="search"
                        class="tpl-responses-search__input"
                        placeholder="Search by patient name"
                        wire:model.live.debounce.400ms="responseSearch"
                    >
                </div>

                <div class="tpl-responses-split">
                    <div class="tpl-responses-split__list">
                        @if ($submissions->total() === 0)
                            @if (trim($this->responseSearch) !== '')
                                <x-ui.empty-state
                                    title="No matching responses"
                                    description="Try a different patient name."
                                />
                            @else
                                <x-ui.empty-state
                                    title="No responses yet"
                                    description="When this template is assigned and filled, responses will show up here."
                                />
                            @endif
                        @else
                            <ul class="tpl-responses-list" role="list" aria-label="Template responses">
                                @foreach ($submissions as $entry)
                                    <li class="tpl-responses-list__item" wire:key="response-row-{{ $entry->id }}">
                                        <button
                                            type="button"
                                            @class([
                                                'tpl-responses-row',
                                                'is-selected' => (int) $this->responseEntryId === (int) $entry->id,
                                            ])
                                            wire:click="openResponse({{ (int) $entry->id }})"
                                        >
                                            <span class="tpl-responses-row__main">
                                                <span class="tpl-responses-row__title">{{ $this->responsePatientLabel($entry) }}</span>
                                                <span class="tpl-responses-row__meta">
                                                    {{ $this->responseContextLabel($entry) }}
                                                    · {{ $this->responseWhenLabel($entry) }}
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

                            @if ($submissions->lastPage() > 1)
                                <nav class="tpl-responses-pager" aria-label="Submission pages">
                                    <button
                                        type="button"
                                        wire:click="gotoResponsePage({{ $submissions->currentPage() - 1 }})"
                                        @disabled($submissions->onFirstPage())
                                    >
                                        Previous
                                    </button>
                                    <span>Page {{ $submissions->currentPage() }} of {{ $submissions->lastPage() }}</span>
                                    <button
                                        type="button"
                                        wire:click="gotoResponsePage({{ $submissions->currentPage() + 1 }})"
                                        @disabled(! $submissions->hasMorePages())
                                    >
                                        Next
                                    </button>
                                </nav>
                            @endif
                        @endif
                    </div>

                    <div class="tpl-responses-split__detail">
                        @if ($missingEntry)
                            <x-ui.empty-state
                                title="That response could not be found"
                                description="It may have been deleted. Pick another submission from the list."
                            />
                        @elseif ($selectedEntry === null)
                            <x-ui.empty-state
                                title="Select a response"
                                description="Choose a patient to read that submission."
                            />
                        @else
                            <article class="tpl-responses-detail">
                                <button
                                    type="button"
                                    class="tpl-responses-back"
                                    wire:click="showResponseList"
                                >
                                    <x-heroicon-o-arrow-left class="size-4" aria-hidden="true" />
                                    <span>All submissions</span>
                                </button>

                                <header class="tpl-responses-detail__header">
                                    <div>
                                        <h3 class="tpl-responses-detail__title">{{ $this->responsePatientLabel($selectedEntry) }}</h3>
                                        <p class="tpl-responses-detail__meta">
                                            {{ $this->responseContextLabel($selectedEntry) }}
                                            @if ($this->responseIsFilled($selectedEntry))
                                                · Filled {{ $this->responseFilledDate($selectedEntry) }}
                                            @else
                                                · Not filled yet
                                            @endif
                                        </p>
                                    </div>
                                    @if ($cursor !== null)
                                        <nav class="tpl-responses-pager" aria-label="Move between submissions">
                                            <button
                                                type="button"
                                                wire:click="openAdjacentResponse('previous')"
                                                @disabled($cursor->previousId === null)
                                            >
                                                Previous
                                            </button>
                                            <span>{{ $cursor->index }} of {{ $cursor->total }}</span>
                                            <button
                                                type="button"
                                                wire:click="openAdjacentResponse('next')"
                                                @disabled($cursor->nextId === null)
                                            >
                                                Next
                                            </button>
                                        </nav>
                                    @endif
                                </header>

                                <div class="tpl-responses-answers" aria-label="Response answers">
                                    @forelse ($this->responseLines($selectedEntry) as $line)
                                        @if ($line['kind'] === 'section')
                                            <h4 class="tpl-responses-section">{{ $line['label'] }}</h4>
                                        @else
                                            <div class="tpl-responses-qa">
                                                <p class="tpl-responses-qa__label">
                                                    {{ $line['label'] }}
                                                    @if ($line['deactivated'])
                                                        <span class="tpl-responses-chip tpl-responses-chip--open">Deactivated</span>
                                                    @endif
                                                </p>
                                                <p class="tpl-responses-qa__value">{{ $line['value'] }}</p>
                                            </div>
                                        @endif
                                    @empty
                                        <p class="tpl-responses-qa__value">This submission has no answers yet.</p>
                                    @endforelse
                                </div>
                            </article>
                        @endif
                    </div>
                </div>
            @endif
            </div>
        @endunless
    </div>
</div>
