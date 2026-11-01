@php
    $responsesActive = $this->builderTab === 'responses';
    $collecting = $this->responsesCollecting();
    $counts = ($responsesActive && $collecting) ? $this->responseCounts() : ['total' => 0, 'filled' => 0];
    $onOverview = $responsesActive && $collecting && $this->responseEntryId === null;
    $selectedEntry = $responsesActive && $collecting && ! $onOverview ? $this->selectedSubmission() : null;
    $cursor = $selectedEntry !== null ? $this->responseCursor() : null;
    $overview = $onOverview ? $this->responseOverview() : null;
    $missingEntry = $responsesActive
        && $collecting
        && ! $onOverview
        && $this->responseEntryId !== null
        && $selectedEntry === null;
    $hasSubmissions = $responsesActive && $collecting && $counts['total'] > 0;
    $canGoPrevious = $hasSubmissions && ! $onOverview;
    $canGoNext = $hasSubmissions && (
        $onOverview
        || ($cursor !== null && $cursor->nextId !== null)
    );
@endphp

<div class="tpl-forms-stage tpl-responses-stage tl-loading-section-anchor">
    <x-loading.section-overlay
        wire:loading
        wire:target="setBuilderTab, selectResponseSubject, openResponse, showOverview, openAdjacentResponse"
        message="Loading responses…"
    />

    <div class="tpl-forms-canvas tpl-responses-canvas">
        @unless ($responsesActive)
            {{-- Keep host mounted for smooth tab transitions; skip body work while inactive. --}}
        @else
            @unless ($collecting)
                <x-ui.empty-state
                    title="No responses yet"
                    description="Publish this template before it can be assigned. Submissions will show up here after someone fills it."
                />
            @else
                <div class="tpl-responses-controls" aria-label="Response filters">
                    <nav class="tpl-responses-scope" aria-label="Move between submissions">
                        <button
                            type="button"
                            class="tpl-responses-scope__arrow"
                            wire:click="openAdjacentResponse('previous')"
                            @disabled(! $canGoPrevious)
                            aria-label="Previous submission"
                        >
                            <x-heroicon-o-chevron-left class="size-5" aria-hidden="true" />
                        </button>

                        <div
                            class="tpl-responses-scope__card tpl-pane-enter"
                            wire:key="response-scope-{{ $onOverview ? 'overview' : 'entry-'.$this->responseEntryId }}"
                        >
                            @if ($onOverview)
                                <p class="tpl-responses-scope__kicker">View scope</p>
                                <h3 class="tpl-responses-scope__title">Overview</h3>
                            @elseif ($selectedEntry !== null)
                                <p class="tpl-responses-scope__kicker">
                                    @if ($cursor !== null)
                                        {{ $cursor->index }} of {{ $cursor->total }}
                                    @else
                                        Submission
                                    @endif
                                </p>
                                <h3 class="tpl-responses-scope__title">{{ $this->responsePatientLabel($selectedEntry) }}</h3>
                                <p class="tpl-responses-scope__meta">
                                    {{ $this->responseContextLabel($selectedEntry) }}
                                    @if ($this->responseIsFilled($selectedEntry))
                                        · Filled {{ $this->responseFilledDate($selectedEntry) }}
                                    @else
                                        · Not filled yet
                                    @endif
                                </p>
                            @else
                                <p class="tpl-responses-scope__kicker">View scope</p>
                                <h3 class="tpl-responses-scope__title">Submission unavailable</h3>
                                <p class="tpl-responses-scope__meta">Use the arrows to pick another response.</p>
                            @endif
                        </div>

                        <button
                            type="button"
                            class="tpl-responses-scope__arrow"
                            wire:click="openAdjacentResponse('next')"
                            @disabled(! $canGoNext)
                            aria-label="Next submission"
                        >
                            <x-heroicon-o-chevron-right class="size-5" aria-hidden="true" />
                        </button>
                    </nav>
                </div>

                <div
                    class="tpl-responses-pane tpl-pane-enter"
                    wire:key="response-pane-{{ $onOverview ? 'overview' : 'entry-'.$this->responseEntryId }}"
                >
                    @if ($onOverview)
                        @if ($overview->questions === [])
                            <x-ui.empty-state
                                title="No questions yet"
                                description="Add a question to this template and its answers will be summarized here."
                            />
                        @else
                            <div class="tpl-responses-grid" role="list" aria-label="Question responses">
                                @foreach ($overview->questions as $question)
                                    <div class="tpl-responses-grid__item" role="listitem">
                                        @include('filament.physio.templates.partials.template-response-question-card', [
                                            'question' => $question,
                                            'mode' => 'overview',
                                        ])
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @elseif ($missingEntry)
                        <x-ui.empty-state
                            title="That response could not be found"
                            description="It may have been deleted. Pick Overview or another submission."
                        />
                    @elseif ($selectedEntry === null)
                        <x-ui.empty-state
                            title="Select a response"
                            description="Use the arrows above to move between Overview and submissions."
                        />
                    @else
                        <article class="tpl-responses-detail">
                            <div class="tpl-responses-answers tpl-responses-grid" aria-label="Response answers">
                                @forelse ($this->responseLines($selectedEntry) as $line)
                                    @if ($line['kind'] === 'section')
                                        <h4 class="tpl-responses-section tpl-responses-grid__full">{{ $line['label'] }}</h4>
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
                                    <p class="tpl-responses-qa__value tpl-responses-grid__full">This submission has no answers yet.</p>
                                @endforelse
                            </div>
                        </article>
                    @endif
                </div>
            @endunless
        @endunless
    </div>
</div>
