@php
    $chartType = $question->chartType;
    $chartPayload = [
        'type' => $chartType,
        'labels' => array_column($question->buckets, 'label'),
        'counts' => array_column($question->buckets, 'count'),
        'percents' => array_column($question->buckets, 'percent'),
    ];
@endphp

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
    @else
        @if ($question->average !== null)
            <p class="tpl-responses-stats">
                Average {{ $question->average }}
                @if ($question->minimum !== null && $question->maximum !== null)
                    · {{ $question->minimum }}–{{ $question->maximum }}
                @endif
            </p>
        @endif

        <div
            class="tpl-responses-chart"
            wire:ignore
            x-data="tplResponseChart(@js($chartPayload))"
            x-init="init()"
        >
            <div @class([
                'tpl-responses-chart__frame',
                'tpl-responses-chart__frame--doughnut' => $chartType === 'doughnut',
                'tpl-responses-chart__frame--line' => $chartType === 'line',
            ])>
                <canvas aria-label="{{ $question->label }} distribution chart"></canvas>
            </div>

            @if ($chartType === 'doughnut')
                <ul class="tpl-responses-chart__legend" role="list">
                    @foreach ($question->buckets as $index => $bucket)
                        <li class="tpl-responses-chart__legend-item">
                            <span
                                class="tpl-responses-chart__swatch"
                                data-swatch-index="{{ $index }}"
                                aria-hidden="true"
                            ></span>
                            <span class="tpl-responses-chart__legend-label">{{ $bucket['label'] }}</span>
                            <span class="tpl-responses-chart__legend-meta">{{ $bucket['count'] }} · {{ $bucket['percent'] }}%</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</article>
