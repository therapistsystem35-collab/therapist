<article class="tpl-responses-card" wire:key="response-question-{{ $question->fieldId }}-{{ $mode }}">
    <header class="tpl-responses-card__header">
        <p class="tpl-responses-card__kicker">
            Question {{ $question->number }}
            · {{ $question->typeLabel }}
            @if ($question->deactivated)
                · Deactivated
            @endif
        </p>
        <h3 class="tpl-responses-card__title">{{ $question->label }}</h3>
        <p class="tpl-responses-card__count">{{ $question->responseCount }} {{ $question->responseCount === 1 ? 'response' : 'responses' }}</p>
    </header>

    @if ($question->responseCount === 0)
        <p class="tpl-responses-card__empty">No answers yet.</p>
    @elseif ($question->kind === 'text')
        <ul class="tpl-responses-samples" role="list">
            @foreach ($question->samples as $sample)
                <li class="tpl-responses-samples__item">
                    <span class="tpl-responses-samples__who">{{ $sample['patient'] }}</span>
                    <span class="tpl-responses-samples__value">{{ $sample['value'] }}</span>
                </li>
            @endforeach
        </ul>

        @if ($mode === 'overview' && $question->sampleTotal > count($question->samples))
            <button
                type="button"
                class="tpl-responses-text-btn"
                wire:click="setResponseQuestionFilter({{ $question->fieldId }})"
            >
                View all
            </button>
        @endif

        @if ($mode === 'question' && $question->sampleLastPage > 1)
            <nav class="tpl-responses-pager" aria-label="Answer pages">
                <button
                    type="button"
                    wire:click="gotoQuestionPage({{ $question->samplePage - 1 }})"
                    @disabled($question->samplePage <= 1)
                >
                    Previous
                </button>
                <span>Page {{ $question->samplePage }} of {{ $question->sampleLastPage }}</span>
                <button
                    type="button"
                    wire:click="gotoQuestionPage({{ $question->samplePage + 1 }})"
                    @disabled($question->samplePage >= $question->sampleLastPage)
                >
                    Next
                </button>
            </nav>
        @endif
    @else
        @if ($question->average !== null)
            <p class="tpl-responses-stats">
                Average {{ $question->average }}
                @if ($question->minimum !== null && $question->maximum !== null)
                    · {{ $question->minimum }}–{{ $question->maximum }}
                @endif
            </p>
        @endif

        <ul class="tpl-responses-buckets" role="list">
            @foreach ($question->buckets as $bucket)
                <li class="tpl-responses-buckets__item">
                    <div class="tpl-responses-buckets__label">
                        <span>{{ $bucket['label'] }}</span>
                        <span>{{ $bucket['count'] }} · {{ $bucket['percent'] }}%</span>
                    </div>
                    <div
                        class="tpl-responses-bar"
                        role="img"
                        aria-label="{{ $bucket['label'] }} {{ $bucket['percent'] }} percent"
                    >
                        <span class="tpl-responses-bar__fill" style="width: {{ $bucket['percent'] }}%;"></span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</article>
